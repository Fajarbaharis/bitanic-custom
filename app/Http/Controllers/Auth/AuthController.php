<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    private const MAX_IP_ATTEMPTS = 25;

    private const IP_DECAY_SECONDS = 300;

    private const MAX_IDENTIFIER_IP_ATTEMPTS = 5;

    private const MAX_IDENTIFIER_GLOBAL_ATTEMPTS = 10;

    private const IDENTIFIER_DECAY_SECONDS = 900;

    private const TRUSTED_IP_DAYS = 30;

    /**
     * Show the vocational LMS login portal.
     */
    public function showLoginForm(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     *
     * @throws ValidationException
     */
    public function login(Request $request): RedirectResponse
    {
        $loginInput = trim((string) ($request->input('login') ?? $request->input('email', '')));

        $request->validate([
            'email' => 'required_without:login|string',
            'login' => 'nullable|string',
            'password' => 'required|string',
        ], [
            'email.required_without' => 'Alamat email atau NIS siswa wajib diisi.',
            'email.required' => 'Alamat email atau NIS siswa wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $normalizedLogin = Str::lower($loginInput);
        $clientIp = (string) ($request->ip() ?? '127.0.0.1');

        $ipKey = 'login-ip:'.$clientIp;
        $userIpKey = 'login-id-ip:'.$normalizedLogin.'|'.$clientIp;
        $userKey = 'login-id:'.$normalizedLogin;
        $isTrustedIp = Cache::has($this->trustedIpCacheKey($normalizedLogin, $clientIp));

        $ipBlocked = RateLimiter::tooManyAttempts($ipKey, self::MAX_IP_ATTEMPTS);
        $userIpBlocked = RateLimiter::tooManyAttempts($userIpKey, self::MAX_IDENTIFIER_IP_ATTEMPTS);
        $globalBlocked = ! $isTrustedIp && RateLimiter::tooManyAttempts($userKey, self::MAX_IDENTIFIER_GLOBAL_ATTEMPTS);

        if ($ipBlocked || $userIpBlocked || $globalBlocked) {
            $seconds = max(
                $ipBlocked ? RateLimiter::availableIn($ipKey) : 0,
                $userIpBlocked ? RateLimiter::availableIn($userIpKey) : 0,
                $globalBlocked ? RateLimiter::availableIn($userKey) : 0
            );

            $this->recordLockoutAuditLog($clientIp, $loginInput, $ipBlocked, $userIpBlocked, $globalBlocked);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik.",
            ]);
        }

        // Support authentication via Email or Student NIS (identifier_number in user profile)
        $candidates = collect();
        $targetUser = User::where('email', $normalizedLogin)->first();
        if ($targetUser) {
            $candidates->push($targetUser);
        } else {
            $candidates = User::whereHas('profile', function ($q) use ($loginInput) {
                $q->where('identifier_number', $loginInput);
            })->get();

            if ($candidates->count() > 1) {
                $this->recordFailedAttempt($ipKey, $userIpKey, $userKey);

                throw ValidationException::withMessages([
                    'email' => 'Kredensial tidak dapat diverifikasi melalui NIS. Silakan masuk menggunakan alamat email Anda.',
                ]);
            }
        }

        $loggedIn = false;
        foreach ($candidates as $candidate) {
            if (Auth::attempt([
                'email' => $candidate->email,
                'password' => $request->input('password'),
            ], $request->boolean('remember'))) {
                $loggedIn = true;
                break;
            }
        }

        if (! $loggedIn) {
            $this->recordFailedAttempt($ipKey, $userIpKey, $userKey);

            throw ValidationException::withMessages([
                'email' => 'Kredensial yang diberikan tidak cocok dengan data pengguna kami.',
            ]);
        }

        $user = Auth::user();
        if ($user instanceof User && isset($user->is_active) && ! $user->is_active) {
            Auth::logout();
            $this->recordFailedAttempt($ipKey, $userIpKey, $userKey);

            throw ValidationException::withMessages([
                'email' => 'Akun Anda telah dinonaktifkan oleh administrator sekolah. Silakan hubungi pihak sekolah.',
            ]);
        }

        $isSuperuser = $user instanceof User && $user->isSuperuser();
        $schoolIsActive = $user instanceof User
            && ($user->isSuperSchoolAdmin()
                ? $user->effectiveSchool()?->status === 'active'
                : ($user->school_id !== null && $user->school()->where('status', 'active')->exists()));

        if (! $isSuperuser && ! $schoolIsActive) {
            Auth::logout();
            $this->recordFailedAttempt($ipKey, $userIpKey, $userKey);

            throw ValidationException::withMessages([
                'email' => 'Kredensial yang diberikan tidak cocok dengan data pengguna kami.',
            ]);
        }

        RateLimiter::clear($ipKey);
        RateLimiter::clear($userIpKey);
        RateLimiter::clear($userKey);

        if ($user instanceof User) {
            $this->rememberTrustedLoginIp($user, $loginInput, $clientIp);
        }

        $request->session()->regenerate();

        $user = Auth::user();

        if ($user && $user->must_change_password) {
            return redirect()->route('password.first_change')
                ->with('warning', 'Demi keamanan akun vokasi Anda, silakan ubah kata sandi awal sebelum melanjutkan.');
        }

        return redirect()->intended(route('dashboard'))
            ->with('success', 'Berhasil masuk ke sistem Bitanic.');
    }

    private function recordFailedAttempt(string $ipKey, string $userIpKey, string $userKey): void
    {
        RateLimiter::hit($ipKey, self::IP_DECAY_SECONDS);
        RateLimiter::hit($userIpKey, self::IDENTIFIER_DECAY_SECONDS);
        RateLimiter::hit($userKey, self::IDENTIFIER_DECAY_SECONDS);
    }

    private function trustedIpCacheKey(string $normalizedIdentifier, string $clientIp): string
    {
        return 'login-trusted-ip:'.hash('sha256', $normalizedIdentifier.'|'.$clientIp);
    }

    private function rememberTrustedLoginIp(User $user, string $loginInput, string $clientIp): void
    {
        $user->loadMissing('profile:id,user_id,identifier_number');

        $identifiers = collect([
            Str::lower($loginInput),
            Str::lower((string) $user->email),
            Str::lower(trim((string) ($user->profile?->identifier_number ?? ''))),
        ])->filter()->unique();

        $expiresAt = now()->addDays(self::TRUSTED_IP_DAYS);
        foreach ($identifiers as $identifier) {
            Cache::put($this->trustedIpCacheKey($identifier, $clientIp), true, $expiresAt);
        }
    }

    private function recordLockoutAuditLog(
        string $clientIp,
        string $loginInput,
        bool $ipBlocked,
        bool $userIpBlocked,
        bool $globalBlocked
    ): void {
        $normalizedLogin = Str::lower($loginInput);
        $dedupeKey = 'login-lockout-audit:'.hash(
            'sha256',
            $normalizedLogin.'|'.$clientIp.'|'.(int) $ipBlocked.(int) $userIpBlocked.(int) $globalBlocked
        );

        if (! Cache::add($dedupeKey, true, 60)) {
            return;
        }

        $matchedUsers = User::query()
            ->where('email', $normalizedLogin)
            ->orWhereHas('profile', fn ($q) => $q->where('identifier_number', $loginInput))
            ->limit(2)
            ->get();

        $targetUser = $matchedUsers->count() === 1 ? $matchedUsers->first() : null;

        $reasons = array_values(array_filter([
            $ipBlocked ? 'ip_spraying' : null,
            $userIpBlocked ? 'identifier_ip_bruteforce' : null,
            $globalBlocked ? 'identifier_distributed_lockout' : null,
        ]));

        AuditLog::create([
            'school_id' => $targetUser?->school_id,
            'user_id' => $targetUser?->id,
            'actor_name' => $targetUser?->name ?? 'Percobaan Login Anonim',
            'actor_role' => $targetUser?->role ?? 'guest',
            'action' => 'auth.login_lockout',
            'target_type' => $targetUser ? 'user' : null,
            'target_id' => $targetUser ? (string) $targetUser->id : null,
            'details' => 'Pembatasan percobaan login dipicu ('.implode(', ', $reasons).') untuk identitas: '.Str::mask($loginInput, '*', 2, max(0, strlen($loginInput) - 4)).'.',
            'ip_address' => $clientIp,
        ]);
    }

    /**
     * Destroy an authenticated session.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->with('success', 'Berhasil keluar dari sistem Bitanic.');
    }
}
