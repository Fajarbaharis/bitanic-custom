<?php

$rawTrustedProxies = trim((string) env('TRUSTED_PROXIES', ''));

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Read through config cache so TRUSTED_PROXIES in .env remains effective
    | in production when `php artisan config:cache` is enabled. Accepts '*',
    | '**', or a comma-separated list of IP addresses / CIDR blocks.
    |
    */

    'proxies' => match (true) {
        $rawTrustedProxies === '', strtolower($rawTrustedProxies) === 'null' => null,
        $rawTrustedProxies === '*', $rawTrustedProxies === '**' => $rawTrustedProxies,
        default => array_values(array_filter(array_map('trim', explode(',', $rawTrustedProxies)))),
    },

];
