<?php

use Illuminate\Support\Facades\Route;
use Modules\Sandbox\Http\Controllers\SandboxController;

// Mounted at /api/v1 WITHOUT the tenant middleware: the landing page's "Try it yourself", before anyone has an academy.
// Its own tight ceiling on top of HandOutSandbox's (SANDBOX_PER_IP_PER_HOUR sandboxes an hour).
Route::post('public/sandbox', [SandboxController::class, 'store'])->middleware('throttle:10,1')->name('sandbox.store');
// A fresh one-click sign-in as one role, for the visitor holding the sandbox's access token (any later visit).
Route::post('public/sandbox/enter', [SandboxController::class, 'enter'])->middleware('throttle:30,1')->name('sandbox.enter');
