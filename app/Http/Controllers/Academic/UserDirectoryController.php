<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\School;
use App\Models\StudentGroup;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\Auth\InitialPasswordGenerator;
use App\Services\Tenancy\SchoolContextResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserDirectoryController extends Controller
{
    /**
     * Display the school student and teacher directory.
     */
    public function index(Request $request, SchoolContextResolver $contextResolver): View
    {
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);

        $targetSchoolId = $context->targetSchoolId;
        $selectedSchoolId = $context->selectedSchoolId;
        $schools = $context->schools;
        $isSuperuser = $context->isSuperuser;
        $isAdmin = $user && ($user->isSuperuser() || $user->isSchoolAdmin());

        $role = $request->query('role');
        $search = trim((string) $request->query('q', ''));

        $query = User::with(['profile.classroom', 'profile.studentGroup', 'school'])
            ->whereIn('role', ['siswa', 'guru', 'superuser', 'admin', 'admin_sekolah', 'super_admin_sekolah'])
            ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->orderBy('role')
            ->orderBy('name');

        if ($role && in_array($role, ['siswa', 'guru', 'superuser', 'admin', 'admin_sekolah', 'super_admin_sekolah'], true)) {
            if (in_array($role, ['superuser', 'admin', 'admin_sekolah', 'super_admin_sekolah'], true)) {
                $query->whereIn('role', ['superuser', 'admin', 'admin_sekolah', 'super_admin_sekolah']);
            } else {
                $query->where('role', $role);
            }
        }

        if ($search !== '') {
            $tokens = array_filter(preg_split('/\s+/', trim($search)));

            foreach ($tokens as $token) {
                $lowerToken = mb_strtolower($token, 'UTF-8');
                $like = "%{$lowerToken}%";

                $query->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(role, \'\')) LIKE ?', [$like])
                        ->orWhereHas('profile', function ($profileQuery) use ($like) {
                            $profileQuery->whereRaw('LOWER(COALESCE(identifier_number, \'\')) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(COALESCE(class_grade, \'\')) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(COALESCE(specialization, \'\')) LIKE ?', [$like]);
                        })
                        ->orWhereHas('school', function ($sq) use ($like) {
                            $sq->whereRaw('LOWER(name) LIKE ?', [$like]);
                        });
                });
            }
        }

        $users = $query->paginate($this->resolvePerPage($request, 10))->withQueryString();

        $stats = [
            'students' => User::where('role', 'siswa')
                ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
                ->count(),
            'teachers' => User::where('role', 'guru')
                ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
                ->count(),
            'admins' => User::whereIn('role', ['superuser', 'admin', 'admin_sekolah', 'super_admin_sekolah'])
                ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
                ->count(),
        ];

        $schoolName = $context->schoolName;

        $classrooms = $targetSchoolId
            ? Classroom::where('school_id', $targetSchoolId)->orderBy('name')->get()
            : collect();

        $groups = $targetSchoolId
            ? StudentGroup::where('school_id', $targetSchoolId)->orderBy('name')->get()
            : collect();

        $devices = $targetSchoolId
            ? Device::where('school_id', $targetSchoolId)->where('is_active', true)->orderBy('name')->get()
            : collect();

        return view('pages.users.user-directory', [
            'users' => $users,
            'stats' => $stats,
            'currentRole' => $role,
            'search' => $search,
            'schoolName' => $schoolName,
            'schools' => $schools,
            'selectedSchoolId' => $selectedSchoolId,
            'isSuperuser' => $isSuperuser,
            'isAdmin' => $isAdmin,
            'classrooms' => $classrooms,
            'groups' => $groups,
            'devices' => $devices,
        ]);
    }

    /**
     * Store a newly created teacher or student account.
     */
    public function store(Request $request): RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang dapat menambahkan akun pengguna.');
        }

        $allowedCreateRoles = $currentUser->isSuperuser()
            ? ['siswa', 'guru', 'super_admin_sekolah']
            : ['siswa', 'guru'];
        $isCreatingSuperSchoolAdmin = $currentUser->isSuperuser() && $request->input('role') === 'super_admin_sekolah';

        if ($currentUser->isSuperuser()) {
            $rawSchoolId = $request->input('school_id') ?? $request->query('school_id');
            if ($isCreatingSuperSchoolAdmin && ($rawSchoolId === null || $rawSchoolId === '')) {
                $targetSchoolId = null;
            } else {
                if (! $rawSchoolId || ! School::where('id', $rawSchoolId)->where('status', 'active')->exists()) {
                    return back()->withErrors(['school_id' => 'Target sekolah aktif wajib dipilih oleh superuser.'])->withInput();
                }
                $targetSchoolId = (int) $rawSchoolId;
            }
        } else {
            $targetSchoolId = $currentUser->effectiveSchoolId();
            if (! $targetSchoolId) {
                abort(403, 'Akun admin belum diasosiasikan dengan sekolah.');
            }
        }

        $validated = $request->validate([
            'school_id' => ['nullable', 'integer', 'exists:schools,id'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', 'string', Rule::in($allowedCreateRoles)],
            'identifier_number' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:50'],
            'department' => ['nullable', 'string', 'max:255'],
            'specialization' => ['nullable', 'string', 'max:255'],
            'classroom_id' => ['nullable', 'integer', Rule::exists('classrooms', 'id')->where('school_id', $targetSchoolId)],
            'student_group_id' => ['nullable', 'integer', Rule::exists('student_groups', 'id')->where('school_id', $targetSchoolId)],
            'assigned_kit_id' => ['nullable', 'string', 'max:100'],
            'password' => ['nullable', 'string', Password::min(8)->letters()->mixedCase()->numbers()],
        ]);

        if (! empty($validated['password']) && InitialPasswordGenerator::matchesIdentifier($validated['password'], $validated['identifier_number'] ?? null)) {
            return back()->withErrors([
                'password' => 'Kata sandi awal tidak boleh sama dengan NIS/NIP pengguna.',
            ])->withInput();
        }

        $initialPassword = ! empty($validated['password'])
            ? $validated['password']
            : InitialPasswordGenerator::generate();

        DB::transaction(function () use ($validated, $targetSchoolId, $currentUser, $initialPassword) {
            $user = User::create([
                'school_id' => $targetSchoolId,
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'role' => $validated['role'],
                'password' => Hash::make($initialPassword),
                'must_change_password' => true,
                'is_active' => true,
            ]);

            $classroom = ! empty($validated['classroom_id']) ? Classroom::find($validated['classroom_id']) : null;
            $group = ! empty($validated['student_group_id']) ? StudentGroup::find($validated['student_group_id']) : null;

            $profileType = ($validated['role'] === 'siswa') ? 'siswa' : 'guru';

            UserProfile::create([
                'user_id' => $user->id,
                'type' => $profileType,
                'identifier_number' => ! empty($validated['identifier_number']) ? trim($validated['identifier_number']) : null,
                'department' => ! empty($validated['department']) ? trim($validated['department']) : ($classroom?->departmentProgram?->name ?? $classroom?->department ?? null),
                'specialization' => ! empty($validated['specialization']) ? trim($validated['specialization']) : null,
                'class_grade' => $classroom?->name,
                'classroom_id' => $classroom?->id,
                'group_name' => $group?->name,
                'student_group_id' => $group?->id,
                'assigned_kit_id' => ! empty($validated['assigned_kit_id']) ? trim($validated['assigned_kit_id']) : null,
                'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
            ]);

            try {
                $token = app('auth.password.broker')->createToken($user);
                $user->sendPasswordResetNotification($token);
            } catch (\Throwable $e) {
                // Ignore mail transport issues in demo/offline environments
            }

            AuditLog::create([
                'school_id' => $targetSchoolId,
                'user_id' => $currentUser->id,
                'actor_name' => $currentUser->name,
                'actor_role' => $currentUser->role,
                'action' => 'Pendaftaran Akun Pengguna',
                'details' => "Menambahkan akun baru: {$user->name} ({$user->email}, peran: {$user->role}). Tautan aktivasi/setelan kata sandi dikirimkan secara aman.",
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);
        });

        $classroomName = ! empty($validated['classroom_id'])
            ? (Classroom::where('id', $validated['classroom_id'])->value('name') ?? 'Tanpa Kelas')
            : 'Tanpa Kelas';

        $downloadUrl = InitialPasswordGenerator::issueOneTimeDownloadUrl($currentUser->id, [[
            'classroom' => $classroomName,
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'identifier_number' => ! empty($validated['identifier_number']) ? trim($validated['identifier_number']) : '—',
            'role' => $validated['role'],
            'initial_password' => $initialPassword,
        ]]);

        $redirectParams = $currentUser->isSuperuser() ? ['school_id' => $targetSchoolId] : [];

        return redirect()->route('users.index', $redirectParams)
            ->with('success', "Akun {$validated['name']} berhasil didaftarkan dan tautan aktivasi telah dikirimkan.")
            ->with('new_student_credential', [
                'title' => match ($validated['role']) {
                    'guru' => 'Kredensial Awal Guru (Sekali Lihat — Segera Catat/Bagikan)',
                    'siswa' => 'Kredensial Awal Siswa (Sekali Lihat — Segera Catat/Bagikan)',
                    default => 'Kredensial Awal Administrator (Sekali Lihat — Segera Catat/Bagikan)',
                },
                'identifier_label' => $validated['role'] === 'siswa' ? 'NIS' : ($validated['role'] === 'guru' ? 'NIP/NUPTK' : 'ID'),
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'identifier_number' => ! empty($validated['identifier_number']) ? trim($validated['identifier_number']) : '—',
                'password' => $initialPassword,
                'download_url' => $downloadUrl,
            ]);
    }

    /**
     * Update an existing teacher or student account.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang dapat memperbarui akun pengguna.');
        }

        if (! $currentUser->isSuperuser() && (int) $user->school_id !== (int) $currentUser->effectiveSchoolId()) {
            abort(403, 'Akses ditolak: Tidak dapat mengubah data pengguna sekolah lain.');
        }

        // Security Hardening (P0): Tenant administrators manage guru/siswa only.
        // Cannot grant, edit, deactivate or delete privileged administrator accounts.
        if (! $currentUser->isSuperuser() && ($user->isSuperuser() || $user->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Administrator sekolah tidak diizinkan mengubah akun administrator.');
        }

        // Users cannot change their own role
        if ($currentUser->id === $user->id && $request->has('role') && $request->input('role') !== $user->role) {
            abort(403, 'Akses ditolak: Anda tidak dapat mengubah peran akun Anda sendiri.');
        }

        $targetSchoolId = $user->school_id ?? $currentUser->effectiveSchoolId();

        // Role assignment: Tenant admins can only assign guru or siswa. Privileged role assignment requires superuser.
        $allowedRoles = $currentUser->isSuperuser()
            ? ['siswa', 'guru', 'admin_sekolah', 'super_admin_sekolah', 'admin']
            : ['siswa', 'guru'];

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', 'string', Rule::in($allowedRoles)],
            'identifier_number' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:50'],
            'department' => ['nullable', 'string', 'max:255'],
            'specialization' => ['nullable', 'string', 'max:255'],
            'classroom_id' => ['nullable', 'integer', Rule::exists('classrooms', 'id')->where('school_id', $targetSchoolId)],
            'student_group_id' => ['nullable', 'integer', Rule::exists('student_groups', 'id')->where('school_id', $targetSchoolId)],
            'assigned_kit_id' => ['nullable', 'string', 'max:100'],
            'password' => ['nullable', 'string', Password::min(8)->letters()->mixedCase()->numbers()],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('is_active', $validated) && ! $validated['is_active'] && $currentUser->id === $user->id) {
            return back()->withErrors(['user' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
        }

        $newPassword = ! empty($validated['password']) ? $validated['password'] : null;
        if ($newPassword !== null && (
            InitialPasswordGenerator::matchesIdentifier($newPassword, $validated['identifier_number'] ?? null)
            || InitialPasswordGenerator::matchesIdentifier($newPassword, $user->profile?->identifier_number)
            || InitialPasswordGenerator::matchesIdentifier($newPassword, $validated['email'])
        )) {
            return back()->withErrors([
                'password' => 'Kata sandi baru tidak boleh sama dengan NIS/NIP atau email pengguna.',
            ])->withInput();
        }

        DB::transaction(function () use ($validated, $user, $targetSchoolId, $currentUser, $newPassword) {
            $userData = [
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'role' => $validated['role'],
            ];

            if (array_key_exists('is_active', $validated)) {
                $userData['is_active'] = (bool) $validated['is_active'];
            }

            if ($newPassword !== null) {
                $userData['password'] = Hash::make($newPassword);
                $userData['must_change_password'] = true;
            }

            $user->update($userData);

            $classroom = ! empty($validated['classroom_id']) ? Classroom::find($validated['classroom_id']) : null;
            $group = ! empty($validated['student_group_id']) ? StudentGroup::find($validated['student_group_id']) : null;

            $profileType = ($validated['role'] === 'siswa') ? 'siswa' : 'guru';

            $profile = $user->profile()->firstOrCreate([], ['type' => $profileType]);
            $profile->update([
                'type' => $profileType,
                'identifier_number' => ! empty($validated['identifier_number']) ? trim($validated['identifier_number']) : null,
                'department' => ! empty($validated['department']) ? trim($validated['department']) : $profile->department,
                'specialization' => ! empty($validated['specialization']) ? trim($validated['specialization']) : null,
                'class_grade' => $classroom?->name ?? $profile->class_grade,
                'classroom_id' => $classroom?->id,
                'group_name' => $group?->name ?? $profile->group_name,
                'student_group_id' => $group?->id,
                'assigned_kit_id' => ! empty($validated['assigned_kit_id']) ? trim($validated['assigned_kit_id']) : null,
                'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
            ]);

            AuditLog::create([
                'school_id' => $targetSchoolId,
                'user_id' => $currentUser->id,
                'actor_name' => $currentUser->name,
                'actor_role' => $currentUser->role,
                'action' => 'Pembaruan Data Pengguna',
                'details' => "Memperbarui profil akun: {$user->name} ({$user->email}, peran: {$user->role}).",
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);
        });

        $credentialFlash = null;
        if ($newPassword !== null) {
            $classroomName = ! empty($validated['classroom_id'])
                ? (Classroom::where('id', $validated['classroom_id'])->value('name') ?? 'Tanpa Kelas')
                : ($user->profile?->class_grade ?? 'Tanpa Kelas');

            $identifierValue = ! empty($validated['identifier_number'])
                ? trim($validated['identifier_number'])
                : ($user->profile?->identifier_number ?? '—');

            $downloadUrl = InitialPasswordGenerator::issueOneTimeDownloadUrl($currentUser->id, [[
                'classroom' => $classroomName,
                'name' => $user->name,
                'email' => $user->email,
                'identifier_number' => $identifierValue,
                'role' => $user->role,
                'initial_password' => $newPassword,
            ]]);

            $credentialFlash = [
                'title' => match ($user->role) {
                    'guru' => 'Kredensial Awal Guru (Sekali Lihat — Segera Catat/Bagikan)',
                    'siswa' => 'Kredensial Awal Siswa (Sekali Lihat — Segera Catat/Bagikan)',
                    default => 'Kredensial Awal Administrator (Sekali Lihat — Segera Catat/Bagikan)',
                },
                'identifier_label' => $user->role === 'siswa' ? 'NIS' : ($user->role === 'guru' ? 'NIP/NUPTK' : 'ID'),
                'name' => $user->name,
                'email' => $user->email,
                'identifier_number' => $identifierValue,
                'password' => $newPassword,
                'download_url' => $downloadUrl,
            ];
        }

        $redirectTo = $request->input('redirect_to');
        if ($redirectTo) {
            $parsedHost = parse_url($redirectTo, PHP_URL_HOST);
            $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
            $currentHost = $request->getHost();

            $isLoopback = in_array($parsedHost, ['localhost', '127.0.0.1', '::1'], true)
                && (in_array($currentHost, ['localhost', '127.0.0.1', '::1'], true) || in_array($appHost, ['localhost', '127.0.0.1', '::1'], true));

            if (str_starts_with($redirectTo, '/') || ! $parsedHost || $parsedHost === $currentHost || $parsedHost === $appHost || $isLoopback) {
                $response = redirect($redirectTo)
                    ->with('success', "Data pengguna {$user->name} berhasil diperbarui.");

                return $credentialFlash !== null
                    ? $response->with('new_student_credential', $credentialFlash)
                    : $response;
            }
        }

        $redirectParams = $currentUser->isSuperuser() ? ['school_id' => $targetSchoolId] : [];

        $response = redirect()->route('users.index', $redirectParams)
            ->with('success', "Data pengguna {$user->name} berhasil diperbarui.");

        return $credentialFlash !== null
            ? $response->with('new_student_credential', $credentialFlash)
            : $response;
    }

    /**
     * Toggle the active status of an account (safe deactivation).
     */
    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang dapat mengubah status akun.');
        }

        if (! $currentUser->isSuperuser() && (int) $user->school_id !== (int) $currentUser->effectiveSchoolId()) {
            abort(403, 'Akses ditolak: Tidak dapat mengubah status pengguna sekolah lain.');
        }

        if ($currentUser->id === $user->id) {
            return back()->withErrors(['user' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
        }

        // Security Hardening (P0): Tenant administrators cannot deactivate administrator accounts
        if (! $currentUser->isSuperuser() && ($user->isSuperuser() || $user->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Administrator sekolah tidak diizinkan menonaktifkan akun administrator.');
        }

        $user->update(['is_active' => ! $user->is_active]);
        $statusLabel = $user->is_active ? 'diaktifkan' : 'dinonaktifkan';

        AuditLog::create([
            'school_id' => $user->school_id,
            'user_id' => $currentUser->id,
            'actor_name' => $currentUser->name,
            'actor_role' => $currentUser->role,
            'action' => 'Perubahan Status Akun Pengguna',
            'details' => "Akun {$user->name} ({$user->email}) berhasil {$statusLabel}.",
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        return back()->with('success', "Akun {$user->name} berhasil {$statusLabel}.");
    }

    /**
     * Safely destroy a user account if no historic records exist.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang dapat menghapus akun.');
        }

        if (! $currentUser->isSuperuser() && (int) $user->school_id !== (int) $currentUser->effectiveSchoolId()) {
            abort(403, 'Akses ditolak: Tidak dapat menghapus pengguna sekolah lain.');
        }

        if ($currentUser->id === $user->id) {
            return back()->withErrors(['user' => 'Anda tidak dapat menghapus akun Anda sendiri.']);
        }

        // Security Hardening (P0): Tenant administrators cannot delete administrator accounts
        if (! $currentUser->isSuperuser() && ($user->isSuperuser() || $user->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Administrator sekolah tidak diizinkan menghapus akun administrator.');
        }

        if (! $currentUser->isSuperuser()) {
            $hasReports = $user->studentReports()->exists();
            $hasAuditLogs = AuditLog::where('user_id', $user->id)->exists();
            $hasHomeroom = Classroom::where('homeroom_teacher_id', $user->id)->exists();
            $hasGroupLeader = StudentGroup::where('leader_id', $user->id)->exists();

            if ($hasReports || $hasAuditLogs || $hasHomeroom || $hasGroupLeader) {
                return back()->withErrors([
                    'user' => 'Pengguna memiliki riwayat laporan, audit, atau penugasan akademik aktif. Gunakan fitur Nonaktifkan Akun untuk mengarsipkan pengguna tanpa menghapus riwayat.',
                ]);
            }
        }

        $userName = $user->name;
        $userEmail = $user->email;
        $schoolId = $user->school_id;

        DB::transaction(function () use ($user, $currentUser, $userName, $userEmail, $schoolId) {
            if ($currentUser->isSuperuser()) {
                Classroom::where('homeroom_teacher_id', $user->id)->update(['homeroom_teacher_id' => null]);
                StudentGroup::where('leader_id', $user->id)->update(['leader_id' => null]);
                $user->studentReports()->delete();
            }

            $user->profile()?->delete();
            $user->delete();

            $logDetails = $currentUser->isSuperuser()
                ? "Akun pengguna {$userName} ({$userEmail}) berhasil dihapus oleh Superuser. Penugasan terkait (guru pembimbing / kelompok / laporan) telah dikosongkan."
                : "Akun tanpa riwayat {$userName} ({$userEmail}) berhasil dihapus.";

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $currentUser->id,
                'actor_name' => $currentUser->name,
                'actor_role' => $currentUser->role,
                'action' => 'Penghapusan Akun Pengguna',
                'details' => $logDetails,
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);
        });

        return back()->with('success', "Akun {$userName} berhasil dihapus.");
    }
}
