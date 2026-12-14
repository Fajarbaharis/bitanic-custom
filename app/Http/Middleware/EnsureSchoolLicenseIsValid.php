<?php

namespace App\Http\Middleware;

use App\Models\SchoolLicense;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSchoolLicenseIsValid
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Safety Rollout Gate: If enforcement feature flag is disabled, bypass check
        if (! config('license.enforcement_enabled', false)) {
            return $next($request);
        }

        // 2. Unauthenticated requests bypass (guest routes, login, etc.)
        if (! auth()->check()) {
            return $next($request);
        }

        $user = auth()->user();

        // 3. Platform Superuser is never locked out
        if ($user->isSuperuser()) {
            return $next($request);
        }

        // 4. Allowlist: Routes and paths that must always remain accessible for all users,
        // or dedicated superuser master management routes where RBAC enforces 403
        if (
            $request->routeIs(
                'logout',
                'school.license.show',
                'school.license.expired',
                'password.*',
                'api.regions.*',
                'master.*',
                'display.*'
            ) || $request->is('school/license*', 'logout', 'master/*', 'display/*')
        ) {
            return $next($request);
        }

        // 5. Fail-closed: Authenticated non-Superuser accounts must have valid school association
        $effectiveSchoolId = $user->effectiveSchoolId();
        if (! $effectiveSchoolId) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Identitas tenant institusi tidak valid atau belum terasosiasi dengan sekolah resmi.',
                    'license_status' => 'invalid_tenant',
                ], 403);
            }

            auth()->logout();

            return redirect()->route('login')
                ->withErrors(['email' => 'Akun pengguna Anda tidak terasosiasi dengan institusi sekolah yang sah.']);
        }

        // 6. Check school existence and active status
        $school = $user->effectiveSchool();
        if (! $school || $school->status !== 'active') {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Institusi sekolah akun Anda tidak aktif atau tidak ditemukan pada sistem.',
                    'license_status' => 'inactive_school',
                ], 403);
            }

            auth()->logout();

            return redirect()->route('login')
                ->withErrors(['email' => 'Institusi sekolah akun Anda saat ini tidak berstatus aktif.']);
        }

        // 7. Check school license entitlement
        $license = $school->license;

        // Condition A: School license is not initialized yet -> lock all operational & settings pages
        if (! $license) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Lisensi LMS Bitanic untuk sekolah Anda belum diinisialisasi.',
                    'license_status' => 'uninitialized',
                    'redirect' => route('school.license.expired'),
                ], 403);
            }

            if ($user->isAdmin()) {
                return redirect()->route('school.license.show')
                    ->with('error', 'Lisensi LMS Bitanic untuk sekolah Anda belum diinisialisasi oleh Superuser Bitanic. Operasi sistem dibatasi.');
            }

            // Guru and Siswa: redirect to polite suspension / waiting notice page
            return redirect()->route('school.license.expired');
        }

        $status = $license->computed_status;

        // Condition B: License is active -> allow full operational access
        if ($status === SchoolLicense::STATUS_ACTIVE) {
            return $next($request);
        }

        // Condition C1: License is EXPIRED -> allow school admins read-only (GET/HEAD) for Master Data & History/Reports,
        // while blocking all mutations and active practicum/IoT execution routes.
        if ($status === SchoolLicense::STATUS_EXPIRED && $user->isAdmin()) {
            $isReadOnlyMethod = $request->isMethod('GET') || $request->isMethod('HEAD');
            $isAllowedExpiredReadRoute = $request->routeIs(
                'dashboard',
                'profile.edit',
                'settings.index',
                'settings.audit-export',
                'classes.index',
                'classes.show',
                'master.teachers.index',
                'master.students.index',
                'users.index',
                'trainer-kits.index',
                'reports.index',
                'reports.show',
                'reports.export',
                'telemetry.history',
                'telemetry.history.export',
                'analytics.index',
                'schedules.index',
                'modules.index',
                'modules.show',
                'irrigation.index',
                'irrigation.status',
                'media.index',
                'media.show',
                'assessment.*'
            );

            if ($isReadOnlyMethod && $isAllowedExpiredReadRoute) {
                return $next($request);
            }
        }

        // Condition C2: License is NOT active (expired blocked route/mutation, pending, suspended, etc.)
        if ($request->expectsJson()) {
            $jsonMessage = match ($status) {
                SchoolLicense::STATUS_EXPIRED => 'Masa berlaku lisensi LMS Bitanic sekolah Anda telah berakhir. Hanya akses baca (read-only) untuk data master dan riwayat yang tersedia.',
                SchoolLicense::STATUS_PENDING => 'Lisensi LMS Bitanic sekolah Anda berstatus Menunggu Efektif dan belum aktif.',
                default => 'Lisensi LMS Bitanic sekolah Anda saat ini tidak aktif.',
            };

            return response()->json([
                'message' => $jsonMessage,
                'license_status' => $status,
                'redirect' => route('school.license.expired'),
            ], 403);
        }

        // Tenant Admins get redirected to the license overview page with specific status warning
        if ($user->isAdmin()) {
            if ($status === SchoolLicense::STATUS_EXPIRED) {
                $formattedExp = $license->expiration_date?->format('d/m/Y') ?? 'sebelumnya';

                return redirect()->route('school.license.show')
                    ->with('error', "Masa berlaku lisensi LMS Bitanic sekolah Anda telah berakhir pada {$formattedExp}. Mode hanya-baca aktif: perubahan data dan praktikum baru dibatasi hingga lisensi diperpanjang.");
            }

            if ($status === SchoolLicense::STATUS_PENDING) {
                $formattedStart = $license->start_date?->format('d/m/Y') ?? 'jadwal efektif';

                return redirect()->route('school.license.show')
                    ->with('error', "Lisensi LMS Bitanic sekolah Anda berstatus Menunggu Efektif (mulai {$formattedStart}). Operasi sistem belum dapat digunakan.");
            }

            return redirect()->route('school.license.show')
                ->with('error', 'Status lisensi LMS Bitanic sekolah Anda saat ini tidak aktif. Silakan hubungi Superuser Bitanic.');
        }

        // Guru and Siswa: Redirect to polite suspension notice page
        return redirect()->route('school.license.expired');
    }
}
