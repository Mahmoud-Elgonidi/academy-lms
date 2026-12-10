<?php

namespace Modules\Platform\Contracts\DTOs;

use Carbon\CarbonImmutable;
use Modules\SharedKernel\Tenancy\TenantRef;

/**
 * A sandbox just handed out: the academy, when it ends unless used, the sign-ins made for it, and the
 * visitor's access token (shown once; the platform keeps only its hash) for later one-click sign-ins.
 */
final readonly class SandboxClaim
{
    /** @param  array<string, mixed>  $credentials */
    public function __construct(
        public TenantRef $academy,
        public CarbonImmutable $expiresAt,
        public array $credentials,
        public string $accessToken,
    ) {}
}
