<?php

namespace Modules\Identity\Sandbox;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Modules\Identity\Contracts\IdentityApi;
use Modules\Identity\Contracts\SandboxAccounts;
use Modules\Identity\Models\IdentitySettings;
use Modules\Identity\Models\User;
use Modules\Platform\Contracts\TenantDirectory;
use Modules\SharedKernel\Tenancy\TenantContext;
use Modules\SharedKernel\Tenancy\TenantRef;
use RuntimeException;

final class SandboxAccountsService implements SandboxAccounts
{
    public function __construct(
        private readonly TenantContext $tenants,
        private readonly TenantDirectory $directory,
        private readonly IdentityApi $identity,
    ) {}

    public function adopt(string $domain): int
    {
        $this->sandbox();
        $domain = strtolower(trim($domain));
        if (preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)*\.test$/', $domain) !== 1) {
            throw new RuntimeException('A sandbox\'s addresses stay on .test.');
        }

        // Rows only (no model events): the seeded people are renamed, nothing is announced.
        $renamed = DB::table('users')->where('email', 'like', '%@demo.test')
            ->update(['email' => DB::raw("replace(email, '@demo.test', '@".$domain."')")]);

        IdentitySettings::query()->updateOrCreate([], ['require_two_factor' => false]);

        return $renamed;
    }

    public function setPassword(string $email, #[\SensitiveParameter] string $password): ?string
    {
        $this->sandbox();
        $user = User::query()->where('email', $email)->first();
        if ($user === null) {
            return null;
        }
        // Ten rounds, not the app's twelve: a sandbox's passwords are random (about 62 bits) and live a day,
        // and ten of them are made for each sandbox while the pool is filled (about four seconds saved).
        DB::table('users')->where('id', $user->id)->update(['password' => Hash::make($password, ['rounds' => 10])]);
        $this->identity->endSessions((string) $user->id);

        return (string) $user->id;
    }

    public function names(array $userIds): array
    {
        $this->sandbox();

        return User::query()->whereIn('id', array_values(array_filter($userIds, fn ($id) => Str::isUuid($id))))
            ->pluck('name', 'id')->map(fn ($name) => (string) $name)->all();
    }

    public function current(): ?string
    {
        $id = Auth::guard('web')->id();

        return $id === null ? null : (string) $id;
    }

    public function signInUrl(string $userId, CarbonImmutable $until): string
    {
        $academy = $this->sandbox();
        $path = URL::temporarySignedRoute('identity.sandbox.enter', $until, ['user' => $userId], absolute: false);

        return $this->directory->baseUrl($academy).$path;
    }

    private function sandbox(): TenantRef
    {
        $academy = $this->tenants->require();
        if (! $academy->sandbox) {
            throw new RuntimeException('Only a sandbox academy\'s accounts are handled here.');
        }

        return $academy;
    }
}
