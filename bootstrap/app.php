<?php

use App\Http\Middleware\AuthenticateDeviceApiKey;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsureSchoolLicenseIsValid;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(SecurityHeaders::class);
        $middleware->alias([
            'device.key' => AuthenticateDeviceApiKey::class,
            'role' => EnsureUserHasRole::class,
            'license.valid' => EnsureSchoolLicenseIsValid::class,
        ]);
        $middleware->appendToGroup('web', EnsurePasswordIsChanged::class);
        $middleware->appendToGroup('web', EnsureSchoolLicenseIsValid::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            $message = 'Ukuran berkas atau data yang dikirim melebihi batas maksimal server. Pastikan ukuran berkas maksimal 20 MB.';

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => $message], 413);
            }

            return back()->withErrors(['upload' => $message]);
        });
    })->create();
