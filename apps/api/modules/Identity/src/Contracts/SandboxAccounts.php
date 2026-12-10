<?php

namespace Modules\Identity\Contracts;

use Carbon\CarbonImmutable;

/**
 * The accounts of a visitor's sandbox academy (docs/architecture/02, section
 * 30), for the Sandbox module that makes them from the demo. Everything here
 * refuses unless the current academy is a sandbox (TenantRef::$sandbox): no
 * real academy's accounts are ever touched this way.
 */
interface SandboxAccounts
{
    /**
     * After the demo is seeded into the sandbox: every …@demo.test address takes the sandbox's own domain
     * (…@{domain}, also .test, so nothing is ever mailed and the demo's own password rotation never reaches
     * it), and two-step sign-in is not required of the back office (a visitor has no authenticator for it).
     * How many accounts were renamed.
     */
    public function adopt(string $domain): int;

    /** The account with this email takes this password (its sign-ins end). Its id, or null when there is none. */
    public function setPassword(string $email, #[\SensitiveParameter] string $password): ?string;

    /**
     * The display names of these accounts of the sandbox, by id (missing ones left out).
     *
     * @param  list<string>  $userIds
     * @return array<string, string>
     */
    public function names(array $userIds): array;

    /** The account signed in on this request (web), if any: its id. */
    public function current(): ?string;

    /** A link on the academy's host that signs this browser in as the person and opens their area, until then. */
    public function signInUrl(string $userId, CarbonImmutable $until): string;
}
