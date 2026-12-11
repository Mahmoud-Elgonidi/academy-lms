<?php

namespace Modules\Platform\Sandbox;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Platform\Actions\CreateAcademy;
use Modules\Platform\Actions\Sandbox\CloneSandbox;
use Modules\Platform\Actions\Sandbox\PurgeSandbox;
use Modules\Platform\Contracts\DTOs\NewAcademy;
use Modules\Platform\Contracts\DTOs\SandboxAccess;
use Modules\Platform\Contracts\DTOs\SandboxClaim;
use Modules\Platform\Contracts\DTOs\SandboxRequest;
use Modules\Platform\Contracts\DTOs\SandboxReservation;
use Modules\Platform\Contracts\DTOs\SandboxTemplate;
use Modules\Platform\Contracts\Sandboxes;
use Modules\Platform\Domain\Sandbox\SandboxRules;
use Modules\Platform\Models\Academy;
use Modules\Platform\Models\Sandbox\SandboxEmailClaim;
use Modules\SharedKernel\Tenancy\TenantRef;

/** Platform's side of the public sandbox (Contracts\Sandboxes), on the platform connection. */
final class PlatformSandboxes implements Sandboxes
{
    /** The advisory lock every reserve() takes for its few milliseconds: the count of the live and the insert are one step. */
    private const RESERVE_LOCK = 730_300_001;

    /** A pending request older than this no longer holds room (its queued work was lost; the sweep releases it). */
    public const PENDING_MINUTES = 30;

    public function __construct(
        private readonly CreateAcademy $create,
        private readonly PurgeSandbox $purge,
        private readonly CloneSandbox $clone,
    ) {}

    public function create(NewAcademy $academy): TenantRef
    {
        $ref = $this->create->handle($academy);
        Academy::query()->whereKey($ref->id)->update(['is_sandbox' => true]);

        return Academy::query()->findOrFail($ref->id)->toTenantRef();
    }

    public function markReady(string $academyId, array $credentials): void
    {
        $academy = Academy::query()->where('is_sandbox', true)->findOrFail($academyId);
        $academy->forceFill(['sandbox_ready_at' => CarbonImmutable::now(), 'sandbox_credentials' => $credentials])->save();
    }

    public function markTemplate(string $academyId): void
    {
        $academy = Academy::query()->where('is_sandbox', true)->whereNull('sandbox_claimed_at')->findOrFail($academyId);
        $academy->forceFill(['sandbox_template_at' => CarbonImmutable::now()])->save();
    }

    public function template(): ?SandboxTemplate
    {
        $academy = Academy::query()->where('is_sandbox', true)->whereNotNull('sandbox_template_at')
            ->orderByDesc('sandbox_template_at')->first();

        return $academy === null ? null : new SandboxTemplate($academy->toTenantRef(), $academy->sandbox_template_at);
    }

    public function copyTemplate(SandboxTemplate $template, string $academyId): void
    {
        $this->clone->handle($template->academy->id, $academyId);
    }

    public function discardOlderThanTemplate(): int
    {
        $template = $this->template();
        if ($template === null) {
            return 0;
        }
        $old = Academy::query()->where('is_sandbox', true)->whereNull('sandbox_claimed_at')->whereNull('sandbox_template_at')
            ->whereNotNull('sandbox_ready_at')->where('sandbox_ready_at', '<', $template->seededAt)->pluck('id');
        foreach ($old as $id) {
            $this->purge->handle((string) $id);
        }

        return $old->count();
    }

