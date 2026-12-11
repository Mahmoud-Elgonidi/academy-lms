<?php

namespace Modules\Platform\Actions\Sandbox;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Platform\Models\Academy;
use RuntimeException;

/**
 * Copies the sandbox template into a new sandbox academy (docs/architecture/02,
 * section 30.6): seeding the demo takes minutes, this takes seconds.
 *
 * Every row of every table with an academy_id is copied, in one transaction on
 * the owner connection, generically (no list of tables to keep up to date):
 *
 * - every row's uuid id gets a new one (a UUIDv7 keeping the old one's time, so
 *   ordering by id still follows when rows were made), and every uuid column,
 *   and every uuid written inside text or JSON (file paths, notification
 *   bodies, settings), is rewritten through that map, the template's own id
 *   to the new academy's included: references stay inside the copy;
 * - the template's slug, inside text (its .test addresses, links), becomes the
 *   new one's.
 *
 * Dates stay as they are: moving them would break what is worked out from
 * them (an earning's month, a weekly slot's weekday), so the template is
 * seeded again each day instead (RefillSandboxPool) and copies of an older
 * one are not kept in the pool.
 *
 * Row-level security is forced on every tenant table, so the template's rows
 * are read with the template as the tenant into temporary tables, then written
 * with the new academy as the tenant. Triggers are off for this transaction
 * alone (session_replication_role, as PurgeSandbox): the append-only tables'
 * guards, and the foreign keys, which the copy keeps whole by itself.
 *
 * The new academy keeps its own address (academy_domains); sign-in secrets
 * (tokens, one-time codes, impersonations) are never copied. Then the
 * template's files are copied to the new academy's folders.
 */
final class CloneSandbox
{
    /** Not copied: the new academy's own address, and secrets that only ever belong to one sign-in. */
    private const SKIP = ['academy_domains', 'personal_access_tokens', 'impersonations', 'otp_challenges', 'social_sign_ins'];

    /** The academy's own columns taken from the template (names, settings, look); never its slug, status or sandbox state. */
    private const ACADEMY_COLUMNS = ['name_ar', 'name_en', 'default_timezone', 'default_locale', 'base_currency', 'country', 'time_format', 'audience', 'settings'];

    /** Each academy's folders, on every disk the modules write to (as PurgeSandbox). */
    private const FOLDERS = ['academies/%s', 'site/%s', 'branding/%s'];

    private const UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    public function handle(string $templateId, string $academyId): void
    {
        $template = Academy::query()->where('is_sandbox', true)->findOrFail($templateId);
        $academy = Academy::query()->where('is_sandbox', true)->whereNull('sandbox_ready_at')->findOrFail($academyId);
        if ($template->sandbox_template_at === null || $template->id === $academy->id) {
            throw new RuntimeException('Only a sandbox template is copied, into a new sandbox.');
        }

        $owner = DB::connection('pgsql_owner');
        $tables = $this->tables($owner);

        $owner->transaction(function () use ($owner, $tables, $template, $academy): void {
            $owner->statement('set local session_replication_role = replica');
            $this->remapFunction($owner, $template->slug, $academy->slug);

            // The map: every id of the template's rows to a new one, and the template to the new academy.
            $owner->statement('create temp table _sbx_map (o uuid primary key, n uuid not null) on commit drop');
            $owner->insert('insert into _sbx_map values (?, ?)', [$template->id, $academy->id]);
            $this->tenant($owner, $template->id);
            foreach ($tables as $table => $columns) {
                if (($columns['id'] ?? null) === 'uuid') {
                    $owner->statement(sprintf(
                        "insert into _sbx_map select id, (left(id::text, 13) || '-7' || substr(gen_random_uuid()::text, 16))::uuid from %s where academy_id = ? on conflict do nothing",
                        self::quote($table),
                    ), [$template->id]);
                }
            }

            // Read the template, rewritten, into one temporary table per table (still the template as the tenant).
            $i = 0;
            $staged = [];
            foreach ($tables as $table => $columns) {
                $select = [];
                foreach ($columns as $column => $type) {
                    $select[] = $this->expression('s.'.self::quote($column), $type).' as '.self::quote($column);
                }
                $temp = '_sbx_t'.$i++;
                $owner->statement(sprintf('create temp table %s on commit drop as select %s from %s s where s.academy_id = ?',
                    $temp, implode(', ', $select), self::quote($table)), [$template->id]);
                $staged[$table] = $temp;
            }

            // Write it as the new academy: what create() gave it first goes, the copy takes its place.
            $this->tenant($owner, $academy->id);
            foreach ($staged as $table => $temp) {
                $list = implode(', ', array_map(self::quote(...), array_keys($tables[$table])));
                $owner->delete(sprintf('delete from %s where academy_id = ?', self::quote($table)), [$academy->id]);
                $owner->insert(sprintf('insert into %s (%s) select %s from %s', self::quote($table), $list, $list, $temp));
            }

            $set = implode(', ', array_map(fn (string $c) => self::quote($c).' = t.'.self::quote($c), array_diff(self::ACADEMY_COLUMNS, ['settings'])));
            $owner->update("update academies a set {$set}, settings = pg_temp.sbx_remap(t.settings::text)::jsonb from academies t where a.id = ? and t.id = ?",
                [$academy->id, $template->id]);
        });

        $this->copyFiles($template->id, $academy->id);
    }

