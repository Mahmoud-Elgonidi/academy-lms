<?php

namespace Modules\Sandbox\Support;

/**
 * One sandbox per email address, ever (docs/architecture/02, section 30): the
 * same inbox written another way is the same address. Pure: trimmed and in
 * small letters, a "+tag" dropped for every domain, and for Gmail the dots too
 * (googlemail.com is gmail.com). Kept only as an HMAC with the app key, so the
 * claims table never says who asked.
 */
final class SandboxEmail
{
    private const GMAIL = ['gmail.com', 'googlemail.com'];

    public static function normalize(string $email): string
    {
        $email = strtolower(trim($email));
        $at = strrpos($email, '@');
        if ($at === false) {
            return $email;
        }
        $local = substr($email, 0, $at);
        $domain = rtrim(substr($email, $at + 1), '.');
        $plus = strpos($local, '+');
        if ($plus !== false) {
            $local = substr($local, 0, $plus);
        }
        if (in_array($domain, self::GMAIL, true)) {
            $local = str_replace('.', '', $local);
            $domain = 'gmail.com';
        }

        return $local.'@'.$domain;
    }

    public static function hash(string $email): string
    {
        return hash_hmac('sha256', self::normalize($email), self::key());
    }

    /** The address as the answer shows it: "s***a@gmail.com". */
    public static function mask(string $email): string
    {
        $email = trim($email);
        $at = strrpos($email, '@');
        if ($at === false) {
            return '***';
        }
        $local = substr($email, 0, $at);
        $first = mb_substr($local, 0, 1);
        $last = mb_strlen($local) > 2 ? mb_substr($local, -1) : '';

        return $first.'***'.$last.substr($email, $at);
    }

    private static function key(): string
    {
        $key = (string) config('app.key');

        return str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7)) : $key;
    }
}
