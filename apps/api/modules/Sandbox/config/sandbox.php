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

    // A handed-out sandbox is closed and removed exactly this many hours after it was handed out (using it does not extend it).
    'ttl_hours' => (int) env('SANDBOX_TTL_HOURS', 24),

    // Sandboxes copied ahead and waiting, so a visitor's email leaves at once (a copy takes about 6 s, longer
    // under load). With 4 SANDBOX_WORKERS, 30 lets 100 visitors in the same second all have their email in
    // under two minutes (docs/architecture/02, section 30); each waiting copy is about 5 MB in the database.
    'pool_size' => (int) env('SANDBOX_POOL_SIZE', 30),

    // At most this many sandboxes alive or on their way at once (the server's room); then "try again shortly".
    'max_live' => (int) env('SANDBOX_MAX_LIVE', 150),

    // One address may ask for this many sandboxes an hour, and send this many requests a minute.
    'per_ip_per_hour' => (int) env('SANDBOX_PER_IP_PER_HOUR', 3),
    'per_ip_per_minute' => (int) env('SANDBOX_PER_IP_PER_MINUTE', 10),

    // Whether an address's domain must have mail servers (MX, else A) to be taken (email:dns).
    'check_mail_domain' => (bool) env('SANDBOX_CHECK_MAIL_DOMAIN', true),

    // Cloudflare Turnstile on the landing page's form: the secret checks each answer here (siteverify);
    // without one nothing is checked (a warning in the log). The site key is the landing page's own.
    'turnstile' => [
        'secret' => (string) env('TURNSTILE_SECRET_KEY', ''),
        'site_key' => (string) env('TURNSTILE_SITE_KEY', ''),
        'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
    ],

    // The SaaS plan a sandbox is on (its code), so every area shows.
    'plan' => env('SANDBOX_PLAN', 'pro'),

    // Whether the answer names the portal's address (<academy>/<lang>): a server that serves the portal does.
    'portal' => (bool) env('SANDBOX_PORTAL', true),

    // Where "make a new one" points (the landing page with the button).
    'landing_url' => env('SANDBOX_LANDING_URL', ''),

    // The landing page's origins, allowed to call POST /api/v1/public/sandbox from a browser (that route only).
    'allowed_origins' => $origins,
];
