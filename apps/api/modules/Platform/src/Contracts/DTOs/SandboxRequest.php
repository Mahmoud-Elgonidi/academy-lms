<?php

namespace Modules\Platform\Contracts\DTOs;

/**
 * An email address's request for a sandbox while its email is on its way (Sandboxes::request): what the
 * visitor typed (name, email, lang) and the sandbox handed out for it so far, if any. Once the email left,
 * the request keeps neither (sent: true).
 */
final readonly class SandboxRequest
{
    /** @param  array<string, string>  $contact */
    public function __construct(
        public string $id,
        public bool $sent,
        public array $contact,
        public ?string $academyId,
    ) {}
}
