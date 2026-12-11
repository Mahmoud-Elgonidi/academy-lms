<?php

namespace Modules\Sandbox\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Sandbox\Actions\DescribeSandbox;
use Modules\Sandbox\Actions\EnterSandbox;
use Modules\Sandbox\Actions\HandOutSandbox;
use Modules\Sandbox\Support\SandboxRoles;
use Modules\Sandbox\Support\Turnstile;
use Modules\SharedKernel\Http\ProblemException;

/** The public sandbox's one door (docs/architecture/02, section 30): no sign-in, no academy. */
final class SandboxController
{
    /**
     * Send me a sandbox.
     *
     * Checks the Turnstile answer, then takes the visitor's name and email address: a copy of the demo
     * academy goes to that address alone (one per address, ever), with every role's sign-in and one-click
     * links. The answer says only where it went (masked) and how soon: no password, token or link.
     */
    public function store(Request $request, HandOutSandbox $handOut, Turnstile $turnstile): JsonResponse
    {
        // Before anything else: a failed check uses up neither the address nor this address's hourly count.
        if (! $turnstile->passes($request->string('cf_turnstile_response')->toString() ?: null, (string) $request->ip())) {
            throw new ProblemException(422, 'captcha-failed');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'max:190', config('sandbox.check_mail_domain', true) ? 'email:rfc,dns' : 'email:rfc'],
            'lang' => ['nullable', 'in:ar,en'],
            // Hidden on the page: a person leaves it empty.
            'website' => ['nullable', 'string', 'max:200'],
            'cf_turnstile_response' => ['nullable', 'string', 'max:2048'],
        ], [
            'name.required' => __('sandbox::sandbox.errors.name'),
            'name.min' => __('sandbox::sandbox.errors.name'),
            'email.required' => __('sandbox::sandbox.errors.email_required'),
            'email.email' => __('sandbox::sandbox.errors.email'),
            'email.max' => __('sandbox::sandbox.errors.email'),
        ]);
        if (filled($data['website'] ?? null)) {
            throw ValidationException::withMessages(['website' => __('sandbox::sandbox.refused')]);
        }

        $answer = $handOut->handle([
            'name' => trim((string) $data['name']),
            'email' => trim((string) $data['email']),
            'lang' => (string) ($data['lang'] ?? 'ar'),
        ], (string) $request->ip());

        return response()->json($answer, 202)->header('Cache-Control', 'no-store');
    }

    /**
     * What my sandbox is.
     *
     * With the access token from the sandbox's email: the academy, its fixed end, and each role's person
     * and sign-in address (never a password).
     */
    public function show(Request $request, DescribeSandbox $describe): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'min:32', 'max:128']]);

        return response()->json($describe->handle($data['token']))->header('Cache-Control', 'no-store');
    }

    /**
     * Sign in as a role.
     *
     * With the access token from the sandbox's email: a link, good for a few minutes, that signs the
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
