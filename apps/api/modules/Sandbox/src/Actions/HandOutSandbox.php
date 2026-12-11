<?php

namespace Modules\Sandbox\Actions;

use Illuminate\Support\Facades\RateLimiter;
use Modules\Identity\Contracts\SandboxAccounts;
use Modules\Platform\Contracts\Sandboxes;
use Modules\Platform\Contracts\TenantDirectory;
use Modules\Sandbox\Jobs\RefillSandboxPool;
use Modules\Sandbox\Support\SandboxRoles;
use Modules\SharedKernel\Http\ProblemException;
use Modules\SharedKernel\Tenancy\TenantContext;

/**
 * "Try it yourself" on the landing page (docs/architecture/02, section 30):
 * a visitor gets a ready sandbox from the pool, its sign-ins (one per role,
 * each with its own password), the addresses of its panels and a signed link
 * that signs them in as the owner, and an access token for one-click
 * sign-ins as any role later (EnterSandbox). Refused while the server is off for it
 * (503 sandbox-off), when this address made SANDBOX_PER_IP_PER_HOUR already
 * (429), when SANDBOX_MAX_LIVE sandboxes are alive (503 sandbox-full), or
 * while none is ready (503 sandbox-preparing; the pool is being filled). An
 * empty pool with a template gets a copy made on the spot (seconds).
 * After each one handed out the pool is filled again from the queue.
 */
final class HandOutSandbox
{
    public function __construct(
        private readonly Sandboxes $sandboxes,
        private readonly SandboxAccounts $accounts,
        private readonly TenantDirectory $directory,
        private readonly TenantContext $tenants,
    ) {}

    /**
     * @param  array{name?: string, email?: string, lang?: string}  $contact
     * @return array<string, mixed>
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
        if ($this->sandboxes->live() >= max(1, (int) config('sandbox.max_live', 50))) {
            throw new ProblemException(503, 'sandbox-full', '', ['retry_after' => 300]);
        }

        $claim = $this->sandboxes->claim($contact);
        if ($claim === null && $this->sandboxes->template() !== null) {
            // The pool ran dry: a copy of the template takes seconds, so the visitor gets one now.
            try {
                app(PrepareSandbox::class)->handle();
                $claim = $this->sandboxes->claim($contact);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        RefillSandboxPool::dispatch();
        if ($claim === null) {
            throw new ProblemException(503, 'sandbox-preparing', '', ['retry_after' => 30]);
        }
        RateLimiter::hit($key, 3600);

        $academy = $claim->academy;
        $base = $this->directory->baseUrl($academy);
        $lang = ($contact['lang'] ?? 'ar') === 'en' ? 'en' : 'ar';

        return $this->tenants->run($academy, function () use ($claim, $academy, $base, $lang): array {
            $accounts = [];
            $all = (array) ($claim->credentials['accounts'] ?? []);
            $names = $this->accounts->names(array_values(array_map(fn (array $a) => (string) $a['user_id'], $all)));
            foreach ($all as $role => $account) {
                $panel = SandboxRoles::ACCOUNTS[$role][1] ?? 'family';
                $accounts[] = [
                    'role' => $role,
                    'panel' => $panel,
                    'name' => $names[$account['user_id']] ?? '',
                    'email' => $account['email'],
                    'password' => $account['password'],
                    'sign_in_url' => $base.SandboxRoles::PANEL_PATHS[$panel].'/login',
                ];
            }
            $owner = $claim->credentials['accounts']['owner']['user_id'] ?? null;

            return [
                'academy' => ['slug' => $academy->slug, 'name' => $lang === 'en' ? $academy->nameEn : $academy->nameAr, 'url' => $base],
                'expires_at' => $claim->expiresAt->toIso8601String(),
                // Kept by the landing page: with it, POST public/sandbox/enter signs in as any role later on.
                'access_token' => $claim->accessToken,
                'ttl_hours' => (int) config('sandbox.ttl_hours', 24),
                'enter_url' => $owner === null ? null : $this->accounts->signInUrl((string) $owner, $claim->expiresAt),
                'panels' => [
                    'academy' => $base.SandboxRoles::PANEL_PATHS['academy'],
                    'teach' => $base.SandboxRoles::PANEL_PATHS['teach'],
                    'family' => $base.SandboxRoles::PANEL_PATHS['family'],
                    'portal' => config('sandbox.portal') ? $base.'/'.$lang : null,
                ],
                // The phone app finds the academy by this code (X-Academy).
                'app_academy_code' => $academy->slug,
                'accounts' => $accounts,
            ];
        });
    }
}
