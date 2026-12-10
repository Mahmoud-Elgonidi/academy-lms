<?php

namespace Modules\Platform\Actions\Sandbox;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Platform\Models\Academy;
use RuntimeException;

/**
 * Removes a sandbox academy whole (docs/architecture/02, section 30): every
 * row of every table that has its academy_id, the academy and its address,
 * then its files. Never a real academy (refused unless is_sandbox).
 *
 * The rows go in one transaction on the owner connection with the academy
 * set as the tenant, so row-level security still holds every delete to this
 * academy's rows (and each delete names it too). Append-only tables refuse a
 * delete by trigger (the audit log, the ledgers, credit notes, ...), so for
 * this transaction alone the owner turns triggers off (session_replication_role,
 * granted to lms_owner in roles.sql); that also skips foreign keys, which is
 * why every table of the academy goes, in any order, before the commit.
 */
final class PurgeSandbox
{
    /** Each academy's folders, on every disk the modules write to. */
    private const FOLDERS = ['academies/%s', 'site/%s', 'branding/%s'];

    public function handle(string $academyId): void
    {
        $academy = Academy::query()->find($academyId);
        if ($academy === null) {
            return;
        }
        if (! $academy->is_sandbox) {
            throw new RuntimeException('Only a sandbox academy is ever removed this way.');
        }

        $owner = DB::connection('pgsql_owner');
        $tables = array_map(fn (object $row) => (string) $row->table_name, $owner->select(<<<'SQL'
            select c.table_name
              from information_schema.columns c
              join information_schema.tables t on t.table_schema = c.table_schema and t.table_name = c.table_name
             where c.table_schema = current_schema() and c.column_name = 'academy_id' and t.table_type = 'BASE TABLE'
             order by c.table_name
            SQL));

        $owner->transaction(function () use ($owner, $tables, $academyId): void {
            $owner->statement('set local session_replication_role = replica');
            $owner->select("select set_config('app.tenant_id', ?, true)", [$academyId]);
            foreach ($tables as $table) {
                $owner->delete('delete from "'.str_replace('"', '', $table).'" where academy_id = ?', [$academyId]);
            }
            $owner->delete('delete from academies where id = ? and is_sandbox', [$academyId]);
        });

        $disks = array_values(array_unique(array_filter(['local', 'public', (string) config('filesystems.default'), (string) config('classroom.recordings.disk')])));
        foreach ($disks as $disk) {
            foreach (self::FOLDERS as $folder) {
                try {
                    Storage::disk($disk)->deleteDirectory(sprintf($folder, $academyId));
                } catch (\Throwable $e) {
                    Log::warning('A sandbox academy\'s files could not all be removed.', ['academy' => $academyId, 'disk' => $disk, 'error' => $e::class]);
                }
            }
        }
    }
}
