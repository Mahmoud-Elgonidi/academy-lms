<?php

namespace Modules\Platform\Contracts\DTOs;

use Modules\SharedKernel\Tenancy\TenantRef;

/** A handed-out sandbox found by its access token (or by itself): the academy and who each role is. */
final readonly class SandboxAccess
{
    /** @param  array<string, array{user_id: string, email: string}>  $accounts  role => account */
    public function __construct(
        public TenantRef $academy,
        public array $accounts,
    ) {}
}
