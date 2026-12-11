<?php

namespace Modules\Platform\Contracts\DTOs;

use Carbon\CarbonImmutable;
use Modules\SharedKernel\Tenancy\TenantRef;

/** The sandbox template: the academy every pool sandbox is copied from, and when its demo was seeded. */
final readonly class SandboxTemplate
{
    public function __construct(
        public TenantRef $academy,
        public CarbonImmutable $seededAt,
    ) {}

    /** Seeded on an earlier day than today, in its own timezone: its "today" is not today's, so it is made again. */
    public function stale(?CarbonImmutable $now = null): bool
    {
        $tz = $this->academy->defaultTimezone;

        return $this->seededAt->setTimezone($tz)->toDateString() < ($now ?? CarbonImmutable::now())->setTimezone($tz)->toDateString();
    }
}
