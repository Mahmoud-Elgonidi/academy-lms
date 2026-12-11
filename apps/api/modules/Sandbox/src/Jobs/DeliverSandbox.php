<?php

namespace Modules\Sandbox\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Modules\Platform\Contracts\Sandboxes;
use Modules\Sandbox\Actions\SendSandbox;
use Throwable;

/**
 * A visitor's sandbox and its email (SendSandbox), from the `sandbox` queue
 * (its own workers: SANDBOX_WORKERS, so a hundred visitors at once never wait
 * behind lesson reminders, nor those behind them). Tried again with a growing
 * wait while no sandbox is ready or the mail server refuses; after the last
 * try the address is free to ask again (Sandboxes::release) and the failure is
 * reported. Carries only the request's id: the address stays encrypted in the
 * platform's database, never in the queue.
 */
final class DeliverSandbox implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const QUEUE = 'sandbox';

    public int $tries = 6;

    public int $timeout = 120;

    public function __construct(public readonly string $requestId)
    {
        $this->onQueue(self::QUEUE);
    }

    /** @return list<int> seconds before each next try */
    public function backoff(): array
    {
        return [5, 15, 30, 60, 120];
    }

    public function handle(SendSandbox $send): void
    {
        $send->handle($this->requestId);
    }

    public function failed(?Throwable $e): void
    {
        app(Sandboxes::class)->release($this->requestId);
        Log::error('A sandbox email could not be sent; the address may ask again.', ['request' => $this->requestId, 'error' => $e?->getMessage()]);
        if ($e !== null) {
            report($e);
        }
    }
}
