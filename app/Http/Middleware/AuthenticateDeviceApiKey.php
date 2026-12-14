<?php

namespace App\Http\Middleware;

use App\Models\DeviceApiKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateDeviceApiKey
{
    private const MAX_FAILED_ATTEMPTS_PER_MINUTE = 30;

    private const DECAY_SECONDS = 60;

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $failKey = 'device-auth-fail:'.$request->ip();

        if (RateLimiter::tooManyAttempts($failKey, self::MAX_FAILED_ATTEMPTS_PER_MINUTE)) {
            $retryAfter = max(1, RateLimiter::availableIn($failKey));

            return response()->json([
                'success' => false,
                'message' => 'Too many failed device authentication attempts. Please retry later.',
            ], 429)->header('Retry-After', (string) $retryAfter);
        }

        $rawKey = trim((string) $request->header('X-Device-Key', ''));

        if ($rawKey === '') {
            return $this->unauthorizedResponse($failKey, 'Missing or invalid X-Device-Key header.');
        }

        $keyHash = hash('sha256', $rawKey);
        $apiKey = DeviceApiKey::with('device')->where('key_hash', $keyHash)->first();

        if (! $apiKey) {
            return $this->unauthorizedResponse($failKey, 'Unauthorized: Invalid device API key.');
        }

        if ($apiKey->revoked_at !== null) {
            return $this->unauthorizedResponse($failKey, 'Unauthorized: Device API key has been revoked.');
        }

        $device = $apiKey->device;
        if (! $device || ! $device->is_active) {
            return $this->unauthorizedResponse($failKey, 'Unauthorized: Device is inactive or disabled.');
        }

        // Record last used timestamp silently
        $apiKey->updateQuietly(['last_used_at' => now()]);

        // Attach authenticated device and key to request attributes
        $request->attributes->set('device', $device);
        $request->attributes->set('device_api_key', $apiKey);

        return $next($request);
    }

    private function unauthorizedResponse(string $failKey, string $message): Response
    {
        RateLimiter::hit($failKey, self::DECAY_SECONDS);

        return response()->json([
            'success' => false,
            'message' => $message,
        ], 401);
    }
}
