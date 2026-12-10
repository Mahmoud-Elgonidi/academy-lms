<?php

namespace App\Providers\Filament;

use App\Filament\Academy\StartHere;
use App\Http\Middleware\AuthenticateForPanel;
use App\Http\Middleware\OpenFirstAllowedScreen;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SetPanelLocale;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Modules\Announcements\Filament\AnnouncementsPlugin;
use Modules\Billing\Filament\BillingPlugin;
use Modules\Catalog\Filament\CatalogPlugin;
use Modules\Classroom\Filament\ClassroomPlugin;
use Modules\Communication\Filament\CommunicationPlugin;
use Modules\Crm\Filament\CrmPlugin;
use Modules\Curriculum\Filament\CurriculumPlugin;
use Modules\Evaluation\Filament\EvaluationPlugin;
use Modules\Games\Filament\GamesPlugin;
use Modules\Identity\Filament\IdentityPlugin;
use Modules\Identity\Filament\Pages\SetUpTwoFactor;
use Modules\Identity\Filament\Pages\SignIn;
use Modules\Identity\Http\Middleware\RequireTwoFactor;
use Modules\Identity\TwoFactor\TwoFactor;
use Modules\Import\Filament\ImportPlugin;
use Modules\Learning\Filament\LearningPlugin;
use Modules\Messaging\Filament\MessagingPlugin;
use Modules\Payroll\Filament\PayrollPlugin;
use Modules\People\Filament\PeoplePlugin;
use Modules\Platform\Filament\PlatformPlugin;
use Modules\Privacy\Filament\PrivacyPlugin;
use Modules\Safeguarding\Filament\SafeguardingPlugin;
use Modules\Scheduling\Filament\SchedulingPlugin;
use Modules\SharedKernel\Filament\NavGroup;
use Modules\SharedKernel\Realtime\EnableBrowserEcho;
use Modules\Site\Filament\SitePlugin;
use Modules\Support\Filament\SupportPlugin;

/**
 * The academy back office at {slug}.{platform domain}/admin.
 *
 * Filament's own tenancy is not used: ResolveTenant picks the academy from the
 * host before the session user is loaded, exactly as for the API, and runs
 * again on every Livewire request (persistent middleware). Each module adds
 * its screens through a plugin.
 */
final class AcademyPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('academy')
            // Live screens: one socket per page (Reverb, EnableBrowserEcho below) for the bell and any live part, and the helper they share.
            ->renderHook(PanelsRenderHook::BODY_START, fn () => view('shared::sandbox.banner'))
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn () => view('shared::live'))
            // Motion: pages slide in, cards follow, bars fill, numbers count up; none for reduced motion.
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('shared::motion.styles'))
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn () => view('shared::motion.script'))
            // The frame: a side menu with a greeting and a sliding pill, a see-through top bar, page changes as view transitions.
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('shared::chrome.styles'))
            ->renderHook(PanelsRenderHook::SCRIPTS_AFTER, fn () => view('shared::chrome.script'))
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn () => view('shared::chrome.greeting'))
            // The menu in its groups, in their order (SharedKernel\Filament\NavGroup), each group's icon beside its name.
            ->navigationGroups(NavGroup::forPanel())
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('shared::chrome.nav-groups'))
            // The zone chip in the start corner: the person's own zone and its time, ticking; opened, the academy's and the device's, and a way to change it.
            ->renderHook(PanelsRenderHook::LAYOUT_END, fn () => view('shared::chrome.zone'))
            ->path('admin')
            // "Start here": the new academy's setup checklist, from the steps each module registers (SharedKernel\Setup).
            ->pages([StartHere::class])
            ->login(SignIn::class)
            // Two-step sign-in (an authenticator app): asked of whoever has it on; the owner, admins and accountants must set it up first
            // while their academy requires it. Filament reads isRequired once, when it registers the routes (the set-up page and the
            // middleware on every page), so it stays on here and RequireTwoFactor asks TwoFactor::requiredFor on each request.
            ->multiFactorAuthentication(fn () => [TwoFactor::provider()], setUpRequiredAction: SetUpTwoFactor::class, isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(RequireTwoFactor::class)
            ->spa()
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth('full')
            ->middleware([
                ResolveTenant::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                SetPanelLocale::class,
                EnableBrowserEcho::class,
            ], isPersistent: true)
            ->authMiddleware([AuthenticateForPanel::class, OpenFirstAllowedScreen::class], isPersistent: true)
            ->plugins([
                SchedulingPlugin::make(),
                PeoplePlugin::make(),
                CatalogPlugin::make(),
                CrmPlugin::make(),
                BillingPlugin::make(),
                CurriculumPlugin::make(),
                LearningPlugin::make(),
                EvaluationPlugin::make(),
                PayrollPlugin::make(),
                ImportPlugin::make(),
                SupportPlugin::make(),
                PrivacyPlugin::make(),
                SafeguardingPlugin::make(),
                MessagingPlugin::make(),
                GamesPlugin::make(),
                AnnouncementsPlugin::make(),
                SitePlugin::make(),
                CommunicationPlugin::make(),
                ClassroomPlugin::make(),
                PlatformPlugin::make(),
                IdentityPlugin::make(),
            ]);
    }
}
