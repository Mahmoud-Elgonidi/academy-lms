<?php

namespace Modules\Sandbox\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Sandbox\Actions\EnterSandbox;
use Modules\Sandbox\Actions\HandOutSandbox;
use Modules\Sandbox\Support\SandboxRoles;

/** The public sandbox's one door (docs/architecture/02, section 30): no sign-in, no academy. */
final class SandboxController
{
    /**
     * Make me a sandbox.
     *
     * Hands out a copy of the demo academy for SANDBOX_TTL_HOURS from the last sign-in: its address, the
     * sign-ins of each role with their own passwords, the panels and a signed link that signs the owner in.
     * The passwords are shown once; the access token in the answer asks later for one-click sign-ins (enter).
     */
    public function store(Request $request, HandOutSandbox $handOut): JsonResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'lang' => ['nullable', 'in:ar,en'],
            // Hidden on the page: a person leaves it empty.
            'website' => ['nullable', 'string', 'max:200'],
        ]);
        if (filled($data['website'] ?? null)) {
            throw ValidationException::withMessages(['website' => __('sandbox::sandbox.refused')]);
        }

        $sandbox = $handOut->handle([
            'name' => trim((string) ($data['name'] ?? '')),
            'email' => trim((string) ($data['email'] ?? '')),
            'lang' => (string) ($data['lang'] ?? 'ar'),
        ], (string) $request->ip());

        return response()->json($sandbox, 201)->header('Cache-Control', 'no-store');
    }

    /**
     * Sign in as a role.
     *
     * With the access token handed out with the sandbox: a link, good for a few minutes, that signs the
     * browser out of whoever it was and in as this role of the sandbox, opening the role's own panel.
     */
    public function enter(Request $request, EnterSandbox $enter): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'min:32', 'max:128'],
            'role' => ['required', 'string', 'in:'.implode(',', array_keys(SandboxRoles::ACCOUNTS))],
        ]);

        return response()->json($enter->handle($data['token'], $data['role']))->header('Cache-Control', 'no-store');
    }
}
