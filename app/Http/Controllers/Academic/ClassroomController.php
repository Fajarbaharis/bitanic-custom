<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\ActivitySchedule;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Device;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\StudentGroup;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\Academic\ScheduleContextResolver;
use App\Services\Auth\InitialPasswordGenerator;
use App\Services\Tenancy\SchoolContextResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ClassroomController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $this->authorize('viewAny', Classroom::class);
        $user = $request->user();

        if ($user && $user->isSiswa()) {
            $schoolId = $user->effectiveSchoolId();
            if (! $schoolId) {
                abort(403, 'Akses kelas memerlukan asosiasi sekolah yang valid.');
            }

            $user->loadMissing('profile');
            $classroomId = $user->profile?->classroom_id;

            if ($classroomId && Classroom::where('school_id', $schoolId)->whereKey($classroomId)->exists()) {
                return redirect()->route('classes.show', $classroomId);
            }

            return view('pages.classrooms.student-unassigned', [
                'schoolName' => $user->effectiveSchool()?->name ?? 'Sekolah Saya',
            ]);
        }

        if ($user && $user->isSuperuser()) {
            /** @var SchoolContextResolver $resolver */
            $resolver = app(SchoolContextResolver::class);
            $context = $resolver->resolve($request, $user);
            $schoolId = $context->targetSchoolId ?? School::query()->where('status', 'active')->orderBy('id')->value('id');
            $schools = $context->schools;
            $selectedSchoolId = $context->selectedSchoolId;
            $schoolName = $context->schoolName;
            $isSuperuser = true;
        } else {
            $schoolId = $user?->effectiveSchoolId();
            if (! $schoolId) {
                abort(403, 'Akses kelas memerlukan asosiasi sekolah yang valid.');
            }
            $schools = collect();
            $selectedSchoolId = $schoolId;
            $schoolName = $user->effectiveSchool()?->name ?? 'Sekolah Saya';
            $isSuperuser = false;
        }

        if (! $schoolId) {
            abort(404, 'Tidak ada sekolah aktif yang tersedia.');
        }

        $departments = Department::where('school_id', $schoolId)->orderBy('name')->get();

        $departmentId = $request->query('department_id');
        $viewMode = $request->query('view', 'card');
        if (! in_array($viewMode, ['card', 'table'], true)) {
            $viewMode = 'card';
        }

        $isGuru = (bool) $user?->isGuru();
        $canManageMasterClass = ! $isGuru;

        // LEVEL 2: DAFTAR KELAS (Langsung untuk Guru, atau di dalam Jurusan Terpilih untuk Admin/Superuser)
        if ($departmentId || $isGuru) {
            $selectedDepartment = $departmentId
                ? Department::where('school_id', $schoolId)->findOrFail($departmentId)
                : null;
            $academicYearFilter = $request->query('academic_year');

            $query = Classroom::with([
                'departmentProgram:id,code,name',
                'groups.device',
                'groups.leader',
                'groups.profiles.user',
                'homeroomTeacher',
                'profiles.user',
            ])
                ->withCount('profiles')
                ->where('school_id', $schoolId)
                ->when($selectedDepartment, fn ($q) => $q->where('department_id', $selectedDepartment->id))
                ->when($isGuru, fn ($q) => $q->where('homeroom_teacher_id', $user->id))
                ->when($academicYearFilter, fn ($q) => $q->where('academic_year', $academicYearFilter))
                ->orderBy('academic_year', 'desc')
                ->orderBy('name');

            $perPage = $this->resolvePerPage($request, $viewMode === 'table' ? 10 : 12);
            $classrooms = $query->paginate($perPage)->withQueryString();

            $setting = SchoolSetting::where('school_id', $schoolId)->first();
            $availableYears = Classroom::where('school_id', $schoolId)
                ->when($selectedDepartment, fn ($q) => $q->where('department_id', $selectedDepartment->id))
                ->when($isGuru, fn ($q) => $q->where('homeroom_teacher_id', $user->id))
                ->distinct()
                ->pluck('academic_year')
                ->filter()
                ->values();

            $teachers = $canManageMasterClass
                ? User::where('school_id', $schoolId)
                    ->where('role', 'guru')
                    ->where('is_active', true)
                    ->with(['homeroomClassrooms:id,name,homeroom_teacher_id'])
                    ->orderBy('name')
                    ->get()
                : collect();

            return view('pages.classrooms.department-classes', [
                'department' => $selectedDepartment,
                'classrooms' => $classrooms,
                'departments' => $departments,
                'teachers' => $teachers,
                'setting' => $setting,
                'availableYears' => $availableYears,
                'academicYearFilter' => $academicYearFilter,
                'isSuperuser' => $isSuperuser,
                'isGuru' => $isGuru,
                'canManageMasterClass' => $canManageMasterClass,
                'schools' => $schools,
                'selectedSchoolId' => $selectedSchoolId,
                'schoolName' => $schoolName,
                'viewMode' => $viewMode,
            ]);
        }

        // LEVEL 1: KATALOG JURUSAN / PROGRAM KEAHLIAN
        $departmentPerPage = $this->resolvePerPage($request, $viewMode === 'table' ? 10 : 12);
        $paginatedDepartments = Department::withCount([
            'classrooms' => fn ($q) => $q->when($isGuru, fn ($cq) => $cq->where('homeroom_teacher_id', $user->id)),
        ])
            ->where('school_id', $schoolId)
            ->when($isGuru, fn ($q) => $q->whereHas('classrooms', fn ($cq) => $cq->where('homeroom_teacher_id', $user->id)))
            ->orderBy('name')
            ->paginate($departmentPerPage)
            ->withQueryString();

        $paginatedDepartments->getCollection()->transform(function ($dept) use ($schoolId, $isGuru, $user) {
            $classIds = Classroom::where('school_id', $schoolId)
                ->where('department_id', $dept->id)
                ->when($isGuru, fn ($q) => $q->where('homeroom_teacher_id', $user->id))
                ->pluck('id');
            $dept->students_count = UserProfile::whereIn('classroom_id', $classIds)
                ->where('type', 'siswa')
                ->count();

            return $dept;
        });

        $scopedClassIds = Classroom::where('school_id', $schoolId)
            ->when($isGuru, fn ($q) => $q->where('homeroom_teacher_id', $user->id))
            ->pluck('id');

        $totalClasses = $scopedClassIds->count();
        $totalStudentsInClasses = $isGuru
            ? UserProfile::whereIn('classroom_id', $scopedClassIds)->where('type', 'siswa')->count()
            : UserProfile::whereHas('user', fn ($q) => $q->where('school_id', $schoolId)->where('role', 'siswa'))
                ->whereNotNull('classroom_id')
                ->count();

        $unassignedClassrooms = Classroom::where('school_id', $schoolId)
            ->whereNull('department_id')
            ->when($isGuru, fn ($q) => $q->where('homeroom_teacher_id', $user->id))
            ->orderBy('name')
            ->get();

        return view('pages.classrooms.departments-catalog', [
            'departments' => $paginatedDepartments,
            'totalClasses' => $totalClasses,
            'totalStudentsInClasses' => $totalStudentsInClasses,
            'unassignedClassrooms' => $unassignedClassrooms,
            'isSuperuser' => $isSuperuser,
            'isGuru' => $isGuru,
            'canManageMasterClass' => $canManageMasterClass,
            'schools' => $schools,
            'selectedSchoolId' => $selectedSchoolId,
            'schoolName' => $schoolName,
            'viewMode' => $viewMode,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Classroom::class);
        $user = $request->user();

        if ($user && $user->isSuperuser()) {
            $schoolId = $request->input('school_id') ?? $request->query('school_id');
            if (! $schoolId || ! School::where('id', $schoolId)->where('status', 'active')->exists()) {
                return back()->withErrors(['school_id' => 'Target sekolah aktif wajib dipilih secara eksplisit oleh superuser.'])->withInput();
            }
            $schoolId = (int) $schoolId;
        } else {
            $schoolId = $user?->effectiveSchoolId();
        }

        if (! $schoolId) {
            abort(403, 'Pembuatan kelas memerlukan asosiasi sekolah yang valid.');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('classrooms')->where('school_id', $schoolId)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('school_id', $schoolId)],
            'department' => ['nullable', 'string', 'max:255'],
            'academic_year' => ['required', 'string', 'max:20'],
            'homeroom_teacher_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('school_id', $schoolId)->where('role', 'guru')],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        if (! empty($data['department_id'])) {
            $dept = Department::find($data['department_id']);
            if ($dept) {
                $data['department'] = $dept->name;
            }
        }

        $classroom = Classroom::create($data + ['school_id' => $schoolId]);

        AuditLog::create([
            'school_id' => $schoolId,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Sistem',
            'actor_role' => $user?->role ?? 'guru',
            'action' => 'Pembuatan Kelas',
            'details' => "Membuat kelas baru {$classroom->name} untuk tahun ajaran {$classroom->academic_year}.",
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))->with('success', "Kelas {$classroom->name} berhasil dibuat.");
        }

        $redirectParams = [];
        if ($user && $user->isSuperuser()) {
            $redirectParams['school_id'] = $schoolId;
        }
        if (! empty($classroom->department_id)) {
            $redirectParams['department_id'] = $classroom->department_id;
        }

        return redirect()->route('classes.index', $redirectParams)->with('success', "Kelas {$classroom->name} berhasil dibuat.");
    }

    public function update(Request $request, Classroom $classroom): RedirectResponse
    {
        $this->authorizeClassroom($request, $classroom);
        $this->authorize('update', $classroom);

        $schoolId = $classroom->school_id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('classrooms')->where('school_id', $schoolId)->ignore($classroom->id)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('school_id', $schoolId)],
            'department' => ['nullable', 'string', 'max:255'],
            'academic_year' => ['required', 'string', 'max:20'],
            'homeroom_teacher_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('school_id', $schoolId)->where('role', 'guru')],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        if (! empty($data['department_id'])) {
            $dept = Department::find($data['department_id']);
            if ($dept) {
                $data['department'] = $dept->name;
            }
        }

        $classroom->update($data);

        $user = $request->user();
        AuditLog::create([
            'school_id' => $schoolId,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Sistem',
            'actor_role' => $user?->role ?? 'guru',
            'action' => 'Pembaruan Kelas',
            'details' => "Memperbarui detail kelas {$classroom->name}.",
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))->with('success', "Kelas {$classroom->name} berhasil diperbarui.");
        }

        $redirectParams = ($user && $user->isSuperuser()) ? ['school_id' => $schoolId] : [];
        if (! empty($classroom->department_id)) {
            $redirectParams['department_id'] = $classroom->department_id;
        }

        return redirect()->route('classes.index', $redirectParams)->with('success', "Kelas {$classroom->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Classroom $classroom): RedirectResponse
    {
        $this->authorizeClassroom($request, $classroom);
        $this->authorize('delete', $classroom);
        $user = $request->user();

        if (! $user?->isSuperuser()) {
            if ($classroom->profiles()->exists()) {
                return back()->withErrors(['classroom' => 'Kelas masih memiliki siswa terdaftar. Pindahkan alokasi siswa sebelum menghapus kelas.']);
            }

            if ($classroom->groups()->exists()) {
                return back()->withErrors(['classroom' => 'Kelas masih memiliki kelompok praktikum terdaftar. Hapus kelompok terlebih dahulu.']);
            }
        }

        $className = $classroom->name;
        $schoolId = $classroom->school_id;
        $departmentId = $classroom->department_id;

        DB::transaction(function () use ($classroom, $user, $className, $schoolId) {
            if ($user?->isSuperuser()) {
                // Safely detach students without deleting user accounts
                UserProfile::where('classroom_id', $classroom->id)->update([
                    'classroom_id' => null,
                    'student_group_id' => null,
                    'group_name' => null,
                ]);

                // Unlink activity schedules
                ActivitySchedule::where('classroom_id', $classroom->id)->update([
                    'classroom_id' => null,
                    'student_group_id' => null,
                ]);

                // Delete student groups inside this class
                StudentGroup::where('classroom_id', $classroom->id)->delete();
            }

            $classroom->delete();

            $logDetails = $user?->isSuperuser()
                ? "Menghapus kelas {$className} oleh Superuser. Seluruh kelompok kerja dibersihkan dan siswa terkait dilepaskan status kelasnya."
                : "Menghapus kelas {$className}.";

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user?->id,
                'actor_name' => $user?->name ?? 'Sistem',
                'actor_role' => $user?->role ?? 'guru',
                'action' => 'Penghapusan Kelas',
                'details' => $logDetails,
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);
        });

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))->with('success', "Kelas {$className} berhasil dihapus.");
        }

        $redirectParams = ($user && $user->isSuperuser()) ? ['school_id' => $schoolId] : [];
        if (! empty($departmentId)) {
            $redirectParams['department_id'] = $departmentId;
        }

        return redirect()->route('classes.index', $redirectParams)->with('success', "Kelas {$className} berhasil dihapus.");
    }

    /**
     * LEVEL 3: Ruang Kerja Kelas (Class Workspace).
     * Fokus murni pada kelas ini: penetapan wali kelas, daftar siswa, dan pembagian kelompok praktikum.
     */
    public function show(Request $request, Classroom $classroom, ScheduleContextResolver $scheduleResolver): View
    {
        $this->authorizeClassroom($request, $classroom);
        $schoolId = $classroom->school_id;

        $classroom->load([
            'departmentProgram',
            'homeroomTeacher',
            'groups' => fn ($q) => $q->withCount('schedules')->with(['device', 'leader', 'profiles.user']),
            'profiles.user',
            'profiles.studentGroup',
        ]);

        $classroom->setRelation(
            'groups',
            $classroom->groups->sortBy(fn ($group) => $group->name, SORT_NATURAL | SORT_FLAG_CASE)->values()
        );

        $teachers = User::where('school_id', $schoolId)
            ->where('role', 'guru')
            ->where('is_active', true)
            ->with(['homeroomClassrooms:id,name,homeroom_teacher_id'])
            ->orderBy('name')
            ->get();

        $devices = Device::where('school_id', $schoolId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $allStudentsInClass = $classroom->profiles()
            ->whereHas('user', fn ($uq) => $uq->where('role', 'siswa'))
            ->with(['user', 'studentGroup'])
            ->get()
            ->map(function ($p) {
                if (! $p->user) {
                    return null;
                }
                $user = $p->user;
                $user->student_group_id = $p->student_group_id;
                $user->group_name = $p->group_name ?? $p->studentGroup?->name;
                $user->identifier_number = $p->identifier_number;

                return $user;
            })
            ->filter()
            ->values();

        $search = trim((string) $request->query('q', ''));
        $status = $request->query('status');
        $groupFilter = $request->query('student_group_id');

        $studentPerPage = $this->resolvePerPage($request, 10);
        $profilesQuery = $classroom->profiles()
            ->with(['user.profile.studentGroup'])
            ->whereHas('user', function ($uq) use ($status) {
                $uq->where('role', 'siswa');

                if ($status === 'active') {
                    $uq->where('is_active', true);
                } elseif ($status === 'inactive') {
                    $uq->where('is_active', false);
                }
            });

        if ($search !== '') {
            $profilesQuery->where(function ($pq) use ($search) {
                $like = '%'.mb_strtolower($search, 'UTF-8').'%';
                $pq->whereRaw('LOWER(COALESCE(identifier_number, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(phone, \'\')) LIKE ?', [$like])
                    ->orWhereHas('user', function ($uq) use ($like) {
                        $uq->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
                    })
                    ->orWhereHas('studentGroup', function ($gq) use ($like) {
                        $gq->whereRaw('LOWER(name) LIKE ?', [$like]);
                    });
            });
        }

        if ($groupFilter === 'unassigned') {
            $profilesQuery->whereNull('student_group_id');
        } elseif ($groupFilter) {
            $profilesQuery->where('student_group_id', (int) $groupFilter);
        }

        $paginatedProfiles = $profilesQuery
            ->join('users', 'users.id', '=', 'user_profiles.user_id')
            ->orderBy('users.name')
            ->select('user_profiles.*')
            ->paginate($studentPerPage)
            ->withQueryString();

        $isGuru = (bool) $request->user()?->isGuru();
        $isSiswa = (bool) $request->user()?->isSiswa();
        $canManageMasterClass = ! $isGuru && ! $isSiswa;
        $canManageGroups = ! $isSiswa;

        $unassignedStudents = $canManageMasterClass
            ? User::where('school_id', $schoolId)
                ->where('role', 'siswa')
                ->where('is_active', true)
                ->where(function ($q) {
                    $q->whereDoesntHave('profile')
                        ->orWhereHas('profile', fn ($pq) => $pq->whereNull('classroom_id'));
                })
                ->with('profile')
                ->orderBy('name')
                ->get()
            : collect();

        $classroomWeekSchedules = $scheduleResolver->getClassroomWeekSchedules($classroom);

        return view('pages.classrooms.classroom-workspace', [
            'classroom' => $classroom,
            'department' => $classroom->departmentProgram,
            'teachers' => $teachers,
            'devices' => $devices,
            'students' => $paginatedProfiles,
            'allClassStudents' => $allStudentsInClass,
            'allStudentsInClass' => $allStudentsInClass,
            'unassignedStudents' => $unassignedStudents,
            'classroomWeekSchedules' => $classroomWeekSchedules,
            'schoolName' => $classroom->school?->name ?? 'Sekolah Saya',
            'isSuperuser' => (bool) $request->user()?->isSuperuser(),
            'isGuru' => $isGuru,
            'isSiswa' => $isSiswa,
            'canManageMasterClass' => $canManageMasterClass,
            'canManageGroups' => $canManageGroups,
            'search' => $search,
            'currentStatus' => $status,
            'currentGroup' => $groupFilter,
        ]);
    }

    /**
     * Tetapkan atau ganti Guru Pembimbing langsung di dalam Ruang Kerja Kelas.
     */
    public function updateHomeroom(Request $request, Classroom $classroom): RedirectResponse
    {
        $this->denyMasterMutationForGuru($request);
        $this->authorizeClassroom($request, $classroom);
        $schoolId = $classroom->school_id;
        $currentUser = $request->user();

        $validated = $request->validate([
            'homeroom_teacher_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('school_id', $schoolId)->where('role', 'guru')],
        ]);

        $teacherId = $validated['homeroom_teacher_id'] ?? null;

        $classroom->update(['homeroom_teacher_id' => $teacherId]);

        $teacherName = $teacherId ? User::find($teacherId)?->name : 'Dikosongkan';

        AuditLog::create([
            'school_id' => $schoolId,
            'user_id' => $currentUser->id,
            'actor_name' => $currentUser->name,
            'actor_role' => $currentUser->role,
            'action' => 'Penetapan Guru Pembimbing',
            'details' => "Menetapkan guru pembimbing {$classroom->name} ke {$teacherName}.",
            'ip_address' => request()->ip() ?? '127.0.0.1',
        ]);

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))
                ->with('success', "Guru pembimbing untuk {$classroom->name} berhasil diperbarui.");
        }

        return redirect()->route('classes.show', $classroom->id)
            ->with('success', "Guru pembimbing untuk {$classroom->name} berhasil diperbarui.");
    }

    /**
     * Daftarkan siswa baru langsung ke dalam kelas ini (Zero Redundancy, otomatis terkait classroom_id).
     */
    public function storeStudentDirect(Request $request, Classroom $classroom): RedirectResponse
    {
        $this->denyMasterMutationForGuru($request);
        $this->authorizeClassroom($request, $classroom);
        $schoolId = $classroom->school_id;
        $currentUser = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'identifier_number' => ['nullable', 'string', 'max:100'],
            'password' => ['nullable', 'string', 'min:8'],
            'phone' => ['nullable', 'string', 'max:50'],
        ]);

        if (! empty($validated['password']) && InitialPasswordGenerator::matchesIdentifier($validated['password'], $validated['identifier_number'] ?? null)) {
            return back()->withErrors([
                'password' => 'Kata sandi awal tidak boleh sama dengan NIS/NISN siswa.',
            ])->withInput();
        }

        $initialPassword = ! empty($validated['password'])
            ? $validated['password']
            : InitialPasswordGenerator::generate();

        DB::transaction(function () use ($validated, $classroom, $schoolId, $currentUser, $initialPassword) {
            $user = User::create([
                'school_id' => $schoolId,
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'role' => 'siswa',
                'password' => Hash::make($initialPassword),
                'must_change_password' => true,
                'is_active' => true,
            ]);

            UserProfile::create([
                'user_id' => $user->id,
                'type' => 'siswa',
                'identifier_number' => ! empty($validated['identifier_number']) ? trim($validated['identifier_number']) : null,
                'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
                'department' => $classroom->department,
                'class_grade' => $classroom->name,
                'classroom_id' => $classroom->id,
                'attendance_percent' => 100,
            ]);

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $currentUser->id,
                'actor_name' => $currentUser->name,
                'actor_role' => $currentUser->role,
                'action' => 'Pendaftaran Siswa ke Kelas',
                'details' => "Mendaftarkan siswa baru {$user->name} ({$user->email}) langsung ke kelas {$classroom->name}.",
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);
        });

        $downloadUrl = InitialPasswordGenerator::issueOneTimeDownloadUrl($currentUser->id, [[
            'classroom' => $classroom->name,
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'identifier_number' => ! empty($validated['identifier_number']) ? trim($validated['identifier_number']) : '—',
            'role' => 'siswa',
            'initial_password' => $initialPassword,
        ]]);

        $credentialFlash = [
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'identifier_number' => ! empty($validated['identifier_number']) ? trim($validated['identifier_number']) : '—',
            'password' => $initialPassword,
            'download_url' => $downloadUrl,
        ];

        $redirectTo = (string) $request->input('redirect_to', '');
        if ($redirectTo !== '' && str_starts_with($redirectTo, '/') && ! str_starts_with($redirectTo, '//')) {
            return redirect($redirectTo)
                ->with('success', "Siswa {$validated['name']} berhasil ditambahkan ke kelas {$classroom->name}.")
                ->with('new_student_credential', $credentialFlash);
        }

        return redirect()->route('classes.show', $classroom->id)
            ->with('success', "Siswa {$validated['name']} berhasil ditambahkan ke kelas {$classroom->name}.")
            ->with('new_student_credential', $credentialFlash);
    }

    /**
     * Keluarkan siswa dari kelas (siswa tetap ada di pool sekolah).
     */
    public function removeStudentFromClass(Request $request, Classroom $classroom, User $student): RedirectResponse
    {
        $this->denyMasterMutationForGuru($request);
        $this->authorizeClassroom($request, $classroom);
        $schoolId = $classroom->school_id;

        if ((int) $student->school_id !== (int) $schoolId) {
            abort(403, 'Siswa bukan berasal dari sekolah ini.');
        }

        StudentGroup::where('classroom_id', $classroom->id)
            ->where('leader_id', $student->id)
            ->update(['leader_id' => null]);

        $student->profile()->update([
            'classroom_id' => null,
            'class_grade' => null,
            'student_group_id' => null,
            'group_name' => null,
            'assigned_kit_id' => null,
        ]);

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))
                ->with('success', "Siswa {$student->name} berhasil dikeluarkan dari kelas {$classroom->name}.");
        }

        return redirect()->route('classes.show', $classroom->id)
            ->with('success', "Siswa {$student->name} berhasil dikeluarkan dari kelas {$classroom->name}.");
    }

    public function storeGroup(Request $request, Classroom $classroom): RedirectResponse
    {
        $this->authorizeClassroom($request, $classroom);

        // Derive school_id strictly from the parent classroom
        $schoolId = $classroom->school_id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('student_groups')->where('classroom_id', $classroom->id)],
            'leader_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('school_id', $schoolId)->where('role', 'siswa')],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        if (! empty($data['leader_id'])) {
            $isClassMember = UserProfile::where('user_id', $data['leader_id'])
                ->where('classroom_id', $classroom->id)
                ->exists();

            if (! $isClassMember) {
                return back()->withErrors(['leader_id' => 'Ketua kelompok harus merupakan siswa yang terdaftar di kelas ini.'])->withInput();
            }
        }

        $group = StudentGroup::create($data + [
            'school_id' => $schoolId,
            'classroom_id' => $classroom->id,
        ]);

        $user = $request->user();
        AuditLog::create([
            'school_id' => $schoolId,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Sistem',
            'actor_role' => $user?->role ?? 'guru',
            'action' => 'Pembuatan Kelompok Praktikum',
            'details' => "Menambahkan kelompok {$group->name} pada kelas {$classroom->name}.",
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))->with('success', "Kelompok {$group->name} berhasil dibuat.");
        }

        $redirectParams = ['classroom' => $classroom->id, 'tab' => 'groups'];
        if ($user && $user->isSuperuser()) {
            $redirectParams['school_id'] = $schoolId;
        }

        return redirect()->route('classes.show', $redirectParams)->with('success', "Kelompok {$group->name} berhasil dibuat.");
    }

    public function updateGroupLeader(Request $request, StudentGroup $group): RedirectResponse
    {
        $this->authorizeGroup($request, $group);

        $schoolId = $group->classroom?->school_id ?? $group->school_id;

        $data = $request->validate([
            'leader_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('school_id', $schoolId)->where('role', 'siswa')],
        ]);

        if (! empty($data['leader_id'])) {
            $isGroupMember = UserProfile::where('user_id', $data['leader_id'])
                ->where('student_group_id', $group->id)
                ->exists();

            if (! $isGroupMember) {
                return back()->withErrors(['leader_id' => 'Ketua kelompok harus merupakan siswa yang sudah tergabung di kelompok ini.']);
            }
        }

        $group->update(['leader_id' => $data['leader_id'] ?: null]);

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))->with('success', "Ketua kelompok \"{$group->name}\" berhasil diperbarui.");
        }

        return back()->with('success', "Ketua kelompok \"{$group->name}\" berhasil diperbarui.");
    }

    public function updateGroup(Request $request, StudentGroup $group): RedirectResponse
    {
        $this->authorizeGroup($request, $group);

        // Derive school_id strictly from the parent classroom or group
        $schoolId = $group->classroom?->school_id ?? $group->school_id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('student_groups')->where('classroom_id', $group->classroom_id)->ignore($group->id)],
            'leader_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('school_id', $schoolId)->where('role', 'siswa')],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        if (! empty($data['leader_id'])) {
            $isGroupMember = UserProfile::where('user_id', $data['leader_id'])
                ->where('student_group_id', $group->id)
                ->exists();

            if (! $isGroupMember) {
                return back()->withErrors(['leader_id' => 'Ketua kelompok harus merupakan siswa yang sudah tergabung di kelompok ini.'])->withInput();
            }
        }

        $group->update($data);

        $group->profiles()->update([
            'group_name' => $data['name'],
        ]);

        $user = $request->user();
        AuditLog::create([
            'school_id' => $schoolId,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Sistem',
            'actor_role' => $user?->role ?? 'guru',
            'action' => 'Pembaruan Kelompok Praktikum',
            'details' => "Memperbarui kelompok {$group->name}.",
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))->with('success', "Kelompok {$group->name} berhasil diperbarui.");
        }

        if ($group->classroom_id) {
            $redirectParams = ['classroom' => $group->classroom_id, 'tab' => 'groups'];
            if ($user && $user->isSuperuser()) {
                $redirectParams['school_id'] = $schoolId;
            }

            return redirect()->route('classes.show', $redirectParams)->with('success', "Kelompok {$group->name} berhasil diperbarui.");
        }

        $redirectParams = ($user && $user->isSuperuser()) ? ['school_id' => $schoolId] : [];

        return redirect()->route('classes.index', $redirectParams)->with('success', "Kelompok {$group->name} berhasil diperbarui.");
    }

    public function destroyGroup(Request $request, StudentGroup $group): RedirectResponse
    {
        $this->authorizeGroup($request, $group);

        $memberCount = $group->profiles()->count();

        // Lepas alokasi anggota kelompok secara aman (siswa tetap terdaftar di kelas, hanya alokasi kelompok yang dilepas)
        if ($memberCount > 0) {
            $group->profiles()->update([
                'student_group_id' => null,
                'group_name' => null,
            ]);
        }

        $groupName = $group->name;
        $classroomId = $group->classroom_id;
        $schoolId = $group->school_id;
        $user = $request->user();

        $group->delete();

        AuditLog::create([
            'school_id' => $schoolId,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Sistem',
            'actor_role' => $user?->role ?? 'guru',
            'action' => 'Penghapusan Kelompok Praktikum',
            'details' => "Menghapus kelompok {$groupName}".($memberCount > 0 ? " dan melepaskan alokasi {$memberCount} siswa anggota" : '').'.',
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))->with('success', "Kelompok {$groupName} berhasil dihapus.".($memberCount > 0 ? " {$memberCount} anggota telah dikembalikan ke daftar siswa tanpa kelompok." : ''));
        }

        if ($classroomId) {
            $redirectParams = ['classroom' => $classroomId, 'tab' => 'groups'];
            if ($user && $user->isSuperuser()) {
                $redirectParams['school_id'] = $schoolId;
            }

            return redirect()->route('classes.show', $redirectParams)->with('success', "Kelompok {$groupName} berhasil dihapus.".($memberCount > 0 ? " {$memberCount} anggota telah dikembalikan ke daftar siswa tanpa kelompok." : ''));
        }

        $redirectParams = ($user && $user->isSuperuser()) ? ['school_id' => $schoolId] : [];

        return redirect()->route('classes.index', $redirectParams)->with('success', "Kelompok {$groupName} berhasil dihapus.".($memberCount > 0 ? " {$memberCount} anggota telah dikembalikan ke daftar siswa tanpa kelompok." : ''));

    }

    public function unassignStudentGroup(Request $request, User $student): RedirectResponse
    {
        $user = $request->user();
        if ($user && $user->isSuperuser()) {
            $schoolId = $student->school_id;
        } else {
            $schoolId = $user?->effectiveSchoolId();
            abort_unless($schoolId && (int) $student->school_id === (int) $schoolId, 404);
        }

        abort_unless($student->role === 'siswa', 422);

        $profile = $student->profile;
        if ($user && $user->isGuru()) {
            $studentClassroom = $profile?->classroom_id ? Classroom::find($profile->classroom_id) : null;
            abort_unless($studentClassroom && (int) $studentClassroom->homeroom_teacher_id === (int) $user->id, 403, 'Anda hanya dapat mengelola siswa di kelas bimbingan Anda.');
        }

        if ($profile) {
            $oldGroupId = $profile->student_group_id;
            $oldGroupName = $profile->group_name ?? 'kelompok';

            if ($oldGroupId) {
                StudentGroup::whereKey($oldGroupId)
                    ->where('leader_id', $student->id)
                    ->update(['leader_id' => null]);
            }

            $profile->update([
                'student_group_id' => null,
                'group_name' => null,
                'assigned_kit_id' => null,
            ]);

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user?->id,
                'actor_name' => $user?->name ?? 'Sistem',
                'actor_role' => $user?->role ?? 'guru',
                'action' => 'Pelepasan Anggota Kelompok',
                'details' => "Melepaskan siswa {$student->name} dari kelompok {$oldGroupName}.",
                'ip_address' => $request->ip() ?? '127.0.0.1',
            ]);
        }

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))->with('success', "Siswa {$student->name} berhasil dilepas dari kelompok.");
        }

        if ($profile && $profile->classroom_id) {
            $redirectParams = ['classroom' => $profile->classroom_id, 'tab' => 'groups'];
            if ($user && $user->isSuperuser()) {
                $redirectParams['school_id'] = $schoolId;
            }

            return redirect()->route('classes.show', $redirectParams)->with('success', "Siswa {$student->name} berhasil dilepas dari kelompok.");
        }

        return back()->with('success', "Siswa {$student->name} berhasil dilepas dari kelompok.");
    }

    public function allocateStudent(Request $request, User $student): RedirectResponse
    {
        $user = $request->user();

        if ($user && $user->isSuperuser()) {
            $schoolId = $student->school_id;
        } else {
            $schoolId = $user?->effectiveSchoolId();
            abort_unless($schoolId && (int) $student->school_id === (int) $schoolId, 404);
        }

        abort_unless($student->role === 'siswa', 422);

        $data = $request->validate([
            'classroom_id' => ['required', 'integer', Rule::exists('classrooms', 'id')->where('school_id', $schoolId)],
            'student_group_id' => ['nullable', 'integer', Rule::exists('student_groups', 'id')->where('school_id', $schoolId)->where('classroom_id', $request->input('classroom_id'))],
            'assigned_kit_id' => ['nullable', 'string', 'max:100'],
        ]);

        $classroom = Classroom::findOrFail($data['classroom_id']);
        $this->authorizeClassroom($request, $classroom);

        if ($user && $user->isGuru()) {
            $currentStudentClassroomId = $student->profile?->classroom_id;
            abort_unless($currentStudentClassroomId && (int) $currentStudentClassroomId === (int) $classroom->id, 403, 'Guru tidak dapat memindahkan siswa dari luar kelas bimbingannya.');
        }

        $group = empty($data['student_group_id']) ? null : StudentGroup::findOrFail($data['student_group_id']);

        $kitCode = trim((string) ($data['assigned_kit_id'] ?? ''));
        $kit = null;

        if ($kitCode !== '') {
            $kit = Device::where('school_id', $schoolId)
                ->where(function ($q) use ($kitCode) {
                    $q->where('code', $kitCode);
                    if (is_numeric($kitCode)) {
                        $q->orWhere('id', (int) $kitCode);
                    }
                })
                ->where('is_active', true)
                ->first();

            if (! $kit) {
                return back()->withErrors(['assigned_kit_id' => 'Trainer Kit tidak ditemukan atau belum aktif pada sekolah ini.'])->withInput();
            }
        }

        if ($group && $kit && $group->device_id && (int) $group->device_id !== (int) $kit->id) {
            return back()->withErrors(['assigned_kit_id' => 'Trainer Kit tidak sesuai dengan unit default kelompok.'])->withInput();
        }

        if (! $kit && $group?->device_id) {
            $kit = Device::where('school_id', $schoolId)->whereKey($group->device_id)->where('is_active', true)->first();
        }

        DB::transaction(function () use ($student, $classroom, $group, $kit, $schoolId, $user) {
            $profile = $student->profile()->firstOrCreate([], ['type' => 'siswa']);
            $oldClassroomId = $profile->classroom_id ? (int) $profile->classroom_id : null;
            $oldGroupId = $profile->student_group_id ? (int) $profile->student_group_id : null;
            $newGroupId = $group?->id ? (int) $group->id : null;

            if ($oldClassroomId && $oldClassroomId !== (int) $classroom->id) {
                StudentGroup::where('classroom_id', $oldClassroomId)
                    ->where('leader_id', $student->id)
                    ->update(['leader_id' => null]);
            }

            if ($oldGroupId && $oldGroupId !== $newGroupId) {
                StudentGroup::whereKey($oldGroupId)
                    ->where('leader_id', $student->id)
                    ->update(['leader_id' => null]);
            }

            if ($newGroupId === null) {
                StudentGroup::where('classroom_id', $classroom->id)
                    ->where('leader_id', $student->id)
                    ->update(['leader_id' => null]);
            }

            $profile->update([
                'classroom_id' => $classroom->id,
                'class_grade' => $classroom->name,
                'student_group_id' => $group?->id,
                'group_name' => $group?->name,
                'assigned_kit_id' => $kit?->code,
            ]);

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user?->id,
                'actor_name' => $user?->name ?? 'Sistem',
                'actor_role' => $user?->role ?? 'guru',
                'action' => 'Alokasi Siswa',
                'details' => "Mengalokasikan siswa {$student->name} ke kelas {$classroom->name}".($group ? ", kelompok {$group->name}" : '').($kit ? ", unit {$kit->code}" : '').'.',
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);
        });

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))->with('success', "Alokasi siswa {$student->name} berhasil diperbarui.");
        }

        $redirectParams = ['classroom' => $classroom->id, 'tab' => 'groups'];
        if ($user && $user->isSuperuser()) {
            $redirectParams['school_id'] = $schoolId;
        }

        return redirect()->route('classes.show', $redirectParams)->with('success', "Alokasi siswa {$student->name} berhasil diperbarui.");
    }

    /**
     * Alokasi massal anggota kelompok kerja laboratorium menggunakan multi-selection checkbox.
     */
    public function bulkAllocateStudentsToGroup(Request $request, Classroom $classroom, StudentGroup $group): RedirectResponse
    {
        $this->authorizeClassroom($request, $classroom);
        $this->authorizeGroup($request, $group);

        $schoolId = $classroom->school_id;
        $user = $request->user();

        if ((int) $group->classroom_id !== (int) $classroom->id) {
            abort(422, 'Kelompok tidak berada di dalam kelas yang dipilih.');
        }

        $validated = $request->validate([
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', Rule::exists('users', 'id')->where('school_id', $schoolId)->where('role', 'siswa')],
        ]);

        $studentIds = array_map('intval', $validated['student_ids']);

        // Pastikan seluruh siswa terdaftar di kelas ini
        $validClassStudentIds = UserProfile::whereIn('user_id', $studentIds)
            ->where('classroom_id', $classroom->id)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (count($validClassStudentIds) !== count($studentIds)) {
            return back()->withErrors(['student_ids' => 'Beberapa siswa terpilih tidak terdaftar di kelas ini.']);
        }

        $kitCode = $group->device?->code;

        DB::transaction(function () use ($validClassStudentIds, $classroom, $group, $kitCode, $schoolId, $user) {
            // Update profile siswa terpilih
            UserProfile::whereIn('user_id', $validClassStudentIds)->update([
                'student_group_id' => $group->id,
                'group_name' => $group->name,
                'assigned_kit_id' => $kitCode,
            ]);

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user?->id,
                'actor_name' => $user?->name ?? 'Sistem',
                'actor_role' => $user?->role ?? 'guru',
                'action' => 'Alokasi Massal Kelompok',
                'details' => 'Mengalokasikan '.count($validClassStudentIds)." siswa ke kelompok {$group->name} pada kelas {$classroom->name}.",
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);
        });

        $count = count($validClassStudentIds);
        $message = "Berhasil memasukkan {$count} siswa ke {$group->name}.";

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))->with('success', $message);
        }

        $redirectParams = ['classroom' => $classroom->id, 'tab' => 'groups'];
        if ($user && $user->isSuperuser()) {
            $redirectParams['school_id'] = $schoolId;
        }

        return redirect()->route('classes.show', $redirectParams)->with('success', $message);
    }

    public function updateAcademicSettings(Request $request): RedirectResponse
    {
        $this->denyMasterMutationForGuru($request);
        $user = $request->user();

        if ($user && $user->isSuperuser()) {
            $schoolId = $request->input('school_id');
            if (! $schoolId || ! School::where('id', $schoolId)->where('status', 'active')->exists()) {
                return back()->withErrors(['school_id' => 'Target sekolah aktif wajib dipilih.'])->withInput();
            }
            $schoolId = (int) $schoolId;
        } else {
            $schoolId = $user?->effectiveSchoolId();
        }

        if (! $schoolId) {
            abort(403, 'Akses memerlukan asosiasi sekolah yang valid.');
        }

        $data = $request->validate([
            'academic_year' => ['required', 'string', 'max:20'],
            'semester' => ['required', 'string', 'in:Ganjil,Genap'],
        ]);

        $setting = SchoolSetting::firstOrNew(['school_id' => $schoolId]);
        $setting->academic_year = $data['academic_year'];
        $setting->semester = $data['semester'];
        $setting->save();

        AuditLog::create([
            'school_id' => $schoolId,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Sistem',
            'actor_role' => $user?->role ?? 'guru',
            'action' => 'Pembaruan Tahun Ajaran Sekolah',
            'details' => "Memperbarui konfigurasi akademik sekolah ke Tahun Ajaran {$data['academic_year']} Semester {$data['semester']}.",
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        $redirectParams = ($user && $user->isSuperuser()) ? ['school_id' => $schoolId] : [];

        return redirect()->route('classes.index', $redirectParams)->with('success', "Konfigurasi tahun ajaran {$data['academic_year']} semester {$data['semester']} berhasil disimpan.");
    }

    public function storeDepartment(Request $request): RedirectResponse
    {
        $this->denyMasterMutationForGuru($request);
        $user = $request->user();
        if ($user && $user->isSuperuser()) {
            $schoolId = $request->input('school_id') ?? $request->query('school_id');
            if (! $schoolId || ! School::where('id', $schoolId)->where('status', 'active')->exists()) {
                return back()->withErrors(['school_id' => 'Target sekolah aktif wajib dipilih oleh superuser.'])->withInput();
            }
            $schoolId = (int) $schoolId;
        } else {
            $schoolId = $user?->effectiveSchoolId();
        }

        if (! $schoolId) {
            abort(403, 'Pembuatan program keahlian memerlukan asosiasi sekolah yang valid.');
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('departments')->where('school_id', $schoolId)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        $department = Department::create($data + ['school_id' => $schoolId, 'is_active' => true]);

        AuditLog::create([
            'school_id' => $schoolId,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Sistem',
            'actor_role' => $user?->role ?? 'guru',
            'action' => 'Pembuatan Program Keahlian',
            'details' => "Membuat program keahlian baru: [{$department->code}] {$department->name}.",
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))
                ->with('success', "Program keahlian [{$department->code}] {$department->name} berhasil ditambahkan.");
        }

        $redirectParams = ($user && $user->isSuperuser()) ? ['school_id' => $schoolId] : [];

        return redirect()->route('classes.index', array_merge($redirectParams, ['tab' => 'departments']))
            ->with('success', "Program keahlian [{$department->code}] {$department->name} berhasil ditambahkan.");
    }

    public function updateDepartment(Request $request, Department $department): RedirectResponse
    {
        $this->denyMasterMutationForGuru($request);
        $this->authorizeDepartment($request, $department);

        $schoolId = $department->school_id;
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('departments')->where('school_id', $schoolId)->ignore($department->id)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $department->update([
            'code' => trim($data['code']),
            'name' => trim($data['name']),
            'description' => $data['description'] ?? null,
            'is_active' => $request->has('is_active') ? (bool) $request->input('is_active') : true,
        ]);

        $user = $request->user();
        AuditLog::create([
            'school_id' => $schoolId,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Sistem',
            'actor_role' => $user?->role ?? 'guru',
            'action' => 'Pembaruan Program Keahlian',
            'details' => "Memperbarui program keahlian: [{$department->code}] {$department->name}.",
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        if ($request->filled('redirect_to')) {
            return redirect($request->input('redirect_to'))
                ->with('success', "Program keahlian [{$department->code}] berhasil diperbarui.");
        }

        $redirectParams = ($user && $user->isSuperuser()) ? ['school_id' => $schoolId] : [];

        return redirect()->route('classes.index', array_merge($redirectParams, ['tab' => 'departments']))
            ->with('success', "Program keahlian [{$department->code}] berhasil diperbarui.");
    }

    public function destroyDepartment(Request $request, Department $department): RedirectResponse
    {
        $this->authorizeDepartment($request, $department);
        $user = $request->user();

        if (! $user?->isSuperuser()) {
            abort(403, 'Akses ditolak: Hanya Superuser yang memiliki wewenang untuk menghapus jurusan / program keahlian.');
        }

        $code = $department->code;
        $name = $department->name;
        $schoolId = $department->school_id;

        DB::transaction(function () use ($department, $user, $code, $name, $schoolId) {
            $classCount = 0;
            if ($user?->isSuperuser()) {
                $classrooms = Classroom::where('department_id', $department->id)->get();
                $classCount = $classrooms->count();

                foreach ($classrooms as $cls) {
                    // Safely detach students (keep student accounts intact)
                    UserProfile::where('classroom_id', $cls->id)->update([
                        'classroom_id' => null,
                        'student_group_id' => null,
                        'group_name' => null,
                    ]);

                    // Unlink schedules
                    ActivitySchedule::where('classroom_id', $cls->id)->update([
                        'classroom_id' => null,
                        'student_group_id' => null,
                    ]);

                    // Delete groups in this class
                    StudentGroup::where('classroom_id', $cls->id)->delete();

                    // Delete the class
                    $cls->delete();
                }

                // Unlink department text on user profiles
                UserProfile::where('department', $name)
                    ->orWhere('department', $code)
                    ->update(['department' => null]);
            }

            $department->delete();

            $logDetails = $user?->isSuperuser()
                ? "Menghapus program keahlian [{$code}] {$name} beserta {$classCount} kelas di dalamnya. Siswa dan guru terkait telah dilepaskan status kelas dan jurusannya."
                : "Menghapus program keahlian kosong: [{$code}] {$name}.";

            AuditLog::create([
                'school_id' => $schoolId,
                'user_id' => $user?->id,
                'actor_name' => $user?->name ?? 'Sistem',
                'actor_role' => $user?->role ?? 'guru',
                'action' => 'Penghapusan Program Keahlian',
                'details' => $logDetails,
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);
        });

        if ($request->filled('redirect_to')) {
            $redirectTo = $request->input('redirect_to');
            if (str_starts_with($redirectTo, '/') && ! str_starts_with($redirectTo, '//')) {
                return redirect($redirectTo)->with('success', "Program keahlian [{$code}] {$name} berhasil dihapus.");
            }
        }

        $redirectParams = ($user && $user->isSuperuser()) ? ['school_id' => $schoolId] : [];

        return redirect()->route('classes.index', array_merge($redirectParams, ['tab' => 'departments']))
            ->with('success', "Program keahlian [{$code}] {$name} berhasil dihapus.");
    }

    private function authorizeDepartment(Request $request, Department $department): void
    {
        $user = $request->user();
        if ($user && $user->isSuperuser()) {
            return;
        }

        $schoolId = $user?->effectiveSchoolId();
        abort_unless($schoolId && (int) $department->school_id === (int) $schoolId, 404);
    }

    private function authorizeClassroom(Request $request, Classroom $classroom): void
    {
        $user = $request->user();
        if ($user && $user->isSuperuser()) {
            return;
        }

        $schoolId = $user?->effectiveSchoolId();
        abort_unless($schoolId && (int) $classroom->school_id === (int) $schoolId, 404);

        if ($user && $user->isGuru()) {
            abort_unless((int) $classroom->homeroom_teacher_id === (int) $user->id, 403, 'Anda hanya dapat mengakses kelas yang ditugaskan kepada Anda.');
        }

        if ($user && $user->isSiswa()) {
            $user->loadMissing('profile');
            abort_unless((int) ($user->profile?->classroom_id ?? 0) === (int) $classroom->id, 403, 'Anda hanya dapat mengakses kelas Anda sendiri.');
        }
    }

    private function authorizeGroup(Request $request, StudentGroup $group): void
    {
        $user = $request->user();
        if ($user && $user->isSuperuser()) {
            return;
        }

        $schoolId = $user?->effectiveSchoolId();
        abort_unless($schoolId && (int) $group->school_id === (int) $schoolId, 404);

        if ($user && $user->isGuru()) {
            $groupClassroom = $group->classroom;
            abort_unless($groupClassroom && (int) $groupClassroom->homeroom_teacher_id === (int) $user->id, 403, 'Anda hanya dapat mengelola kelompok pada kelas bimbingan Anda.');
        }
    }

    private function denyMasterMutationForGuru(Request $request): void
    {
        if ($request->user()?->isGuru()) {
            abort(403, 'Guru tidak memiliki akses untuk mengubah data master kelas, jurusan, atau anggota siswa.');
        }
    }
}
