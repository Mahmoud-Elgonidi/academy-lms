<?php

namespace Modules\Messaging\Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Messaging\Actions\OpenConversation;
use Modules\Messaging\Actions\SendMessage;
use Modules\Messaging\MessagingRules;
use Modules\Messaging\Models\Conversation;

/**
 * Conversations in the demo, through the Actions at their own times: Nour
 * praises Yousef, his father and he answer, and she wrote again
 * forty minutes ago (unread for them); Layan's mother asks Ahmed to move a lesson and
 * gives a WhatsApp number, which is hidden and waits for the academy's look;
 * Sara and Maryam agree on her next essay. Every learner the sandbox's
 * roles sign in as, and each of Khaled's, has a few lines with their
 * teacher too, so no one opens an empty conversation.
 */
final class DemoMessagingSeeder extends Seeder
{
    public function run(OpenConversation $open, SendMessage $send): void
    {
        $id = fn (string $email) => DB::table('users')->where('email', $email)->value('id');
        $now = CarbonImmutable::now();
        $at = function (CarbonImmutable $when, callable $do) {
            CarbonImmutable::setTestNow($when);
            try {
                return $do();
            } finally {
                CarbonImmutable::setTestNow();
            }
        };
        $talk = function (string $teacher, string $student, array $lines) use ($id, $open, $send, $at) {
            [$teacherId, $studentId] = [$id($teacher), $id($student)];
            if ($teacherId === null || $studentId === null) {
                return;
            }
            $c = $open->handle($teacherId, $teacherId, $studentId);
            foreach ($lines as [$when, $who, $body]) {
                $author = $id($who);
                // Whoever writes has read what came before (SendMessage marks it). A pair the rules
                // keep from writing (a paused teacher) keeps what it has and moves on.
                try {
                    $at($when, fn () => $send->handle(Conversation::query()->findOrFail($c->id), $author, $body));
                } catch (ValidationException) {
                    return;
                }
            }
        };

        $talk('nour@demo.test', 'yousef@demo.test', [
            [$now->subDays(2)->setTime(18, 40), 'nour@demo.test', 'أحسنت يا يوسف! حفظت سورة الفيل كلها اليوم 🌟 راجعها مع أبيك قبل حصة الثلاثاء.'],
            [$now->subDays(2)->setTime(20, 5), 'yousef.guardian@demo.test', 'شكرًا يا أستاذة نور، سنراجعها كل ليلة إن شاء الله.'],
            [$now->subDays(2)->setTime(20, 9), 'yousef@demo.test', 'حسنًا يا أستاذة 😊'],
            [$now->subMinutes(40), 'nour@demo.test', 'صباح الخير يا يوسف! إن كان لديك أي سؤال عن الواجب فأرسله إليّ هنا.'],
        ]);

        $talk('ahmed@demo.test', 'layan@demo.test', [
            [$now->subDay()->setTime(16, 12), 'layan.guardian@demo.test', 'أستاذ أحمد، هل يمكن أن ننقل حصة الخميس إلى يوم آخر؟ إن كان أسهل فكلّمني على واتساب 0101 234 5678'],
            [$now->subDay()->setTime(17, 3), 'ahmed@demo.test', 'بالتأكيد. يتم التغيير من صفحة الحصص لتضبط الأكاديمية الرصيد، وأنا موجود هنا لأي سؤال.'],
        ]);

        $talk('sara@demo.test', 'maryam@demo.test', [
            [$now->subDays(3)->setTime(19, 0), 'sara@demo.test', 'مريم، المقال القادم عن رحلة قمتِ بها. أريدك أن تستخدمي 5 كلمات جديدة من درس اليوم.'],
            [$now->subDays(3)->setTime(21, 14), 'maryam@demo.test', 'حسنًا يا أستاذة، سأرسله يوم الأربعاء.'],
        ]);

        $talk('khaled@demo.test', 'ziad@demo.test', [
            [$now->subDays(4)->setTime(17, 30), 'khaled@demo.test', 'زياد، راجع علامات الاسم قبل حصة الأحد، وسنبدأ الفعل المضارع.'],
            [$now->subDays(4)->setTime(19, 2), 'ziad.guardian@demo.test', 'شكرًا أستاذ خالد. هل يكفي أن يراجع من الكتاب أم هناك ورقة عمل؟'],
            [$now->subDays(4)->setTime(19, 20), 'khaled@demo.test', 'يكفي الكتاب ص 10 إلى 14، والواجب في صفحة الواجبات.'],
            [$now->subHours(5), 'ziad@demo.test', 'أستاذ، أنهيت الواجب وأرسلته 👍'],
        ]);
        $talk('khaled@demo.test', 'reem@demo.test', [
            [$now->subDays(6)->setTime(20, 0), 'reem@demo.test', 'مساء الخير أستاذ خالد، هل يمكن أن نركّز في الحصة القادمة على الإعراب التقديري؟'],
            [$now->subDays(6)->setTime(20, 45), 'khaled@demo.test', 'أهلًا ريم، بالتأكيد. جهّزت لك تمارين عليه، وسنبدأ بها.'],
            [$now->subDay()->setTime(21, 10), 'reem@demo.test', 'شكرًا جزيلًا، كانت الحصة مفيدة جدًا.'],
        ]);
        foreach (['tamer', 'dana', 'nader', 'adam', 'zain'] as $i => $learner) {
            $talk('khaled@demo.test', "{$learner}@demo.test", [
                [$now->subDays(2 + $i)->setTime(18, 15), 'khaled@demo.test', 'أحسنت في حصة اليوم! راجع الدرس مرة قبل الحصة القادمة، وأرسل لي أي سؤال هنا.'],
                [$now->subDays(2 + $i)->setTime(19, 40), "{$learner}@demo.test", 'شكرًا أستاذ، سأراجعه إن شاء الله.'],
            ]);
        }
        $talk('mahmoud@demo.test', 'fahd@demo.test', [
            [$now->subDays(3)->setTime(17, 5), 'mahmoud@demo.test', 'فهد بطل! حفظ اليوم آيتين جديدتين 🌟'],
            [$now->subDays(3)->setTime(18, 30), 'abdullah.otaibi@demo.test', 'الحمد لله، شكرًا أستاذ محمود. سنراجعهما معه في البيت.'],
            [$now->subHours(20), 'fahd@demo.test', 'أستاذ، سمّعت لأبي السورة كلها 😊'],
        ]);
        $talk('mahmoud@demo.test', 'karim@demo.test', [
            [$now->subDays(5)->setTime(16, 40), 'hala.guardian@demo.test', 'أستاذ محمود، كريم سيتأخر عشر دقائق عن حصة الغد بسبب المدرسة.'],
            [$now->subDays(5)->setTime(17, 2), 'mahmoud@demo.test', 'لا بأس يا أم كريم، سأبدأ معه بالمراجعة حين يدخل.'],
            [$now->subDay()->setTime(18, 20), 'mahmoud@demo.test', 'كريم أتقن سورة الكوثر اليوم، ما شاء الله.'],
        ]);
        $talk('ahmed@demo.test', 'nada@demo.test', [
            [$now->subDays(2)->setTime(19, 10), 'ahmed@demo.test', 'ندى، أرسلت لك أوراق المراجعة. حلّي التمرين الأول قبل الخميس.'],
            [$now->subDays(2)->setTime(20, 0), 'nada@demo.test', 'تمام أستاذ، شكرًا.'],
        ]);

        // Everyone else Khaled teaches (the trials' learners): his welcome, so no chat opens empty.
        if ($khaled = $id('khaled@demo.test')) {
            foreach (array_keys(app(MessagingRules::class)->studentsOf($khaled)) as $studentId) {
                $c = $open->handle($khaled, $khaled, (string) $studentId);
                if ($c->messages_count > 0) {
                    continue;
                }
                try {
                    $at($now->subHours(3), fn () => $send->handle($c, $khaled, 'أهلًا وسهلًا! أنا أ. خالد. إن كان لديك أي سؤال عن الحصة فاكتبه هنا.'));
                } catch (ValidationException) {
                    continue;
                }
            }
        }
    }
}
