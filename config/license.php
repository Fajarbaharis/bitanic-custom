<?php

return [
    /*
    |--------------------------------------------------------------------------
    | LMS License Enforcement Feature Flag
    |--------------------------------------------------------------------------
    |
    | When enabled (default in non-testing environments), school tenants without
    | active licenses (uninitialized, pending, or expired) are politely suspended
    | until activated or renewed by a platform superuser. In testing environments,
    | this defaults to false so that unrelated feature test fixtures do not need
    | full license seeders unless explicitly testing license enforcement.
    |
    */
    'enforcement_enabled' => (bool) env(
        'LICENSE_ENFORCEMENT_ENABLED',
        env('APP_ENV') !== 'testing'
    ),

    /*
    |--------------------------------------------------------------------------
    | Automated License Reminders Feature Flag
    |--------------------------------------------------------------------------
    |
    | When set to false (default safe rollout), reminder checks and simulations
    | (--dry-run) operate normally, but real emails are not dispatched.
    | Set to true once mail service and recipient lists are verified.
    |
    */
    'reminders_enabled' => (bool) env('LICENSE_REMINDERS_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Automated Reminder Threshold
    |--------------------------------------------------------------------------
    |
    | Days remaining before term expiration date to trigger automated email
    | reminders to school administrators.
    |
    */
    'reminder_days' => (int) env('LICENSE_REMINDER_DAYS', 14),

    /*
    |--------------------------------------------------------------------------
    | Partnership & Helpdesk Support Contact
    |--------------------------------------------------------------------------
    |
    | Contact information displayed on expiration notice screens and reminder
    | emails for school administrators to request license renewals.
    | If not configured, safe generic institutional instructions are shown.
    |
    */
    'support_contact' => [
        'email' => env('LICENSE_SUPPORT_EMAIL', null),
        'phone' => env('LICENSE_SUPPORT_PHONE', null),
        'helpdesk_url' => env('LICENSE_SUPPORT_URL', null),
    ],
];
