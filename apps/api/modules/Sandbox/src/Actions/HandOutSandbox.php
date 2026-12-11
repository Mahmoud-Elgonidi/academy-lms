<?php

namespace Modules\Sandbox\Actions;

use Illuminate\Support\Facades\RateLimiter;
use Modules\Platform\Contracts\DTOs\SandboxReservation;
use Modules\Platform\Contracts\Sandboxes;
use Modules\Sandbox\Jobs\DeliverSandbox;
use Modules\Sandbox\Support\SandboxEmail;
use Modules\SharedKernel\Http\ProblemException;

/**
 * "Try it yourself" on the landing page (docs/architecture/02, section 30): a
 * visitor asks for a sandbox with their name and email address, and its way in
 * goes to that address only (DeliverSandbox, from the queue, in a minute or
 * two); the answer says where it went (masked) and nothing else: no password,
 * no token, no link. One sandbox per address, ever (SandboxEmail: +tags and
 * Gmail's dots are the same inbox), 409 sandbox-email-used. Refused while the
 * server is off for it (503 sandbox-off), when this address asked
 * SANDBOX_PER_IP_PER_HOUR times already (429), and when SANDBOX_MAX_LIVE
 * sandboxes are alive or on their way (503 sandbox-full, the address not used
 * up). The Turnstile check comes before this (SandboxController).
 */
final class HandOutSandbox
{
    /** What the answer promises: the email within this many minutes. */
    public const EXPECTED_MINUTES = 2;

    public function __construct(private readonly Sandboxes $sandboxes) {}

    /**
     * @param  array{name: string, email: string, lang: string}  $contact
     * @return array{status: string, email: string, expected_minutes: int}
     */
    public function handle(array $contact, string $ip): array
    {
        if (! config('sandbox.enabled')) {
            throw new ProblemException(503, 'sandbox-off');
        }

        $key = 'sandbox:'.sha1($ip);
        $perHour = max(1, (int) config('sandbox.per_ip_per_hour', 3));
        if (RateLimiter::tooManyAttempts($key, $perHour)) {
            throw new ProblemException(429, 'too-many-requests', '', ['retry_after' => RateLimiter::availableIn($key)]);
        }

        $contact['lang'] = $contact['lang'] === 'en' ? 'en' : 'ar';
        $reservation = $this->sandboxes->reserve(SandboxEmail::hash($contact['email']), $contact, (int) config('sandbox.max_live', 150));
        if ($reservation->status === SandboxReservation::USED) {
            throw new ProblemException(409, 'sandbox-email-used');
        }
        if ($reservation->status === SandboxReservation::FULL) {
            throw new ProblemException(503, 'sandbox-full', '', ['retry_after' => 300]);
        }
        RateLimiter::hit($key, 3600);

        DeliverSandbox::dispatch((string) $reservation->requestId);

        return ['status' => 'sent', 'email' => SandboxEmail::mask($contact['email']), 'expected_minutes' => self::EXPECTED_MINUTES];
    }
}
