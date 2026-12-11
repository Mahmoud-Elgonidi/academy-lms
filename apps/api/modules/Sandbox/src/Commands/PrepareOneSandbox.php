<?php

namespace Modules\Sandbox\Commands;

use Illuminate\Console\Command;
use Modules\Sandbox\Actions\PrepareSandbox;

/**
 * Makes one sandbox for the pool, or with --template the sandbox template (the whole demo seeded, minutes),
 * in this process alone (RefillSandboxPool and sandbox:pool start it).
 */
final class PrepareOneSandbox extends Command
{
    protected $signature = 'sandbox:prepare {--template : Seed a new template the pool is copied from}';

    protected $description = 'Prepare one sandbox academy for the pool, or a new sandbox template';

    protected $hidden = true;

    public function handle(PrepareSandbox $prepare): int
    {
        $started = microtime(true);
        $academy = $this->option('template') ? $prepare->template() : $prepare->handle();
        $this->line(sprintf('Prepared %s%s in %.1f s.', $this->option('template') ? 'the template ' : '', $academy->slug, microtime(true) - $started));

        return self::SUCCESS;
    }
}
