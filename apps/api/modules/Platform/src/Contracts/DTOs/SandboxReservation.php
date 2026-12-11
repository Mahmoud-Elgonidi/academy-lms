<?php

namespace Modules\Platform\Contracts\DTOs;

/**
 * The answer to "this email address asks for a sandbox" (Sandboxes::reserve): reserved (its request's id,
 * the sandbox and its email follow from the queue), used (this address had its sandbox already, ever), or
 * full (SANDBOX_MAX_LIVE sandboxes alive or on their way; nothing was kept, the address may ask again).
 */
final readonly class SandboxReservation
{
    public const RESERVED = 'reserved';

    public const USED = 'used';

    public const FULL = 'full';

    private function __construct(public string $status, public ?string $requestId = null) {}

    public static function reserved(string $requestId): self
    {
        return new self(self::RESERVED, $requestId);
    }

    public static function used(): self
    {
        return new self(self::USED);
    }

    public static function full(): self
    {
        return new self(self::FULL);
    }
}
