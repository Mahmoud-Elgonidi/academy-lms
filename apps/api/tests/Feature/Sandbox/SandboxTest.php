<?php

use Database\Seeders\DemoAcademySeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Testing\Fakes\MailFake;
use Modules\Billing\Models\GatewayAccount;
use Modules\Billing\Payments\GatewayManager;
use Modules\Billing\Payments\Gateways\DemoGateway;
use Modules\Classroom\Video\ProviderManager;
use Modules\Communication\Channels\ChannelManager;
use Modules\Communication\Channels\WhatsApp\LogWhatsAppGateway;
use Modules\Identity\Contracts\DTOs\NewUser;
use Modules\Identity\Contracts\IdentityApi;
use Modules\Identity\Contracts\SandboxAccounts;
use Modules\Identity\Enums\Role;
use Modules\Identity\Models\User;
use Modules\Platform\Ai\PlatformAcademyAi;
use Modules\Platform\Contracts\Sandboxes;
use Modules\Platform\Models\Academy;
use Modules\Platform\Models\Sandbox\SandboxEmailClaim;
use Modules\Sandbox\Actions\PrepareSandbox;
use Modules\Sandbox\Jobs\DeliverSandbox;
use Modules\Sandbox\Jobs\RefillSandboxPool;
use Modules\Sandbox\Mail\SandboxReadyMail;
use Modules\Sandbox\Support\SandboxEmail;
use Modules\Sandbox\Support\SandboxRoles;
use Modules\SharedKernel\Audit\AuditTrail;
use Modules\SharedKernel\Tenancy\SandboxOutbound;
use Modules\SharedKernel\Tenancy\TenantContext;
use Symfony\Component\Mime\Email;

/*
 * The public sandbox (docs/architecture/02, section 30). Seeding the whole demo takes minutes
 * (DemoAcademySeederTest covers it with the real demo); here a small stand-in gives the roles'
 * accounts, so the hand-out, the clock, the expiry and the removal are tested on their own.
 */
final class TinyDemoSeeder extends DemoAcademySeeder
{
    public function run(IdentityApi $identity): void
    {
        $password = (string) config('app.demo.password');
        foreach ([
            ['owner@demo.test', [Role::Owner, Role::Admin]], ['scheduler@demo.test', [Role::Scheduler]], ['khaled@demo.test', [Role::Teacher]],
            ['hala.guardian@demo.test', [Role::Guardian]], ['fahd@demo.test', [Role::Student]], ['someone@demo.test', [Role::Student]],
        ] as [$email, $roles]) {
            $identity->createUser(new NewUser(name: strtok($email, '@'), roles: $roles, email: $email, password: $password));
        }
    }
}

beforeEach(function () {
    config([
        'sandbox.enabled' => true, 'sandbox.plan' => null, 'sandbox.pool_size' => 2, 'sandbox.max_live' => 50,
        'sandbox.per_ip_per_hour' => 3, 'sandbox.ttl_hours' => 24, 'sandbox.landing_url' => 'https://landing.test',
        'sandbox.allowed_origins' => ['https://landing.test'], 'sandbox.portal' => true, 'app.url' => 'http://lms.test',
        'sandbox.check_mail_domain' => false, 'sandbox.turnstile.secret' => '',
    ]);
    app()->bind(DemoAcademySeeder::class, TinyDemoSeeder::class);
    Queue::fake();
    Mail::fake();
    RateLimiter::clear('sandbox:'.sha1('127.0.0.1'));
});

function sandbox(): Academy
{
    $academy = app(PrepareSandbox::class)->handle();

    return Academy::query()->findOrFail($academy->id);
}

function askForSandbox(array $body = [], string $ip = '127.0.0.1')
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/public/sandbox', $body + [
        'name' => 'Visitor', 'email' => 'visitor-'.Str::random(8).'@example.com', 'lang' => 'en',
    ]);
}

/** Runs the queued DeliverSandbox jobs not run yet (the queue is faked). */
function deliverQueued(): void
{
    static $done = [];
    foreach (Queue::pushed(DeliverSandbox::class) as $job) {
        if (! in_array($job->requestId, $done, true)) {
            $done[] = $job->requestId;
            app()->call([$job, 'handle']);
        }
    }
}

/** The email the last delivered request sent (Mail is faked). */
function lastSandboxMail(): SandboxReadyMail
{
    $all = Mail::sent(SandboxReadyMail::class);
    expect($all)->not->toBeEmpty();

    return $all->last();
}

/** The access token in an email's link (its fragment). */
function tokenOf(SandboxReadyMail $mail): string
{
    preg_match('/[#&]t=([^&]+)/', $mail->openUrl, $m);

    return rawurldecode($m[1] ?? '');
}

