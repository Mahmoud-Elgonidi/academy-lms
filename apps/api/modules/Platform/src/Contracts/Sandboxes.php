<?php

namespace Modules\Platform\Contracts;

use Modules\Platform\Contracts\DTOs\NewAcademy;
use Modules\Platform\Contracts\DTOs\SandboxAccess;
use Modules\Platform\Contracts\DTOs\SandboxClaim;
use Modules\Platform\Contracts\DTOs\SandboxTemplate;
use Modules\SharedKernel\Tenancy\TenantRef;

/**
 * The public sandbox's academies (docs/architecture/02, section 30): made
 * into a warm pool, handed out once each, kept alive by signed-in requests
 * and removed whole when idle for SANDBOX_TTL_HOURS. Only academies made here
 * are sandboxes; the permanent demo academy never is.
 */
interface Sandboxes
{
    /** A new academy marked as a sandbox, not ready yet (its demo data comes next). */
    public function create(NewAcademy $academy): TenantRef;

    /**
     * Its demo data is in: it waits in the pool with the sign-ins made for it (kept encrypted until handed out).
     *
     * @param  array<string, mixed>  $credentials
     */
    public function markReady(string $academyId, array $credentials): void;

    /** Its demo data is in and it is never handed out: the pool's sandboxes are copied from it from now on. */
    public function markTemplate(string $academyId): void;

    /** The newest template, or null (then a sandbox is seeded whole). */
    public function template(): ?SandboxTemplate;

    /**
     * Copies every row of the template into a new sandbox made by create() (its own rows replaced): every
     * id new, every reference to them and to the template's slug rewritten; then its files. Seconds, where
     * seeding takes minutes.
     */
    public function copyTemplate(SandboxTemplate $template, string $academyId): void;

    /** Removes the pool's sandboxes made before the newest template (yesterday's data). How many went. */
    public function discardOlderThanTemplate(): int;

    /**
     * Hands one ready sandbox out (each only once, safe under concurrent requests), starting its clock,
     * with what the visitor typed; its passwords leave the platform's database with the answer (who each role
     * is stays, for one-click sign-ins), and so does a new access token, kept only as a hash. Null: none ready.
     *
     * @param  array<string, string>  $contact
     */
    public function claim(array $contact): ?SandboxClaim;

    /** The handed-out sandbox this access token was given with (expired or not: the caller decides), or null. */
    public function byToken(string $token): ?SandboxAccess;

    /** A handed-out sandbox's roles, for switching between them inside it; null for any other academy. */
    public function accounts(TenantRef $academy): ?SandboxAccess;

    /** Sandboxes ready and not handed out yet. */
    public function pooled(): int;

    /** Handed-out sandboxes whose time has not run out. */
    public function live(): int;

    /** A signed-in request in the sandbox: its clock starts again (written at most once a minute). */
    public function touch(TenantRef $academy): void;

    /** @return list<TenantRef> sandboxes to remove: handed out and idle past the TTL, never finished being made, or a template a newer one replaced */
    public function expired(): array;

    /** Removes a sandbox academy whole: every row of every table, its files, its address. Never a real academy. */
    public function purge(string $academyId): void;
}
