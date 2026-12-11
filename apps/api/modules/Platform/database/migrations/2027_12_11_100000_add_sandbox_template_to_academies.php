<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The public sandbox's template (docs/architecture/02, section 30.6): one
 * sandbox academy seeded with the whole demo once a day and never handed out;
 * every sandbox of the pool is a copy of it, made in seconds (CloneSandbox)
 * instead of seeding the demo again for minutes.
 *
 *   sandbox_template_at  when its demo was seeded (null: not a template). The newest is the one copied.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academies', function (Blueprint $table) {
            $table->timestampTz('sandbox_template_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('academies', fn (Blueprint $table) => $table->dropColumn('sandbox_template_at'));
    }
};
