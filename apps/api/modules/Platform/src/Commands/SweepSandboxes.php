<?php

namespace Modules\Platform\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Platform\Contracts\Sandboxes;
use Throwable;

/**
 * The public sandbox's hourly sweep (docs/architecture/02, section 30): every
 * sandbox idle past SANDBOX_TTL_HOURS since its last signed-in request, and
 * any that never finished being made, is removed whole (PurgeSandbox). One
 * that fails stays for the next hour; the others still go.
 */
final class SweepSandboxes extends Command
{
    protected $signature = 'platform:sandbox-sweep';

    protected $description = 'Remove sandbox academies idle past SANDBOX_TTL_HOURS (rows and files)';

    public function handle(Sandboxes $sandboxes): int
    {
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
        $this->line("removed {$gone} sandbox academy(ies)");

        return self::SUCCESS;
    }
}
