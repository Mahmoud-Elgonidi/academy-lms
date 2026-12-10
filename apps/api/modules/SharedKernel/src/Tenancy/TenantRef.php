<?php

namespace Modules\SharedKernel\Tenancy;

use Carbon\CarbonImmutable;

/**
 * The academy (tenant) a request or job is acting for.
 *
 * Platform builds these from its academies table; every other module only
 * ever sees this value object, never the platform model.
 */
final readonly class TenantRef
{
    public function __construct(
        public string $id,
        public string $slug,
        public string $nameAr,
        public string $nameEn,
        public string $defaultTimezone,
        public string $defaultLocale,
        public bool $active,
        /** How the academy writes a clock time for everyone (Time\TimeFormat: h12 or h24). */
        public string $timeFormat = 'h12',
        /** Whom the academy teaches: families (the default) or adults only (AcademyAudience). */
        public Audience $audience = Audience::Families,
        /** A visitor's 24-hour try-out academy (the public sandbox): no real messages, payments or video, removed once idle. */
        public bool $sandbox = false,
        /** When a sandbox that was handed out ends unless someone signs in before (null: not handed out yet, or no sandbox). */
        public ?CarbonImmutable $sandboxExpiresAt = null,
    ) {}

    /** A sandbox whose time ran out (or that was never handed out): nobody may use it any more. */
    public function sandboxClosed(?CarbonImmutable $now = null): bool
    {
        return $this->sandbox && ($this->sandboxExpiresAt === null || $this->sandboxExpiresAt->lessThanOrEqualTo($now ?? CarbonImmutable::now()));
    }
}
