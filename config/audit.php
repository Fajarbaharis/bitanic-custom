<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Active Audit Log Retention (Days)
    |--------------------------------------------------------------------------
    |
    | Logs older than this threshold are eligible to be exported to cold
    | archive storage and optionally pruned via `bitanic:archive-audit-logs`.
    |
    */
    'retention_days' => (int) env('AUDIT_RETENTION_DAYS', 365),

    /*
    |--------------------------------------------------------------------------
    | Default UI Date Window (Days)
    |--------------------------------------------------------------------------
    |
    | Superuser Global Audit Trail defaults to this trailing day window when
    | no explicit date filter or `all_time` flag is provided.
    |
    */
    'default_ui_days' => (int) env('AUDIT_DEFAULT_UI_DAYS', 30),

    /*
    |--------------------------------------------------------------------------
    | Cold Archive Storage
    |--------------------------------------------------------------------------
    */
    'archive_disk' => env('AUDIT_ARCHIVE_DISK', 'local'),
    'archive_path' => env('AUDIT_ARCHIVE_PATH', 'archives/audit'),

    /*
    |--------------------------------------------------------------------------
    | Sensitive Keys to Redact in Diff Payloads
    |--------------------------------------------------------------------------
    */
    'redact_keys' => [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'api_key',
        'device_key',
        'x_device_key',
        'token',
        'access_token',
        'refresh_token',
        'secret',
        'remember_token',
    ],
];
