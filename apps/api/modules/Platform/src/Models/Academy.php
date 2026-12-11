<?php

namespace Modules\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Platform\Database\Factories\AcademyFactory;
use Modules\Platform\Domain\Sandbox\SandboxRules;
use Modules\Platform\Enums\AcademyStatus;
use Modules\SharedKernel\Tenancy\Audience;
use Modules\SharedKernel\Tenancy\TenantRef;

/**
 * Platform-side record of an academy. Read and written only through the
 * BYPASSRLS platform connection; other modules see a TenantRef instead.
 *
 * @property string $id
 * @property string $slug
 * @property string $name_ar
 * @property string $name_en
 * @property AcademyStatus $status
 * @property string $default_timezone
 * @property string $default_locale
 * @property string $base_currency
 * @property ?string $country
 * @property string $time_format h12 or h24 (SharedKernel\Time\TimeFormat)
 * @property Audience $audience families or adults (changed only through SetAcademyAudience)
 * @property array<string, mixed> $settings
 * @property bool $is_sandbox a visitor's try-out academy (Sandbox\PlatformSandboxes)
 * @property ?CarbonImmutable $sandbox_ready_at
 * @property ?CarbonImmutable $sandbox_claimed_at
 * @property ?CarbonImmutable $sandbox_last_access_at the last signed-in request (a statistic: the clock runs from sandbox_claimed_at)
 * @property ?array<string, mixed> $sandbox_credentials
 * @property ?array<string, mixed> $sandbox_contact
 * @property ?CarbonImmutable $sandbox_template_at the sandbox template's seeding (never handed out; copied into the pool)
 */
final class Academy extends Model
{
    /** @use HasFactory<AcademyFactory> */
    use HasFactory;

    use HasUuids;

    protected $connection = 'pgsql_platform';

    protected $guarded = [];

    protected $hidden = ['sandbox_credentials', 'sandbox_contact', 'sandbox_access_hash'];

    protected $attributes = [
        'settings' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'status' => AcademyStatus::class,
            'settings' => 'array',
            'audience' => Audience::class,
            'is_sandbox' => 'boolean',
            'sandbox_ready_at' => 'immutable_datetime',
            'sandbox_claimed_at' => 'immutable_datetime',
            'sandbox_last_access_at' => 'immutable_datetime',
            'sandbox_template_at' => 'immutable_datetime',
            'sandbox_credentials' => 'encrypted:array',
            'sandbox_contact' => 'encrypted:array',
        ];
    }

    /** @return HasMany<AcademyDomain, $this> */
    public function domains(): HasMany
    {
        return $this->hasMany(AcademyDomain::class);
    }

    public function toTenantRef(): TenantRef
    {
        return new TenantRef(
            id: $this->id,
            slug: $this->slug,
            nameAr: $this->name_ar,
            nameEn: $this->name_en,
            defaultTimezone: $this->default_timezone,
            defaultLocale: $this->default_locale,
            active: $this->status === AcademyStatus::Active,
            timeFormat: (string) ($this->time_format ?? 'h12'),
            audience: $this->audience ?? Audience::DEFAULT,
            sandbox: (bool) $this->is_sandbox,
            sandboxExpiresAt: $this->is_sandbox && $this->sandbox_claimed_at !== null
                ? SandboxRules::expiresAt($this->sandbox_claimed_at, (int) config('sandbox.ttl_hours', 24))
                : null,
        );
    }

    protected static function newFactory(): AcademyFactory
    {
        return AcademyFactory::new();
    }
}
