<?php

namespace Modules\Sandbox\Actions;

use Modules\Identity\Contracts\SandboxAccounts;
use Modules\Platform\Contracts\Sandboxes;
use Modules\Platform\Contracts\TenantDirectory;
use Modules\Sandbox\Support\SandboxRoles;
use Modules\SharedKernel\Http\ProblemException;
use Modules\SharedKernel\Tenancy\Exceptions\SandboxExpired;
use Modules\SharedKernel\Tenancy\TenantContext;

/**
 * The landing page opened from the sandbox's email (its access token in the
 * address's fragment): what it shows in its box, the academy, its fixed end,
 * and each role's person and sign-in address, never a password (those are in
 * the email alone). Unknown token: 404 sandbox-unknown; time ran out: 410.
 */
final class DescribeSandbox
{
    public function __construct(
        private readonly Sandboxes $sandboxes,
        private readonly SandboxAccounts $accounts,
        private readonly TenantDirectory $directory,
        private readonly TenantContext $tenants,
    ) {}

    /** @return array<string, mixed> */
    public function handle(string $token): array
    {
        $access = $this->sandboxes->byToken($token) ?? throw new ProblemException(404, 'sandbox-unknown');
        $academy = $access->academy;
        if ($academy->sandboxClosed()) {
            throw new SandboxExpired;
        }
        $base = $this->directory->baseUrl($academy);
        $names = $this->tenants->run($academy, fn () => $this->accounts->names(array_values(array_map(fn (array $a) => $a['user_id'], $access->accounts))));

        $accounts = [];
        foreach (array_keys(SandboxRoles::ACCOUNTS) as $role) {
            $account = $access->accounts[$role] ?? null;
            if ($account === null) {
                continue;
            }
            $panel = SandboxRoles::ACCOUNTS[$role][1];
            $accounts[] = [
                'role' => $role,
                'panel' => $panel,
                'name' => $names[$account['user_id']] ?? '',
                'email' => $account['email'],
                'sign_in_url' => $base.SandboxRoles::PANEL_PATHS[$panel].'/login',
            ];
        }

        return [
            'academy' => ['slug' => $academy->slug, 'name_ar' => $academy->nameAr, 'name_en' => $academy->nameEn, 'url' => $base],
            'expires_at' => $academy->sandboxExpiresAt?->toIso8601String(),
            'ttl_hours' => (int) config('sandbox.ttl_hours', 24),
            'app_academy_code' => $academy->slug,
            'accounts' => $accounts,
        ];
    }
}
