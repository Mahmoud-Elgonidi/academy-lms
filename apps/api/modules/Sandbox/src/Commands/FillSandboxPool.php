<?php

namespace Modules\Sandbox\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Modules\Platform\Contracts\Sandboxes;
use Modules\Sandbox\Jobs\RefillSandboxPool;

/**
 * Fills the sandbox pool up to SANDBOX_POOL_SIZE now, one after another, each
 * a copy of the sandbox template, and seeds a new template when there is none
 * from today (the scheduler runs it every five minutes; a queued refill
 * already at work holds the same lock, and then this leaves it to that). Says
 * how long each took.
 */
final class FillSandboxPool extends Command
{
    protected $signature = 'sandbox:pool';

    protected $description = 'Prepare sandbox academies until SANDBOX_POOL_SIZE are ready to hand out';

    public function handle(Sandboxes $sandboxes): int
    {
        if (! config('sandbox.enabled')) {
            $this->line('The sandbox is off here (SANDBOX_ENABLED).');

            return self::SUCCESS;
        }
        $done = Cache::lock(RefillSandboxPool::LOCK, 3600)->get(function () use ($sandboxes): bool {
            RefillSandboxPool::fill($sandboxes, fn (string $line) => $this->line($line));

            return true;
        });
        $this->line(($done ? '' : 'Another refill is at work. ').$sandboxes->pooled().' sandbox(es) ready to hand out.');

        return self::SUCCESS;
    }
}
