<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Identity\Contracts\DTOs\NewUser;
use Modules\Identity\Contracts\IdentityApi;
use Modules\Identity\Database\Seeders\DemoSupportSeeder;
use Modules\Identity\Enums\Role;
use Modules\Platform\Contracts\DTOs\NewAcademy;
use Modules\Platform\Contracts\PlatformApi;
use Modules\Platform\Contracts\TenantDirectory;
use Modules\Platform\Database\Seeders\DemoPlansSeeder;
use Modules\Platform\Database\Seeders\DemoPlatformSeeder;
use Modules\Platform\Database\Seeders\DemoRechargeSeeder;
use Modules\Platform\Database\Seeders\DemoUsageSeeder;
use Modules\Platform\Models\PlatformAdmin;
use Modules\SharedKernel\Tenancy\TenantContext;

/**
 * Local demo data: academy "demo" (demo.<platform domain>, or header X-Academy: demo)
 * with one user per main role, its logo and its reviewed policy (so "Start here" has nothing essential left), an evening of sessions around now for the
 * live board, guardians' consent to their children's accounts (one still waiting), teacher shifts and proposals, plans and prices, and enrolled
 * students with invoices in every state (payable online on the demo gateway), group lessons (a running group of adults, a children's
 * group and one still forming, on group plans), and five months of
 * paid renewals behind them (the revenue screen),
 * curricula, lesson reports with homework, its public page (on, with three teachers' cards), teacher time off with a substitute
 * and an academy holiday, ratings, teachers' pay with last month closed, imports from sheets, and the notifications all of that sent;
 * a second academy (suspended), a training office for adult professionals (DemoTrainingSeeder: no guardians, no children), and the platform team's console with past support sign-ins, the academies on their SaaS plans (the demo on Pro, nine of its ten teachers' places taken). Every password is "password" (DEMO_PASSWORD on a server). `composer demo` rebuilds it.
 */
class DatabaseSeeder extends Seeder
{
    public function run(PlatformApi $platform, TenantDirectory $directory, IdentityApi $identity, TenantContext $tenants): void
    {
        if ($directory->bySlug('demo') !== null) {
            // Only what later versions of the demo add to one already there (DemoCatchUpSeeder, also on every deploy).
            $this->call(DemoCatchUpSeeder::class);
            $this->command?->info('Academy "demo" already exists; nothing else to seed.');

            return;
        }

        $password = (string) config('app.demo.password');

        $academy = $platform->createAcademy(new NewAcademy(
            slug: 'demo',
            nameAr: 'أكاديمية النور التجريبية',
            nameEn: 'Noor Demo Academy',
            baseCurrency: 'SAR',
            defaultTimezone: 'Asia/Riyadh',
            defaultLocale: 'ar',
            country: 'SA',
            plan: 'pro',
        ));

        // Its people, its data and its history: the same seeding a visitor's sandbox gets (DemoAcademySeeder).
        $tenants->run($academy, fn () => $this->call(DemoAcademySeeder::class));

        // A second, smaller academy for the platform console; the platform team has suspended it.
        $rawda = $platform->createAcademy(new NewAcademy(
            slug: 'rawda',
            nameAr: 'أكاديمية الروضة',
            nameEn: 'Rawda Academy',
            baseCurrency: 'EGP',
            defaultTimezone: 'Africa/Cairo',
            defaultLocale: 'ar',
            country: 'EG',
        ));
        $tenants->run($rawda, function () use ($identity, $password): void {
            $identity->createUser(new NewUser(name: 'محمود سامي', roles: [Role::Owner, Role::Admin], email: 'owner@rawda.test', password: $password, locale: 'ar', timezone: 'Africa/Cairo'));
            foreach (['أ. منى', 'أ. حسن'] as $i => $name) {
                $identity->createUser(new NewUser(name: $name, roles: [Role::Teacher], email: 'teacher'.($i + 1).'@rawda.test', password: $password));
            }
            foreach (['يوسف', 'ليلى', 'آدم', 'سلمى'] as $i => $name) {
                $identity->createUser(new NewUser(name: $name, roles: [Role::Student], email: 'student'.($i + 1).'@rawda.test', password: $password));
            }
        });

        // A training office for adult professionals (academies.audience = adults): training.owner@demo.test.
        $this->call(DemoTrainingSeeder::class);

        // The platform team: admin@platform.test (the demo password) at /console, with past support sign-ins in the demo academy.
        $this->call(DemoPlatformSeeder::class);
        $admin = PlatformAdmin::query()->where('email', 'admin@platform.test')->firstOrFail();
        $tenants->run($academy, fn () => $this->callWith(DemoSupportSeeder::class, ['adminId' => $admin->id, 'adminName' => $admin->name]));
        $this->callWith(DemoPlansSeeder::class, ['adminId' => $admin->id, 'adminName' => $admin->name]);
        // The demo's usage ledger: last month, this month's allowance, a pack bought, the days so far.
        $this->call(DemoUsageSeeder::class);
        // Its purchases of those packs, each with the platform's receipt.
        $this->call(DemoRechargeSeeder::class);

        $this->command?->info('Seeded academy "demo". Sign in as owner@demo.test with the demo password.');
        $this->command?->info('Platform console: admin@platform.test at /console; the code: php artisan platform:code admin@platform.test');
    }
}
