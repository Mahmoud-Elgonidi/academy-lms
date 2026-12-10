<?php

use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Modules\Platform\Contracts\TenantDirectory;
use Modules\Platform\Models\SaasPlan;

/*
 * Every public sandbox is a copy of the demo academy, and a visitor signs in as any of its ten roles
 * (docs/architecture/02, section 30). Each of them must open on real things to try, never on an empty
 * page: this seeds the real demo and counts what each role's own screens are made of.
 */

it('gives every role the sandbox signs in as something real on each of its screens', function () {
    SaasPlan::query()->create(['code' => 'pro', 'name_ar' => 'الاحتراف', 'name_en' => 'Pro', 'max_teachers' => 75, 'max_active_students' => 1000,
        'features' => ['crm', 'online_payments', 'import', 'custom_branding', 'payroll', 'groups', 'curriculum', 'games', 'messaging', 'announcements', 'support', 'evaluation', 'site']]);
    $this->seed(DatabaseSeeder::class);
    $this->clearTenant();
    $academy = app(TenantDirectory::class)->bySlug('demo');
    $this->actAsTenant($academy);

    $id = fn (string $email) => DB::table('users')->where('academy_id', $academy->id)->where('email', $email)->value('id');
    $count = fn (string $table, array $where) => DB::table($table)->where('academy_id', $academy->id)->where($where)->count();
    $khaled = $id('khaled@demo.test');

    // The teacher: reports written, homework set, messages, trials of each kind, time off, pay changes, recordings.
    expect($count('session_reports', ['teacher_id' => $khaled, 'status' => 'submitted']))->toBeGreaterThan(0)
        ->and($count('homework', ['teacher_id' => $khaled]))->toBeGreaterThan(0)
        ->and(DB::table('conversations')->where('academy_id', $academy->id)->where('teacher_id', $khaled)->where('messages_count', 0)->count())->toBe(0)
        ->and($count('conversations', ['teacher_id' => $khaled]))->toBeGreaterThan(3)
        ->and($count('lead_trials', ['teacher_id' => $khaled, 'status' => 'booked']))->toBeGreaterThan(0)
        ->and(DB::table('lead_trials')->where('academy_id', $academy->id)->where('teacher_id', $khaled)->whereNotNull('assessed_at')->count())->toBeGreaterThan(0)
        ->and($count('teacher_time_off', ['teacher_id' => $khaled]))->toBeGreaterThan(0)
        ->and(DB::table('recordings as r')->join('sessions as s', 's.id', '=', 'r.session_id')->where('r.academy_id', $academy->id)->where('s.teacher_id', $khaled)->count())->toBeGreaterThan(0)
        ->and($count('tickets', ['requester_id' => $khaled]))->toBeGreaterThan(0);

    // The family side: each learner a role opens on (and the guardian's two children) has reports, homework,
    // marked homework, a conversation with messages, and recordings of their lessons.
    foreach (['fahd', 'ziad', 'maryam', 'reem', 'karim', 'nada'] as $learner) {
        $who = $id("{$learner}@demo.test");
        expect($count('session_reports', ['student_id' => $who, 'status' => 'submitted']))->toBeGreaterThan(0, "{$learner}: reports")
            ->and($count('homework', ['student_id' => $who]))->toBeGreaterThan(0, "{$learner}: homework")
            ->and(DB::table('conversations')->where('academy_id', $academy->id)->where('student_id', $who)->where('messages_count', '>', 0)->count())->toBeGreaterThan(0, "{$learner}: messages")
            ->and(DB::table('recordings as r')->join('session_participants as p', 'p.session_id', '=', 'r.session_id')
                ->where('r.academy_id', $academy->id)->where('p.user_id', $who)->count())->toBeGreaterThan(0, "{$learner}: recordings");
    }
    foreach (['fahd', 'reem', 'karim', 'nada'] as $learner) {
        expect(DB::table('homework')->where('academy_id', $academy->id)->where('student_id', $id("{$learner}@demo.test"))->whereNotNull('reviewed_at')->count())
            ->toBeGreaterThan(0, "{$learner}: marked homework");
    }
    foreach (['hala.guardian', 'maryam', 'reem'] as $asker) {
        expect($count('tickets', ['requester_id' => $id("{$asker}@demo.test")]))->toBeGreaterThan(0, "{$asker}: help");
    }

    // The office: time off in each group, the pipeline, the money.
    expect($count('teacher_time_off', ['status' => 'pending']))->toBeGreaterThan(0)
        ->and(DB::table('teacher_time_off')->where('academy_id', $academy->id)->where('status', 'approved')->where('starts_at', '>', now())->count())->toBeGreaterThan(0)
        ->and(DB::table('teacher_time_off')->where('academy_id', $academy->id)->where('status', 'approved')->where('ends_at', '<', now())->count())->toBeGreaterThan(0)
        ->and($count('leads', []))->toBeGreaterThan(5)
        ->and($count('invoices', []))->toBeGreaterThan(0)
        ->and($count('payments', []))->toBeGreaterThan(0);
});
