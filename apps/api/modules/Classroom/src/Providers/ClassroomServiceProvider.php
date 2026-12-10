<?php

namespace Modules\Classroom\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Modules\Classroom\Authorization\ClassroomAccess;
use Modules\Classroom\Console\ReconcileClassroomsCommand;
use Modules\Classroom\Console\RecordingsCommand;
use Modules\Classroom\Contracts\ClassPage;
use Modules\Classroom\Contracts\RecordingHolds;
use Modules\Classroom\Http\ClassPageViewers;
use Modules\Classroom\Http\Controllers\LiveKitWebhookController;
use Modules\Classroom\Http\Controllers\RecordingMediaController;
use Modules\Classroom\Privacy\RecordingsData;
use Modules\Classroom\Queries\VideoMinutes;
use Modules\Classroom\Recordings\AllRecordingHolds;
use Modules\Classroom\Video\ProviderManager;
use Modules\Communication\Contracts\NotificationLinks;
use Modules\Platform\Contracts\TenantDirectory;
use Modules\Scheduling\Contracts\AttendanceApi;
use Modules\SharedKernel\Plans\Limit;
use Modules\SharedKernel\Plans\UsageMeters;
use Modules\SharedKernel\Privacy\PersonalData;
use Modules\SharedKernel\Tenancy\TenantContext;

/** The live classroom (docs/architecture/01-features.md, section 9; 03, section 6). */
final class ClassroomServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/classroom.php', 'classroom');
        // Every module's reasons to keep a lesson's recordings (tagged RecordingHolds::SOURCES), asked together.
        $this->app->bind(RecordingHolds::class, AllRecordingHolds::class);
        // A visitor's sandbox academy costs no video minutes: its lessons go by the teacher's outside link.
        $this->app->bind(ProviderManager::class, fn ($app) => new ProviderManager(fn (): bool => $app->make(TenantContext::class)->inSandbox()));
        $this->app->singleton(ClassPage::class, ClassPageViewers::class);
    }

    public function boot(): void
    {
        // Recording consents and openings, for a person's copy (Privacy).
        $this->app->make(PersonalData::class)->add(RecordingsData::class);
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');
        $this->loadTranslationsFrom(__DIR__.'/../../lang', 'classroom');
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'classroom');
        // The plan's video minutes: a closed room is counted into the platform's ledger (MeterRoom); the rooms open now show while they run.
        $this->app->make(UsageMeters::class)->running(Limit::VideoMinutes, fn () => $this->app->make(VideoMinutes::class)->running());
        // And the plan's storage, the recordings kept.
        $this->app->make(UsageMeters::class)->add(Limit::StorageMb, fn () => (int) DB::table('recordings')->where('status', 'ready')->sum('size'));

        $this->loadRoutesFrom(__DIR__.'/../../routes/web.php');
        Route::prefix('api/v1')->middleware(['api', 'tenant', 'locale', 'timezone'])->group(__DIR__.'/../../routes/api.php');
        // Signed by LiveKit, not by a user; the academy comes from the room name.
        Route::post('webhooks/livekit', LiveKitWebhookController::class)->middleware('api')->name('classroom.webhooks.livekit');
        // A recording plays through the address WatchRecording signed for whoever opened it (and logged).
        Route::middleware(['web', 'tenant', 'signed:relative'])->get('recordings/{recording}/media', RecordingMediaController::class)->whereUuid('recording')->name('classroom.recording.media');

        // "Join now" and reminders carry each person's own signed link to the class page.
        $this->app->make(NotificationLinks::class)->registerPersonal('session', function (array $action, string $userId) {
            // No lesson named (a course with none yet): no class page to sign.
            $id = (string) ($action['id'] ?? '');
            $lesson = Str::isUuid($id) ? $this->app->make(AttendanceApi::class)->lesson($id) : null;
            if ($lesson === null) {
                return null;
            }
            $path = URL::temporarySignedRoute('classroom.page', $lesson->endsAt->addMinutes(30), ['session' => $lesson->id, 'u' => $userId], absolute: false);

            return $this->app->make(TenantDirectory::class)->baseUrl($this->app->make(TenantContext::class)->require()).$path;
        });

        // The lesson's own channel, which only those with a seat in the lesson may hear (the page signs it for link
        // visitors itself): what another module puts beside the room says "look again" on it.
        Broadcast::channel(ClassPageViewers::CHANNEL, function (Authenticatable $user, string $session): bool {
            $lesson = $this->app->make(AttendanceApi::class)->lesson($session);

            return $lesson !== null && $this->app->make(ClassroomAccess::class)->seatFor((string) $user->getAuthIdentifier(), $lesson) !== null;
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ReconcileClassroomsCommand::class, RecordingsCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('classroom:reconcile')->everyMinute()->withoutOverlapping()->onOneServer();
            $schedule->command('classroom:recordings')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
        });
    }
}
