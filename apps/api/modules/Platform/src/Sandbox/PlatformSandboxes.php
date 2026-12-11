<?php

namespace Modules\Platform\Sandbox;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Platform\Actions\CreateAcademy;
use Modules\Platform\Actions\Sandbox\CloneSandbox;
use Modules\Platform\Actions\Sandbox\PurgeSandbox;
use Modules\Platform\Contracts\DTOs\NewAcademy;
use Modules\Platform\Contracts\DTOs\SandboxAccess;
use Modules\Platform\Contracts\DTOs\SandboxClaim;
use Modules\Platform\Contracts\DTOs\SandboxTemplate;
use Modules\Platform\Contracts\Sandboxes;
use Modules\Platform\Domain\Sandbox\SandboxRules;
use Modules\Platform\Models\Academy;
use Modules\SharedKernel\Tenancy\TenantRef;

/** Platform's side of the public sandbox (Contracts\Sandboxes), on the platform connection. */
final class PlatformSandboxes implements Sandboxes
{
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

    public function claim(array $contact): ?SandboxClaim
    {
        return DB::connection('pgsql_platform')->transaction(function () use ($contact): ?SandboxClaim {
            // The oldest ready one; a sandbox another request is handing out right now is skipped, never given twice.
            $academy = Academy::query()
                ->where('is_sandbox', true)->whereNotNull('sandbox_ready_at')->whereNull('sandbox_claimed_at')
                ->orderBy('sandbox_ready_at')->lock('for update skip locked')->first();
            if ($academy === null) {
                return null;
            }

            $now = CarbonImmutable::now();
            $credentials = (array) $academy->sandbox_credentials;
            $token = Str::random(48);
            $academy->forceFill([
                'sandbox_claimed_at' => $now,
                'sandbox_last_access_at' => $now,
                'sandbox_credentials' => ['accounts' => self::withoutPasswords($credentials['accounts'] ?? [])],
                'sandbox_contact' => array_filter($contact, fn ($v) => $v !== ''),
                'sandbox_access_hash' => self::hash($token),
            ])->save();

            return new SandboxClaim($academy->toTenantRef(), SandboxRules::expiresAt($now, $this->ttl()), $credentials, $token);
        });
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
            ->where('sandbox_last_access_at', '>', CarbonImmutable::now()->subHours($this->ttl()))->count();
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
                ->where(fn ($q) => $q->whereNotNull('sandbox_claimed_at')->where('sandbox_last_access_at', '<=', $now->subHours($this->ttl())))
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