/** Asks for a sandbox, sends its email, and gives what the visitor got: the email and its token. */
function handOut(array $body = [], string $ip = '127.0.0.1'): array
{
    askForSandbox($body, $ip)->assertAccepted();
    deliverQueued();
    $mail = lastSandboxMail();

    return ['mail' => $mail, 'token' => tokenOf($mail)];
}

it('prepares a sandbox from the demo: its own .test addresses, a fresh password per role, nobody else\'s password known', function () {
    $academy = sandbox();

    expect($academy->is_sandbox)->toBeTrue()
        ->and($academy->sandbox_ready_at)->not->toBeNull()
        ->and($academy->sandbox_claimed_at)->toBeNull()
        ->and(app(Sandboxes::class)->pooled())->toBe(1);

    $accounts = $academy->sandbox_credentials['accounts'];
    expect(array_keys($accounts))->toBe(['owner', 'scheduler', 'teacher', 'guardian', 'student_kids'])
        ->and($accounts['owner']['email'])->toBe("owner@{$academy->slug}.sandbox.test")
        ->and(collect($accounts)->pluck('password')->unique())->toHaveCount(5);

    app(TenantContext::class)->run($academy->toTenantRef(), function () use ($accounts) {
        expect(User::query()->where('email', 'like', '%@demo.test')->count())->toBe(0);
        $owner = User::query()->where('email', $accounts['owner']['email'])->firstOrFail();
        expect(Hash::check($accounts['owner']['password'], $owner->password))->toBeTrue();
        // The extra seeded people took a random password, never the demo's.
        $other = User::query()->where('email', 'like', 'someone@%')->firstOrFail();
        expect(Hash::check((string) config('app.demo.password'), $other->password))->toBeFalse()
            ->and(DB::table('identity_settings')->value('require_two_factor'))->toBeFalse();
    });
});

it('answers at once with where the email went and no secret, then sends every role\'s sign-in by email only', function () {
    $academy = sandbox();

    $answer = askForSandbox(['name' => 'Sara', 'email' => 'Sara.Ali@Example.com'])
        ->assertAccepted()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['status' => 'sent', 'email' => 'S***i@Example.com', 'expected_minutes' => 2]);
    // Nothing in the answer opens anything.
    expect($answer->getContent())->not->toContain('password')->not->toContain('token')->not->toContain('http')
        ->and($academy->refresh()->sandbox_claimed_at)->toBeNull();
    Mail::assertNothingSent();

    // The queue carries only the request's id; the address waits encrypted on the platform.
    $job = Queue::pushed(DeliverSandbox::class)->first();
    expect($job->queue)->toBe('sandbox')
        ->and(serialize($job))->not->toContain('Sara');
    $claim = SandboxEmailClaim::query()->firstOrFail();
    expect($claim->status)->toBe('pending')
        ->and($claim->email_hash)->toBe(SandboxEmail::hash('sara.ali@example.com'))
        ->and(DB::connection('pgsql_platform')->table('sandbox_email_claims')->value('contact'))->not->toContain('Sara');

    deliverQueued();
    Queue::assertPushed(RefillSandboxPool::class);
    $mail = lastSandboxMail();
    Mail::assertSent(SandboxReadyMail::class, fn (SandboxReadyMail $m) => $m->hasTo('Sara.Ali@Example.com'));
    $token = tokenOf($mail);

    $academy->refresh();
    expect($academy->sandbox_claimed_at)->not->toBeNull()
        ->and(json_encode($academy->sandbox_credentials))->not->toContain('password')
        ->and($token)->toHaveLength(48)
        ->and($academy->sandbox_access_hash)->toBe(hash('sha256', $token))
        ->and($academy->sandbox_contact)->toBe(['name' => 'Sara', 'email' => 'Sara.Ali@Example.com', 'lang' => 'en'])
        ->and($claim->refresh()->status)->toBe('sent')
        ->and($claim->contact)->toBeNull()
        ->and($claim->sandbox_academy_id)->toBe($academy->id)
        ->and($mail->expiresAt->equalTo($academy->sandbox_claimed_at->addHours(24)))->toBeTrue()
        ->and($mail->academy)->toBe($academy->name_en)
        ->and($mail->openUrl)->toBe('https://landing.test/?lang=en#try&t='.$token)
        ->and($mail->demoUrl)->toBe('https://landing.test/?lang=en#demo');

    // One card per role: who, sign-in, password, a one-click link carrying the token in the fragment.
    expect(collect($mail->roles)->pluck('role')->all())->toBe(['owner', 'scheduler', 'teacher', 'guardian', 'student_kids']);
    $owner = $mail->roles[0];
    expect($owner['email'])->toBe("owner@{$academy->slug}.sandbox.test")
        ->and($owner['enter_url'])->toBe("https://landing.test/?lang=en#try&t={$token}&role=owner")
        ->and($owner['sign_in_url'])->toBe("http://{$academy->slug}.lms.test/admin/login");
    $user = app(TenantContext::class)->run($academy->toTenantRef(), fn () => User::query()->where('email', $owner['email'])->firstOrFail());
    expect(Hash::check($owner['password'], $user->password))->toBeTrue();

    // The rendered email: the person's name, every role, the passwords, the links, and the end.
    $html = $mail->render();
    expect($html)->toContain('Hello Sara,')->toContain('dir="ltr"')->toContain($owner['password'])
        ->toContain(e($owner['enter_url']))->toContain('Scheduler')->toContain('Riyadh time')->toContain('sanad@progma.tech')
        ->not->toContain('founder')->not->toContain('CEO');
    $ar = new SandboxReadyMail('ar', 'سارة', $academy->name_ar, 'http://x', 'x', $mail->expiresAt, $mail->openUrl, $mail->demoUrl, $mail->roles);
    expect($ar->render())->toContain('dir="rtl"')->toContain('أهلًا سارة،')->toContain('منسّق الجدول')
        ->and($ar->envelope()->subject)->toBe('أكاديميتك التجريبية في سَنَد جاهزة')
        ->and($mail->envelope()->subject)->toBe('Your Sanad demo academy is ready');

    // The landing page's box from the token: the academy, its end, the people; no password.
    $this->postJson('/api/v1/public/sandbox/show', ['token' => $token])->assertOk()
        ->assertJsonPath('academy.slug', $academy->slug)
        ->assertJsonPath('accounts.0.role', 'owner')
        ->assertJsonPath('accounts.0.email', $owner['email'])
        ->assertJsonPath('expires_at', $mail->expiresAt->toIso8601String())
        ->assertJsonMissingPath('accounts.0.password');
    $this->postJson('/api/v1/public/sandbox/show', ['token' => str_repeat('x', 48)])->assertNotFound();

    // Run again (a retry after the email left): nothing more is sent.
    app()->call([Queue::pushed(DeliverSandbox::class)->first(), 'handle']);
    Mail::assertSentCount(1);
});

