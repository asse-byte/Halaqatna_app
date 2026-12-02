<?php

/*
 * Halaqtna's own settings.
 *
 * Everything the application reads from the environment is read here, once, and nowhere
 * else. Calling env() from a service or a controller works until someone runs
 * `php artisan config:cache` — after that env() returns null outside config files, so the
 * JWT secret, the ML address and the trusted proxies would all silently disappear.
 */
return [

    // Auth & RBAC Service (FR1, FR2). The secret signs every token, staff and student alike.
    'jwt' => [
        'secret' => env('JWT_SECRET'),
        'ttl_minutes' => (int) env('JWT_TTL_MINUTES', 720),
    ],

    // ML Prediction Service (FR10) — internal HTTP only, never published.
    'ml' => [
        'url' => rtrim((string) env('ML_SERVICE_URL', 'http://127.0.0.1:8000'), '/'),
        'timeout' => (int) env('ML_TIMEOUT_SECONDS', 3),
        // The held-out evaluation trains three models, so it gets far longer than a forecast.
        'evaluation_timeout' => (int) env('ML_EVALUATION_TIMEOUT_SECONDS', 60),
    ],

    // The seeded System Administrator (FR19). DatabaseSeeder refuses to run without both.
    'sys_admin' => [
        'email' => env('SYS_ADMIN_EMAIL'),
        'password' => env('SYS_ADMIN_PASSWORD'),
    ],

    /*
     * Whether DatabaseSeeder also creates the demo circles, staff and students. They carry the
     * published password in the README and synthetic sessions, so a deployment real people
     * can reach must set SEED_DEMO_DATA=0 (scripts/docker_setup.sh does unless DEMO=1).
     * Reference data and the System Administrator are seeded either way. Defaults to on so
     * that the local demo and the tests are unchanged.
     */
    'seed_demo_data' => filter_var(env('SEED_DEMO_DATA', true), FILTER_VALIDATE_BOOLEAN),

    /*
     * Proxies whose X-Forwarded-* headers are believed (NFR3a, FR21).
     *
     * Behind nginx every request reaches Laravel from the nginx container, so without this
     * the API sees one client IP for the whole deployment — five wrong access codes from
     * anyone would lock out every student — and it builds share links as http:// because
     * nginx talks to it over plain HTTP. `*` trusts whoever connected, which is correct only
     * when the API is unreachable except through the proxy, as it is under Docker Compose.
     * Leave it empty when Laravel is reached directly.
     */
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    /*
     * FR1a — the shortest time a "forgot my password" request may take, in milliseconds.
     * Sending an e-mail takes a moment and an unknown address sends nothing, so without a
     * floor the response time alone would say which addresses have an account (§5.1).
     */
    'recovery_response_floor_ms' => (int) env('RECOVERY_RESPONSE_FLOOR_MS', 1500),

];
