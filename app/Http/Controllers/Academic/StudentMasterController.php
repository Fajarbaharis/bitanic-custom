<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Device;
use App\Models\School;
use App\Models\StudentGroup;
use App\Models\StudentReport;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\Auth\InitialPasswordGenerator;
use App\Services\Excel\ExcelTemplateService;
use App\Services\Tenancy\SchoolContextResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StudentMasterController extends Controller
{
    /**
     * Tampilkan data master siswa untuk sekolah aktif.
     */
    public function index(Request $request, SchoolContextResolver $contextResolver): View
    {
        $currentUser = $request->user();
        $context = $contextResolver->resolve($request, $currentUser);

        $targetSchoolId = $context->targetSchoolId;
        $selectedSchoolId = $context->selectedSchoolId;
        $schools = $context->schools;
        $isSuperuser = $context->isSuperuser;

        if (! $isSuperuser && ! $targetSchoolId) {
            abort(403, 'Akses ditolak: Akun administrator belum terasosiasi dengan sekolah aktif.');
        }

        $search = trim((string) $request->query('q', ''));
        $departmentFilter = $request->query('department_id');
        $classFilter = $request->query('classroom_id');
        $groupFilter = $request->query('student_group_id');
        $status = $request->query('status');

        $query = User::with(['profile.classroom.departmentProgram', 'profile.studentGroup', 'school'])
            ->where('role', 'siswa')
            ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($departmentFilter) {
            $query->whereHas('profile.classroom', fn ($pq) => $pq->where('department_id', (int) $departmentFilter));
        }

        if ($classFilter) {
            $query->whereHas('profile', fn ($pq) => $pq->where('classroom_id', (int) $classFilter));
        }

        if ($groupFilter) {
            $query->whereHas('profile', fn ($pq) => $pq->where('student_group_id', (int) $groupFilter));
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        if ($search !== '') {
            $tokens = array_filter(preg_split('/\s+/', trim($search)));
            foreach ($tokens as $token) {
                $lowerToken = mb_strtolower($token, 'UTF-8');
                $like = "%{$lowerToken}%";

                $query->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                        ->orWhereHas('profile', function ($pq) use ($like) {
                            $pq->whereRaw('LOWER(COALESCE(identifier_number, \'\')) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(COALESCE(phone, \'\')) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(COALESCE(assigned_kit_id, \'\')) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(COALESCE(group_name, \'\')) LIKE ?', [$like])
                                ->orWhereHas('studentGroup', function ($gq) use ($like) {
                                    $gq->whereRaw('LOWER(name) LIKE ?', [$like]);
                                });
                        });
                });
            }
        }

        $students = $query->paginate($this->resolvePerPage($request, 10))->withQueryString();

        $stats = [
            'total' => User::where('role', 'siswa')
                ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
                ->count(),
            'active' => User::where('role', 'siswa')
                ->where('is_active', true)
                ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
                ->count(),
            'in_class' => UserProfile::whereHas('user', function ($uq) use ($targetSchoolId) {
                $uq->where('role', 'siswa')
                    ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId));
            })->whereNotNull('classroom_id')->count(),
            'without_class' => UserProfile::whereHas('user', function ($uq) use ($targetSchoolId) {
                $uq->where('role', 'siswa')
                    ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId));
            })->whereNull('classroom_id')->count(),
        ];

        $departments = $targetSchoolId
            ? Department::where('school_id', $targetSchoolId)->where('is_active', true)->orderBy('name')->get()
            : collect();

        $classrooms = $targetSchoolId
            ? Classroom::where('school_id', $targetSchoolId)->orderBy('name')->get()
            : collect();

        $groups = $targetSchoolId
            ? StudentGroup::where('school_id', $targetSchoolId)->orderBy('name')->get()
            : collect();

        $devices = $targetSchoolId
            ? Device::where('school_id', $targetSchoolId)->where('is_active', true)->orderBy('name')->get()
            : collect();

        $pendingActivationByClass = [];
        $pendingActivationTotal = 0;
        if ($targetSchoolId) {
            $pendingStudents = User::query()
                ->with('profile:user_id,classroom_id')
                ->where('role', 'siswa')
                ->where('school_id', $targetSchoolId)
                ->where('must_change_password', true)
                ->get(['id']);

            $pendingActivationTotal = $pendingStudents->count();
            foreach ($pendingStudents as $ps) {
                $key = $ps->profile?->classroom_id ? (string) $ps->profile->classroom_id : 'unassigned';
                $pendingActivationByClass[$key] = ($pendingActivationByClass[$key] ?? 0) + 1;
            }
        }

        return view('pages.master.students.index', [
            'students' => $students,
            'stats' => $stats,
            'search' => $search,
            'currentDepartment' => $departmentFilter,
            'currentClass' => $classFilter,
            'currentGroup' => $groupFilter,
            'currentStatus' => $status,
            'schoolName' => $context->schoolName,
            'schools' => $schools,
            'selectedSchoolId' => $selectedSchoolId,
            'isSuperuser' => $isSuperuser,
            'departments' => $departments,
            'classrooms' => $classrooms,
            'groups' => $groups,
            'devices' => $devices,
            'pendingActivationTotal' => $pendingActivationTotal,
            'pendingActivationByClass' => $pendingActivationByClass,
        ]);
    }

    /**
     * Daftarkan siswa baru di sekolah aktif (via Pop-up Modal).
     */
    public function store(Request $request): RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang dapat mendaftarkan siswa.');
        }

        if ($currentUser->isSuperuser()) {
            $targetSchoolId = $request->input('school_id') ?? $request->query('school_id');
            if (! $targetSchoolId || ! School::where('id', $targetSchoolId)->where('status', 'active')->exists()) {
                return back()->withErrors(['school_id' => 'Target sekolah aktif wajib dipilih oleh superuser.'])->withInput();
            }
            $targetSchoolId = (int) $targetSchoolId;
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
            'identifier_number' => ['required', 'string', 'max:100'],
            'password' => ['nullable', 'string', 'min:8'],
            'phone' => ['nullable', 'string', 'max:50'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('school_id', $targetSchoolId)],
            'classroom_id' => ['nullable', 'integer', Rule::exists('classrooms', 'id')->where('school_id', $targetSchoolId)],
            'student_group_id' => ['nullable', 'integer', Rule::exists('student_groups', 'id')->where('school_id', $targetSchoolId)],
            'assigned_kit_id' => ['nullable', 'string', 'max:100'],
        ]);

        if (! empty($validated['password']) && InitialPasswordGenerator::matchesIdentifier($validated['password'], $validated['identifier_number'])) {
            return back()->withErrors([
                'password' => 'Kata sandi awal tidak boleh sama dengan NIS/NISN siswa.',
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
                'role' => 'siswa',
                'password' => Hash::make($initialPassword),
                'must_change_password' => true,
                'is_active' => true,
            ]);

            $department = ! empty($validated['department_id']) ? Department::find($validated['department_id']) : null;
            $classroom = ! empty($validated['classroom_id']) ? Classroom::find($validated['classroom_id']) : null;
            $group = ! empty($validated['student_group_id']) ? StudentGroup::find($validated['student_group_id']) : null;

            $departmentName = $classroom?->departmentProgram?->name ?? $classroom?->department ?? $department?->name ?? null;

            UserProfile::create([
                'user_id' => $user->id,
                'type' => 'siswa',
                'identifier_number' => trim($validated['identifier_number']),
                'department' => $departmentName,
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
                // Ignore mail transport in offline/demo
            }

            AuditLog::create([
                'school_id' => $targetSchoolId,
                'user_id' => $currentUser->id,
                'actor_name' => $currentUser->name,
                'actor_role' => $currentUser->role,
                'action' => 'Pendaftaran Akun Siswa',
                'details' => "Menambahkan siswa baru: {$user->name} ({$user->email}, NIS: ".($validated['identifier_number'] ?? '-').'). Akun aktif.',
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
            'identifier_number' => trim($validated['identifier_number']),
            'role' => 'siswa',
            'initial_password' => $initialPassword,
        ]]);

        $redirectParams = $currentUser->isSuperuser() ? ['school_id' => $targetSchoolId] : [];

        return redirect()->route('master.students.index', $redirectParams)
            ->with('success', "Akun siswa {$validated['name']} berhasil ditambahkan.")
            ->with('new_student_credential', [
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'identifier_number' => trim($validated['identifier_number']),
                'password' => $initialPassword,
                'download_url' => $downloadUrl,
            ]);
    }

    /**
     * Perbarui data siswa (via Pop-up Modal).
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang dapat memperbarui data siswa.');
        }

        if (! $currentUser->isSuperuser() && (int) $user->school_id !== (int) $currentUser->effectiveSchoolId()) {
            abort(403, 'Akses ditolak: Tidak dapat mengubah data pengguna sekolah lain.');
        }

        if ($user->role !== 'siswa') {
            abort(403, 'Akses ditolak: Target pengguna bukan merupakan akun siswa.');
        }

        $targetSchoolId = $user->school_id ?? $currentUser->effectiveSchoolId();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'identifier_number' => ['required', 'string', 'max:100'],
            'password' => ['nullable', 'string', 'min:8'],
            'phone' => ['nullable', 'string', 'max:50'],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('school_id', $targetSchoolId)],
            'classroom_id' => ['nullable', 'integer', Rule::exists('classrooms', 'id')->where('school_id', $targetSchoolId)],
            'student_group_id' => ['nullable', 'integer', Rule::exists('student_groups', 'id')->where('school_id', $targetSchoolId)],
            'assigned_kit_id' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('is_active', $validated) && ! $validated['is_active'] && $currentUser->id === $user->id) {
            return back()->withErrors(['user' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
        }

        DB::transaction(function () use ($validated, $user, $targetSchoolId, $currentUser) {
            $userData = [
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
            ];

            if (array_key_exists('is_active', $validated)) {
                $userData['is_active'] = (bool) $validated['is_active'];
            }

            if (! empty($validated['password'])) {
                $userData['password'] = Hash::make($validated['password']);
            }

            $user->update($userData);

            $department = ! empty($validated['department_id']) ? Department::find($validated['department_id']) : null;
            $classroom = ! empty($validated['classroom_id']) ? Classroom::find($validated['classroom_id']) : null;
            $group = ! empty($validated['student_group_id']) ? StudentGroup::find($validated['student_group_id']) : null;

            $profile = $user->profile()->firstOrCreate([], ['type' => 'siswa']);
            $departmentName = $classroom?->departmentProgram?->name ?? $classroom?->department ?? $department?->name ?? $profile->department;

            $profile->update([
                'type' => 'siswa',
                'identifier_number' => trim($validated['identifier_number']),
                'department' => $departmentName,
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
                'action' => 'Pembaruan Data Siswa',
                'details' => "Memperbarui profil akun siswa: {$user->name} ({$user->email}).",
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);
        });

        $redirectTo = $request->input('redirect_to');
        if ($redirectTo) {
            $parsedHost = parse_url($redirectTo, PHP_URL_HOST);
            $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
            $currentHost = $request->getHost();

            $isLoopback = in_array($parsedHost, ['localhost', '127.0.0.1', '::1'], true)
                && (in_array($currentHost, ['localhost', '127.0.0.1', '::1'], true) || in_array($appHost, ['localhost', '127.0.0.1', '::1'], true));

            if (str_starts_with($redirectTo, '/') || ! $parsedHost || $parsedHost === $currentHost || $parsedHost === $appHost || $isLoopback) {
                return redirect($redirectTo)->with('success', "Data siswa {$user->name} berhasil diperbarui.");
            }
        }

        $redirectParams = $currentUser->isSuperuser() ? ['school_id' => $targetSchoolId] : [];

        return redirect()->route('master.students.index', $redirectParams)
            ->with('success', "Data siswa {$user->name} berhasil diperbarui.");
    }

    /**
     * Aktifkan / Nonaktifkan status akun siswa.
     */
    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang dapat mengubah status akun.');
        }

        if (! $currentUser->isSuperuser() && (int) $user->school_id !== (int) $currentUser->effectiveSchoolId()) {
            abort(403, 'Akses ditolak: Tidak dapat mengubah status siswa sekolah lain.');
        }

        if ($user->role !== 'siswa') {
            abort(403, 'Akses ditolak: Target pengguna bukan merupakan akun siswa.');
        }

        if ($currentUser->id === $user->id) {
            return back()->withErrors(['user' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
        }

        $user->update(['is_active' => ! $user->is_active]);
        $statusLabel = $user->is_active ? 'diaktifkan' : 'dinonaktifkan';

        AuditLog::create([
            'school_id' => $user->school_id,
            'user_id' => $currentUser->id,
            'actor_name' => $currentUser->name,
            'actor_role' => $currentUser->role,
            'action' => 'Perubahan Status Akun Siswa',
            'details' => "Akun siswa {$user->name} ({$user->email}) berhasil {$statusLabel}.",
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        return back()->with('success', "Akun siswa {$user->name} berhasil {$statusLabel}.");
    }

    /**
     * Hapus akun siswa yang belum memiliki riwayat praktikum atau laporan.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang dapat menghapus akun siswa.');
        }

        if (! $currentUser->isSuperuser() && (int) $user->school_id !== (int) $currentUser->effectiveSchoolId()) {
            abort(403, 'Akses ditolak: Tidak dapat menghapus siswa sekolah lain.');
        }

        if ($user->role !== 'siswa') {
            abort(403, 'Akses ditolak: Target pengguna bukan merupakan akun siswa.');
        }

        if (! $currentUser->isSuperuser()) {
            $hasReports = StudentReport::where('user_id', $user->id)->exists();
            $hasAuditLogs = AuditLog::where('user_id', $user->id)->exists();

            if ($hasReports || $hasAuditLogs) {
                return back()->withErrors([
                    'user' => 'Siswa memiliki riwayat laporan praktikum atau log sistem aktif. Gunakan tombol Nonaktifkan Akun untuk mengarsipkan siswa tanpa merusak riwayat nilai.',
                ]);
            }
        }

        $userName = $user->name;
        $userEmail = $user->email;
        $schoolId = $user->school_id;

        DB::transaction(function () use ($user, $currentUser, $userName, $userEmail, $schoolId) {
            if ($currentUser->isSuperuser()) {
                StudentGroup::where('leader_id', $user->id)->update(['leader_id' => null]);
                $user->studentReports()->delete();
            }

            $user->profile()?->delete();
            $user->delete();

            $logDetails = $currentUser->isSuperuser()
                ? "Akun siswa {$userName} ({$userEmail}) berhasil dihapus oleh Superuser. Kepemimpinan kelompok dan laporan terkait telah dibersihkan."
                : "Akun siswa tanpa riwayat {$userName} ({$userEmail}) berhasil dihapus.";

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $currentUser->id,
                'actor_name' => $currentUser->name,
                'actor_role' => $currentUser->role,
                'action' => 'Penghapusan Akun Siswa',
                'details' => $logDetails,
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);
        });

        $redirectTo = $request->input('redirect_to');
        if ($redirectTo) {
            $parsedHost = parse_url($redirectTo, PHP_URL_HOST);
            $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
            $currentHost = $request->getHost();

            $isLoopback = in_array($parsedHost, ['localhost', '127.0.0.1', '::1'], true)
                && (in_array($currentHost, ['localhost', '127.0.0.1', '::1'], true) || in_array($appHost, ['localhost', '127.0.0.1', '::1'], true));

            if (str_starts_with($redirectTo, '/') || ! $parsedHost || $parsedHost === $currentHost || $parsedHost === $appHost || $isLoopback) {
                return redirect($redirectTo)->with('success', "Akun siswa {$userName} berhasil dihapus.");
            }
        }

        $redirectParams = $currentUser->isSuperuser() ? ['school_id' => $schoolId] : [];

        return redirect()->route('master.students.index', $redirectParams)
            ->with('success', "Akun siswa {$userName} berhasil dihapus.");
    }

    /**
     * Reset a single student's password to a new one-time random initial password.
     */
    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang berwenang mereset kata sandi siswa.');
        }

        if ($user->role !== 'siswa') {
            abort(403, 'Aksi ini hanya berlaku untuk akun siswa.');
        }

        if (! $currentUser->isSuperuser() && (int) $user->school_id !== (int) $currentUser->effectiveSchoolId()) {
            abort(403, 'Akses ditolak: Tidak dapat mereset kata sandi siswa sekolah lain.');
        }

        $newPassword = InitialPasswordGenerator::generate();

        $user->forceFill([
            'password' => Hash::make($newPassword),
            'must_change_password' => true,
        ])->save();

        AuditLog::create([
            'school_id' => $user->school_id,
            'user_id' => $currentUser->id,
            'actor_name' => $currentUser->name,
            'actor_role' => $currentUser->role,
            'action' => 'Reset Kata Sandi Siswa',
            'details' => "Mereset kata sandi awal untuk siswa {$user->name} ({$user->email}) dengan wajib ganti sandi pada login berikutnya.",
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        $user->loadMissing('profile.classroom');
        $downloadUrl = InitialPasswordGenerator::issueOneTimeDownloadUrl($currentUser->id, [[
            'classroom' => $user->profile?->classroom?->name ?? ($user->profile?->class_grade ?? 'Tanpa Kelas'),
            'name' => $user->name,
            'email' => $user->email,
            'identifier_number' => $user->profile?->identifier_number ?? '—',
            'role' => 'siswa',
            'initial_password' => $newPassword,
        ]]);

        $redirectParams = $currentUser->isSuperuser() && $user->school_id ? ['school_id' => $user->school_id] : [];

        return redirect()->route('master.students.index', $redirectParams)
            ->with('success', "Kata sandi awal baru untuk {$user->name} berhasil dibuat.")
            ->with('new_student_credential', [
                'name' => $user->name,
                'email' => $user->email,
                'identifier_number' => $user->profile?->identifier_number ?? '—',
                'password' => $newPassword,
                'download_url' => $downloadUrl,
            ]);
    }

    /**
     * Generate fresh one-time random passwords for unactivated students (must_change_password = true)
     * scoped by school and optionally by classroom, then download as a neat .xlsx file.
     */
    public function exportPendingCredentials(Request $request, ExcelTemplateService $excelService): BinaryFileResponse|RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang berwenang mengekspor kredensial siswa.');
        }

        if ($currentUser->isSuperuser()) {
            $targetSchoolId = $request->input('school_id') ?? $request->query('school_id');
            if (! $targetSchoolId || ! School::where('id', $targetSchoolId)->where('status', 'active')->exists()) {
                return back()->withErrors(['school_id' => 'Target sekolah aktif wajib dipilih terlebih dahulu.']);
            }
            $targetSchoolId = (int) $targetSchoolId;
        } else {
            $targetSchoolId = $currentUser->effectiveSchoolId();
            if (! $targetSchoolId) {
                abort(403, 'Akun admin belum diasosiasikan dengan sekolah.');
            }
        }

        $validated = $request->validate([
            'classroom_id' => ['nullable', 'string', 'max:50'],
        ]);

        $classroomFilter = $validated['classroom_id'] ?? '';
        $classroomLabel = 'Semua_Kelas';

        $query = User::query()
            ->with(['profile.classroom'])
            ->where('role', 'siswa')
            ->where('school_id', $targetSchoolId)
            ->where('must_change_password', true)
            ->orderBy('name');

        if ($classroomFilter === 'unassigned') {
            $classroomLabel = 'Tanpa_Kelas';
            $query->whereHas('profile', fn ($q) => $q->whereNull('classroom_id'));
        } elseif ($classroomFilter !== '' && ctype_digit($classroomFilter)) {
            $classroom = Classroom::where('id', (int) $classroomFilter)
                ->where('school_id', $targetSchoolId)
                ->first();

            if (! $classroom) {
                abort(403, 'Akses ditolak: Kelas bukan milik sekolah ini.');
            }

            $classroomLabel = preg_replace('/[^A-Za-z0-9_-]+/', '_', $classroom->name) ?: 'Kelas';
            $query->whereHas('profile', fn ($q) => $q->where('classroom_id', $classroom->id));
        }

        $students = $query->get();

        if ($students->isEmpty()) {
            return back()->with('warning', 'Tidak ada siswa berstatus belum aktivasi pada pilihan kelas tersebut.');
        }

        $credentials = [];

        DB::transaction(function () use ($students, $targetSchoolId, $currentUser, $classroomLabel, $request, &$credentials) {
            foreach ($students as $student) {
                $newPassword = InitialPasswordGenerator::generate();

                $student->forceFill([
                    'password' => Hash::make($newPassword),
                    'must_change_password' => true,
                ])->save();

                $credentials[] = [
                    'classroom' => $student->profile?->classroom?->name ?? ($student->profile?->class_grade ?? 'Tanpa Kelas'),
                    'name' => $student->name,
                    'email' => $student->email,
                    'identifier_number' => $student->profile?->identifier_number ?? '—',
                    'role' => 'siswa',
                    'initial_password' => $newPassword,
                ];
            }

            AuditLog::create([
                'school_id' => $targetSchoolId,
                'user_id' => $currentUser->id,
                'actor_name' => $currentUser->name,
                'actor_role' => $currentUser->role,
                'action' => 'Ekspor Kredensial Siswa Belum Aktivasi',
                'details' => 'Mereset & mengekspor '.count($credentials)." kredensial awal siswa belum aktivasi ({$classroomLabel}) ke .xlsx.",
                'ip_address' => $request->ip() ?? '127.0.0.1',
            ]);
        });

        $filePath = $excelService->generateInitialCredentialsExport($credentials);
        $filename = 'kredensial_belum_aktivasi_'.$classroomLabel.'_'.now('Asia/Jakarta')->format('Ymd_His').'.xlsx';

        return response()->download($filePath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
