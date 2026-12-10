<?php

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Identity\Http\Middleware\WatchImpersonation;
use Modules\Identity\Models\User;
use Modules\SharedKernel\Tenancy\TenantContext;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Enter now" from the landing page (the public sandbox): the signed link
 * handed out with a visitor's sandbox signs this browser in as its owner and
 * opens the back office, with nothing to type. Only in a sandbox academy
 * (anywhere else: 404), only for an active account, only until the link's
 * time; an expired sandbox never gets here (ResolveTenant refuses it first).
 */
final class SandboxSignInController
{
    public function __invoke(Request $request, string $user, TenantContext $tenants): Response
    {
        abort_unless($tenants->inSandbox(), 404);
        $account = User::query()->find($user);
        abort_if($account === null || ! $account->isActive(), 404);

        Auth::guard('web')->logout();
        WatchImpersonation::freshSession($request);
        Auth::guard('web')->login($account);

        return redirect()->to(WelcomeController::home($account));
    }
}
