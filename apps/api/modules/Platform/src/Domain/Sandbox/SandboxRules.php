<?php

namespace Modules\Platform\Domain\Sandbox;

use Carbon\CarbonImmutable;

/**
 * The public sandbox's clock, pure: a handed-out sandbox lives exactly TTL
 * hours from the moment it was handed out, however much it is used (the last
 * signed-in request is still written down, at most once a minute, as a
 * statistic only).
 */
final class SandboxRules
{
    /** How often a sandbox's last access is written at most. */
    public const TOUCH_SECONDS = 60;

    /** A sandbox still being made after this long is taken as failed and removed. */
    public const PREPARING_HOURS = 2;

    public static function expiresAt(CarbonImmutable $handedOut, int $ttlHours): CarbonImmutable
    {
        return $handedOut->addHours(max(1, $ttlHours));
    }

    public static function expired(CarbonImmutable $handedOut, int $ttlHours, CarbonImmutable $now): bool
    {
        return self::expiresAt($handedOut, $ttlHours)->lessThanOrEqualTo($now);
    }
}
