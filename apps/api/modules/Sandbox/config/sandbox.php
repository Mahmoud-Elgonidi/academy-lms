<?php

/*
 * The public sandbox (docs/architecture/02, section 30): anyone on the landing
 * page gets their own copy of the demo academy for a day. Off unless
 * SANDBOX_ENABLED. Read by Platform (the clock), Identity (one-click sign-in),
 * the shared kernel (the expired page) and the Sandbox module (handing out).
 */
$origins = array_values(array_filter(array_map('trim', explode(',', (string) env('SANDBOX_ALLOWED_ORIGINS', '')))));

return [
    'enabled' => (bool) env('SANDBOX_ENABLED', false),

    // A handed-out sandbox is removed this many hours after its last signed-in request.
    'ttl_hours' => (int) env('SANDBOX_TTL_HOURS', 24),

    // Sandboxes kept seeded and waiting, so a visitor gets one at once (seeding the demo takes a while).
    'pool_size' => (int) env('SANDBOX_POOL_SIZE', 2),

    // At most this many handed-out sandboxes alive at once (the server's room); then "try again shortly".
    'max_live' => (int) env('SANDBOX_MAX_LIVE', 50),

    // One address may make this many sandboxes an hour.
    'per_ip_per_hour' => (int) env('SANDBOX_PER_IP_PER_HOUR', 3),

    // The SaaS plan a sandbox is on (its code), so every area shows.
    'plan' => env('SANDBOX_PLAN', 'pro'),

    // Whether the answer names the portal's address (<academy>/<lang>): a server that serves the portal does.
    'portal' => (bool) env('SANDBOX_PORTAL', true),

    // Where "make a new one" points (the landing page with the button).
    'landing_url' => env('SANDBOX_LANDING_URL', ''),

    // The landing page's origins, allowed to call POST /api/v1/public/sandbox from a browser (that route only).
    'allowed_origins' => $origins,
];
