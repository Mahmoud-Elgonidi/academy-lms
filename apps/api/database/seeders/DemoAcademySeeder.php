<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Announcements\Database\Seeders\DemoAnnouncementsSeeder;
use Modules\Billing\Database\Seeders\DemoAutoRenewSeeder;
use Modules\Billing\Database\Seeders\DemoBillingSeeder;
use Modules\Billing\Database\Seeders\DemoCollectionSeeder;
use Modules\Billing\Database\Seeders\DemoDiscountsSeeder;
use Modules\Billing\Database\Seeders\DemoPaymentsSeeder;
use Modules\Catalog\Database\Seeders\DemoCatalogSeeder;
use Modules\Classroom\Database\Seeders\DemoClassroomSeeder;
use Modules\Classroom\Database\Seeders\DemoRecordingsSeeder;
use Modules\Communication\Database\Seeders\DemoCommunicationSeeder;
use Modules\Crm\Database\Seeders\DemoCrmSeeder;
use Modules\Crm\Database\Seeders\DemoSelfStartSeeder;
use Modules\Crm\Database\Seeders\DemoTrialReportSeeder;
use Modules\Curriculum\Database\Seeders\DemoCurriculumSeeder;
use Modules\Curriculum\Database\Seeders\DemoMaterialsSeeder;
use Modules\Curriculum\Database\Seeders\DemoPracticeSeeder;
use Modules\Evaluation\Database\Seeders\DemoEvaluationSeeder;
use Modules\Games\Database\Seeders\DemoGamesSeeder;
use Modules\Identity\Contracts\DTOs\NewUser;
use Modules\Identity\Contracts\IdentityApi;
use Modules\Identity\Enums\Role;
use Modules\Import\Database\Seeders\DemoImportSeeder;
use Modules\Learning\Database\Seeders\DemoChallengesSeeder;
use Modules\Learning\Database\Seeders\DemoLearnerHistorySeeder;
use Modules\Learning\Database\Seeders\DemoLearningSeeder;
use Modules\Messaging\Database\Seeders\DemoMessagingSeeder;
use Modules\Payroll\Database\Seeders\DemoPayrollSeeder;
use Modules\People\Database\Seeders\DemoConsentsSeeder;
use Modules\People\Database\Seeders\DemoPeopleSeeder;
use Modules\People\Database\Seeders\DemoTeacherCardsSeeder;
use Modules\People\Database\Seeders\DemoTeacherChecksSeeder;
use Modules\Platform\Database\Seeders\DemoBrandingSeeder;
use Modules\Platform\Database\Seeders\DemoModulesSeeder;
use Modules\Privacy\Database\Seeders\DemoPrivacySeeder;
use Modules\Safeguarding\Database\Seeders\DemoSafeguardingSeeder;
use Modules\Scheduling\Database\Seeders\DemoDisputesSeeder;
use Modules\Scheduling\Database\Seeders\DemoDstSeeder;
use Modules\Scheduling\Database\Seeders\DemoEnrollmentsSeeder;
use Modules\Scheduling\Database\Seeders\DemoFamilyBillingSeeder;
use Modules\Scheduling\Database\Seeders\DemoLiveBoardSeeder;
use Modules\Scheduling\Database\Seeders\DemoOpenHoursSeeder;
use Modules\Scheduling\Database\Seeders\DemoPolicySeeder;
use Modules\Scheduling\Database\Seeders\DemoShiftProposalsSeeder;
use Modules\Scheduling\Database\Seeders\DemoShiftsSeeder;
use Modules\Scheduling\Database\Seeders\DemoTimeOffSeeder;
use Modules\SharedKernel\Audit\AuditActor;
use Modules\Site\Database\Seeders\DemoSiteSeeder;
use Modules\Support\Database\Seeders\DemoTicketsSeeder;

/**
 * One demo academy's people, data and history, seeded into the academy that is current
 * (TenantContext::run): the demo itself (DatabaseSeeder) and each visitor's sandbox
 * (Sandbox\Actions\PrepareSandbox), which renames its …@demo.test people afterwards.
 * Every account takes the demo password (config('app.demo.password')).
 */
class DemoAcademySeeder extends Seeder
{
    public function run(IdentityApi $identity): void
    {
        $password = (string) config('app.demo.password');
        $ownerId = null;
        $people = [
            ['هالة منصور', 'owner@demo.test', [Role::Owner, Role::Admin]],
            ['منسّق الجداول', 'scheduler@demo.test', [Role::Scheduler]],
            ['محاسب الأكاديمية', 'accountant@demo.test', [Role::Accountant]],
            ['ريم عادل', 'sales@demo.test', [Role::Sales]],
            ['أ. أحمد', 'teacher@demo.test', [Role::Teacher]],
            ['ولي أمر', 'guardian@demo.test', [Role::Guardian]],
            ['طالب', 'student@demo.test', [Role::Student]],
        ];

        foreach ($people as [$name, $email, $roles]) {
            $id = $identity->createUser(new NewUser(name: $name, roles: $roles, email: $email, password: $password, locale: 'ar', timezone: 'Africa/Cairo'));
            $ownerId ??= $id;
        }
        // What the demo does in the back office (prices, policy, voided invoices, ...) is in the activity log as the owner's.
        AuditActor::use(new AuditActor('user', $ownerId, 'هالة منصور'));

        $this->call([DemoBrandingSeeder::class, DemoModulesSeeder::class, DemoPolicySeeder::class, DemoCommunicationSeeder::class, DemoLiveBoardSeeder::class, DemoConsentsSeeder::class, DemoBillingSeeder::class, DemoShiftsSeeder::class, DemoRevenueSeeder::class, DemoEnrollmentsSeeder::class, DemoOpenHoursSeeder::class, DemoShiftProposalsSeeder::class, DemoCurriculumSeeder::class, DemoMaterialsSeeder::class, DemoPracticeSeeder::class, DemoLearningSeeder::class, DemoChallengesSeeder::class, DemoGamesSeeder::class, DemoClassroomSeeder::class, DemoPaymentsSeeder::class, DemoTimeOffSeeder::class, DemoDstSeeder::class, DemoCrmSeeder::class, DemoTrialReportSeeder::class, DemoSelfStartSeeder::class, DemoEvaluationSeeder::class, DemoDiscountsSeeder::class, DemoFamilyBillingSeeder::class, DemoLearnerHistorySeeder::class, DemoTicketsSeeder::class, DemoRecordingsSeeder::class, DemoCollectionSeeder::class, DemoAutoRenewSeeder::class, DemoGroupsSeeder::class, DemoPayrollSeeder::class, DemoImportSeeder::class, DemoCatalogSeeder::class, DemoPeopleSeeder::class, DemoDisputesSeeder::class, DemoPrivacySeeder::class, DemoTeacherChecksSeeder::class, DemoSafeguardingSeeder::class, DemoMessagingSeeder::class, DemoAnnouncementsSeeder::class, DemoTeacherCardsSeeder::class, DemoSiteSeeder::class]);
        AuditActor::forget();
    }
}
