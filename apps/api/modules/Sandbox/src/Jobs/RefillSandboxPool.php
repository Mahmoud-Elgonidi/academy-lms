<?php

namespace Modules\Sandbox\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Modules\Platform\Contracts\Sandboxes;
use Modules\Sandbox\Support\SeedProcess;

/**
 * Keeps SANDBOX_POOL_SIZE sandboxes ready to hand out: seeding one takes a
 * few minutes, so each run makes one and sends itself again while the pool is
 * short (in a PHP process of its own: SeedProcess). It runs on the long jobs' worker (the `designer` connection and
 * queue: a reservation of 20 minutes), one at a time on the whole server (the
 * lock `sandbox-pool`, also taken by `sandbox:pool` from the scheduler).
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
        if (! self::short($sandboxes)) {
            return;
        }
        $made = Cache::lock(self::LOCK, $this->timeout)->get(function () use ($sandboxes): bool {
            if (! self::short($sandboxes)) {
                return false;
            }
            SeedProcess::run();

            return true;
        });
        if ($made && self::short($sandboxes)) {
            self::dispatch();
        }
    }

    /** Whether the pool has fewer ready sandboxes than it should (and the sandbox is on here). */
    public static function short(Sandboxes $sandboxes): bool
    {
        return config('sandbox.enabled') && $sandboxes->pooled() < max(0, (int) config('sandbox.pool_size', 2));
    }
}
