<?php

namespace Modules\Platform\Models\Sandbox;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One email address's one sandbox (docs/architecture/02, section 30): kept for good by its hash, never by
 * the address (Sandbox\PlatformSandboxes). Platform connection only.
 *
 * @property string $id
 * @property string $email_hash
 * @property string $status pending or sent
 * @property ?array<string, string> $contact name, email, lang; only while pending
 * @property ?string $sandbox_academy_id
 * @property ?CarbonImmutable $sent_at
 * @property CarbonImmutable $created_at
 */
final class SandboxEmailClaim extends Model
{
    use HasUuids;

    public const PENDING = 'pending';

    public const SENT = 'sent';

    protected $connection = 'pgsql_platform';

    protected $table = 'sandbox_email_claims';

    protected $guarded = [];

    protected $hidden = ['contact'];

    protected function casts(): array
    {
        return [
            'contact' => 'encrypted:array',
            'sent_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
