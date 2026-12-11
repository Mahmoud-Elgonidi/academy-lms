<?php

namespace Modules\Sandbox\Actions;

use Illuminate\Support\Facades\Mail;
use Modules\Identity\Contracts\SandboxAccounts;
use Modules\Platform\Contracts\DTOs\SandboxClaim;
use Modules\Platform\Contracts\Sandboxes;
use Modules\Platform\Contracts\TenantDirectory;
use Modules\Sandbox\Jobs\RefillSandboxPool;
use Modules\Sandbox\Mail\SandboxReadyMail;
use Modules\Sandbox\Support\SandboxRoles;
use Modules\SharedKernel\Tenancy\TenantContext;
use RuntimeException;

/**
 * The queued half of "Try it yourself" (DeliverSandbox; docs/architecture/02,
 * section 30): a ready sandbox from the pool is handed out for the request
 * (or one copied from the template on the spot, seconds), and its way in goes
 * to the visitor's address: one email with every role's sign-in and password,
 * and one-click links to the landing page that carry the access token in the
 * fragment (never sent to any server). The email is the platform's own and
 * leaves with no academy as the current one, so the sandbox's mail block
 * (SandboxOutbound) does not take it. Safe to run again: a sent request is
 * left alone, and one whose email did not leave keeps its sandbox and gets a
 * new token.
 */
final class SendSandbox
{
    public function __construct(
        private readonly Sandboxes $sandboxes,
        private readonly SandboxAccounts $accounts,
        private readonly TenantDirectory $directory,
        private readonly TenantContext $tenants,
    ) {}

    public function handle(string $requestId): void
    {
        $request = $this->sandboxes->request($requestId);
        if ($request === null || $request->sent) {
            return;
        }

        $claim = $this->sandboxes->claim($requestId);
        if ($claim === null && $this->sandboxes->template() !== null) {
            // The pool ran dry: a copy of the template takes seconds.
            app(PrepareSandbox::class)->handle();
            $claim = $this->sandboxes->claim($requestId);
        }
        RefillSandboxPool::dispatch();
        if ($claim === null) {
            throw new RuntimeException('No sandbox is ready yet; the pool is being filled.');
        }

        $contact = $request->contact;
        $mail = $this->mail($claim, (string) ($contact['name'] ?? ''), ($contact['lang'] ?? 'ar') === 'en' ? 'en' : 'ar');

        // The platform's own email: no academy is the current one while it leaves.
        if ($this->tenants->inSandbox()) {
            throw new RuntimeException('The sandbox email is sent outside any academy.');
        }
        Mail::to((string) $contact['email'], (string) ($contact['name'] ?? '') ?: null)->send($mail);

        $this->sandboxes->delivered($requestId);
    }

    /** The email for this sandbox: every role with its person, sign-in and one-click link. */
    public function mail(SandboxClaim $claim, string $name, string $lang): SandboxReadyMail
    {
        $academy = $claim->academy;
        $base = $this->directory->baseUrl($academy);
        $all = (array) ($claim->credentials['accounts'] ?? []);
        $names = $this->tenants->run($academy, fn () => $this->accounts->names(array_values(array_map(fn (array $a) => (string) $a['user_id'], $all))));
        $landing = self::landing($lang);
        $fragment = '#try&t='.rawurlencode($claim->accessToken);

        $roles = [];
        foreach (array_keys(SandboxRoles::ACCOUNTS) as $role) {
            $account = $all[$role] ?? null;
            if ($account === null) {
                continue;
            }
            $panel = SandboxRoles::ACCOUNTS[$role][1];
            $roles[] = [
                'role' => $role,
                'person' => (string) ($names[$account['user_id']] ?? ''),
                'email' => (string) $account['email'],
                'password' => (string) ($account['password'] ?? ''),
                'sign_in_url' => $base.SandboxRoles::PANEL_PATHS[$panel].'/login',
                'enter_url' => $landing.$fragment.'&role='.$role,
            ];
        }

        return new SandboxReadyMail(
            lang: $lang,
            name: $name,
            academy: $lang === 'en' ? $academy->nameEn : $academy->nameAr,
            academyUrl: $base,
            appCode: $academy->slug,
            expiresAt: $claim->expiresAt,
            openUrl: $landing.$fragment,
            demoUrl: $landing.'#demo',
            roles: $roles,
        );
    }

    /** The landing page in the visitor's language ("…/?lang=en"), where the links land. */
    private static function landing(string $lang): string
    {
        $url = rtrim((string) config('sandbox.landing_url'), '/');

        return ($url === '' ? (string) config('app.url') : $url).'/?lang='.$lang;
    }
}
