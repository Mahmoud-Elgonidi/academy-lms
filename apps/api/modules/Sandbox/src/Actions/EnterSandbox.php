<?php

namespace Modules\Sandbox\Actions;

use Carbon\CarbonImmutable;
use Modules\Identity\Contracts\SandboxAccounts;
use Modules\Platform\Contracts\Sandboxes;
use Modules\Sandbox\Support\SandboxRoles;
use Modules\SharedKernel\Http\ProblemException;
use Modules\SharedKernel\Tenancy\Exceptions\SandboxExpired;
use Modules\SharedKernel\Tenancy\TenantContext;

/**
 * "Enter as …" on the landing page, on this visit or a later one: the access
 * token handed out with the sandbox and a role give a fresh one-click link
 * (SIGN_IN_MINUTES) that signs the browser out of whoever it was and in as
 * that role, opening its own panel. An unknown token: 404 sandbox-unknown;
 * a sandbox whose time ran out: 410 sandbox-expired.
 */
final class EnterSandbox
{
    /** How long a fresh link opens: it is followed at once. */
    public const SIGN_IN_MINUTES = 10;

    public function __construct(
        private readonly Sandboxes $sandboxes,
        private readonly SandboxAccounts $accounts,
        private readonly TenantContext $tenants,
    ) {}

    /** @return array{url: string, role: string, panel: string, expires_at: string} */
    public function handle(string $token, string $role): array
    {
        $access = $this->sandboxes->byToken($token) ?? throw new ProblemException(404, 'sandbox-unknown');
        $academy = $access->academy;
        if ($academy->sandboxClosed()) {
            throw new SandboxExpired;
        }
        $userId = $access->accounts[$role]['user_id'] ?? throw new ProblemException(404, 'sandbox-unknown');

        return [
            'url' => $this->tenants->run($academy, fn () => $this->accounts->signInUrl($userId, CarbonImmutable::now()->addMinutes(self::SIGN_IN_MINUTES))),
            'role' => $role,
            'panel' => SandboxRoles::ACCOUNTS[$role][1] ?? 'family',
            'expires_at' => $academy->sandboxExpiresAt?->toIso8601String() ?? '',
        ];
    }
}