it('gives each email address one sandbox, ever: +tags and Gmail dots are the same inbox, even after its sandbox is gone', function () {
    sandbox();
    sandbox();
    handOut(['email' => 'Sara.Ali+demo@gmail.com']);
    askForSandbox(['email' => 'saraali@googlemail.com'], '10.0.0.5')->assertStatus(409)->assertJsonPath('type', 'sandbox-email-used');
    askForSandbox(['email' => ' SARAALI+x@GMAIL.COM '], '10.0.0.6')->assertStatus(409);
    // Another domain's dots are another address.
    askForSandbox(['email' => 'sara.ali@example.com'], '10.0.0.7')->assertAccepted();
    expect(SandboxEmail::normalize('a.b+c@example.com'))->toBe('a.b@example.com')
        ->and(SandboxEmail::normalize('A.B+c@GoogleMail.com'))->toBe('ab@gmail.com');

    // The sandbox ends and is removed: the address stays used.
    Academy::query()->where('is_sandbox', true)->whereNotNull('sandbox_claimed_at')->update(['sandbox_claimed_at' => now()->subHours(25)]);
    $this->artisan('platform:sandbox-sweep')->assertSuccessful();
    expect(Academy::query()->whereNotNull('sandbox_claimed_at')->count())->toBe(0);
    askForSandbox(['email' => 'sara.ali@gmail.com'], '10.0.0.8')->assertStatus(409);
    expect(SandboxEmailClaim::query()->count())->toBe(2);
});

