<?php

namespace Modules\Sandbox\Support;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/** Runs `sandbox:prepare` in a PHP process of its own, with room for the demo's seeding. What it printed. */
final class SeedProcess
{
    public const SECONDS = 900;

    public static function run(bool $template = false): string
    {
        $command = [PHP_BINARY, '-d', 'memory_limit=2G', 'artisan', 'sandbox:prepare', '--no-ansi'];
        if ($template) {
            $command[] = '--template';
        }
        $result = Process::path(base_path())->timeout(self::SECONDS)->run($command);
        if (! $result->successful()) {
            throw new RuntimeException('Preparing a sandbox failed: '.mb_substr(trim($result->errorOutput() ?: $result->output()), -2000));
        }

        return trim($result->output());
    }
}
