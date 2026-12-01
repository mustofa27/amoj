<?php

return [
    // 'dolos' (containerized Tree-sitter AST sidecar in Docker/prod) or 'token' (built-in C/C++ Winnowing)
    'driver' => (string) env('PLAGIARISM_DRIVER', 'token'),

    'dolos' => [
        'base_url' => rtrim((string) env('DOLOS_URL', 'http://dolos:3005'), '/'),
        'token' => (string) env('DOLOS_AUTH_TOKEN', 'amoj_dolos_internal_token_change_me'),
        'timeout_seconds' => (int) env('DOLOS_TIMEOUT', 90),
    ],

    'default_threshold' => (float) env('PLAGIARISM_DEFAULT_THRESHOLD', 0.60),
];