    public function reserve(string $emailHash, array $contact, int $maxLive): SandboxReservation
    {
        $db = DB::connection('pgsql_platform');
        try {
            return $db->transaction(function () use ($db, $emailHash, $contact, $maxLive): SandboxReservation {
                // One reservation at a time on the whole server, for the few milliseconds of a count and an insert:
                // a hundred visitors at once can neither pass the room nor take one address twice.
                $db->select('select pg_advisory_xact_lock(?)', [self::RESERVE_LOCK]);
                if (SandboxEmailClaim::query()->where('email_hash', $emailHash)->exists()) {
                    return SandboxReservation::used();
                }
                $coming = SandboxEmailClaim::query()->where('status', SandboxEmailClaim::PENDING)->whereNull('sandbox_academy_id')
                    ->where('created_at', '>', CarbonImmutable::now()->subMinutes(self::PENDING_MINUTES))->count();
                if ($this->live() + $coming >= max(1, $maxLive)) {
                    return SandboxReservation::full();
                }
                $claim = SandboxEmailClaim::query()->create([
                    'email_hash' => $emailHash,
                    'status' => SandboxEmailClaim::PENDING,
                    'contact' => array_filter($contact, fn ($v) => $v !== ''),
                ]);

                return SandboxReservation::reserved($claim->id);
            });
        } catch (UniqueConstraintViolationException) {
            // Another server's request with the same address got in first.
            return SandboxReservation::used();
        }
    }

    public function request(string $requestId): ?SandboxRequest
    {
        $claim = SandboxEmailClaim::query()->find($requestId);

        return $claim === null ? null : new SandboxRequest(
            $claim->id, $claim->status === SandboxEmailClaim::SENT, (array) ($claim->contact ?? []), $claim->sandbox_academy_id,
        );
    }

    public function claim(string $requestId): ?SandboxClaim
    {
        return DB::connection('pgsql_platform')->transaction(function () use ($requestId): ?SandboxClaim {
            $request = SandboxEmailClaim::query()->lockForUpdate()->find($requestId);
            if ($request === null || $request->status !== SandboxEmailClaim::PENDING) {
                return null;
            }
            $token = Str::random(48);

            // Asked again (the email did not leave last time): the same sandbox, a new token.
            $academy = $request->sandbox_academy_id === null ? null : Academy::query()->where('is_sandbox', true)
                ->whereNotNull('sandbox_claimed_at')->find($request->sandbox_academy_id);
            if ($academy !== null) {
                $academy->forceFill(['sandbox_access_hash' => self::hash($token)])->save();

                return new SandboxClaim($academy->toTenantRef(), SandboxRules::expiresAt($academy->sandbox_claimed_at, $this->ttl()), (array) $academy->sandbox_credentials, $token);
            }

            // The oldest ready one; a sandbox another request is handing out right now is skipped, never given twice.
            $academy = Academy::query()
                ->where('is_sandbox', true)->whereNotNull('sandbox_ready_at')->whereNull('sandbox_claimed_at')
                ->orderBy('sandbox_ready_at')->lock('for update skip locked')->first();
            if ($academy === null) {
                return null;
            }

            $now = CarbonImmutable::now()->startOfSecond();
            $academy->forceFill([
                'sandbox_claimed_at' => $now,
                'sandbox_last_access_at' => $now,
                'sandbox_contact' => (array) ($request->contact ?? []),
                'sandbox_access_hash' => self::hash($token),
            ])->save();
            $request->forceFill(['sandbox_academy_id' => $academy->id])->save();

            return new SandboxClaim($academy->toTenantRef(), SandboxRules::expiresAt($now, $this->ttl()), (array) $academy->sandbox_credentials, $token);
        });
    }

    public function delivered(string $requestId): void
    {
        DB::connection('pgsql_platform')->transaction(function () use ($requestId): void {
            $request = SandboxEmailClaim::query()->lockForUpdate()->find($requestId);
            if ($request === null) {
                return;
            }
            if ($request->sandbox_academy_id !== null) {
                $academy = Academy::query()->where('is_sandbox', true)->find($request->sandbox_academy_id);
                $academy?->forceFill(['sandbox_credentials' => ['accounts' => self::withoutPasswords(((array) $academy->sandbox_credentials)['accounts'] ?? [])]])->save();
            }
            $request->forceFill(['status' => SandboxEmailClaim::SENT, 'contact' => null, 'sent_at' => CarbonImmutable::now()])->save();
        });
    }

