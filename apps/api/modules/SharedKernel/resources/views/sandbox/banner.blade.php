{{-- The band on every academy panel (and its sign-in) while the academy is a visitor's sandbox: what it is and when it ends. --}}
@php($tenant = app(\Modules\SharedKernel\Tenancy\TenantContext::class)->current())
@if ($tenant?->sandbox)
    <div class="lms-sandbox-band" role="status">
        <strong>{{ __('shared::sandbox.banner') }}</strong>
        @if ($tenant->sandboxExpiresAt)
            @php($ends = $tenant->sandboxExpiresAt->setTimezone(app(\Modules\SharedKernel\Time\ViewerTimezone::class)->effective())->locale(app()->getLocale()))
            <span>· {{ __('shared::sandbox.until', ['time' => $ends->translatedFormat(\Modules\SharedKernel\Time\Clock::pattern(app()->getLocale() === 'ar' ? 'l j F، H:i' : 'l j F, H:i')), 'left' => $ends->diffForHumans()]) }}</span>
        @endif
        {{-- The role switcher, when the Sandbox module is installed. --}}
        @includeIf('sandbox::switcher', ['style' => 'band'])
    </div>
    <style>
        .lms-sandbox-band { position: relative; z-index: 40; display: flex; flex-wrap: wrap; gap: .25rem .5rem; justify-content: center; align-items: center;
            padding: .45rem 1rem; font-size: .85rem; line-height: 1.4; text-align: center;
            background: var(--warning-50, #fffbeb); color: var(--warning-800, #92400e); border-bottom: 1px solid var(--warning-200, #fde68a); }
        .lms-sandbox-roles { position: relative; margin-inline-start: .5rem; }
        .lms-sandbox-roles summary { cursor: pointer; list-style: none; padding: .1rem .55rem; border: 1px solid currentColor; border-radius: .4rem; font-size: .8rem; }
        .lms-sandbox-roles summary::-webkit-details-marker { display: none; }
        .lms-sandbox-roles nav { position: absolute; inset-inline-start: 0; top: calc(100% + .3rem); z-index: 60; min-width: 16rem; display: grid; padding: .3rem;
            background: #fff; color: #1c1917; border: 1px solid #e7e5e4; border-radius: .6rem; box-shadow: 0 10px 30px rgb(0 0 0 / .15); text-align: start; }
        .lms-sandbox-roles nav a, .lms-sandbox-roles nav span { padding: .4rem .6rem; border-radius: .4rem; font-size: .85rem; color: inherit; text-decoration: none; }
        .lms-sandbox-roles nav a:hover { background: #f5f5f4; }
        .lms-sandbox-roles nav span { font-weight: 700; color: #0d735e; }
        .dark .lms-sandbox-band { background: color-mix(in oklab, var(--warning-500, #f59e0b) 18%, transparent); color: var(--warning-200, #fde68a); border-color: color-mix(in oklab, var(--warning-500, #f59e0b) 35%, transparent); }
    </style>
@endif
