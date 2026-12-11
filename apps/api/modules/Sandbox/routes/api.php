<?php

use Illuminate\Support\Facades\Route;
use Modules\Sandbox\Http\Controllers\SandboxController;

// Mounted at /api/v1 WITHOUT the tenant middleware: the landing page's "Try it yourself", before anyone has an academy.
// Its own ceiling a minute on top of HandOutSandbox's (SANDBOX_PER_IP_PER_HOUR sandboxes an hour).
Route::post('public/sandbox', [SandboxController::class, 'store'])
    ->middleware('throttle:'.max(1, (int) config('sandbox.per_ip_per_minute', 10)).',1')->name('sandbox.store');
// The landing page opened from the email: the sandbox's box, by the access token in the link's fragment.
Route::post('public/sandbox/show', [SandboxController::class, 'show'])->middleware('throttle:30,1')->name('sandbox.show');
// A fresh one-click sign-in as one role, for the visitor holding the sandbox's access token (any later visit).
Route::post('public/sandbox/enter', [SandboxController::class, 'enter'])->middleware('throttle:30,1')->name('sandbox.enter');
