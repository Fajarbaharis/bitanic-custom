<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\School;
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
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TeacherMasterController extends Controller
{
    /**
     * Tampilkan data master guru untuk sekolah aktif.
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
        $status = $request->query('status');

        $query = User::with(['profile', 'school'])
            ->where('role', 'guru')
            ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->orderBy('name');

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
                                ->orWhereRaw('LOWER(COALESCE(specialization, \'\')) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(COALESCE(department, \'\')) LIKE ?', [$like]);
                        });
                });
            }
        }

        $teachers = $query->paginate($this->resolvePerPage($request, 10))->withQueryString();

        $stats = [
            'total' => User::where('role', 'guru')
                ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
                ->count(),
            'active' => User::where('role', 'guru')
                ->where('is_active', true)
                ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
                ->count(),
            'inactive' => User::where('role', 'guru')
                ->where('is_active', false)
                ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
                ->count(),
            'homeroom' => $targetSchoolId
                ? Classroom::where('school_id', $targetSchoolId)->whereNotNull('homeroom_teacher_id')->distinct('homeroom_teacher_id')->count()
                : 0,
        ];

        $departments = $targetSchoolId
            ? Department::where('school_id', $targetSchoolId)->where('is_active', true)->orderBy('name')->get()
            : collect();

        $classrooms = $targetSchoolId
            ? Classroom::with('homeroomTeacher:id,name')->where('school_id', $targetSchoolId)->orderBy('name')->get()
            : collect();

        $pendingActivationTotal = User::where('role', 'guru')
            ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->where('must_change_password', true)
            ->count();

        return view('pages.master.teachers.index', [
            'teachers' => $teachers,
            'stats' => $stats,
            'search' => $search,
            'currentStatus' => $status,
            'schoolName' => $context->schoolName,
            'schools' => $schools,
            'selectedSchoolId' => $selectedSchoolId,
            'isSuperuser' => $isSuperuser,
            'departments' => $departments,
            'classrooms' => $classrooms,
            'pendingActivationTotal' => $pendingActivationTotal,
        ]);
    }

    /**
     * Daftarkan guru baru di sekolah aktif (via Pop-up Modal).
     */
    public function store(Request $request): RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang dapat mendaftarkan guru.');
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
            'password' => ['nullable', 'string', Password::min(8)->letters()->mixedCase()->numbers()],
            'phone' => ['nullable', 'string', 'max:50'],
            'department' => ['nullable', 'string', 'max:255'],
            'specialization' => ['nullable', 'string', 'max:255'],
            'classroom_id' => ['nullable', 'integer', Rule::exists('classrooms', 'id')->where('school_id', $targetSchoolId)],
            'classroom_ids' => ['nullable', 'array'],
            'classroom_ids.*' => ['integer', Rule::exists('classrooms', 'id')->where('school_id', $targetSchoolId)],
        ]);

        if (! empty($validated['password']) && InitialPasswordGenerator::matchesIdentifier($validated['password'], $validated['identifier_number'])) {
            return back()->withErrors([
                'password' => 'Kata sandi awal tidak boleh sama dengan NIP/NUPTK guru.',
            ])->withInput();
        }

        $classroomIds = collect($validated['classroom_ids'] ?? [])
            ->when(! empty($validated['classroom_id']), fn ($c) => $c->push((int) $validated['classroom_id']))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $initialPassword = ! empty($validated['password'])
            ? $validated['password']
            : InitialPasswordGenerator::generate();

        DB::transaction(function () use ($validated, $classroomIds, $targetSchoolId, $currentUser, $initialPassword) {
            $user = User::create([
                'school_id' => $targetSchoolId,
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'role' => 'guru',
                'password' => Hash::make($initialPassword),
                'must_change_password' => true,
                'is_active' => true,
            ]);

            UserProfile::create([
                'user_id' => $user->id,
                'type' => 'guru',
                'identifier_number' => trim($validated['identifier_number']),
                'department' => ! empty($validated['department']) ? trim($validated['department']) : null,
                'specialization' => ! empty($validated['specialization']) ? trim($validated['specialization']) : null,
                'classroom_id' => $classroomIds[0] ?? null,
                'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
            ]);

            if (! empty($classroomIds)) {
                Classroom::whereIn('id', $classroomIds)
                    ->where('school_id', $targetSchoolId)
                    ->update(['homeroom_teacher_id' => $user->id]);
            }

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
                'action' => 'Pendaftaran Akun Guru',
                'details' => "Menambahkan guru baru: {$user->name} ({$user->email}). Akun aktif dan instruksi login dikirimkan.",
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);
        });

        $classroomLabel = ! empty($classroomIds)
            ? Classroom::whereIn('id', $classroomIds)->orderBy('name')->pluck('name')->implode(', ')
            : 'Tanpa Kelas';

        $downloadUrl = InitialPasswordGenerator::issueOneTimeDownloadUrl($currentUser->id, [[
            'classroom' => $classroomLabel ?: 'Tanpa Kelas',
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'identifier_number' => trim($validated['identifier_number']),
            'role' => 'guru',
            'initial_password' => $initialPassword,
        ]]);

        $redirectParams = $currentUser->isSuperuser() ? ['school_id' => $targetSchoolId] : [];

        return $this->resolveSafeRedirect(
            $request,
            'master.teachers.index',
            $redirectParams,
            "Akun guru {$validated['name']} berhasil ditambahkan dan tautan aktivasi telah dikirimkan.",
            [
                'title' => 'Kredensial Awal Guru (Sekali Lihat — Segera Catat/Bagikan)',
                'identifier_label' => 'NIP/NUPTK',
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'identifier_number' => trim($validated['identifier_number']),
                'password' => $initialPassword,
                'download_url' => $downloadUrl,
            ]
        );
    }

    /**
     * Perbarui data guru (via Pop-up Modal).
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang dapat memperbarui data guru.');
        }

        if (! $currentUser->isSuperuser() && (int) $user->school_id !== (int) $currentUser->effectiveSchoolId()) {
            abort(403, 'Akses ditolak: Tidak dapat mengubah data pengguna sekolah lain.');
        }

        if ($user->role !== 'guru') {
            abort(403, 'Akses ditolak: Target pengguna bukan merupakan akun guru.');
        }

        $targetSchoolId = $user->school_id ?? $currentUser->effectiveSchoolId();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'identifier_number' => ['required', 'string', 'max:100'],
            'password' => ['nullable', 'string', Password::min(8)->letters()->mixedCase()->numbers()],
            'phone' => ['nullable', 'string', 'max:50'],
            'department' => ['nullable', 'string', 'max:255'],
            'specialization' => ['nullable', 'string', 'max:255'],
            'classroom_id' => ['nullable', 'integer', Rule::exists('classrooms', 'id')->where('school_id', $targetSchoolId)],
            'classroom_ids' => ['nullable', 'array'],
            'classroom_ids.*' => ['integer', Rule::exists('classrooms', 'id')->where('school_id', $targetSchoolId)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('is_active', $validated) && ! $validated['is_active'] && $currentUser->id === $user->id) {
            return back()->withErrors(['user' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
        }

        $newPassword = ! empty($validated['password']) ? $validated['password'] : null;
        if ($newPassword !== null && (
            InitialPasswordGenerator::matchesIdentifier($newPassword, $validated['identifier_number'])
            || InitialPasswordGenerator::matchesIdentifier($newPassword, $user->profile?->identifier_number)
        )) {
            return back()->withErrors([
                'password' => 'Kata sandi baru tidak boleh sama dengan NIP/NUPTK guru.',
            ])->withInput();
        }

        $shouldSyncClassrooms = $request->has('classroom_ids')
            || $request->has('classroom_id')
            || $request->boolean('sync_classrooms');

        $classroomIds = collect($validated['classroom_ids'] ?? [])
            ->when(! empty($validated['classroom_id']), fn ($c) => $c->push((int) $validated['classroom_id']))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        DB::transaction(function () use ($validated, $shouldSyncClassrooms, $classroomIds, $user, $targetSchoolId, $currentUser, $newPassword) {
            $userData = [
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
            ];

            if (array_key_exists('is_active', $validated)) {
                $userData['is_active'] = (bool) $validated['is_active'];
            }

            if ($newPassword !== null) {
                $userData['password'] = Hash::make($newPassword);
                $userData['must_change_password'] = true;
            }

            $user->update($userData);

            $profile = $user->profile()->firstOrCreate([], ['type' => 'guru']);
            $profile->update([
                'type' => 'guru',
                'identifier_number' => trim($validated['identifier_number']),
                'department' => ! empty($validated['department']) ? trim($validated['department']) : $profile->department,
                'specialization' => ! empty($validated['specialization']) ? trim($validated['specialization']) : null,
                'classroom_id' => $shouldSyncClassrooms ? ($classroomIds[0] ?? null) : $profile->classroom_id,
                'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
            ]);

            if ($shouldSyncClassrooms) {
                Classroom::where('school_id', $targetSchoolId)
                    ->where('homeroom_teacher_id', $user->id)
                    ->update(['homeroom_teacher_id' => null]);

                if (! empty($classroomIds)) {
                    Classroom::whereIn('id', $classroomIds)
                        ->where('school_id', $targetSchoolId)
                        ->update(['homeroom_teacher_id' => $user->id]);
                }
            }

            AuditLog::create([
                'school_id' => $targetSchoolId,
                'user_id' => $currentUser->id,
                'actor_name' => $currentUser->name,
                'actor_role' => $currentUser->role,
                'action' => 'Pembaruan Data Guru',
                'details' => "Memperbarui profil akun guru: {$user->name} ({$user->email}).",
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);
        });

        $credentialPayload = null;
        if ($newPassword !== null) {
            $classroomLabel = Classroom::where('school_id', $targetSchoolId)
                ->where('homeroom_teacher_id', $user->id)
                ->orderBy('name')
                ->pluck('name')
                ->implode(', ');

            $downloadUrl = InitialPasswordGenerator::issueOneTimeDownloadUrl($currentUser->id, [[
                'classroom' => $classroomLabel ?: 'Tanpa Kelas',
                'name' => $user->name,
                'email' => $user->email,
                'identifier_number' => trim($validated['identifier_number']),
                'role' => 'guru',
                'initial_password' => $newPassword,
            ]]);

            $credentialPayload = [
                'title' => 'Kredensial Awal Guru (Sekali Lihat — Segera Catat/Bagikan)',
                'identifier_label' => 'NIP/NUPTK',
                'name' => $user->name,
                'email' => $user->email,
                'identifier_number' => trim($validated['identifier_number']),
                'password' => $newPassword,
                'download_url' => $downloadUrl,
            ];
        }

        $redirectParams = $currentUser->isSuperuser() ? ['school_id' => $targetSchoolId] : [];

        return $this->resolveSafeRedirect(
            $request,
            'master.teachers.index',
            $redirectParams,
            "Data guru {$user->name} berhasil diperbarui.",
            $credentialPayload
        );
    }

    /**
     * Aktifkan / Nonaktifkan status akun guru.
     */
    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang dapat mengubah status akun.');
        }

        if (! $currentUser->isSuperuser() && (int) $user->school_id !== (int) $currentUser->effectiveSchoolId()) {
            abort(403, 'Akses ditolak: Tidak dapat mengubah status guru sekolah lain.');
        }

        if ($user->role !== 'guru') {
            abort(403, 'Akses ditolak: Target pengguna bukan merupakan akun guru.');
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
            'action' => 'Perubahan Status Akun Guru',
            'details' => "Akun guru {$user->name} ({$user->email}) berhasil {$statusLabel}.",
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        return back()->with('success', "Akun guru {$user->name} berhasil {$statusLabel}.");
    }

    /**
     * Hapus akun guru yang belum memiliki riwayat aktivitas.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang dapat menghapus akun guru.');
        }

        if (! $currentUser->isSuperuser() && (int) $user->school_id !== (int) $currentUser->effectiveSchoolId()) {
            abort(403, 'Akses ditolak: Tidak dapat menghapus guru sekolah lain.');
        }

        if ($user->role !== 'guru') {
            abort(403, 'Akses ditolak: Target pengguna bukan merupakan akun guru.');
        }

        if (! $currentUser->isSuperuser()) {
            $hasAuditLogs = AuditLog::where('user_id', $user->id)->exists();
            $hasHomeroom = Classroom::where('homeroom_teacher_id', $user->id)->exists();

            if ($hasAuditLogs || $hasHomeroom) {
                return back()->withErrors([
                    'user' => 'Guru memiliki riwayat penugasan atau log aktivitas. Gunakan tombol Nonaktifkan Akun untuk mengarsipkan akun ini tanpa merusak integritas data.',
                ]);
            }
        }

        $userName = $user->name;
        $userEmail = $user->email;
        $schoolId = $user->school_id;

        DB::transaction(function () use ($user, $currentUser, $userName, $userEmail, $schoolId) {
            if ($currentUser->isSuperuser()) {
                Classroom::where('homeroom_teacher_id', $user->id)->update(['homeroom_teacher_id' => null]);
            }

            $user->profile()?->delete();
            $user->delete();

            $logDetails = $currentUser->isSuperuser()
                ? "Akun guru {$userName} ({$userEmail}) berhasil dihapus oleh Superuser. Penugasan guru pembimbing terkait (jika ada) telah dikosongkan."
                : "Akun guru tanpa riwayat {$userName} ({$userEmail}) berhasil dihapus.";

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $currentUser->id,
                'actor_name' => $currentUser->name,
                'actor_role' => $currentUser->role,
                'action' => 'Penghapusan Akun Guru',
                'details' => $logDetails,
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);
        });

        $redirectParams = $currentUser->isSuperuser() ? ['school_id' => $schoolId] : [];

        return $this->resolveSafeRedirect(
            $request,
            'master.teachers.index',
            $redirectParams,
            "Akun guru {$userName} berhasil dihapus."
        );
    }

    /**
     * Reset password awal guru ke nilai acak aman baru dengan wajib ganti sandi pada login berikutnya.
     */
    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang berwenang mereset kata sandi guru.');
        }

        if ($user->role !== 'guru') {
            abort(403, 'Aksi ini hanya berlaku untuk akun guru.');
        }

        if (! $currentUser->isSuperuser() && (int) $user->school_id !== (int) $currentUser->effectiveSchoolId()) {
            abort(403, 'Akses ditolak: Tidak dapat mereset kata sandi guru sekolah lain.');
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
            'action' => 'Reset Kata Sandi Guru',
            'details' => "Mereset kata sandi awal untuk guru {$user->name} ({$user->email}) dengan wajib ganti sandi pada login berikutnya.",
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        $user->loadMissing('profile');
        $classroomLabel = Classroom::where('school_id', $user->school_id)
            ->where('homeroom_teacher_id', $user->id)
            ->orderBy('name')
            ->pluck('name')
            ->implode(', ');

        $downloadUrl = InitialPasswordGenerator::issueOneTimeDownloadUrl($currentUser->id, [[
            'classroom' => $classroomLabel ?: 'Tanpa Kelas',
            'name' => $user->name,
            'email' => $user->email,
            'identifier_number' => $user->profile?->identifier_number ?? '—',
            'role' => 'guru',
            'initial_password' => $newPassword,
        ]]);

        $redirectParams = $currentUser->isSuperuser() && $user->school_id ? ['school_id' => $user->school_id] : [];

        return $this->resolveSafeRedirect(
            $request,
            'master.teachers.index',
            $redirectParams,
            "Kata sandi awal baru untuk guru {$user->name} berhasil dibuat.",
            [
                'title' => 'Kredensial Awal Guru (Sekali Lihat — Segera Catat/Bagikan)',
                'identifier_label' => 'NIP/NUPTK',
                'name' => $user->name,
                'email' => $user->email,
                'identifier_number' => $user->profile?->identifier_number ?? '—',
                'password' => $newPassword,
                'download_url' => $downloadUrl,
            ]
        );
    }

    /**
     * Generate fresh one-time random passwords for unactivated teachers (must_change_password = true)
     * scoped by school, then download as a neat .xlsx file.
     */
    public function exportPendingCredentials(Request $request, ExcelTemplateService $excelService): BinaryFileResponse|RedirectResponse
    {
        $currentUser = $request->user();
        if (! $currentUser || (! $currentUser->isSuperuser() && ! $currentUser->isSchoolAdmin())) {
            abort(403, 'Akses ditolak: Hanya administrator yang berwenang mengekspor kredensial guru.');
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

        $teachers = User::query()
            ->with(['profile.classroom'])
            ->where('role', 'guru')
            ->where('school_id', $targetSchoolId)
            ->where('must_change_password', true)
            ->orderBy('name')
            ->get();

        if ($teachers->isEmpty()) {
            return back()->with('warning', 'Tidak ada guru berstatus belum aktivasi pada sekolah ini.');
        }

        $credentials = [];

        DB::transaction(function () use ($teachers, $targetSchoolId, $currentUser, $request, &$credentials) {
            foreach ($teachers as $teacher) {
                $newPassword = InitialPasswordGenerator::generate();

                $teacher->forceFill([
                    'password' => Hash::make($newPassword),
                    'must_change_password' => true,
                ])->save();

                $classroomLabel = Classroom::where('school_id', $targetSchoolId)
                    ->where('homeroom_teacher_id', $teacher->id)
                    ->orderBy('name')
                    ->pluck('name')
                    ->implode(', ');

                $credentials[] = [
                    'classroom' => $classroomLabel ?: ($teacher->profile?->classroom?->name ?? 'Tanpa Kelas'),
                    'name' => $teacher->name,
                    'email' => $teacher->email,
                    'identifier_number' => $teacher->profile?->identifier_number ?? '—',
                    'role' => 'guru',
                    'initial_password' => $newPassword,
                ];
            }

            AuditLog::create([
                'school_id' => $targetSchoolId,
                'user_id' => $currentUser->id,
                'actor_name' => $currentUser->name,
                'actor_role' => $currentUser->role,
                'action' => 'Ekspor Kredensial Guru Belum Aktivasi',
                'details' => 'Mereset & mengekspor '.count($credentials).' kredensial awal guru belum aktivasi ke .xlsx.',
                'ip_address' => $request->ip() ?? '127.0.0.1',
            ]);
        });

        $filePath = $excelService->generateInitialCredentialsExport($credentials);
        $filename = 'kredensial_guru_belum_aktivasi_'.now('Asia/Jakarta')->format('Ymd_His').'.xlsx';

        return response()->download($filePath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Resolve a safe redirect destination that preserves hub context while guarding against open redirects.
     *
     * @param  array<string, mixed>  $fallbackParams
     * @param  array<string, mixed>|null  $credentialPayload
     */
    private function resolveSafeRedirect(
        Request $request,
        string $fallbackRoute,
        array $fallbackParams,
        string $successMessage,
        ?array $credentialPayload = null
    ): RedirectResponse {
        $redirectTo = $request->input('redirect_to');
        if ($redirectTo) {
            $parsedHost = parse_url($redirectTo, PHP_URL_HOST);
            $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
            $currentHost = $request->getHost();

            $isLoopback = in_array($parsedHost, ['localhost', '127.0.0.1', '::1'], true)
                && (in_array($currentHost, ['localhost', '127.0.0.1', '::1'], true) || in_array($appHost, ['localhost', '127.0.0.1', '::1'], true));

            if (str_starts_with($redirectTo, '/') || ! $parsedHost || $parsedHost === $currentHost || $parsedHost === $appHost || $isLoopback) {
                $response = redirect($redirectTo)->with('success', $successMessage);

                return $credentialPayload !== null
                    ? $response->with('new_student_credential', $credentialPayload)
                    : $response;
            }
        }

        $response = redirect()->route($fallbackRoute, $fallbackParams)->with('success', $successMessage);

        return $credentialPayload !== null
            ? $response->with('new_student_credential', $credentialPayload)
            : $response;
    }
}
