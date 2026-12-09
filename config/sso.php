<?php

return [
    'enabled' => (bool) env('SSO_ENABLED', false),
    'allow_local_login' => (bool) env('SSO_ALLOW_LOCAL_LOGIN', true),

    'base_url' => rtrim((string) env('SSO_BASE_URL', 'https://sso.poltera.ac.id'), '/'),
    'client_id' => (string) env('SSO_CLIENT_ID', ''),
    'client_secret' => (string) env('SSO_CLIENT_SECRET', ''),
    'redirect_uri' => (string) env('SSO_REDIRECT_URI', rtrim((string) env('APP_URL', 'http://localhost:8000'), '/').'/auth/sso/callback'),
    'scopes' => (string) env('SSO_SCOPES', 'openid profile email'),
    'timeout_seconds' => (int) env('SSO_TIMEOUT', 15),

    // Front-channel RP-Initiated Single Logout (GET /oauth/logout) on browser sign-out
    'frontchannel_logout' => (bool) env('SSO_FRONTCHANNEL_LOGOUT', true),
    'post_logout_redirect_uri' => (string) env(
        'SSO_POST_LOGOUT_REDIRECT_URI',
        rtrim((string) env('APP_URL', 'http://localhost:8000'), '/').'/login'
    ),

    // Server-to-server backchannel logout fallback (POST /sso/backchannel/logout) when frontchannel_logout is false
    'trigger_backchannel_logout' => (bool) env('SSO_TRIGGER_BACKCHANNEL_LOGOUT', true),
    'backchannel_max_skew_seconds' => (int) env('SSO_BACKCHANNEL_MAX_SKEW_SECONDS', 300),

    // Role mapping from SSO roles[].slug (comma-separated in env)
    'lecturer_roles' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SSO_LECTURER_ROLES', 'lecturer,dosen,admin,super-admin'))
    ))),
    'ta_roles' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SSO_TA_ROLES', 'ta,asprak,assistant,teaching-assistant'))
    ))),

    // If true, sync user role from SSO on every login; if false, only set role on initial provisioning
    'sync_role_on_login' => (bool) env('SSO_SYNC_ROLE_ON_LOGIN', false),
];
