<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivitySchedule;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Device;
use App\Models\District;
use App\Models\ModulePracticum;
use App\Models\Province;
use App\Models\Regency;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\StudentReport;
use App\Models\TrainerKitInventory;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\Auth\InitialPasswordGenerator;
use App\Services\Hardware\DeviceAvailabilityResolver;
use App\Services\License\SchoolLicenseResolver;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SchoolMasterController extends Controller
{
    /**
     * Resolve a safe in-app return URL for the school create flow.
     * Only same-host URLs pointing to the schools index or regions map are accepted.
     */
    private function resolveSchoolsReturnUrl(Request $request): string
    {
        $fallback = route('master.schools.index');
        $candidate = $request->query('return_to', $request->input('return_to', ''));

        if (! is_string($candidate) || trim($candidate) === '') {
            return $fallback;
        }

        $candidate = trim($candidate);
        $allowedPaths = array_filter([
            parse_url(route('master.schools.index'), PHP_URL_PATH),
            parse_url(route('master.regions.index'), PHP_URL_PATH),
        ]);

        $parts = parse_url($candidate);
        if (! is_array($parts)) {
            return $fallback;
        }

        $host = $parts['host'] ?? null;
        $scheme = $parts['scheme'] ?? null;
        $path = $parts['path'] ?? '';

        if ($host !== null && strcasecmp($host, (string) $request->getHost()) !== 0) {
            return $fallback;
        }

        if ($scheme !== null && ! in_array(strtolower($scheme), ['http', 'https'], true)) {
            return $fallback;
        }

        if (! in_array($path, $allowedPaths, true)) {
            return $fallback;
        }

        return $candidate;
    }

    /**
     * Display a listing of all tenant schools across the platform.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', School::class);

        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status');
        $provinceCode = $request->query('province_code');
        $regencyCode = $request->query('regency_code');

        $query = School::with(['provinceRelation', 'regencyRelation', 'districtRelation'])
            ->withCount([
                'users',
                'devices',
                'trainerKitInventories',
                'trainerKitInventories as handed_over_kits_count' => function ($q) {
                    $q->whereNotNull('handover_date');
                },
                'trainerKitInventories as pending_kits_count' => function ($q) {
                    $q->whereNull('handover_date');
                },
                'schedules',
                'auditLogs',
            ]);

        if (! empty($search)) {
            $tokens = array_filter(preg_split('/\s+/', trim($search)));

            foreach ($tokens as $token) {
                $lowerToken = mb_strtolower($token, 'UTF-8');
                $like = "%{$lowerToken}%";

                $query->where(function ($q) use ($like, $lowerToken) {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(npsn, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(slug, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(city, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(province, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(address, \'\')) LIKE ?', [$like])
                        ->orWhereHas('provinceRelation', function ($sub) use ($like) {
                            $sub->whereRaw('LOWER(name) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(code) LIKE ?', [$like]);
                        })
                        ->orWhereHas('regencyRelation', function ($sub) use ($like) {
                            $sub->whereRaw('LOWER(name) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(code) LIKE ?', [$like]);
                        })
                        ->orWhereHas('districtRelation', function ($sub) use ($like) {
                            $sub->whereRaw('LOWER(name) LIKE ?', [$like]);
                        });

                    if ($lowerToken === 'aktif' || $lowerToken === 'active') {
                        $q->orWhere('status', 'active');
                    } elseif ($lowerToken === 'nonaktif' || $lowerToken === 'inactive' || $lowerToken === 'arsip') {
                        $q->orWhere('status', 'inactive');
                    }
                });
            }
        }

        if (! empty($status) && in_array($status, ['active', 'inactive'], true)) {
            $query->where('status', $status);
        }

        if (! empty($provinceCode)) {
            $query->where('province_code', $provinceCode);
        }

        if (! empty($regencyCode)) {
            $query->where('regency_code', $regencyCode);
        }

        // Compute summary metrics matching active filter scope
        $summaryQuery = clone $query;
        $filteredSchoolIds = (clone $query)->pluck('id');

        $summary = [
            'total_schools' => $summaryQuery->count(),
            'active_schools' => (clone $query)->where('status', 'active')->count(),
            'inactive_schools' => (clone $query)->where('status', 'inactive')->count(),
            'total_users' => User::whereIn('school_id', $filteredSchoolIds)->count(),
            'total_devices' => Device::whereIn('school_id', $filteredSchoolIds)->count(),
            'npsn_verified' => (clone $query)->whereNotNull('npsn')->where('npsn', '!=', '')->count(),
        ];

        $schools = $query->orderBy('name')->paginate($this->resolvePerPage($request, 10))->withQueryString();
        $existingProvinceCodes = School::whereNotNull('province_code')->distinct()->pluck('province_code');
        $existingRegencyCodes = School::whereNotNull('regency_code')->distinct()->pluck('regency_code');

        $provinces = Province::whereIn('code', $existingProvinceCodes)->orderBy('name')->get();
        $regenciesByProvince = Regency::whereIn('code', $existingRegencyCodes)
            ->orderBy('name')
            ->get()
            ->groupBy('province_code')
            ->map(fn ($items) => $items->map(fn ($r) => ['code' => $r->code, 'name' => $r->name])->values());
        $regencies = ! empty($provinceCode)
            ? Regency::where('province_code', $provinceCode)
                ->whereIn('code', $existingRegencyCodes)
                ->orderBy('name')
                ->get()
            : collect();

        return view('pages.master.schools.index', compact('schools', 'search', 'status', 'provinceCode', 'regencyCode', 'provinces', 'regencies', 'regenciesByProvince', 'summary'));
    }

    /**
     * Show the form for creating a new tenant school.
     */
    public function create(Request $request): View
    {
        Gate::authorize('create', School::class);

        $provinces = Province::orderBy('name')->get();
        $returnTo = $this->resolveSchoolsReturnUrl($request);

        return view('pages.master.schools.create', compact('provinces', 'returnTo'));
    }

    /**
     * Store a newly created school in the global tenant registry.
     */
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', School::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'npsn' => ['nullable', 'digits:8', 'unique:schools,npsn'],
            'slug' => ['nullable', 'string', 'max:100', 'unique:schools,slug'],
            'province_code' => ['required', 'string', 'exists:provinces,code'],
            'regency_code' => ['required', 'string', 'exists:regencies,code'],
            'district_code' => ['nullable', 'string', 'exists:districts,code'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'min:7', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
            'status' => ['required', 'in:active,inactive'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'coordinate_source' => ['nullable', 'string', 'max:50'],
        ], [
            'name.required' => 'Nama sekolah wajib diisi.',
            'npsn.digits' => 'NPSN harus berupa 8 digit angka.',
            'npsn.unique' => 'NPSN sudah terdaftar pada sekolah lain.',
            'slug.unique' => 'Slug sekolah sudah digunakan.',
            'province_code.required' => 'Provinsi wajib dipilih.',
            'regency_code.required' => 'Kabupaten/Kota wajib dipilih.',
            'phone.regex' => 'Format nomor telepon tidak valid. Gunakan angka atau format telepon resmi (+, -, ()).',
            'phone.min' => 'Nomor telepon minimal 7 karakter.',
            'phone.max' => 'Nomor telepon maksimal 20 karakter.',
        ]);

        // Hierarchical validation: Regency must belong to Province
        $regency = Regency::where('code', $validated['regency_code'])
            ->where('province_code', $validated['province_code'])
            ->first();

        if (! $regency) {
            throw ValidationException::withMessages([
                'regency_code' => 'Kabupaten/Kota yang dipilih tidak berada di bawah Provinsi terkait.',
            ]);
        }

        // Hierarchical validation: District must belong to Regency
        if (! empty($validated['district_code'])) {
            $district = District::where('code', $validated['district_code'])
                ->where('regency_code', $validated['regency_code'])
                ->first();

            if (! $district) {
                throw ValidationException::withMessages([
                    'district_code' => 'Kecamatan yang dipilih tidak berada di bawah Kabupaten/Kota terkait.',
                ]);
            }
        }

        // Generate slug if empty
        if (empty($validated['slug'])) {
            $baseSlug = Str::slug($validated['name']);
            $slug = $baseSlug;
            $counter = 1;
            while (School::where('slug', $slug)->exists()) {
                $slug = "{$baseSlug}-{$counter}";
                $counter++;
            }
            $validated['slug'] = $slug;
        }

        // Auto-resolve legacy text columns for non-breaking compatibility
        $province = Province::find($validated['province_code']);
        $validated['province'] = $province?->name ?? '';
        $validated['city'] = $regency->name;

        // Coordinate handling on new school record: auto-verify when coordinates are provided
        if (! empty($validated['latitude']) && ! empty($validated['longitude'])) {
            $validated['coordinate_source'] = $validated['coordinate_source'] ?? 'manual_input';
            $validated['coordinate_verified_at'] = now();
            $validated['coordinate_verified_by'] = Auth::id();
        } else {
            $validated['latitude'] = null;
            $validated['longitude'] = null;
            $validated['coordinate_source'] = null;
            $validated['coordinate_verified_at'] = null;
            $validated['coordinate_verified_by'] = null;
        }

        $school = DB::transaction(function () use ($validated) {
            $school = School::create($validated);

            // Provision initial empty school settings
            SchoolSetting::firstOrCreate([
                'school_id' => $school->id,
            ], [
                'school_name' => $school->name,
                'auto_refresh_interval' => 10,
                'chart_history_points' => 30,
            ]);

            // Append-only audit record
            $user = Auth::user();
            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user?->id,
                'actor_name' => $user?->name ?? 'Superuser',
                'actor_role' => $user?->role ?? 'superuser',
                'action' => 'school.created',
                'target_type' => 'school',
                'target_id' => (string) $school->id,
                'diff' => $validated,
                'correlation_id' => (string) Str::uuid(),
                'details' => "Tenant school created: {$school->name} (Slug: {$school->slug})",
                'ip_address' => request()->ip(),
            ]);

            return $school;
        });

        $returnTo = $this->resolveSchoolsReturnUrl($request);

        return redirect()->to($returnTo)
            ->with('success', "Sekolah '{$school->name}' berhasil ditambahkan ke direktori master.");
    }

    /**
     * Display detailed information of a specific school (School Workspace Hub).
     */
    public function show(
        School $school,
        SchoolLicenseResolver $licenseResolver,
        DeviceAvailabilityResolver $availability,
        Request $request
    ): View {
        Gate::authorize('view', $school);

        $school->load([
            'provinceRelation',
            'regencyRelation',
            'districtRelation',
            'schoolSetting',
            'coordinateVerifiedBy',
            'license.terms',
        ]);
        $school->loadCount(['devices', 'schedules', 'classrooms']);

        // License Resolution
        $today = Carbon::today('Asia/Jakarta');
        $license = $school->license;
        $licenseResolution = $license ? $licenseResolver->resolve($license, $today) : null;
        $licenseTerms = $license
            ? $license->terms()->orderByDesc('start_date')
                ->paginate($this->resolvePerPage($request, 10, 'terms_per_page'), ['*'], 'terms_page')
                ->withQueryString()
            : new LengthAwarePaginator([], 0, 10, 1, [
                'path' => $request->url(),
                'pageName' => 'terms_page',
                'query' => $request->query(),
            ]);

        // Academic counts
        $studentsCount = User::where('school_id', $school->id)->where('role', 'siswa')->count();
        $teachersCount = User::where('school_id', $school->id)->where('role', 'guru')->count();
        $adminsCount = User::where('school_id', $school->id)->whereIn('role', ['admin', 'admin_sekolah'])->count();

        // Classrooms & Students
        $classrooms = Classroom::where('school_id', $school->id)
            ->with(['homeroomTeacher', 'groups'])
            ->withCount('profiles')
            ->orderBy('name')
            ->get();

        $students = User::where('school_id', $school->id)
            ->where('role', 'siswa')
            ->with(['profile.classroom', 'profile.studentGroup'])
            ->orderBy('name')
            ->take(50)
            ->get();

        // Teachers & School Admins
        $adminsQ = trim((string) $request->query('admins_q', ''));
        $teachersQ = trim((string) $request->query('teachers_q', ''));
        $teachersStatus = (string) $request->query('teachers_status', '');

        $teachersQuery = User::where('school_id', $school->id)
            ->where('role', 'guru')
            ->with(['profile', 'homeroomClassrooms']);

        if ($teachersStatus === 'active') {
            $teachersQuery->where('is_active', true);
        } elseif ($teachersStatus === 'inactive') {
            $teachersQuery->where('is_active', false);
        }

        if ($teachersQ !== '') {
            $tokens = array_filter(preg_split('/\s+/', $teachersQ));
            foreach ($tokens as $token) {
                $lowerToken = mb_strtolower($token, 'UTF-8');
                $like = "%{$lowerToken}%";

                $teachersQuery->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                        ->orWhereHas('profile', function ($pq) use ($like) {
                            $pq->whereRaw("LOWER(COALESCE(identifier_number, '')) LIKE ?", [$like])
                                ->orWhereRaw("LOWER(COALESCE(specialization, '')) LIKE ?", [$like])
                                ->orWhereRaw("LOWER(COALESCE(department, '')) LIKE ?", [$like])
                                ->orWhereRaw("LOWER(COALESCE(phone, '')) LIKE ?", [$like]);
                        });
                });
            }
        }

        $teachers = $teachersQuery->with(['homeroomClassrooms:id,name,homeroom_teacher_id'])
            ->orderBy('name')
            ->paginate($this->resolvePerPage($request, 10, 'teachers_per_page'), ['*'], 'teachers_page')
            ->withQueryString();

        $schoolAdminsQuery = User::where('school_id', $school->id)
            ->whereIn('role', ['admin', 'admin_sekolah'])
            ->with('profile');

        if ($adminsQ !== '') {
            $tokens = array_filter(preg_split('/\s+/', $adminsQ));
            foreach ($tokens as $token) {
                $lowerToken = mb_strtolower($token, 'UTF-8');
                $like = "%{$lowerToken}%";

                $schoolAdminsQuery->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                        ->orWhereHas('profile', function ($pq) use ($like) {
                            $pq->whereRaw("LOWER(COALESCE(phone, '')) LIKE ?", [$like]);
                        });
                });
            }
        }

        $schoolAdmins = $schoolAdminsQuery->orderBy('name')
            ->paginate($this->resolvePerPage($request, 10, 'admins_per_page'), ['*'], 'admins_page')
            ->withQueryString();

        // Trainer Kits with Availability
        $allDevices = Device::where('school_id', $school->id)
            ->with(['calibrationProfiles', 'trainerKitInventory.handover', 'activeMedia.recipe', 'activeApiKey'])
            ->orderBy('code')
            ->get();
        $allDevices = $availability->applyToCollection($allDevices);
        $devicesTotal = $allDevices->count();
        $devicesOnlineCount = $allDevices->where('is_online', true)->count();
        $pendingKitsCount = TrainerKitInventory::where('school_id', $school->id)
            ->whereNull('handover_date')
            ->count();
        $devicesPerPage = $this->resolvePerPage($request, 10, 'devices_per_page');
        $devicesPage = max(1, (int) $request->query('devices_page', 1));
        $devices = new LengthAwarePaginator(
            $allDevices->forPage($devicesPage, $devicesPerPage)->values(),
            $devicesTotal,
            $devicesPerPage,
            $devicesPage,
            ['path' => $request->url(), 'pageName' => 'devices_page', 'query' => $request->query()]
        );

        // Schedules (7-Day Weekly Board matching /schedules)
        $rawWeek = $request->query('week') ?: $request->query('date');
        $anchor = Carbon::now('Asia/Jakarta')->startOfDay();
        if (is_string($rawWeek) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawWeek)) {
            try {
                $anchor = Carbon::createFromFormat('Y-m-d', $rawWeek, 'Asia/Jakarta')->startOfDay();
            } catch (\Throwable) {
                $anchor = Carbon::now('Asia/Jakarta')->startOfDay();
            }
        }

        $weekStart = $anchor->copy()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $weekStart->copy()->endOfWeek(Carbon::SUNDAY);
        $prevWeek = $weekStart->copy()->subWeek()->toDateString();
        $nextWeek = $weekStart->copy()->addWeek()->toDateString();
        $currentWeekStart = Carbon::now('Asia/Jakarta')->startOfWeek(Carbon::MONDAY)->toDateString();
        $isCurrentWeek = $weekStart->toDateString() === $currentWeekStart;
        $todayDate = Carbon::now('Asia/Jakarta')->toDateString();

        $filterClassroomId = $request->query('classroom_id');
        $filterDeviceId = $request->query('device_id');

        $weekSchedules = ActivitySchedule::with(['device', 'participants.user', 'classroom', 'studentGroup', 'modulePracticum'])
            ->where('school_id', $school->id)
            ->whereBetween('activity_date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->orderBy('activity_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->get();

        $filteredWeekSchedules = $weekSchedules
            ->when($filterClassroomId, fn ($col) => $col->where('classroom_id', (int) $filterClassroomId))
            ->when($filterDeviceId, fn ($col) => $col->where('device_id', (int) $filterDeviceId));

        $schedulesByDate = $filteredWeekSchedules->groupBy(fn (ActivitySchedule $s): string => $s->activity_date ? $s->activity_date->format('Y-m-d') : '');

        $weekDays = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $weekStart->copy()->addDays($i);
            $dateStr = $day->toDateString();
            $weekDays[] = [
                'date' => $dateStr,
                'day_name' => $day->locale('id')->isoFormat('dddd'),
                'short_date' => $day->format('d/m/Y'),
                'full_label' => $day->locale('id')->translatedFormat('l, d/m/Y'),
                'is_today' => $dateStr === $todayDate,
                'is_past' => $dateStr < $todayDate,
                'schedules' => $schedulesByDate->get($dateStr, collect())->values(),
            ];
        }

        $scheduleDevices = $allDevices->where('is_active', true)->values();
        $deviceSummary = $scheduleDevices->map(fn (Device $kit): array => [
            'id' => $kit->id,
            'code' => $kit->code,
            'name' => $kit->name,
            'is_online' => (bool) ($kit->is_online ?? false),
            'week_sessions_count' => $weekSchedules->where('device_id', $kit->id)->count(),
        ])->values();

        $classSummary = $classrooms->map(function (Classroom $cls) use ($weekSchedules): array {
            $count = $weekSchedules->where('classroom_id', $cls->id)->count();

            return [
                'id' => $cls->id,
                'name' => $cls->name,
                'week_sessions_count' => $count,
                'is_scheduled' => $count > 0,
            ];
        })->values();

        $weekQueryBase = array_filter([
            'classroom_id' => $filterClassroomId ?: null,
            'device_id' => $filterDeviceId ?: null,
        ]);

        // Reports (LKS)
        $reportsQuery = StudentReport::whereHas('user', fn ($u) => $u->where('school_id', $school->id));
        $reportsCount = (clone $reportsQuery)->count();
        $reports = $reportsQuery
            ->with(['user.profile', 'module', 'device'])
            ->latest()
            ->paginate($this->resolvePerPage($request, 10, 'reports_per_page'), ['*'], 'reports_page')
            ->withQueryString();

        // Modules (Kurikulum & Modul Praktikum)
        $modulesQuery = ModulePracticum::forSchool($school->id)
            ->with(['creator', 'school'])
            ->withCount(['studentReports' => function ($q) use ($school) {
                $q->whereHas('user', fn ($u) => $u->where('school_id', $school->id));
            }])
            ->orderBy('meeting_number');
        $modulesCount = (clone $modulesQuery)->count();
        $modules = $modulesQuery
            ->paginate($this->resolvePerPage($request, 10, 'modules_per_page'), ['*'], 'modules_page')
            ->withQueryString();

        // Departments (Program Keahlian / Jurusan)
        $departments = Department::withCount('classrooms')
            ->where('school_id', $school->id)
            ->orderBy('name')
            ->paginate($this->resolvePerPage($request, 10, 'departments_per_page'), ['*'], 'departments_page')
            ->withQueryString();

        $departments->getCollection()->transform(function ($dept) use ($school) {
            $classIds = Classroom::where('school_id', $school->id)
                ->where('department_id', $dept->id)
                ->pluck('id');
            $dept->students_count = UserProfile::whereIn('classroom_id', $classIds)
                ->where('type', 'siswa')
                ->count();

            return $dept;
        });

        $totalClasses = Classroom::where('school_id', $school->id)->count();
        $totalStudentsInClasses = UserProfile::whereHas('user', fn ($q) => $q->where('school_id', $school->id)->where('role', 'siswa'))
            ->whereNotNull('classroom_id')
            ->count();
        $unassignedClassrooms = Classroom::where('school_id', $school->id)
            ->whereNull('department_id')
            ->orderBy('name')
            ->get();

        // Sub-level Hierarki dalam Tab "Program Keahlian & Kelas" (Superuser In-Place Workspace)
        $departmentId = $request->query('department_id');
        $classroomId = $request->query('classroom_id');

        $selectedClassroom = null;
        $selectedDepartment = null;
        $departmentClasses = null;
        $availableYears = collect();
        $classroomStudents = null;
        $allClassStudents = collect();
        $deptViewMode = $request->query('view', 'card');
        $academicYearFilter = $request->query('academic_year');
        $studentQ = trim((string) $request->query('student_q', ''));
        $studentStatus = $request->query('student_status');
        $studentGroupFilter = $request->query('student_group_id');

        if (! empty($classroomId)) {
            $selectedClassroom = Classroom::where('school_id', $school->id)
                ->where('id', $classroomId)
                ->with([
                    'departmentProgram',
                    'homeroomTeacher',
                    'groups' => fn ($q) => $q->withCount('schedules')->with(['device', 'leader', 'profiles.user']),
                    'profiles.user',
                    'profiles.studentGroup',
                ])
                ->first();

            if ($selectedClassroom) {
                $selectedDepartment = $selectedClassroom->departmentProgram;

                $profilesQuery = $selectedClassroom->profiles()
                    ->with(['user.profile.studentGroup'])
                    ->whereHas('user', function ($uq) use ($studentStatus) {
                        $uq->where('role', 'siswa');

                        if ($studentStatus === 'active') {
                            $uq->where('is_active', true);
                        } elseif ($studentStatus === 'inactive') {
                            $uq->where('is_active', false);
                        }
                    });

                if ($studentQ !== '') {
                    $profilesQuery->where(function ($pq) use ($studentQ) {
                        $like = '%'.mb_strtolower($studentQ, 'UTF-8').'%';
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

                if ($studentGroupFilter === 'unassigned') {
                    $profilesQuery->whereNull('student_group_id');
                } elseif ($studentGroupFilter) {
                    $profilesQuery->where('student_group_id', (int) $studentGroupFilter);
                }

                $classroomStudents = $profilesQuery
                    ->join('users', 'users.id', '=', 'user_profiles.user_id')
                    ->orderBy('users.name')
                    ->select('user_profiles.*')
                    ->paginate($this->resolvePerPage($request, 10, 'classroom_students_per_page'))
                    ->withQueryString();

                $allClassStudents = $selectedClassroom->profiles()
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
            }
        }

        if (! $selectedClassroom && ! empty($departmentId)) {
            $selectedDepartment = Department::where('school_id', $school->id)
                ->where('id', $departmentId)
                ->first();

            if ($selectedDepartment) {
                $classesQuery = Classroom::where('school_id', $school->id)
                    ->where('department_id', $selectedDepartment->id)
                    ->with(['homeroomTeacher', 'groups'])
                    ->withCount('profiles');

                if (! empty($academicYearFilter)) {
                    $classesQuery->where('academic_year', $academicYearFilter);
                }

                $availableYears = Classroom::where('school_id', $school->id)
                    ->where('department_id', $selectedDepartment->id)
                    ->whereNotNull('academic_year')
                    ->distinct()
                    ->pluck('academic_year');

                $departmentClasses = $classesQuery->orderBy('name')
                    ->paginate($this->resolvePerPage(
                        $request,
                        $deptViewMode === 'card' ? 12 : 10,
                        'per_page',
                        $deptViewMode === 'card' ? [12, 24, 48, 96] : [10, 25, 50, 100]
                    ))
                    ->withQueryString();
            }
        }

        return view('pages.master.schools.show', compact(
            'school',
            'license',
            'licenseResolution',
            'licenseTerms',
            'studentsCount',
            'teachersCount',
            'adminsCount',
            'classrooms',
            'students',
            'teachers',
            'schoolAdmins',
            'adminsQ',
            'teachersQ',
            'teachersStatus',
            'devices',
            'devicesTotal',
            'devicesOnlineCount',
            'pendingKitsCount',
            'weekStart',
            'weekEnd',
            'prevWeek',
            'nextWeek',
            'currentWeekStart',
            'isCurrentWeek',
            'todayDate',
            'filterClassroomId',
            'filterDeviceId',
            'weekDays',
            'scheduleDevices',
            'deviceSummary',
            'classSummary',
            'weekQueryBase',
            'reports',
            'reportsCount',
            'modules',
            'modulesCount',
            'departments',
            'totalClasses',
            'totalStudentsInClasses',
            'unassignedClassrooms',
            'selectedClassroom',
            'selectedDepartment',
            'departmentClasses',
            'availableYears',
            'classroomStudents',
            'allClassStudents',
            'deptViewMode',
            'academicYearFilter',
            'studentQ',
            'studentStatus',
            'studentGroupFilter'
        ));
    }

    /**
     * Provision or assign a School Admin for a specific school.
     */
    public function storeAdmin(Request $request, School $school): RedirectResponse
    {
        Gate::authorize('update', $school);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:50'],
            'password' => ['nullable', 'string', Password::min(8)->letters()->mixedCase()->numbers()],
        ]);

        if (! empty($validated['password']) && InitialPasswordGenerator::matchesIdentifier($validated['password'], $validated['email'])) {
            return back()->withErrors([
                'password' => 'Kata sandi awal admin tidak boleh sama dengan alamat email.',
            ])->withInput();
        }

        $initialPassword = ! empty($validated['password'])
            ? $validated['password']
            : InitialPasswordGenerator::generate();

        $admin = DB::transaction(function () use ($validated, $school, $initialPassword) {
            $admin = User::create([
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'password' => Hash::make($initialPassword),
                'role' => 'admin_sekolah',
                'school_id' => $school->id,
                'is_active' => true,
                'must_change_password' => true,
            ]);

            UserProfile::create([
                'user_id' => $admin->id,
                'type' => 'guru',
                'specialization' => 'Administrator Institusi',
                'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
            ]);

            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => Auth::id(),
                'actor_name' => Auth::user()?->name ?? 'Superuser',
                'actor_role' => Auth::user()?->role ?? 'superuser',
                'action' => 'school_admin.provisioned',
                'target_type' => 'user',
                'target_id' => (string) $admin->id,
                'details' => "Akun Admin Sekolah dibuat: {$admin->name} ({$admin->email}) untuk sekolah {$school->name}",
                'ip_address' => request()->ip(),
            ]);

            return $admin;
        });

        $actorId = (int) (Auth::id() ?? 0);
        $downloadUrl = $actorId > 0
            ? InitialPasswordGenerator::issueOneTimeDownloadUrl($actorId, [[
                'classroom' => $school->name,
                'name' => $admin->name,
                'email' => $admin->email,
                'identifier_number' => 'Admin Sekolah',
                'role' => 'admin_sekolah',
                'initial_password' => $initialPassword,
            ]])
            : null;

        $redirectParams = ['school' => $school, 'tab' => 'teachers'];
        if ($request->filled('subtab')) {
            $redirectParams['subtab'] = $request->input('subtab');
        }

        return redirect()->route('master.schools.show', $redirectParams)
            ->with('success', "Akun Admin Sekolah '{$admin->name}' ({$admin->email}) berhasil dibuat.")
            ->with('new_student_credential', [
                'title' => 'Kredensial Awal Admin Sekolah (Sekali Lihat — Segera Catat/Bagikan)',
                'identifier_label' => 'Jabatan',
                'name' => $admin->name,
                'email' => $admin->email,
                'identifier_number' => 'Admin Sekolah',
                'password' => $initialPassword,
                'download_url' => $downloadUrl,
            ]);
    }

    /**
     * Show the form for editing the specified school.
     */
    public function edit(School $school): View
    {
        Gate::authorize('update', $school);

        $school->load(['license.terms']);

        $provinces = Province::orderBy('name')->get();
        $regencies = $school->province_code
            ? Regency::where('province_code', $school->province_code)->orderBy('name')->get()
            : collect();
        $districts = $school->regency_code
            ? District::where('regency_code', $school->regency_code)->orderBy('name')->get()
            : collect();

        return view('pages.master.schools.edit', compact('school', 'provinces', 'regencies', 'districts'));
    }

    /**
     * Update the specified school in the global tenant registry.
     */
    public function update(
        Request $request,
        School $school
    ): RedirectResponse {
        Gate::authorize('update', $school);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'npsn' => ['nullable', 'digits:8', Rule::unique('schools', 'npsn')->ignore($school->id)],
            'slug' => ['nullable', 'string', 'max:100', Rule::unique('schools', 'slug')->ignore($school->id)],
            'province_code' => ['required', 'string', 'exists:provinces,code'],
            'regency_code' => ['required', 'string', 'exists:regencies,code'],
            'district_code' => ['nullable', 'string', 'exists:districts,code'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'min:7', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
            'status' => ['required', 'in:active,inactive'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'coordinate_source' => ['nullable', 'string', 'max:50'],
        ], [
            'name.required' => 'Nama sekolah wajib diisi.',
            'npsn.digits' => 'NPSN harus berupa 8 digit angka.',
            'npsn.unique' => 'NPSN sudah terdaftar pada sekolah lain.',
            'slug.unique' => 'Slug sekolah sudah digunakan.',
            'province_code.required' => 'Provinsi wajib dipilih.',
            'regency_code.required' => 'Kabupaten/Kota wajib dipilih.',
            'phone.regex' => 'Format nomor telepon tidak valid. Gunakan angka atau format telepon resmi (+, -, ()).',
            'phone.min' => 'Nomor telepon minimal 7 karakter.',
            'phone.max' => 'Nomor telepon maksimal 20 karakter.',
        ]);

        if (empty($validated['slug'])) {
            $validated['slug'] = $school->slug;
        }

        // Hierarchical validation: Regency must belong to Province
        $regency = Regency::where('code', $validated['regency_code'])
            ->where('province_code', $validated['province_code'])
            ->first();

        if (! $regency) {
            throw ValidationException::withMessages([
                'regency_code' => 'Kabupaten/Kota yang dipilih tidak berada di bawah Provinsi terkait.',
            ]);
        }

        // Hierarchical validation: District must belong to Regency
        if (! empty($validated['district_code'])) {
            $district = District::where('code', $validated['district_code'])
                ->where('regency_code', $validated['regency_code'])
                ->first();

            if (! $district) {
                throw ValidationException::withMessages([
                    'district_code' => 'Kecamatan yang dipilih tidak berada di bawah Kabupaten/Kota terkait.',
                ]);
            }
        }

        // Auto-resolve legacy text columns
        $province = Province::find($validated['province_code']);
        $validated['province'] = $province?->name ?? '';
        $validated['city'] = $regency->name;

        $latChanged = (string) ($validated['latitude'] ?? '') !== (string) ($school->latitude ?? '');
        $lngChanged = (string) ($validated['longitude'] ?? '') !== (string) ($school->longitude ?? '');

        if (! empty($validated['latitude']) && ! empty($validated['longitude'])) {
            $validated['coordinate_source'] = $validated['coordinate_source'] ?? 'manual_input';
            $validated['coordinate_verified_at'] = $school->coordinate_verified_at ?? now();
            $validated['coordinate_verified_by'] = $school->coordinate_verified_by ?? Auth::id();
            if ($latChanged || $lngChanged) {
                $validated['coordinate_verified_at'] = now();
                $validated['coordinate_verified_by'] = Auth::id();
            }
        } else {
            $validated['latitude'] = null;
            $validated['longitude'] = null;
            $validated['coordinate_source'] = null;
            $validated['coordinate_verified_at'] = null;
            $validated['coordinate_verified_by'] = null;
        }

        $oldAttributes = $school->only(['name', 'npsn', 'slug', 'province_code', 'regency_code', 'district_code', 'status', 'address', 'phone', 'latitude', 'longitude']);

        DB::transaction(function () use ($school, $validated, $oldAttributes) {
            $school->update($validated);

            $user = Auth::user();
            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user?->id,
                'actor_name' => $user?->name ?? 'Superuser',
                'actor_role' => $user?->role ?? 'superuser',
                'action' => 'school.updated',
                'target_type' => 'school',
                'target_id' => (string) $school->id,
                'diff' => [
                    'before' => $oldAttributes,
                    'after' => $school->only(array_keys($oldAttributes)),
                ],
                'correlation_id' => (string) Str::uuid(),
                'details' => "Tenant school updated: {$school->name}",
                'ip_address' => request()->ip(),
            ]);
        });

        return redirect()->route('master.schools.index')
            ->with('success', "Data sekolah '{$school->name}' berhasil diperbarui.");
    }

    /**
     * Toggle active/inactive status of a tenant school.
     */
    public function toggleStatus(School $school): RedirectResponse
    {
        Gate::authorize('toggleStatus', $school);

        $newStatus = $school->status === 'active' ? 'inactive' : 'active';
        $oldStatus = $school->status;

        DB::transaction(function () use ($school, $newStatus, $oldStatus) {
            $school->status = $newStatus;
            $school->save();

            $user = Auth::user();
            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user?->id,
                'actor_name' => $user?->name ?? 'Superuser',
                'actor_role' => $user?->role ?? 'superuser',
                'action' => 'school.status_changed',
                'target_type' => 'school',
                'target_id' => (string) $school->id,
                'diff' => [
                    'status' => [
                        'before' => $oldStatus,
                        'after' => $newStatus,
                    ],
                ],
                'correlation_id' => (string) Str::uuid(),
                'details' => "Status sekolah diubah dari {$oldStatus} menjadi {$newStatus}",
                'ip_address' => request()->ip(),
            ]);
        });

        $label = $newStatus === 'active' ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->back()
            ->with('success', "Sekolah '{$school->name}' berhasil {$label}.");
    }

    /**
     * Delete the school if it contains zero linked records.
     */
    public function destroy(School $school): RedirectResponse
    {
        Gate::authorize('delete', $school);

        $userCount = $school->users()->count();
        $deviceCount = $school->devices()->count();
        $scheduleCount = $school->schedules()->count();
        $auditCount = $school->auditLogs()->count();

        if ($userCount > 0 || $deviceCount > 0 || $scheduleCount > 0 || $auditCount > 0) {
            $reasons = [];
            if ($userCount > 0) {
                $reasons[] = "{$userCount} pengguna";
            }
            if ($deviceCount > 0) {
                $reasons[] = "{$deviceCount} perangkat";
            }
            if ($scheduleCount > 0) {
                $reasons[] = "{$scheduleCount} jadwal";
            }
            if ($auditCount > 0) {
                $reasons[] = "{$auditCount} riwayat audit";
            }

            return redirect()->back()
                ->with('error', "Sekolah '{$school->name}' tidak dapat dihapus karena masih memiliki ".implode(', ', $reasons).'. Silakan nonaktifkan status sekolah (inactive) untuk mengarsipkan.');
        }

        $schoolName = $school->name;
        $schoolId = $school->id;

        DB::transaction(function () use ($school, $schoolId, $schoolName) {
            $user = Auth::user();
            AuditLog::create([
                'school_id' => null,
                'user_id' => $user?->id,
                'actor_name' => $user?->name ?? 'Superuser',
                'actor_role' => $user?->role ?? 'superuser',
                'action' => 'school.deleted',
                'target_type' => 'school',
                'target_id' => (string) $schoolId,
                'diff' => [
                    'deleted_school_name' => $schoolName,
                ],
                'correlation_id' => (string) Str::uuid(),
                'details' => "Tenant school deleted: {$schoolName} (ID: {$schoolId})",
                'ip_address' => request()->ip(),
            ]);

            $school->schoolSetting()?->delete();
            $school->delete();
        });

        return redirect()->route('master.schools.index')
            ->with('success', "Sekolah '{$schoolName}' berhasil dihapus dari direktori.");
    }

    /**
     * Explicitly verify geographic coordinates for a partner school.
     */
    public function verifyCoordinates(Request $request, School $school): RedirectResponse
    {
        Gate::authorize('update', $school);

        if ($school->latitude === null || $school->longitude === null) {
            return redirect()->back()
                ->with('error', 'Sekolah belum memiliki data koordinat untuk diverifikasi.');
        }

        $user = Auth::user();

        DB::transaction(function () use ($school, $user, $request) {
            $school->update([
                'coordinate_verified_at' => now(),
                'coordinate_verified_by' => $user?->id,
            ]);

            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user?->id,
                'actor_name' => $user?->name ?? 'Superuser',
                'actor_role' => $user?->role ?? 'superuser',
                'action' => 'school.coordinates_verified',
                'target_type' => 'school',
                'target_id' => (string) $school->id,
                'correlation_id' => (string) Str::uuid(),
                'details' => "Koordinat geografis diverifikasi: Lat {$school->latitude}, Lng {$school->longitude}",
                'ip_address' => $request->ip(),
            ]);
        });

        return redirect()->back()
            ->with('success', "Koordinat geografis sekolah '{$school->name}' berhasil diverifikasi oleh {$user?->name}.");
    }

    /**
     * Revoke geographic coordinate verification for a partner school.
     */
    public function unverifyCoordinates(Request $request, School $school): RedirectResponse
    {
        Gate::authorize('update', $school);

        $user = Auth::user();

        DB::transaction(function () use ($school, $user, $request) {
            $school->update([
                'coordinate_verified_at' => null,
                'coordinate_verified_by' => null,
            ]);

            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $user?->id,
                'actor_name' => $user?->name ?? 'Superuser',
                'actor_role' => $user?->role ?? 'superuser',
                'action' => 'school.coordinates_unverified',
                'target_type' => 'school',
                'target_id' => (string) $school->id,
                'correlation_id' => (string) Str::uuid(),
                'details' => "Status verifikasi koordinat dicabut untuk sekolah {$school->name}",
                'ip_address' => $request->ip(),
            ]);
        });

        return redirect()->back()
            ->with('success', "Status verifikasi koordinat sekolah '{$school->name}' berhasil dicabut.");
    }
}
