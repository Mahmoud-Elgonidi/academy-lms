<?php

namespace Modules\Platform\Contracts;

use Modules\Platform\Contracts\DTOs\NewAcademy;
use Modules\Platform\Contracts\DTOs\SandboxAccess;
use Modules\Platform\Contracts\DTOs\SandboxClaim;
use Modules\Platform\Contracts\DTOs\SandboxRequest;
use Modules\Platform\Contracts\DTOs\SandboxReservation;
use Modules\Platform\Contracts\DTOs\SandboxTemplate;
use Modules\SharedKernel\Tenancy\TenantRef;

/**
 * The public sandbox's academies (docs/architecture/02, section 30): made
 * into a warm pool, asked for by an email address (one sandbox per address,
 * ever), handed out once each, and removed whole SANDBOX_TTL_HOURS after they
 * were handed out. Only academies made here are sandboxes; the permanent demo
 * academy never is.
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
     * An email address (its hash: Sandbox\Support\SandboxEmail) asks for a sandbox. Once per address,
     * ever (the claim outlives the sandbox), safe under concurrent requests: the claim is written first,
     * and the second of two at once finds it. Refused while $maxLive sandboxes are alive or on their way
     * (requests still pending count), and then nothing is kept. What the visitor typed is kept encrypted
     * until the email has left.
     *
     * @param  array<string, string>  $contact  name, email, lang
     */
    public function reserve(string $emailHash, array $contact, int $maxLive): SandboxReservation;

    /** A request made by reserve(): pending or sent, with what the visitor typed while pending; null when gone. */
    public function request(string $requestId): ?SandboxRequest;

    /**
     * Hands one ready sandbox out for a pending request (each sandbox only once, safe under concurrent
     * requests), starting its clock (SANDBOX_TTL_HOURS from now, fixed), with a new access token, kept only
     * as a hash. Asked again for the same request (its email did not leave), it gives the same sandbox with
     * a new token. The passwords stay (encrypted) until delivered(). Null: none ready.
     */
    public function claim(string $requestId): ?SandboxClaim;

    /** The request's email left: the sandbox's passwords and the visitor's address go; the claim stays for good. */
    public function delivered(string $requestId): void;

    /**
     * The request's email could not be sent after all: the address may ask again (its claim goes), and the
     * sandbox handed out for it, if any, is closed (the sweep removes it).
     */
    public function release(string $requestId): void;

    /** Releases requests pending longer than $minutes (their queued work was lost). How many. */
    public function releaseStale(int $minutes): int;

    /** The handed-out sandbox this access token was given with (expired or not: the caller decides), or null. */
    public function byToken(string $token): ?SandboxAccess;

    /** A handed-out sandbox's roles, for switching between them inside it; null for any other academy. */
    public function accounts(TenantRef $academy): ?SandboxAccess;

    /** Sandboxes ready and not handed out yet. */
    public function pooled(): int;

    /** Handed-out sandboxes whose time has not run out. */
    public function live(): int;

    /** A signed-in request in the sandbox, noted (at most once a minute) for statistics; its clock does not move. */
    public function touch(TenantRef $academy): void;

    /** @return list<TenantRef> sandboxes to remove: handed out more than the TTL ago, never finished being made, or a template a newer one replaced */
    public function expired(): array;

    /** Removes a sandbox academy whole: every row of every table, its files, its address. Never a real academy. */
    public function purge(string $academyId): void;
}
