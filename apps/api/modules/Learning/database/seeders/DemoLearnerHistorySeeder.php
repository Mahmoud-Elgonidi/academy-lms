<?php

namespace Modules\Learning\Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Curriculum\Contracts\CurriculumApi;
use Modules\Enrollment\Contracts\EnrollmentApi;
use Modules\Learning\Actions\AssignHomework;
use Modules\Learning\Actions\MarkMissedHomework;
use Modules\Learning\Actions\MarkOverdueReports;
use Modules\Learning\Actions\ReviewHomework;
use Modules\Learning\Actions\SubmitHomework;
use Modules\Learning\Actions\SubmitSessionReport;
use Modules\Learning\Models\Homework;
use Modules\Learning\Models\ReportTemplate;
use Modules\Learning\Models\SessionReport;

/**
 * The learners a visitor of the public sandbox signs in as (a child, an adult,
 * both of Hala's children, who come in with the family billing) and Khaled's
 * other students: every enrollment follows its subject's program, every past
 * lesson is reported but the last (it waits in the teacher area), with
 * homework now and then, handed in and marked but the newest. So their pages,
 * their family's and their teacher's open full. Runs after the family billing.
 */
final class DemoLearnerHistorySeeder extends Seeder
{
    public function run(EnrollmentApi $enrollments, CurriculumApi $curriculum, SubmitSessionReport $submit, SubmitHomework $handIn,
        ReviewHomework $mark, MarkOverdueReports $overdue, MarkMissedHomework $missed, AssignHomework $assign): void
    {
        $realNow = CarbonImmutable::now();
        $owner = DB::table('users')->where('email', 'owner@demo.test')->value('id');
        foreach (DB::table('enrollments')->whereNull('curriculum_version_id')->get(['id', 'subject_id']) as $e) {
            $programs = $curriculum->programsFor($e->subject_id);
            if (count($programs) === 1) {
                $enrollments->attachCurriculum($e->id, $programs[0]->id, $owner);
            }
        }

        try {
            $notes = [
                'حصة ممتازة، تفاعل رائع وإجابات دقيقة.',
                'تقدم واضح عن الحصة الماضية، ونحتاج إلى مراجعة قصيرة في البداية.',
                'أتقن الدرس الجديد، وراجعنا ما سبق.',
                'كان التركيز أقل اليوم، لكننا أنهينا المطلوب.',
                'أحسنت! نبدأ الدرس التالي في الحصة القادمة.',
            ];
            $tasks = [
                ['title' => 'راجع درس اليوم واكتب ثلاثة أمثلة', 'accepts' => 'text', 'due_days' => 3],
                ['title' => 'سجّل صوتك وأنت تقرأ ما حفظته اليوم', 'accepts' => 'audio', 'due_days' => 3],
                ['title' => 'حلّ التمرين في آخر الدرس', 'accepts' => 'any', 'due_days' => 4],
            ];
            foreach (['fahd', 'reem', 'karim', 'nada', 'tamer', 'dana', 'nader'] as $key) {
                $student = DB::table('users')->where('email', "{$key}@demo.test")->value('id');
                foreach (DB::table('enrollments')->where('student_id', $student)->orderBy('created_at')->pluck('id') as $enrollmentId) {
                    $versionId = $enrollments->find($enrollmentId)?->curriculumVersionId;
                    $lesson = $versionId === null ? [] : array_map(fn ($n) => $n->id, $curriculum->tree($versionId)->lessons());
                    $template = ReportTemplate::currentFor((string) DB::table('enrollments')->where('id', $enrollmentId)->value('subject_id'));
                    $reports = SessionReport::query()->where('enrollment_id', $enrollmentId)->where('kind', 'lesson')
                        ->whereNull('submitted_at')->where('session_starts_at', '<', $realNow)->orderBy('session_starts_at')->get();
                    foreach ($reports->slice(0, max(0, $reports->count() - 1))->values() as $i => $report) {
                        $at = $lesson === [] ? 0 : min($i, count($lesson) - 1);
                        CarbonImmutable::setTestNow($report->session_starts_at->addMinutes(45)->addHours(1 + $i % 3));
                        $submit->handle($report, $report->teacher_id, [
                            'answers' => $template === null ? [] : self::answers($template->fields, $i),
                            'engagement' => 3 + ($i % 3), 'overall' => 4 + ($i % 2), 'notes_for_student' => $notes[$i % count($notes)],
                            'items' => $lesson === [] ? [] : array_values(array_filter([
                                ['node_id' => $lesson[$at], 'outcome' => $i % 4 === 3 ? 'practiced' : 'mastered', 'score' => 4 + ($i % 2)],
                                $at > 0 ? ['node_id' => $lesson[$at - 1], 'outcome' => 'practiced', 'score' => 4] : null,
                            ])),
                            'homework' => $i % 3 === 0 ? $tasks[intdiv($i, 3) % count($tasks)] : null,
                        ]);
                    }
                    // Their homework: handed in on time and marked, the newest still to do.
                    $given = Homework::query()->where('enrollment_id', $enrollmentId)->orderBy('due_at')->get();
                    foreach ($given->slice(0, max(0, $given->count() - 1)) as $j => $h) {
                        if ($h->due_at->subHours(12)->greaterThan($realNow)) {
                            continue;
                        }
                        CarbonImmutable::setTestNow($h->due_at->subHours(12));
                        $handIn->handle($h, $student, $h->accepts === 'audio' ? null : 'حللت المطلوب، وهذه إجاباتي.', $h->accepts === 'audio' ? DemoLearningSeeder::recording($key) : null);
                        if ($h->due_at->addHours(5)->lessThan($realNow)) {
                            CarbonImmutable::setTestNow($h->due_at->addHours(5));
                            $mark->handle($h->refresh(), $h->teacher_id, 4 + ($j % 2), $j % 2 === 0 ? 'ممتاز، أحسنت!' : 'جيد جدًا، انتبه للتفاصيل.');
                        }
                    }
                }
            }
        } finally {
            CarbonImmutable::setTestNow();
        }
        CarbonImmutable::setTestNow($realNow);
        $overdue->handle();
        $missed->handle();
        CarbonImmutable::setTestNow();

        // And something to do now: each of them has homework from their last report, due in two days.
        foreach (['fahd', 'reem', 'karim', 'nada'] as $key) {
            $last = SessionReport::query()->where('student_id', DB::table('users')->where('email', "{$key}@demo.test")->value('id'))
                ->whereNotNull('submitted_at')->orderByDesc('session_starts_at')->first();
            $open = $last && Homework::query()->where('student_id', $last->student_id)->where('due_at', '>', $realNow)->whereNull('reviewed_at')->exists();
            if ($last !== null && ! $open) {
                $assign->handle(['teacher_id' => $last->teacher_id, 'student_id' => $last->student_id, 'enrollment_id' => $last->enrollment_id,
                    'session_id' => $last->session_id, 'report_id' => $last->id, 'title' => 'راجع درس اليوم وحلّ التمرين في آخره', 'accepts' => 'any',
                    'due_at' => $realNow->addDays(2)->setTime(18, 0)]);
            }
        }
    }

    /**
     * Answers that fit a subject's questions (the report's $i-th): every question answered, required or not.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private static function answers(array $fields, int $i): array
    {
        $answers = [];
        foreach ($fields as $field) {
            $answers[$field['key']] = match ($field['type']) {
                'number' => min((int) ($field['max'] ?? 10), max((int) ($field['min'] ?? 0), 3 + $i % 5)),
                'rating' => 4 + $i % 2,
                'choice' => 'o'.(1 + $i % max(1, count($field['options'] ?? []))),
                'yes_no' => $i % 3 !== 2,
                default => 'تقدم جيد.',
            };
        }

        return $answers;
    }
}
