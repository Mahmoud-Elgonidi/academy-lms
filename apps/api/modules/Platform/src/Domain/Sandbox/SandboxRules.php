<?php

namespace Modules\Platform\Domain\Sandbox;

use Carbon\CarbonImmutable;

/**
 * The public sandbox's clock, pure: a handed-out sandbox lives TTL hours past
 * its last signed-in request (a sliding window), and that request is written
 * down at most once a minute.
 */
final class SandboxRules
{
    /** How often a sandbox's last access is written at most. */
    public const TOUCH_SECONDS = 60;

    /** A sandbox still being made after this long is taken as failed and removed. */
    public const PREPARING_HOURS = 2;

    public static function expiresAt(CarbonImmutable $lastAccess, int $ttlHours): CarbonImmutable
    {
        return $lastAccess->addHours(max(1, $ttlHours));
    }

    public static function expired(CarbonImmutable $lastAccess, int $ttlHours, CarbonImmutable $now): bool
    {
        return self::expiresAt($lastAccess, $ttlHours)->lessThanOrEqualTo($now);
    }
}