    public function release(string $requestId): void
    {
        DB::connection('pgsql_platform')->transaction(function () use ($requestId): void {
            $request = SandboxEmailClaim::query()->lockForUpdate()->find($requestId);
            if ($request === null || $request->status === SandboxEmailClaim::SENT) {
                return;
            }
            if ($request->sandbox_academy_id !== null) {
                // Nobody was told how to enter it: closed now, removed by the next sweep.
                $academy = Academy::query()->where('is_sandbox', true)->whereNotNull('sandbox_claimed_at')->find($request->sandbox_academy_id);
                $academy?->forceFill([
                    'sandbox_claimed_at' => CarbonImmutable::now()->subHours($this->ttl())->subMinute(),
                    'sandbox_credentials' => ['accounts' => self::withoutPasswords(((array) $academy->sandbox_credentials)['accounts'] ?? [])],
                ])->save();
            }
            $request->delete();
        });
    }

    public function releaseStale(int $minutes): int
    {
        $stale = SandboxEmailClaim::query()->where('status', SandboxEmailClaim::PENDING)
            ->where('created_at', '<=', CarbonImmutable::now()->subMinutes(max(1, $minutes)))->pluck('id');
        foreach ($stale as $id) {
            $this->release((string) $id);
        }

        return $stale->count();
    }

    public function byToken(string $token): ?SandboxAccess
    {
        if (strlen($token) < 32 || strlen($token) > 128) {
            return null;
        }
        $academy = Academy::query()->where('is_sandbox', true)->whereNotNull('sandbox_claimed_at')
            ->where('sandbox_access_hash', self::hash($token))->first();

        return $academy === null ? null : self::access($academy);
    }

    public function accounts(TenantRef $academy): ?SandboxAccess
    {
        if (! $academy->sandbox) {
            return null;
        }
        $found = Academy::query()->whereKey($academy->id)->where('is_sandbox', true)->whereNotNull('sandbox_claimed_at')->first();

        return $found === null ? null : self::access($found);
    }

    public function pooled(): int
    {
        return Academy::query()->where('is_sandbox', true)->whereNotNull('sandbox_ready_at')->whereNull('sandbox_claimed_at')->count();
    }

    public function live(): int
    {
        return Academy::query()->where('is_sandbox', true)->whereNotNull('sandbox_claimed_at')
            ->where('sandbox_claimed_at', '>', CarbonImmutable::now()->subHours($this->ttl()))->count();
    }

    public function touch(TenantRef $academy): void
    {
        if (! $academy->sandbox || ! Cache::add("sandbox-touch:{$academy->id}", 1, SandboxRules::TOUCH_SECONDS)) {
            return;
        }
        Academy::query()->whereKey($academy->id)->where('is_sandbox', true)->whereNotNull('sandbox_claimed_at')
            ->update(['sandbox_last_access_at' => CarbonImmutable::now()]);
    }

    public function expired(): array
    {
        $now = CarbonImmutable::now();

        return Academy::query()->where('is_sandbox', true)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->whereNotNull('sandbox_claimed_at')->where('sandbox_claimed_at', '<=', $now->subHours($this->ttl())))
                ->orWhere(fn ($q) => $q->whereNull('sandbox_ready_at')->whereNull('sandbox_template_at')->where('created_at', '<=', $now->subHours(SandboxRules::PREPARING_HOURS)))
                // A template a newer one replaced, once no copy can still be reading it.
                ->orWhere(fn ($q) => $q->whereNotNull('sandbox_template_at')->where('sandbox_template_at', '<=', $now->subHours(SandboxRules::PREPARING_HOURS))
                    ->whereKeyNot($this->template()?->academy->id ?? '00000000-0000-0000-0000-000000000000')))
            ->orderBy('created_at')->get()
            ->map(fn (Academy $a) => $a->toTenantRef())->all();
    }

    public function purge(string $academyId): void
    {
        $this->purge->handle($academyId);
    }

    private static function access(Academy $academy): SandboxAccess
    {
        return new SandboxAccess($academy->toTenantRef(), self::withoutPasswords(((array) $academy->sandbox_credentials)['accounts'] ?? []));
    }

    /**
     * @param  array<string, array<string, string>>  $accounts
     * @return array<string, array{user_id: string, email: string}>
     */
    private static function withoutPasswords(array $accounts): array
    {
        return array_map(fn (array $a) => ['user_id' => (string) $a['user_id'], 'email' => (string) $a['email']], $accounts);
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private function ttl(): int
    {
        return max(1, (int) config('sandbox.ttl_hours', 24));
    }
}
