<?php

namespace Modules\Sandbox\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The landing page calls POST /api/v1/public/sandbox from the browser. Only
 * that route, and only from SANDBOX_ALLOWED_ORIGINS, may be called from
 * another origin (the rest of the API keeps config/cors.php: none in
 * production). Runs before Laravel's own CORS handling, so it answers the
 * preflight itself.
 */
final class SandboxCors
{
    public const PATH = 'api/v1/public/sandbox';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is(self::PATH, self::PATH.'/enter', self::PATH.'/show')) {
            return $next($request);
        }
        $origin = (string) $request->headers->get('Origin', '');
        $allowed = $origin !== '' && in_array($origin, (array) config('sandbox.allowed_origins', []), true);

        if ($request->isMethod('OPTIONS')) {
            $response = response('', $allowed ? 204 : 403);
        } else {
            $response = $next($request);
        }
        if ($allowed) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Access-Control-Allow-Methods', 'POST, OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Accept, Accept-Language, Content-Type');
            $response->headers->set('Access-Control-Max-Age', '600');
        }
        $response->headers->set('Vary', 'Origin', false);

        return $response;
    }
}
