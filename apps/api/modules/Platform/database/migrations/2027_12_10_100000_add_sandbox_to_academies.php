<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The public sandbox (docs/architecture/02, section 30): a visitor's try-out
 * academy, made from the demo, handed out from a small warm pool and removed
 * 24 hours (SANDBOX_TTL_HOURS) after its last signed-in request. The
 * permanent demo academy is no sandbox and stays as it is.
 *
 *   is_sandbox              made for the public sandbox (never set on a real academy)
 *   sandbox_ready_at        its demo data is in: it may be handed out
 *   sandbox_claimed_at      handed out to a visitor (null: waiting in the pool)
 *   sandbox_last_access_at  the last signed-in request (bumped at most once a minute)
 *   sandbox_credentials     the sign-ins made for it, encrypted; once handed out only who each role is
 *                           (user id, email), never a password
 *   sandbox_access_hash     sha256 of the visitor's access token: the landing page asks with it for a fresh
 *                           one-click sign-in as any role (POST /api/v1/public/sandbox/enter)
 *   sandbox_contact         what the visitor typed (name, email, language), encrypted; leaves with the academy
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academies', function (Blueprint $table) {
            $table->boolean('is_sandbox')->default(false);
            $table->timestampTz('sandbox_ready_at')->nullable();
            $table->timestampTz('sandbox_claimed_at')->nullable();
            $table->timestampTz('sandbox_last_access_at')->nullable();
            $table->text('sandbox_credentials')->nullable();
            $table->text('sandbox_contact')->nullable();
            $table->char('sandbox_access_hash', 64)->nullable()->unique();
        });
        DB::statement('create index academies_sandbox_idx on academies (sandbox_claimed_at, sandbox_last_access_at) where is_sandbox');
        DB::statement('alter table academies add constraint academies_sandbox_check check (is_sandbox or (sandbox_ready_at is null and sandbox_claimed_at is null and sandbox_last_access_at is null and sandbox_credentials is null and sandbox_contact is null and sandbox_access_hash is null))');
    }

    public function down(): void
    {
        DB::statement('alter table academies drop constraint if exists academies_sandbox_check');
        DB::statement('drop index if exists academies_sandbox_idx');
        Schema::table('academies', fn (Blueprint $table) => $table->dropColumn(['is_sandbox', 'sandbox_ready_at', 'sandbox_claimed_at', 'sandbox_last_access_at', 'sandbox_credentials', 'sandbox_contact', 'sandbox_access_hash']));
    }
};
