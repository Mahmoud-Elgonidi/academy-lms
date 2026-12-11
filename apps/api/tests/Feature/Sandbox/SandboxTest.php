<?php

use Carbon\CarbonImmutable;
use Database\Seeders\DemoAcademySeeder;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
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
use Modules\Sandbox\Actions\PrepareSandbox;
use Modules\Sandbox\Jobs\RefillSandboxPool;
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
    ]);
    app()->bind(DemoAcademySeeder::class, TinyDemoSeeder::class);
    Queue::fake();
    RateLimiter::clear('sandbox:'.sha1('127.0.0.1'));
});

function sandbox(): Academy
{
    $academy = app(PrepareSandbox::class)->handle();

    return Academy::query()->findOrFail($academy->id);
}

function askForSandbox(array $body = [], string $ip = '127.0.0.1')
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/v1/public/sandbox', $body + ['lang' => 'en']);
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

it('hands a ready sandbox out once, with every role\'s sign-in and a link that signs the owner in', function () {
    $academy = sandbox();

    $answer = askForSandbox(['name' => 'Sara', 'email' => 'sara@example.com'])
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('academy.slug', $academy->slug)
        ->assertJsonPath('academy.url', "http://{$academy->slug}.lms.test")
        ->assertJsonPath('ttl_hours', 24)
        ->assertJsonPath('panels.teach', "http://{$academy->slug}.lms.test/teach")
        ->assertJsonPath('panels.portal', "http://{$academy->slug}.lms.test/en")
        ->assertJsonPath('accounts.0.role', 'owner')
        ->assertJsonPath('accounts.0.sign_in_url', "http://{$academy->slug}.lms.test/admin/login")
        ->json();

    $academy->refresh();
    expect($academy->sandbox_claimed_at)->not->toBeNull()
        ->and(json_encode($academy->sandbox_credentials))->not->toContain('password')
        ->and($academy->sandbox_credentials['accounts']['owner']['email'])->toBe("owner@{$academy->slug}.sandbox.test")
        ->and($answer['access_token'])->toHaveLength(48)
        ->and($academy->sandbox_access_hash)->toBe(hash('sha256', $answer['access_token']))
        ->and($academy->sandbox_contact)->toBe(['name' => 'Sara', 'email' => 'sara@example.com', 'lang' => 'en'])
        ->and(CarbonImmutable::parse($answer['expires_at'])->diffInHours(now()->addDay()))->toBeLessThan(1);
    Queue::assertPushed(RefillSandboxPool::class);

    // Nothing left: the next visitor waits while the pool fills.
    askForSandbox()->assertStatus(503)->assertJsonPath('type', 'sandbox-preparing')->assertJsonPath('retry_after', 30);

    // The one-click link signs the owner in on the academy's host and opens the back office.
    $this->get($answer['enter_url'])->assertRedirect("http://{$academy->slug}.lms.test/admin");
    expect(auth('web')->user()?->email)->toBe("owner@{$academy->slug}.sandbox.test");

    // A link with its signature changed opens nothing.
    $this->get(preg_replace('/signature=\w+/', 'signature='.str_repeat('0', 64), $answer['enter_url']))->assertForbidden();
});

it('refuses past the address\'s hourly limit, past the live cap, a filled hidden field, and while it is off', function () {
    sandbox();
    sandbox();
    sandbox();

    config(['sandbox.per_ip_per_hour' => 1]);
    askForSandbox()->assertCreated();
    askForSandbox()->assertStatus(429)->assertJsonPath('type', 'too-many-requests');
    askForSandbox([], '10.0.0.9')->assertCreated();

    config(['sandbox.max_live' => 2]);
    askForSandbox([], '10.0.0.10')->assertStatus(503)->assertJsonPath('type', 'sandbox-full');

    config(['sandbox.max_live' => 50]);
    askForSandbox(['website' => 'http://spam.example'], '10.0.0.11')->assertStatus(422);

    config(['sandbox.enabled' => false]);
    askForSandbox([], '10.0.0.12')->assertStatus(503)->assertJsonPath('type', 'sandbox-off');
    expect(app(Sandboxes::class)->pooled())->toBe(1);
});

