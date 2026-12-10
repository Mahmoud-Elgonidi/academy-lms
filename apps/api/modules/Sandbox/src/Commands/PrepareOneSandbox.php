<?php

namespace Modules\Sandbox\Commands;

use Illuminate\Console\Command;
use Modules\Sandbox\Actions\PrepareSandbox;

/** Makes one sandbox for the pool, in this process alone (RefillSandboxPool and sandbox:pool start it). */
final class PrepareOneSandbox extends Command
{
    protected $signature = 'sandbox:prepare';

    protected $description = 'Prepare one sandbox academy for the pool (seeds the whole demo into it)';

    protected $hidden = true;

    public function handle(PrepareSandbox $prepare): int
    {
        $started = microtime(true);
        $academy = $prepare->handle();
        $this->line(sprintf('Prepared %s in %.1f s.', $academy->slug, microtime(true) - $started));

        return self::SUCCESS;
    }
}