    /**
     * Every table with an academy_id but the skipped ones, with its columns and their types, in order;
     * generated columns are left out (Postgres makes them again).
     *
     * @return array<string, array<string, string>> table => column => type
     */
    private function tables(Connection $owner): array
    {
        $rows = $owner->select(<<<'SQL'
            select c.table_name, c.column_name,
                   case when c.data_type in ('USER-DEFINED', 'ARRAY') then c.udt_name else c.data_type end as type
              from information_schema.columns c
              join information_schema.tables t on t.table_schema = c.table_schema and t.table_name = c.table_name
             where c.table_schema = current_schema() and t.table_type = 'BASE TABLE' and c.is_generated = 'NEVER'
               and exists (select 1 from information_schema.columns a
                            where a.table_schema = c.table_schema and a.table_name = c.table_name and a.column_name = 'academy_id')
             order by c.table_name, c.ordinal_position
            SQL);

        $tables = [];
        foreach ($rows as $row) {
            if (! in_array($row->table_name, self::SKIP, true)) {
                $tables[(string) $row->table_name][(string) $row->column_name] = (string) $row->type;
            }
        }

        return $tables;
    }

    /** How one column is copied: ids through the map, text with ids or the slug in it rewritten, the rest as it is. */
    private function expression(string $column, string $type): string
    {
        return match ($type) {
            'uuid' => "coalesce((select m.n from _sbx_map m where m.o = {$column}), {$column})",
            '_uuid' => "(select array_agg(coalesce(m.n, x.u) order by x.k) from unnest({$column}) with ordinality as x(u, k) left join _sbx_map m on m.o = x.u)",
            'text', 'varchar', 'character varying' => "pg_temp.sbx_remap({$column})",
            'citext' => "pg_temp.sbx_remap({$column}::text)::citext",
            'jsonb' => "pg_temp.sbx_remap({$column}::text)::jsonb",
            'json' => "pg_temp.sbx_remap({$column}::text)::json",
            default => $column,
        };
    }

    /**
     * pg_temp.sbx_remap(text): the template's slug to the new one, then every uuid in it that the map knows
     * to its new one; text with neither is given back untouched at once.
     */
    private function remapFunction(Connection $owner, string $from, string $to): void
    {
        foreach ([$from, $to] as $slug) {
            if (preg_match('/^[a-z0-9-]+$/', $slug) !== 1) {
                throw new RuntimeException('An academy\'s slug is letters, digits and dashes.');
            }
        }
        $uuid = self::UUID;
        $owner->unprepared(<<<SQL
            create or replace function pg_temp.sbx_remap(v text) returns text language plpgsql as \$fn\$
            declare
                found text;
                replacement uuid;
            begin
                if v is null then
                    return v;
                end if;
                v := replace(v, '{$from}', '{$to}');
                if v !~ '{$uuid}' then
                    return v;
                end if;
                for found in select distinct (regexp_matches(v, '{$uuid}', 'g'))[1] loop
                    select n into replacement from _sbx_map where o = found::uuid;
                    if replacement is not null then
                        v := replace(v, found, replacement::text);
                    end if;
                end loop;
                return v;
            end
            \$fn\$
            SQL);
    }

    private function tenant(Connection $owner, string $academyId): void
    {
        $owner->select("select set_config('app.tenant_id', ?, true)", [$academyId]);
    }

    /** The template's files, in the new academy's folders (their paths in the rows were rewritten above). */
    private function copyFiles(string $templateId, string $academyId): void
    {
        $disks = array_values(array_unique(array_filter(['local', 'public', (string) config('filesystems.default'), (string) config('classroom.recordings.disk')])));
        foreach ($disks as $name) {
            $disk = Storage::disk($name);
            foreach (self::FOLDERS as $folder) {
                $from = sprintf($folder, $templateId);
                try {
                    foreach ($disk->allFiles($from) as $file) {
                        $disk->copy($file, sprintf($folder, $academyId).substr($file, strlen($from)));
                    }
                } catch (\Throwable $e) {
                    Log::warning('A sandbox template\'s files could not all be copied.', ['academy' => $academyId, 'disk' => $name, 'error' => $e::class]);
                }
            }
        }
    }

    private static function quote(string $name): string
    {
        return '"'.str_replace('"', '', $name).'"';
    }
}
