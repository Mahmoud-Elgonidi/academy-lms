<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Identity\Contracts\IdentityApi;
use Modules\Platform\Contracts\Sandboxes;
use Modules\Platform\Contracts\TenantDirectory;
use Modules\SharedKernel\Tenancy\Exceptions\SandboxExpired;
use Modules\SharedKernel\Tenancy\Exceptions\TenantNotResolved;
use Modules\SharedKernel\Tenancy\Exceptions\TenantSuspended;
use Modules\SharedKernel\Tenancy\TenantContext;
use Modules\SharedKernel\Tenancy\TenantRef;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Decides which academy a request is for, before authentication and route
 * model binding run (it is placed ahead of both in the middleware priority).
 *
 *  1. A bearer token is the source of truth: users belong to one academy.
 *  2. Otherwise the host ({slug}.{platform domain} or a verified custom domain),
 *     or the X-Academy header (slug) that the shared mobile app sends.
 *  3. In local development only, PLATFORM_DEV_ACADEMY (so plain localhost works).
 *  4. With nothing else to go on, PLATFORM_HOME_ACADEMY on the platform's own
 *     host, in any environment (a server without DNS for academy subdomains).
 *
 * A token for academy A sent to academy B's host or header is refused (403).
 *
 * A visitor's sandbox academy (the public sandbox) is closed once its time
 * ran out (410 sandbox-expired: no page, no sign-in, no API), and each
 * signed-in request in it starts its 24 hours again (Sandboxes::touch, at
 * most once a minute): every panel, the portal and the apps come through here.
 */
final class ResolveTenant
{
    public const HEADER = 'X-Academy';

    public function __construct(
        private readonly TenantContext $tenants,
        private readonly TenantDirectory $directory,
        private readonly IdentityApi $identity,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $fromToken = $this->fromToken($request);
        $fromRequest = $this->fromHost($request) ?? $this->fromHeader($request) ?? $this->devAcademy();
        // Only without a token: a token for another academy still reaches its own on this host.
        $fromRequest ??= $fromToken === null ? $this->homeAcademy($request) : null;

        if ($fromToken !== null && $fromRequest !== null && $fromToken->id !== $fromRequest->id) {
            throw new AccessDeniedHttpException('This token belongs to a different academy.');
        }

        // A bad or expired token with nothing else to go on is an auth failure, not a missing academy.
        if ($fromToken === null && $fromRequest === null && $request->bearerToken()) {
            throw new AuthenticationException;
        }

        $tenant = $fromToken ?? $fromRequest ?? throw TenantNotResolved::forRequest();

        if (! $tenant->active) {
            throw new TenantSuspended;
        }
        if ($tenant->sandboxClosed()) {
            throw new SandboxExpired;
        }

        $this->tenants->set($tenant);

        $response = $next($request);

        if ($tenant->sandbox && $this->signedIn()) {
            app(Sandboxes::class)->touch($tenant);
        }

        return $response;
    }

    /** Whether someone of the academy was signed in on this request (a panel session or an app's token). */
    private function signedIn(): bool
    {
        foreach (['web', 'sanctum'] as $guard) {
            if (Auth::guard($guard)->hasUser()) {
                return true;
            }
        }

        return false;
    }

    public function terminate(): void
    {
        $this->tenants->clear();
    }

    private function fromToken(Request $request): ?TenantRef
    {
        $token = $request->bearerToken();
        if ($token === null || $token === '') {
            return null;
        }

        $academyId = $this->identity->academyIdForToken($token);

        // An unknown token resolves nothing here; auth:sanctum rejects it later.
        return $academyId === null ? null : $this->directory->byId($academyId);
    }

    private function fromHost(Request $request): ?TenantRef
    {
        return $this->directory->byHost($request->getHost());
    }

    private function devAcademy(): ?TenantRef
    {
        $slug = config('platform.dev_academy');

        return app()->environment('local') && is_string($slug) && $slug !== '' ? $this->directory->bySlug($slug) : null;
    }

    private function homeAcademy(Request $request): ?TenantRef
    {
        $slug = config('platform.home_academy');
        $onPlatformHost = strtolower($request->getHost()) === strtolower((string) config('platform.domain'));

        return $onPlatformHost && is_string($slug) && $slug !== '' ? $this->directory->bySlug($slug) : null;
    }

    private function fromHeader(Request $request): ?TenantRef
    {
        $slug = $request->headers->get(self::HEADER);

        return is_string($slug) && $slug !== '' ? $this->directory->bySlug($slug) : null;
    }
}
