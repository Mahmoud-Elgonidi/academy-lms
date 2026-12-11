<?php

namespace Modules\Sandbox\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cloudflare Turnstile on the landing page's "Try it yourself" form: the
 * widget's answer is checked here (siteverify) before anything else of the
 * request is done. Without TURNSTILE_SECRET_KEY nothing is checked (local
 * development), and the log says so once a day. A hostname, when Cloudflare
 * names one, must be one of SANDBOX_ALLOWED_ORIGINS' hosts (when any are set;
 * not with Cloudflare's test keys, which always name example.com).
 */
final class Turnstile
{
    public function passes(?string $answer, string $ip): bool
    {
        $secret = (string) config('sandbox.turnstile.secret', '');
        if ($secret === '') {
            if (Cache::add('sandbox:turnstile-off', 1, 86400)) {
                Log::warning('The sandbox form is not checked by Turnstile: TURNSTILE_SECRET_KEY is not set.');
            }

            return true;
        }
        if ($answer === null || $answer === '' || strlen($answer) > 2048) {
            return false;
        }

        try {
            $result = Http::asForm()->timeout(5)->retry(2, 300, fn (Throwable $e) => $e instanceof ConnectionException, throw: false)
                ->post((string) config('sandbox.turnstile.verify_url'), ['secret' => $secret, 'response' => $answer, 'remoteip' => $ip]);
        } catch (Throwable $e) {
            report($e);

            return false;
        }
        if (! $result->successful() || $result->json('success') !== true) {
            return false;
        }

        // Cloudflare's public test keys always name example.com: only a real widget's hostname is checked.
        return $result->json('metadata.result_with_testing_key') === true || $this->hostAllowed($result->json('hostname'));
    }

    private function hostAllowed(mixed $hostname): bool
    {
        $hosts = array_values(array_filter(array_map(
            fn (string $origin) => parse_url($origin, PHP_URL_HOST) ?: null,
            (array) config('sandbox.allowed_origins', []),
        )));
        if ($hosts === [] || ! is_string($hostname) || $hostname === '') {
            return true;
        }

        return in_array(strtolower($hostname), $hosts, true);
    }
}
