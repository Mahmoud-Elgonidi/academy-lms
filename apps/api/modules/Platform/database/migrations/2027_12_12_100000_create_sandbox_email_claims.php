<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The public sandbox's one-per-email rule (docs/architecture/02, section 30):
 * a sandbox's sign-ins go only to an email address, and each address gets one
 * sandbox, ever. Only the platform connection reads it (row-level security on
 * with no policy, nothing granted to lms_app), and it has no academy_id: a
 * sandbox's removal (PurgeSandbox, CloneSandbox's every-academy_id-table sweep)
 * never touches it, so the address stays used after its sandbox is gone.
 *
 *   email_hash          HMAC-SHA256 of the normalized address with the app key (Sandbox\Support\SandboxEmail);
 *                       the address itself is never kept here once the email left
 *   status              pending (asked, the email is being prepared) or sent
 *   contact             what the visitor typed (name, email, language), encrypted, only while pending
 *   sandbox_academy_id  the sandbox handed out for it (no foreign key: the sandbox goes, the claim stays)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sandbox_email_claims', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('email_hash', 64)->unique();
            $table->string('status', 10)->default('pending');
            $table->text('contact')->nullable();
            $table->uuid('sandbox_academy_id')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
        });
        DB::statement("alter table sandbox_email_claims add constraint sandbox_email_claims_status check (status in ('pending', 'sent'))");
        DB::statement("alter table sandbox_email_claims add constraint sandbox_email_claims_contact check (status = 'pending' or contact is null)");
        DB::statement('alter table sandbox_email_claims enable row level security');
        DB::statement('alter table sandbox_email_claims force row level security');
        DB::statement('revoke all on sandbox_email_claims from lms_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('sandbox_email_claims');
    }
};
