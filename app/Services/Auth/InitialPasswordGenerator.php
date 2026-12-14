<?php

namespace App\Services\Auth;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class InitialPasswordGenerator
{
    /**
     * Unambiguous alphanumeric alphabet (excludes 0/O, 1/l/I) for easy typing by students.
     */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';

    private const CACHE_KEY_PREFIX = 'import_credentials_';

    private const CACHE_TTL_MINUTES = 5;

    /**
     * Generate a random initial password that is safe yet readable for first-time login.
     */
    public static function generate(int $length = 10): string
    {
        $maxIndex = strlen(self::ALPHABET) - 1;
        $password = '';

        for ($i = 0; $i < $length; $i++) {
            $password .= self::ALPHABET[random_int(0, $maxIndex)];
        }

        return $password;
    }

    /**
     * Check whether a candidate manual password equals the student's identifier (NIS/NISN).
     */
    public static function matchesIdentifier(?string $password, ?string $identifier): bool
    {
        if ($password === null || $identifier === null) {
            return false;
        }

        $trimmedPassword = trim($password);
        $trimmedIdentifier = trim($identifier);

        return $trimmedPassword !== '' && $trimmedIdentifier !== '' && strcasecmp($trimmedPassword, $trimmedIdentifier) === 0;
    }

    /**
     * Store encrypted one-time initial credentials in cache (5 minutes) and return a single-use .xlsx download URL.
     *
     * @param  array<int, array{classroom?: string|null, name: string, email: string, identifier_number?: string|null, role?: string|null, initial_password: string}>  $credentials
     */
    public static function issueOneTimeDownloadUrl(int $actorId, array $credentials): string
    {
        $token = (string) Str::uuid();
        $encrypted = Crypt::encryptString(json_encode([
            'user_id' => $actorId,
            'credentials' => $credentials,
        ], JSON_THROW_ON_ERROR));

        Cache::put(
            self::CACHE_KEY_PREFIX.$token,
            $encrypted,
            now()->addMinutes(self::CACHE_TTL_MINUTES)
        );

        return route('users.import.credentials', ['token' => $token]);
    }

    /**
     * Decrypt and consume one-time initial credentials only when requested by the issuing actor.
     *
     * @return array<int, array<string, mixed>>|null
     */
    public static function consumeOneTimeCredentials(string $token, int $actorId): ?array
    {
        $cacheKey = self::CACHE_KEY_PREFIX.$token;
        $encrypted = Cache::get($cacheKey);

        if (! is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            $decoded = json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return null;
        }

        if (! is_array($decoded) || (int) ($decoded['user_id'] ?? 0) !== $actorId || empty($decoded['credentials']) || ! is_array($decoded['credentials'])) {
            return null;
        }

        Cache::forget($cacheKey);

        return $decoded['credentials'];
    }
}
