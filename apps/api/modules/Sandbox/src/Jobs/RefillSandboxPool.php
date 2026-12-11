<?php

namespace Modules\Sandbox\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Modules\Platform\Contracts\Sandboxes;
use Modules\Sandbox\Actions\PrepareSandbox;
use Modules\Sandbox\Support\SeedProcess;

/**
 * Keeps the sandbox template from today (seeding it takes minutes, in a PHP
 * process of its own: SeedProcess) and SANDBOX_POOL_SIZE sandboxes ready to
 * hand out, each a copy of it (seconds). It runs on the long jobs' worker (the
 * `designer` connection and queue: a reservation of 20 minutes), one at a
 * time on the whole server (the lock `sandbox-pool`, also taken by
 * `sandbox:pool` from the scheduler).
 */
final class RefillSandboxPool implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const LOCK = 'sandbox-pool';

    public int $timeout = 900;

    public int $tries = 1;

    public int $uniqueFor = 900;

    public function __construct()
    {
        $this->onConnection('designer')->onQueue('designer');
    }

    public function handle(Sandboxes $sandboxes): void
    {
        if (! config('sandbox.enabled') || (! self::short($sandboxes) && ! self::templateDue($sandboxes))) {
            return;
        }
        Cache::lock(self::LOCK, $this->timeout)->get(fn () => self::fill($sandboxes));
    }

    /**
     * Seeds a new template when there is none from today (minutes; the pool's copies of the old one go),
     * then fills the pool with copies of it (seconds each). Each line says what was made. Run under the
     * lock `sandbox-pool`. While the new template is seeded, a visitor finding the pool empty still gets
     * a copy of the old one (HandOutSandbox).
     *
     * @param  (callable(string): void)|null  $say
     */
    public static function fill(Sandboxes $sandboxes, ?callable $say = null): void
    {
        $say ??= fn (string $line) => null;
        if (self::templateDue($sandboxes)) {
            $say(SeedProcess::run(template: true));
            $gone = $sandboxes->discardOlderThanTemplate();
            if ($gone > 0) {
                $say("Removed {$gone} pooled sandbox(es) copied from the old template.");
            }
        }
        while (self::short($sandboxes)) {
            $started = microtime(true);
            $academy = $sandboxes->template() === null ? null : app(PrepareSandbox::class)->handle();
            $say($academy === null ? SeedProcess::run() : sprintf('Copied %s from the template in %.1f s.', $academy->slug, microtime(true) - $started));
        }
    }

    /** Whether the template is missing or was seeded before today (in its own timezone). */
    public static function templateDue(Sandboxes $sandboxes): bool
    {
        if (! config('sandbox.enabled')) {
            return false;
        }
        $template = $sandboxes->template();

        return $template === null || $template->stale();
    }

    /** Whether the pool has fewer ready sandboxes than it should (and the sandbox is on here). */
    public static function short(Sandboxes $sandboxes): bool
    {
        return config('sandbox.enabled') && $sandboxes->pooled() < max(0, (int) config('sandbox.pool_size', 2));
    }
}