it('lets only one of two requests for the same address in, even at the same moment', function () {
    $sandboxes = app(Sandboxes::class);
    $hash = SandboxEmail::hash('twice@example.com');
    $first = $sandboxes->reserve($hash, ['name' => 'A', 'email' => 'twice@example.com', 'lang' => 'ar'], 50);
    $second = $sandboxes->reserve($hash, ['name' => 'A', 'email' => 'twice@example.com', 'lang' => 'ar'], 50);
    expect($first->status)->toBe('reserved')->and($second->status)->toBe('used');

    // The table itself refuses a second row for one address (the last guard, across servers).
    expect(fn () => DB::connection('pgsql_platform')->table('sandbox_email_claims')->insert([
        'id' => (string) Str::uuid(), 'email_hash' => $hash, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('checks the address: required, well formed, and on a domain that receives mail', function () {
    askForSandbox(['email' => ''])->assertStatus(422)->assertJsonValidationErrors(['email']);
    askForSandbox(['email' => 'not-an-address'])->assertStatus(422)->assertJsonValidationErrors(['email']);
    askForSandbox(['name' => ''])->assertStatus(422)->assertJsonValidationErrors(['name']);
    config(['sandbox.check_mail_domain' => true]);
    $this->withHeader('Accept-Language', 'ar')->withServerVariables(['REMOTE_ADDR' => '10.1.0.1'])
        ->postJson('/api/v1/public/sandbox', ['name' => 'Sara', 'email' => 'sara@nowhere.invalid'])
        ->assertStatus(422)->assertJsonPath('errors.email.0', __('sandbox::sandbox.errors.email', [], 'ar'));
    expect(SandboxEmailClaim::query()->count())->toBe(0);
});

it('checks Turnstile first: a failed or unreachable check uses up neither the address nor the hourly count', function () {
    config(['sandbox.turnstile.secret' => '2x0000000000000000000000000000000AA', 'sandbox.per_ip_per_hour' => 1]);
    $verify = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    sandbox();

    Http::fake([$verify => Http::sequence()
        ->push(['success' => false, 'error-codes' => ['invalid-input-response']])
        ->pushFailedConnection()->pushFailedConnection()
        ->push(['success' => true, 'hostname' => 'evil.example'])
        ->push(['success' => true, 'hostname' => 'landing.test']),
    ]);
    askForSandbox(['email' => 'cap@example.com', 'cf_turnstile_response' => 'bad'])->assertStatus(422)->assertJsonPath('type', 'captcha-failed');
    // No answer at all: refused without asking Cloudflare.
    askForSandbox(['email' => 'cap@example.com'])->assertStatus(422)->assertJsonPath('type', 'captcha-failed');
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['secret'] === '2x0000000000000000000000000000000AA' && $r['response'] === 'bad' && $r['remoteip'] === '127.0.0.1');

    // Cloudflare unreachable (tried twice): refused.
    askForSandbox(['email' => 'cap@example.com', 'cf_turnstile_response' => 'slow'])->assertStatus(422)->assertJsonPath('type', 'captcha-failed');
    Http::assertSentCount(3);

    // From another site's widget: refused.
    askForSandbox(['email' => 'cap@example.com', 'cf_turnstile_response' => 'ok'])->assertStatus(422);

    expect(SandboxEmailClaim::query()->count())->toBe(0);
    askForSandbox(['email' => 'cap@example.com', 'cf_turnstile_response' => 'ok'])->assertAccepted();
    expect(SandboxEmailClaim::query()->count())->toBe(1);
});

it('lets the address ask again when its email could not be sent, and closes the sandbox nobody was told about', function () {
    $academy = sandbox();
    askForSandbox(['email' => 'bounce@example.com'])->assertAccepted();
    $job = Queue::pushed(DeliverSandbox::class)->first();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP down'));
    expect(fn () => app()->call([$job, 'handle']))->toThrow(RuntimeException::class);
    // Tried again: the same sandbox (not a second one).
    expect(fn () => app()->call([$job, 'handle']))->toThrow(RuntimeException::class)
        ->and(Academy::query()->whereNotNull('sandbox_claimed_at')->count())->toBe(1);

    $job->failed(new RuntimeException('SMTP down'));
    expect(SandboxEmailClaim::query()->count())->toBe(0)
        ->and($academy->refresh()->toTenantRef()->sandboxClosed())->toBeTrue()
        ->and(json_encode($academy->sandbox_credentials))->not->toContain('password');
    $this->artisan('platform:sandbox-sweep')->assertSuccessful();
    expect(Academy::query()->find($academy->id))->toBeNull();

    Mail::swap(new MailFake(new MailManager(app())));
    sandbox();
    askForSandbox(['email' => 'bounce@example.com'], '10.0.0.4')->assertAccepted();
});

it('releases a request whose queued work was lost, on the hourly sweep', function () {
    askForSandbox(['email' => 'lost@example.com'])->assertAccepted();
    $this->travel(31)->minutes();
    $this->artisan('platform:sandbox-sweep')->expectsOutputToContain('released 1')->assertSuccessful();
    expect(SandboxEmailClaim::query()->count())->toBe(0);
});

it('sends the email as the platform: the sandbox\'s own mail block lets it through and still drops the rest', function () {
    config(['mail.default' => 'array']);
    Mail::swap(new MailManager(app())); // the real mailer (array transport), so MessageSending's listeners run
    $academy = sandbox();
    askForSandbox(['email' => 'real@example.com'])->assertAccepted();
    deliverQueued();
    $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]->getOriginalMessage()->getTo()[0]->getAddress())->toBe('real@example.com')
        ->and($messages[0]->getOriginalMessage()->getHtmlBody())->toContain('owner@')
        ->and($messages[0]->getOriginalMessage()->getTextBody())->toContain('#try&t=');

    // Mail written inside the sandbox academy goes nowhere.
    app(TenantContext::class)->run($academy->refresh()->toTenantRef(), fn () => Mail::raw('hello', fn ($m) => $m->to('someone@example.com')));
    expect(Mail::mailer('array')->getSymfonyTransport()->messages())->toHaveCount(1);
});

it('refuses past the address\'s hourly limit, past the live cap, a filled hidden field, and while it is off', function () {
    sandbox();
    sandbox();
    sandbox();

    config(['sandbox.per_ip_per_hour' => 1]);
    askForSandbox()->assertAccepted();
    askForSandbox()->assertStatus(429)->assertJsonPath('type', 'too-many-requests');
    deliverQueued();
    askForSandbox([], '10.0.0.9')->assertAccepted();

    // Room for two: one handed out and one on its way fill it. The refused address is not used up.
    config(['sandbox.max_live' => 2]);
    askForSandbox(['email' => 'later@example.com'], '10.0.0.10')->assertStatus(503)->assertJsonPath('type', 'sandbox-full');
    expect(SandboxEmailClaim::query()->count())->toBe(2);
    config(['sandbox.max_live' => 3]);
    askForSandbox(['email' => 'later@example.com'], '10.0.0.10')->assertAccepted();

    config(['sandbox.max_live' => 50]);
    askForSandbox(['website' => 'http://spam.example'], '10.0.0.11')->assertStatus(422);

    config(['sandbox.enabled' => false]);
    askForSandbox([], '10.0.0.12')->assertStatus(503)->assertJsonPath('type', 'sandbox-off');
    expect(app(Sandboxes::class)->pooled())->toBe(2);
});

it('lets only the landing page\'s origins call it from a browser', function () {
    $this->call('OPTIONS', '/api/v1/public/sandbox', [], [], [], ['HTTP_ORIGIN' => 'https://landing.test', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'])
        ->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', 'https://landing.test');
    $this->call('OPTIONS', '/api/v1/public/sandbox', [], [], [], ['HTTP_ORIGIN' => 'https://evil.test', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'])
        ->assertForbidden()
        ->assertHeaderMissing('Access-Control-Allow-Origin');

    sandbox();
    $this->withHeader('Origin', 'https://landing.test')->postJson('/api/v1/public/sandbox', ['name' => 'Sara', 'email' => 'sara@example.com'])
        ->assertAccepted()->assertHeader('Access-Control-Allow-Origin', 'https://landing.test');
    $this->call('OPTIONS', '/api/v1/public/sandbox/show', [], [], [], ['HTTP_ORIGIN' => 'https://landing.test', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'])
        ->assertNoContent();
});

it('keeps a sandbox for exactly 24 hours from the hand-out: signing in notes the visit but never extends it', function () {
    $academy = sandbox();
    handOut();
    $academy->refresh();
    $handedOut = $academy->sandbox_claimed_at;
    $back = now()->subHours(3)->startOfSecond();
    Academy::query()->whereKey($academy->id)->update(['sandbox_last_access_at' => $back]);
    $host = "http://{$academy->slug}.lms.test";

    // Signed out: the sign-in page shows, nothing is noted.
    $this->get("{$host}/admin/login")->assertOk()->assertSee('حساب تجريبي');
    expect($academy->refresh()->sandbox_last_access_at->equalTo($back))->toBeTrue();

    $owner = app(TenantContext::class)->run($academy->toTenantRef(), fn () => User::query()->where('email', 'like', 'owner@%')->firstOrFail());
    $this->actingAs($owner, 'web')->get("{$host}/admin")->assertOk();
    $academy->refresh();
    expect($academy->sandbox_last_access_at->greaterThan($back))->toBeTrue()
        ->and($academy->sandbox_claimed_at->equalTo($handedOut))->toBeTrue()
        ->and($academy->toTenantRef()->sandboxExpiresAt->equalTo($handedOut->addHours(24)))->toBeTrue();

    // 23 hours later, used all along: still the same end; at 24 hours it closes.
    $this->travel(23)->hours();
    Academy::query()->whereKey($academy->id)->update(['sandbox_last_access_at' => now()]);
    expect($academy->refresh()->toTenantRef()->sandboxClosed())->toBeFalse();
    $this->travel(61)->minutes();
    expect($academy->refresh()->toTenantRef()->sandboxClosed())->toBeTrue();
    $this->get("{$host}/admin")->assertStatus(410);
});

it('closes a sandbox 24 hours after the hand-out: no page, no sign-in, no API, no one-click link, with the way to a new one', function () {
    $academy = sandbox();
    $got = handOut();
    $link = enterAs($got['token'], 'owner')->assertOk()->json('url');
    Academy::query()->whereKey($academy->id)->update(['sandbox_claimed_at' => now()->subHours(25)]);
    $host = "http://{$academy->slug}.lms.test";

    $this->get("{$host}/admin/login", ['Accept-Language' => 'en'])->assertStatus(410)
        ->assertSee('This demo account has expired')->assertSee('https://landing.test');
    $this->get("{$host}/admin/login", ['Accept-Language' => 'ar'])->assertStatus(410)->assertSee('انتهت مدة الحساب التجريبي');
    $this->get($link)->assertStatus(410);
    enterAs($got['token'], 'owner')->assertStatus(410);
    $this->postJson('/api/v1/public/sandbox/show', ['token' => $got['token']])->assertStatus(410);
    $this->withHeaders(['X-Academy' => $academy->slug, 'Accept-Language' => 'en'])
        ->postJson('/api/v1/auth/login', ['login' => $got['mail']->roles[0]['email'], 'password' => $got['mail']->roles[0]['password'], 'device_name' => 'pest'])
        ->assertStatus(410)
        ->assertJsonPath('type', 'sandbox-expired')
        ->assertJsonPath('landing_url', 'https://landing.test');

    // A sandbox still in the pool (never handed out) opens nothing either.
    $pooled = sandbox();
    $this->get("http://{$pooled->slug}.lms.test/admin/login")->assertStatus(410);
});

it('removes expired sandboxes whole, every hour, and never a live one or a real academy', function () {
    $expired = sandbox();
    $live = sandbox();
    handOut();
    handOut([], '10.0.0.2');
    Academy::query()->whereKey($expired->id)->update(['sandbox_claimed_at' => now()->subHours(25)]);
    $real = $this->createAcademy(['slug' => 'real']);
    $this->actAsTenant($real);
    User::factory()->withRole(Role::Owner)->create(['email' => 'owner@real.test']);
    $this->clearTenant();
    Storage::disk('local')->put("academies/{$expired->id}/note.txt", 'x');
    Storage::disk('public')->put("site/{$expired->id}/a.png", 'x');

    $count = fn (string $id) => (int) DB::connection('pgsql_platform')->table('users')->where('academy_id', $id)->count();
    $audit = fn (string $id) => (int) DB::connection('pgsql_platform')->table('audit_logs')->where('academy_id', $id)->count();
    app(TenantContext::class)->run($expired->toTenantRef(), fn () => app(AuditTrail::class)->record('sandbox.test', 'user', null, []));
    expect($count($expired->id))->toBe(6)->and($audit($expired->id))->toBeGreaterThan(0);

    $this->artisan('platform:sandbox-sweep')->expectsOutputToContain('removed 1')->assertSuccessful();

    expect(Academy::query()->find($expired->id))->toBeNull()
        ->and($count($expired->id))->toBe(0)
        ->and($audit($expired->id))->toBe(0)
        ->and(DB::connection('pgsql_platform')->table('academy_domains')->where('academy_id', $expired->id)->exists())->toBeFalse()
        ->and(Storage::disk('local')->exists("academies/{$expired->id}/note.txt"))->toBeFalse()
        ->and(Storage::disk('public')->exists("site/{$expired->id}/a.png"))->toBeFalse()
        ->and($count($live->id))->toBe(6)
        ->and($count($real->id))->toBe(1);

    expect(fn () => app(Sandboxes::class)->purge($real->id))->toThrow(RuntimeException::class);
    expect(Academy::query()->find($real->id))->not->toBeNull();
});

it('keeps everything inside a sandbox: no mail, WhatsApp or texts out, the demo gateway only, no paid video, no AI model', function () {
    $academy = sandbox();
    Mail::fake();
    app(TenantContext::class)->run($academy->toTenantRef(), function () {
        $channels = app(ChannelManager::class);
        expect($channels->whatsapp())->toBeInstanceOf(LogWhatsAppGateway::class)
            ->and(get_class($channels->sms()))->toContain('Log');

        $gateways = app(GatewayManager::class);
        $stripe = new GatewayAccount(['gateway' => 'stripe']);
        expect($gateways->for($stripe))->toBeInstanceOf(DemoGateway::class)
            ->and($gateways->gateways())->toBe(['demo'])
            ->and($gateways->connectAvailable())->toBeFalse()
            ->and(app(ProviderManager::class)->available())->toBe(['external'])
            ->and(PlatformAcademyAi::sandbox())->toBeTrue();

        Mail::raw('hello', fn ($m) => $m->to('someone@example.com'));
    });
    // Laravel's fake does not fire MessageSending; the listener is what drops it.
    expect((new SandboxOutbound(app(TenantContext::class)))->handle(
        new MessageSending(new Email)
    ))->toBeNull();
    app(TenantContext::class)->run($academy->toTenantRef(), fn () => expect((new SandboxOutbound(app(TenantContext::class)))->handle(
        new MessageSending(new Email)
    ))->toBeFalse());

    // A real academy keeps its own choices.
    $real = $this->createAcademy(['slug' => 'real']);
    app(TenantContext::class)->run($real, fn () => expect(app(GatewayManager::class)->gateways())->toContain('stripe'));
});

it('refuses the sandbox accounts\' steps in a real academy', function () {
    $real = $this->createAcademy(['slug' => 'real']);
    app(TenantContext::class)->run($real, function () {
        expect(fn () => app(SandboxAccounts::class)->adopt('x.sandbox.test'))->toThrow(RuntimeException::class)
            ->and(fn () => app(SandboxAccounts::class)->setPassword('a@b.test', 'x'))->toThrow(RuntimeException::class);
    });
});

function enterAs(string $token, string $role)
{
    return test()->postJson('/api/v1/public/sandbox/enter', ['token' => $token, 'role' => $role]);
}

it('gives the visitor holding the access token a fresh one-click sign-in as each role, into its own panel', function () {
    $academy = sandbox();
    $token = handOut()['token'];
    $host = "http://{$academy->slug}.lms.test";

    foreach (['owner' => '/admin', 'scheduler' => '/admin', 'teacher' => '/teach', 'guardian' => '/my', 'student_kids' => '/my'] as $role => $panel) {
        $url = enterAs($token, $role)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('role', $role)->json('url');
        // Whoever the browser was signed in as before, it is now this role, on its own panel.
        $this->get($url)->assertRedirect($host.$panel);
        expect(auth('web')->user()?->email)->toStartWith(explode('@', SandboxRoles::ACCOUNTS[$role][0])[0].'@');
        // Its own panel opens (never the "wrong account" page).
        $this->followingRedirects()->get($host.$panel)->assertOk();
    }
});

it('refuses a wrong token, an unknown role, a sandbox whose time ran out, and a link into another academy', function () {
    $academy = sandbox();
    $other = sandbox();
    $token = handOut()['token'];
    $otherToken = handOut([], '10.0.0.3')['token'];

    enterAs(str_repeat('x', 48), 'owner')->assertNotFound()->assertJsonPath('type', 'sandbox-unknown');
    enterAs($token, 'superadmin')->assertStatus(422);
    $this->postJson('/api/v1/public/sandbox/enter', ['role' => 'owner'])->assertStatus(422);

    // A link made for one sandbox's user opens nothing on another sandbox's host: that academy has no such person.
    $url = enterAs($otherToken, 'owner')->assertOk()->json('url');
    $this->get(str_replace($other->slug, $academy->slug, $url))->assertNotFound();
    expect(auth('web')->check())->toBeFalse();

    Academy::query()->whereKey($academy->id)->update(['sandbox_claimed_at' => now()->subHours(25)]);
    enterAs($token, 'owner')->assertStatus(410)->assertJsonPath('type', 'sandbox-expired');
});

it('switches roles from inside a sandbox in one click, and shows no switcher anywhere else', function () {
    $academy = sandbox();
    $token = handOut()['token'];
    $host = "http://{$academy->slug}.lms.test";

    $this->get(enterAs($token, 'teacher')->json('url'));
    $page = $this->followingRedirects()->get($host.'/teach')->assertOk()->assertSee('lms-sandbox-roles', false)->getContent();
    preg_match_all('#<a href="([^"]+)"#', html_entity_decode($page), $m);
    $links = array_values(array_filter($m[1], fn ($u) => str_contains($u, '/sandbox/enter/')));
    expect($links)->toHaveCount(4); // the other four roles of the tiny demo

    // The guardian's link: straight into /my as the guardian.
    $guardian = collect($links)->first(fn ($u) => str_contains($u, app(TenantContext::class)->run($academy->toTenantRef(),
        fn () => (string) User::query()->where('email', 'like', 'hala.guardian@%')->value('id'))));
    $this->get($guardian)->assertRedirect($host.'/my');
    expect(auth('web')->user()?->email)->toStartWith('hala.guardian@');

    // The guardian opening the back office: the "wrong account" page offers the other roles directly.
    $this->get($host.'/admin')->assertForbidden()->assertSee('lms-sandbox-roles-page', false)->assertSee('/sandbox/enter/', false);

    // A real academy shows neither the band nor the switcher.
    $real = $this->createAcademy(['slug' => 'real']);
    $this->actAsTenant($real);
    $teacher = User::factory()->withRole(Role::Teacher)->create();
    $this->clearTenant();
    auth('web')->logout();
    $this->actingAs($teacher, 'web')->followingRedirects()->get('http://real.lms.test/teach')->assertOk()->assertDontSee('lms-sandbox-roles', false)->assertDontSee('lms-sandbox-band', false);
});

it('copies the template into each new sandbox in seconds: new ids, its own addresses and files, nothing pointing back', function () {
    $template = app(PrepareSandbox::class)->template();
    $tpl = Academy::query()->findOrFail($template->id);
    expect($tpl->sandbox_template_at)->not->toBeNull()
        ->and($tpl->sandbox_ready_at)->toBeNull()
        ->and(app(Sandboxes::class)->pooled())->toBe(0)
        ->and(app(Sandboxes::class)->template()?->academy->id)->toBe($tpl->id);

    // Something of the template's that names its own ids and slug: a file, and a row pointing at another row.
    $owner = app(TenantContext::class)->run($template, fn () => User::query()->where('email', "owner@{$tpl->slug}.sandbox.test")->firstOrFail());
    app(TenantContext::class)->run($template, fn () => app(AuditTrail::class)->record('sandbox.test', 'user', $owner->id, ['path' => "academies/{$tpl->id}/note.txt", 'who' => $owner->email]));
    Storage::disk('local')->put("academies/{$tpl->id}/note.txt", 'from the template');

    $academy = sandbox();

    expect($academy->id)->not->toBe($tpl->id)
        ->and($academy->sandbox_ready_at)->not->toBeNull()
        ->and($academy->name_en)->toBe($tpl->name_en)
        ->and(Storage::disk('local')->get("academies/{$academy->id}/note.txt"))->toBe('from the template');

    $users = fn (string $id) => DB::connection('pgsql_platform')->table('users')->where('academy_id', $id)->orderBy('email')->get();
    $copied = $users($academy->id);
    expect($copied)->toHaveCount($users($tpl->id)->count())
        ->and($copied->pluck('id')->intersect($users($tpl->id)->pluck('id')))->toBeEmpty()
        ->and($copied->pluck('email')->filter(fn ($e) => ! str_ends_with($e, "@{$academy->slug}.sandbox.test")))->toBeEmpty();

    $audit = DB::connection('pgsql_platform')->table('audit_logs')->where('academy_id', $academy->id)->where('action', 'sandbox.test')->first();
    $copiedOwner = $copied->firstWhere('email', "owner@{$academy->slug}.sandbox.test");
    expect($audit)->not->toBeNull()
        ->and($audit->subject_id)->toBe($copiedOwner->id)
        ->and((string) $audit->data)
        ->toContain($academy->id)->not->toContain($tpl->id)->not->toContain($tpl->slug);

    // Its address is its own; each role signs in with its own fresh password.
    expect(DB::connection('pgsql_platform')->table('academy_domains')->where('academy_id', $academy->id)->value('host'))->toStartWith($academy->slug.'.');
    $accounts = $academy->sandbox_credentials['accounts'];
    expect($accounts['owner']['user_id'])->toBe($copiedOwner->id)
        ->and(Hash::check($accounts['owner']['password'], $copiedOwner->password))->toBeTrue();

    // The template is never handed out, and stays while it is the newest.
    $mail = handOut()['mail'];
    expect($mail->appCode)->toBe($academy->slug);
    $this->artisan('platform:sandbox-sweep')->assertSuccessful();
    expect(Academy::query()->find($tpl->id))->not->toBeNull();
});

it('copies a fresh sandbox for the email at once when the pool is empty and there is a template', function () {
    app(PrepareSandbox::class)->template();
    expect(app(Sandboxes::class)->pooled())->toBe(0);

    $mail = handOut()['mail'];

    expect($mail->appCode)->toStartWith('try-')
        ->and(Academy::query()->where('slug', $mail->appCode)->value('sandbox_claimed_at'))->not->toBeNull();
});

it('makes the template again each day, drops the pool\'s copies of the old one, and removes the old template later', function () {
    $old = app(PrepareSandbox::class)->template();
    $visitors = sandbox();
    $pooled = sandbox();
    expect(handOut()['mail']->appCode)->toBe($visitors->slug);
    Academy::query()->whereKey($old->id)->update(['sandbox_template_at' => now()->subDay()]);
    Academy::query()->whereIn('id', [$visitors->id, $pooled->id])->update(['sandbox_ready_at' => now()->subDay()]);

    expect(RefillSandboxPool::templateDue(app(Sandboxes::class)))->toBeTrue();
    $new = app(PrepareSandbox::class)->template();
    expect(RefillSandboxPool::templateDue(app(Sandboxes::class)))->toBeFalse()
        ->and(app(Sandboxes::class)->discardOlderThanTemplate())->toBe(1)
        ->and(Academy::query()->find($pooled->id))->toBeNull()
        ->and(Academy::query()->find($visitors->id))->not->toBeNull();

    $this->artisan('platform:sandbox-sweep')->assertSuccessful();
    expect(Academy::query()->find($old->id))->toBeNull()
        ->and(Academy::query()->find($new->id))->not->toBeNull();
});
