<?php

namespace Modules\Sandbox\Support;

use Carbon\CarbonImmutable;
use Modules\Identity\Contracts\SandboxAccounts;
use Modules\Platform\Contracts\Sandboxes;
use Modules\SharedKernel\Tenancy\TenantContext;

/**
 * Inside a handed-out sandbox, for someone signed in: one link per role of the
 * same academy that signs this browser in as that role (the sandbox's band on
 * every panel, and the "wrong account" page). Nothing anywhere else.
 */
final class RoleSwitcher
{
    /** A link shown on a page opens for this long. */
    public const LINK_MINUTES = 30;

    /** @return list<array{role: string, label: string, name: string, url: string, current: bool}> */
    public static function links(): array
    {
        $tenant = app(TenantContext::class)->current();
        if ($tenant === null || ! $tenant->sandbox || $tenant->sandboxClosed()) {
            return [];
        }
        $accounts = app(SandboxAccounts::class);
        $me = $accounts->current();
        if ($me === null) {
            return [];
        }
        $access = app(Sandboxes::class)->accounts($tenant);
        if ($access === null) {
            return [];
        }
        $ids = array_map(fn (array $a) => $a['user_id'], $access->accounts);
        if (! in_array($me, $ids, true)) {
            return [];
        }
        $names = $accounts->names(array_values($ids));
        $until = CarbonImmutable::now()->addMinutes(self::LINK_MINUTES);
        $links = [];
        foreach ($access->accounts as $role => $account) {
            $links[] = [
                'role' => $role,
                'label' => __('sandbox::sandbox.roles.'.$role),
                'name' => $names[$account['user_id']] ?? '',
                'url' => $accounts->signInUrl($account['user_id'], $until),
                'current' => $account['user_id'] === $me,
            ];
        }

        return $links;
    }
}
