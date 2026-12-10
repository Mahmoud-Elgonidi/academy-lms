<?php

namespace Modules\Sandbox\Actions;

use Carbon\CarbonImmutable;
use Database\Seeders\DemoAcademySeeder;
use Illuminate\Support\Str;
use Modules\Identity\Contracts\SandboxAccounts;
use Modules\Platform\Contracts\DTOs\NewAcademy;
use Modules\Platform\Contracts\Sandboxes;
use Modules\Sandbox\Support\SandboxRoles;
use Modules\SharedKernel\Tenancy\TenantContext;
use Modules\SharedKernel\Tenancy\TenantRef;

/**
 * Makes one sandbox for the pool (docs/architecture/02, section 30): a new
 * academy marked as a sandbox, the whole demo seeded into it (the same
 * DemoAcademySeeder the demo academy gets: people, five months of revenue,
 * lessons, reports, groups, ...), its people renamed to its own .test domain,
 * and one fresh password for each role a visitor is given; every other seeded
 * account gets a random password nobody is told. Then it waits, ready, to be
 * handed out. Seeding takes minutes, so this runs from the queue or the
 * scheduler (RefillSandboxPool), never while a visitor waits, and each one in
 * a PHP process of its own (`sandbox:prepare`): modules keep what they learnt
 * of one academy for the life of a process (scoped bindings), and the demo's
 * seeding is meant to run once per process.
 */
final class PrepareSandbox
{
    public function handle(): TenantRef
    {
        $sandboxes = app(Sandboxes::class);
        $accounts = app(SandboxAccounts::class);
        $tenants = app(TenantContext::class);

        $slug = 'try-'.strtolower(Str::random(10));
        $academy = $sandboxes->create(new NewAcademy(
            slug: $slug,
            nameAr: 'أكاديمية النور التجريبية',
            nameEn: 'Noor Demo Academy',
            baseCurrency: 'SAR',
            defaultTimezone: 'Asia/Riyadh',
            defaultLocale: 'ar',
            country: 'SA',
            plan: $this->plan(),
        ));

        $credentials = $tenants->run($academy, function () use ($slug, $accounts): array {
            // Nobody may know the seeded accounts' password: the demo's own (DEMO_PASSWORD) is everyone's.
            $demoPassword = config('app.demo.password');
            config(['app.demo.password' => Str::password(32)]);
            try {
                app(DemoAcademySeeder::class)->setContainer(app())->__invoke();
            } finally {
                config(['app.demo.password' => $demoPassword]);
            }
            $accounts->adopt(SandboxRoles::domain($slug));

            $credentials = [];
            foreach (array_keys(SandboxRoles::ACCOUNTS) as $role) {
                $email = SandboxRoles::email($role, $slug);
                $password = self::password();
                $id = $accounts->setPassword($email, $password);
                if ($id !== null) {
                    $credentials[$role] = ['user_id' => $id, 'email' => $email, 'password' => $password];
                }
            }

            return $credentials;
        });

        $sandboxes->markReady($academy->id, ['accounts' => $credentials, 'prepared_at' => CarbonImmutable::now()->toIso8601String()]);

        return $academy;
    }

    /** Easy to type, hard to guess: three groups of four letters and digits (no look-alikes), about 62 bits. */
    public static function password(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $groups = [];
        for ($g = 0; $g < 3; $g++) {
            $part = '';
            for ($i = 0; $i < 4; $i++) {
                $part .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $groups[] = $part;
        }

        return implode('-', $groups);
    }

    private function plan(): ?string
    {
        $plan = (string) config('sandbox.plan');

        return $plan === '' ? null : $plan;
    }
}
