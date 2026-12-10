<?php

namespace Modules\Sandbox\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Sandbox\Commands\FillSandboxPool;
use Modules\Sandbox\Commands\PrepareOneSandbox;
use Modules\Sandbox\Http\Middleware\SandboxCors;

/**
 * The public sandbox (docs/architecture/02, section 30): "Try it yourself" on
 * the landing page gives a visitor their own copy of the demo academy for a
 * day. It sits on top: nothing depends on it. It makes sandboxes from the
 * demo's seeders through Platform's Sandboxes and Identity's SandboxAccounts;
 * the clock, the expiry and the removal are Platform's, the one-click sign-in
 * Identity's, and every module keeps a sandbox's messages, payments and video
 * from leaving (TenantContext::inSandbox).
 */
final class SandboxServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/sandbox.php', 'sandbox');
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../../lang', 'sandbox');
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'sandbox');

        $this->app->make(Kernel::class)->prependMiddleware(SandboxCors::class);
        Route::prefix('api/v1')->middleware(['api', 'locale'])->group(__DIR__.'/../../routes/api.php');

        if ($this->app->runningInConsole()) {
            $this->commands([FillSandboxPool::class, PrepareOneSandbox::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // The warm pool, kept full (seeding a sandbox takes minutes); a visitor's claim also sends a refill.
            $schedule->command('sandbox:pool')->everyFiveMinutes()->withoutOverlapping(60)->runInBackground()->onOneServer();
        });
    }
}