it('lets only the landing page\'s origins call it from a browser', function () {
    $this->call('OPTIONS', '/api/v1/public/sandbox', [], [], [], ['HTTP_ORIGIN' => 'https://landing.test', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'])
        ->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', 'https://landing.test');
    $this->call('OPTIONS', '/api/v1/public/sandbox', [], [], [], ['HTTP_ORIGIN' => 'https://evil.test', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'])
        ->assertForbidden()
        ->assertHeaderMissing('Access-Control-Allow-Origin');

    sandbox();
    $this->withHeader('Origin', 'https://landing.test')->postJson('/api/v1/public/sandbox', [])
        ->assertCreated()->assertHeader('Access-Control-Allow-Origin', 'https://landing.test');
});

it('starts a sandbox\'s 24 hours again on each signed-in request, at most once a minute, and not for a visitor signed out', function () {
    $academy = sandbox();
    askForSandbox()->assertCreated();
    $back = now()->subHours(3)->startOfSecond();
    Academy::query()->whereKey($academy->id)->update(['sandbox_last_access_at' => $back]);
    $host = "http://{$academy->slug}.lms.test";

    // Signed out: the sign-in page shows, the clock does not move.
    $this->get("{$host}/admin/login")->assertOk()->assertSee('حساب تجريبي');
    expect($academy->refresh()->sandbox_last_access_at->equalTo($back))->toBeTrue();

    $owner = app(TenantContext::class)->run($academy->toTenantRef(), fn () => User::query()->where('email', 'like', 'owner@%')->firstOrFail());
    $this->actingAs($owner, 'web')->get("{$host}/admin")->assertOk();
    $touched = $academy->refresh()->sandbox_last_access_at;
    expect($touched->greaterThan($back))->toBeTrue();

    // Within the minute: no second write.
    Academy::query()->whereKey($academy->id)->update(['sandbox_last_access_at' => $back]);
    $this->actingAs($owner, 'web')->get("{$host}/admin")->assertOk();
    expect($academy->refresh()->sandbox_last_access_at->equalTo($back))->toBeTrue();
});

it('closes a sandbox idle for 24 hours: no page, no sign-in, no API, no one-click link, with the way to a new one', function () {
    $academy = sandbox();
    $answer = askForSandbox()->assertCreated()->json();
    Academy::query()->whereKey($academy->id)->update(['sandbox_last_access_at' => now()->subHours(25)]);
    $host = "http://{$academy->slug}.lms.test";

    $this->get("{$host}/admin/login", ['Accept-Language' => 'en'])->assertStatus(410)
        ->assertSee('This demo account has expired')->assertSee('https://landing.test');
    $this->get("{$host}/admin/login", ['Accept-Language' => 'ar'])->assertStatus(410)->assertSee('انتهت مدة الحساب التجريبي');
    $this->get($answer['enter_url'])->assertStatus(410);
    $this->withHeaders(['X-Academy' => $academy->slug, 'Accept-Language' => 'en'])
        ->postJson('/api/v1/auth/login', ['login' => $answer['accounts'][0]['email'], 'password' => $answer['accounts'][0]['password'], 'device_name' => 'pest'])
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
    askForSandbox()->assertCreated();
    askForSandbox([], '10.0.0.2')->assertCreated();
    Academy::query()->whereKey($expired->id)->update(['sandbox_last_access_at' => now()->subHours(25)]);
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
    $token = askForSandbox()->assertCreated()->json('access_token');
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
    $token = askForSandbox()->assertCreated()->json('access_token');
    $otherToken = askForSandbox([], '10.0.0.3')->assertCreated()->json('access_token');

    enterAs(str_repeat('x', 48), 'owner')->assertNotFound()->assertJsonPath('type', 'sandbox-unknown');
    enterAs($token, 'superadmin')->assertStatus(422);
    $this->postJson('/api/v1/public/sandbox/enter', ['role' => 'owner'])->assertStatus(422);

    // A link made for one sandbox's user opens nothing on another sandbox's host: that academy has no such person.
    $url = enterAs($otherToken, 'owner')->assertOk()->json('url');
    $this->get(str_replace($other->slug, $academy->slug, $url))->assertNotFound();
    expect(auth('web')->check())->toBeFalse();

    Academy::query()->whereKey($academy->id)->update(['sandbox_last_access_at' => now()->subHours(25)]);
    enterAs($token, 'owner')->assertStatus(410)->assertJsonPath('type', 'sandbox-expired');
});

it('switches roles from inside a sandbox in one click, and shows no switcher anywhere else', function () {
    $academy = sandbox();
    $token = askForSandbox()->assertCreated()->json('access_token');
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
    askForSandbox()->assertCreated()->assertJsonPath('academy.slug', $academy->slug);
    $this->artisan('platform:sandbox-sweep')->assertSuccessful();
    expect(Academy::query()->find($tpl->id))->not->toBeNull();
});

it('hands out a fresh copy at once when the pool is empty and there is a template', function () {
    app(PrepareSandbox::class)->template();
    expect(app(Sandboxes::class)->pooled())->toBe(0);

    $answer = askForSandbox()->assertCreated()->json();

    expect($answer['academy']['slug'])->toStartWith('try-')
        ->and(Academy::query()->where('slug', $answer['academy']['slug'])->value('sandbox_claimed_at'))->not->toBeNull();
});

it('makes the template again each day, drops the pool\'s copies of the old one, and removes the old template later', function () {
    $old = app(PrepareSandbox::class)->template();
    $visitors = sandbox();
    $pooled = sandbox();
    askForSandbox()->assertCreated()->assertJsonPath('academy.slug', $visitors->slug);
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
