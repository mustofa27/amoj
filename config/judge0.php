<?php

return [
    // 'judge0' (self-hosted Docker Judge0 CE sandbox - required in production)
    // 'local'  (local dev only: uses host gcc/g++ without Docker)
    'driver' => (string) env('JUDGE_DRIVER', 'judge0'),

    'base_url' => rtrim((string) env('JUDGE0_URL', 'http://judge0-server:2358'), '/'),
    'auth_header' => (string) env('JUDGE0_AUTH_HEADER', 'X-Auth-Token'),
    'auth_token' => (string) env('JUDGE0_AUTH_TOKEN', ''),
    'timeout_seconds' => (int) env('JUDGE0_TIMEOUT', 15),
    'poll_interval_ms' => (int) env('JUDGE0_POLL_INTERVAL_MS', 400),
    'max_poll_attempts' => (int) env('JUDGE0_MAX_POLL_ATTEMPTS', 45),

    'local' => [
        'gcc_bin' => (string) env('LOCAL_GCC_BIN', 'gcc'),
        'gpp_bin' => (string) env('LOCAL_GPP_BIN', 'g++'),
    ],
];
