<?php

namespace Modules\Platform\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Platform\Contracts\Sandboxes;
use Modules\Platform\Sandbox\PlatformSandboxes;
use Throwable;

/**
 * The public sandbox's hourly sweep (docs/architecture/02, section 30): every
 * sandbox handed out more than SANDBOX_TTL_HOURS ago, and any that never
 * finished being made, is removed whole (PurgeSandbox). One that fails stays
 * for the next hour; the others still go. An email address's request whose
 * queued work was lost (pending past PENDING_MINUTES) is released, so the
 * address may ask again. Used addresses' claims always stay.
 */
final class SweepSandboxes extends Command
{
    protected $signature = 'platform:sandbox-sweep';

    protected $description = 'Remove sandbox academies past SANDBOX_TTL_HOURS (rows and files)';

    public function handle(Sandboxes $sandboxes): int
    {
        $released = $sandboxes->releaseStale(PlatformSandboxes::PENDING_MINUTES);
        $gone = 0;
        foreach ($sandboxes->expired() as $academy) {
            try {
                $sandboxes->purge($academy->id);
                $gone++;
            } catch (Throwable $e) {
                report($e);
                Log::warning('A sandbox academy could not be removed; the next sweep tries again.', ['academy' => $academy->id]);
            }
        }
        $this->line("removed {$gone} sandbox academy(ies)".($released > 0 ? ", released {$released} stale request(s)" : ''));

        return self::SUCCESS;
    }
}
