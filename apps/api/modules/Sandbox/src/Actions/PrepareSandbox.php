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
 * academy marked as a sandbox, its people renamed to its own .test domain,
 * and one fresh password for each role a visitor is given; every other
 * account has a random password nobody is told. Then it waits, ready, to be
 * handed out.
 *
 * Its data is a copy of the sandbox template (section 30.6), made in seconds
 * (Sandboxes::copyTemplate): the template is an academy seeded with the whole
 * demo (the same DemoAcademySeeder the demo academy gets: people, five months
 * of revenue, lessons, reports, groups, ...) once a day by template(), and
 * never handed out. Only while there is no template yet is the demo seeded
 * into the sandbox itself, as the template is: that takes minutes, so it runs
 * from the queue or the scheduler, never while a visitor waits, in a PHP
 * process of its own (`sandbox:prepare --template`): modules keep what they
 * learnt of one academy for the life of a process (scoped bindings), and the
 * demo's seeding is meant to run once per process.
 */
final class PrepareSandbox
{
    public function handle(): TenantRef
    {
        $sandboxes = app(Sandboxes::class);
        $template = $sandboxes->template();
        if ($template === null) {
            return $this->seeded(ready: true);
        }

        $academy = $this->newAcademy('try-');
        $sandboxes->copyTemplate($template, $academy->id);
        $sandboxes->markReady($academy->id, ['accounts' => $this->passwords($academy), 'prepared_at' => CarbonImmutable::now()->toIso8601String()]);

        return $academy;
    }

    /** A new template: the whole demo seeded into a sandbox that is never handed out (minutes). */
    public function template(): TenantRef
    {
        $academy = $this->seeded(ready: false);
        app(Sandboxes::class)->markTemplate($academy->id);

        return $academy;
    }

    /** A new sandbox with the whole demo seeded into it: handed out next (ready), or kept as the template. */
    private function seeded(bool $ready): TenantRef
    {
        $academy = $this->newAcademy($ready ? 'try-' : 'tpl-');
        app(TenantContext::class)->run($academy, function () use ($academy): void {
            // Nobody may know the seeded accounts' password: the demo's own (DEMO_PASSWORD) is everyone's.
            $demoPassword = config('app.demo.password');
            config(['app.demo.password' => Str::password(32)]);
            try {
                app(DemoAcademySeeder::class)->setContainer(app())->__invoke();
            } finally {
                config(['app.demo.password' => $demoPassword]);
            }
            app(SandboxAccounts::class)->adopt(SandboxRoles::domain($academy->slug));
        });
        if ($ready) {
            app(Sandboxes::class)->markReady($academy->id, ['accounts' => $this->passwords($academy), 'prepared_at' => CarbonImmutable::now()->toIso8601String()]);
        }

        return $academy;
    }

    private function newAcademy(string $prefix): TenantRef
    {
        return app(Sandboxes::class)->create(new NewAcademy(
            slug: $prefix.strtolower(Str::random(10)),
            nameAr: 'أكاديمية النور التجريبية',
            nameEn: 'Noor Demo Academy',
            baseCurrency: 'SAR',
            defaultTimezone: 'Asia/Riyadh',
            defaultLocale: 'ar',
            country: 'SA',
            plan: $this->plan(),
        ));
    }

    /**
     * One fresh password for each role a visitor is given (their signed-in sessions ended).
     *
     * @return array<string, array{user_id: string, email: string, password: string}>
     */
    private function passwords(TenantRef $academy): array
    {
        $accounts = app(SandboxAccounts::class);

        return app(TenantContext::class)->run($academy, function () use ($academy, $accounts): array {
            $credentials = [];
            foreach (array_keys(SandboxRoles::ACCOUNTS) as $role) {
                $email = SandboxRoles::email($role, $academy->slug);
                $password = self::password();
                $id = $accounts->setPassword($email, $password);
                if ($id !== null) {
                    $credentials[$role] = ['user_id' => $id, 'email' => $email, 'password' => $password];
                }
            }

            return $credentials;
        });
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
