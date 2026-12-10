<?php

namespace Modules\Platform\Sandbox;

use Illuminate\Validation\ValidationException;
use Modules\SharedKernel\Tenancy\TenantContext;

/** What costs real money (the platform's own Stripe, plan requests to the team) is refused in a visitor's sandbox. */
final class NotInSandbox
{
    public static function check(): void
    {
        if (app(TenantContext::class)->inSandbox()) {
            throw ValidationException::withMessages(['sandbox' => __('platform::sandbox.refused')]);
        }
    }
}
