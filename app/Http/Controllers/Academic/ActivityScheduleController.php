<?php

namespace App\Http\Controllers\Academic;

use App\Actions\Schedule\CreateBatchScheduleAction;
use App\Actions\Schedule\CreateScheduleAction;
use App\Actions\Schedule\UpdateScheduleAction;
use App\Http\Controllers\Controller;
use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Device;
use App\Models\ModulePracticum;
use App\Models\StudentGroup;
use App\Services\Hardware\DeviceAvailabilityResolver;
use App\Services\Tenancy\SchoolContextResolver;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ActivityScheduleController extends Controller
{
    /**
     * Return existing schedule slots for a given date (school-scoped) for realtime modal conflict checks.
     */
    public function availability(Request $request, SchoolContextResolver $contextResolver): JsonResponse
    {
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);
        $targetSchoolId = $context->targetSchoolId;

        $date = (string) $request->query('date', '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return response()->json(['slots' => []]);
        }

        $slots = ActivitySchedule::with(['classroom:id,name', 'studentGroup:id,name', 'device:id,code,name'])
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->whereDate('activity_date', $date)
            ->orderBy('start_time', 'asc')
            ->get()
            ->map(fn (ActivitySchedule $s) => [
                'id' => $s->id,
                'date' => $s->activity_date ? $s->activity_date->format('Y-m-d') : $date,
                'start' => substr((string) $s->start_time, 0, 5),
                'end' => substr((string) $s->end_time, 0, 5),
                'title' => $s->title,
                'device_id' => $s->device_id,
                'device_code' => $s->device?->code,
                'classroom_id' => $s->classroom_id,
                'classroom_name' => $s->classroom?->name,
                'student_group_id' => $s->student_group_id,
                'student_group_name' => $s->studentGroup?->name,
            ])
            ->values();

        return response()->json(['slots' => $slots]);
    }

    /**
     * Display the 7-day weekly practicum schedule board and lab resource availability.
     */
    public function index(Request $request, DeviceAvailabilityResolver $availabilityResolver, SchoolContextResolver $contextResolver): View
    {
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);

        $targetSchoolId = $context->targetSchoolId;
        $selectedSchoolId = $context->selectedSchoolId;
        $schools = $context->schools;
        $isSuperuser = $context->isSuperuser;

        // Resolve target week (Monday - Sunday WIB)
        $rawWeek = $request->query('week') ?: $request->query('date');
        $rawSelectedDate = $request->query('date');
        $anchor = Carbon::now('Asia/Jakarta')->startOfDay();
        $selectedDate = null;
        if (is_string($rawWeek) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawWeek)) {
            try {
                $anchor = Carbon::createFromFormat('Y-m-d', $rawWeek, 'Asia/Jakarta')->startOfDay();
            } catch (\Throwable) {
                $anchor = Carbon::now('Asia/Jakarta')->startOfDay();
            }
        }
        if (is_string($rawSelectedDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawSelectedDate)) {
            try {
                $selectedDate = Carbon::createFromFormat('Y-m-d', $rawSelectedDate, 'Asia/Jakarta')->toDateString();
            } catch (\Throwable) {
                $selectedDate = null;
            }
        }

        $weekStart = $anchor->copy()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $weekStart->copy()->endOfWeek(Carbon::SUNDAY);
        $prevWeek = $weekStart->copy()->subWeek()->toDateString();
        $nextWeek = $weekStart->copy()->addWeek()->toDateString();
        $currentWeekStart = Carbon::now('Asia/Jakarta')->startOfWeek(Carbon::MONDAY)->toDateString();

        $filterDepartmentId = $request->query('department_id');
        $filterClassroomId = $request->query('classroom_id');
        $filterDeviceId = $request->query('device_id');
        $isGuru = (bool) ($user && $user->isGuru());

        $departments = Department::when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->when($isGuru, fn ($q) => $q->whereHas('classrooms', fn ($cq) => $cq->where('homeroom_teacher_id', $user->id)))
            ->orderBy('name')
            ->get();
        $classrooms = Classroom::when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->when($isGuru, fn ($q) => $q->where('homeroom_teacher_id', $user->id))
            ->orderBy('name')
            ->get();
        $ownedClassroomIds = $isGuru
            ? $classrooms->pluck('id')->map(fn ($id): int => (int) $id)->all()
            : [];

        $boardClassrooms = $filterDepartmentId
            ? $classrooms->where('department_id', (int) $filterDepartmentId)->values()
            : collect();

        if ($filterClassroomId && (! $filterDepartmentId || ! $boardClassrooms->contains('id', (int) $filterClassroomId))) {
            $filterClassroomId = null;
        }

        $departmentClassroomIds = $filterDepartmentId
            ? $boardClassrooms->pluck('id')->all()
            : [];

        $weekSchedules = ActivitySchedule::with(['device', 'participants.user', 'classroom', 'studentGroup', 'modulePracticum', 'media:id,activity_schedule_id,name'])
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->whereBetween('activity_date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->orderBy('activity_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->get();

        $filteredWeekSchedules = $weekSchedules
            ->when($filterDepartmentId, fn ($col) => $col->whereIn('classroom_id', $departmentClassroomIds))
            ->when($filterClassroomId, fn ($col) => $col->where('classroom_id', (int) $filterClassroomId))
            ->when($filterDeviceId, fn ($col) => $col->where('device_id', (int) $filterDeviceId));

        $schedulesByDate = $filteredWeekSchedules->groupBy(fn (ActivitySchedule $s): string => $s->activity_date ? $s->activity_date->format('Y-m-d') : '');

        $todayWib = Carbon::now('Asia/Jakarta')->toDateString();
        $weekDays = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $weekStart->copy()->addDays($i);
            $dateStr = $day->toDateString();
            $weekDays[] = [
                'date' => $dateStr,
                'day_name' => $day->locale('id')->isoFormat('dddd'),
                'short_date' => $day->format('d/m/Y'),
                'full_label' => $day->locale('id')->translatedFormat('l, d/m/Y'),
                'is_today' => $dateStr === $todayWib,
                'is_past' => $dateStr < $todayWib,
                'is_selected' => $selectedDate !== null && $dateStr === $selectedDate,
                'schedules' => $schedulesByDate->get($dateStr, collect())->values(),
            ];
        }

        $devices = Device::where('is_active', true)
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->orderBy('code')
            ->get();
        $studentGroups = StudentGroup::when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->when($isGuru, fn ($q) => $q->whereIn('classroom_id', $ownedClassroomIds !== [] ? $ownedClassroomIds : [-1]))
            ->orderBy('name')
            ->get();
        $modules = ModulePracticum::forSchool($targetSchoolId)->orderBy('meeting_number')->get();

        $today = $todayWib;
        $bookedDevicesToday = ActivitySchedule::where('activity_date', $today)
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->pluck('device_id')
            ->filter()
            ->unique()
            ->toArray();

        $onlineDevicesCount = 0;
        $deviceStatuses = [];
        $deviceSummary = [];
        foreach ($devices as $kit) {
            $isOnline = $availabilityResolver->isOnline($kit);
            if ($isOnline) {
                $onlineDevicesCount++;
            }
            $weekCount = $weekSchedules->where('device_id', $kit->id)->count();
            $deviceStatuses[$kit->id] = [
                'is_online' => $isOnline,
                'is_booked_today' => in_array($kit->id, $bookedDevicesToday, true),
                'week_sessions_count' => $weekCount,
            ];
            $deviceSummary[] = [
                'id' => $kit->id,
                'code' => $kit->code,
                'name' => $kit->name,
                'is_online' => $isOnline,
                'is_booked_today' => in_array($kit->id, $bookedDevicesToday, true),
                'week_sessions_count' => $weekCount,
            ];
        }

        $classSummary = $classrooms->map(function (Classroom $cls) use ($weekSchedules): array {
            $count = $weekSchedules->where('classroom_id', $cls->id)->count();

            return [
                'id' => $cls->id,
                'name' => $cls->name,
                'week_sessions_count' => $count,
                'is_scheduled' => $count > 0,
            ];
        })->values();

        $classesByDepartment = $classrooms->groupBy(fn (Classroom $c): string => $c->department_id ? (string) $c->department_id : 'unassigned')
            ->map(fn ($items) => $items->map(fn (Classroom $c): array => [
                'id' => $c->id,
                'name' => $c->name,
                'department_id' => $c->department_id,
            ])->values());

        $classroomDepartmentMap = $classrooms->mapWithKeys(fn (Classroom $c): array => [
            (string) $c->id => $c->department_id ? (string) $c->department_id : 'unassigned',
        ]);

        $groupsByClassroom = $studentGroups->groupBy('classroom_id')->map(function ($groups) {
            return $groups->map(fn (StudentGroup $g): array => [
                'id' => $g->id,
                'name' => $g->name,
                'device_id' => $g->device_id,
            ])->values();
        });

        $weekSlotsPayload = $weekSchedules->map(fn (ActivitySchedule $s): array => [
            'id' => $s->id,
            'date' => $s->activity_date?->format('Y-m-d'),
            'start' => substr((string) $s->start_time, 0, 5),
            'end' => substr((string) $s->end_time, 0, 5),
            'title' => $s->title,
            'device_id' => $s->device_id,
            'device_code' => $s->device?->code,
            'classroom_id' => $s->classroom_id,
            'classroom_name' => $s->classroom?->name,
            'student_group_id' => $s->student_group_id,
            'student_group_name' => $s->studentGroup?->name,
        ])->values();

        $canManageSchedules = (bool) ($user && ($user->isGuru() || $user->isSuperuser() || $user->isAdmin()));
        $restrictPastSchedule = (bool) ($user && $user->isGuru());

        return view('pages.schedules.activity-schedules', [
            'weekDays' => $weekDays,
            'weekStart' => $weekStart,
            'weekEnd' => $weekEnd,
            'prevWeek' => $prevWeek,
            'nextWeek' => $nextWeek,
            'currentWeekStart' => $currentWeekStart,
            'isCurrentWeek' => $weekStart->toDateString() === $currentWeekStart,
            'weekSchedules' => $weekSchedules,
            'devices' => $devices,
            'departments' => $departments,
            'classrooms' => $classrooms,
            'boardClassrooms' => $boardClassrooms,
            'classesByDepartment' => $classesByDepartment,
            'classroomDepartmentMap' => $classroomDepartmentMap,
            'studentGroups' => $studentGroups,
            'groupsByClassroom' => $groupsByClassroom,
            'weekSlotsPayload' => $weekSlotsPayload,
            'classSummary' => $classSummary,
            'deviceSummary' => $deviceSummary,
            'modules' => $modules,
            'bookedDevicesToday' => $bookedDevicesToday,
            'deviceStatuses' => $deviceStatuses,
            'onlineDevicesCount' => $onlineDevicesCount,
            'todayDate' => $today,
            'selectedDate' => $selectedDate,
            'isSuperuser' => $isSuperuser,
            'schools' => $schools,
            'selectedSchoolId' => $selectedSchoolId,
            'filterDepartmentId' => $filterDepartmentId,
            'filterClassroomId' => $filterClassroomId,
            'filterDeviceId' => $filterDeviceId,
            'canManageSchedules' => $canManageSchedules,
            'restrictPastSchedule' => $restrictPastSchedule,
            'isGuru' => $isGuru,
            'ownedClassroomIds' => $ownedClassroomIds,
        ]);
    }

    /**
     * Store a newly created practicum schedule (single or parallel multi-group/kit batch).
     */
    public function store(Request $request, CreateScheduleAction $action, CreateBatchScheduleAction $batchAction): RedirectResponse
    {
        $schoolId = $request->user()?->effectiveSchoolId();
        $isSuperuser = (bool) $request->user()?->isSuperuser();

        if ($request->user() && ! $isSuperuser && ! $schoolId) {
            abort(403, 'Pembuatan jadwal memerlukan asosiasi sekolah yang valid.');
        }

        $validated = $this->validateScheduleRequest($request, $schoolId, $isSuperuser, true);

        $creator = $request->user();
        if (! $creator) {
            abort(403, 'Akses ditolak: sesi login diperlukan.');
        }

        $this->authorize('manage', ActivitySchedule::class);

        if ($creator->isGuru()) {
            $owned = Classroom::whereKey($validated['classroom_id'])
                ->where('homeroom_teacher_id', $creator->id)
                ->exists();
            abort_unless($owned, 403, 'Anda hanya dapat menjadwalkan kelas yang ditugaskan kepada Anda.');
        }

        $todayWib = Carbon::now('Asia/Jakarta')->toDateString();
        if ($creator->isGuru() && Carbon::parse($validated['activity_date'])->toDateString() < $todayWib) {
            throw ValidationException::withMessages([
                'activity_date' => 'Guru pembimbing tidak dapat membuat jadwal pada tanggal yang sudah lewat.',
            ]);
        }

        $payload = $validated;
        if ($isSuperuser && $request->filled('school_id')) {
            $payload['school_id'] = (int) $request->input('school_id');
        }

        $allocations = $request->input('allocations');
        if (is_array($allocations) && count($allocations) > 0) {
            $created = $batchAction->execute($payload, $allocations, $creator);
            $count = $created->count();
            $message = "{$count} alokasi jadwal paralel praktikum berhasil disimpan.";
        } else {
            $action->execute($payload, $creator);
            $message = 'Jadwal praktikum & alokasi Unit Trainer Kit berhasil disimpan.';
        }

        return redirect()
            ->route('schedules.index', $this->buildRedirectParams($request, $isSuperuser))
            ->with('success', $message);
    }

    /**
     * Update an existing practicum schedule.
     */
    public function update(Request $request, int $id, UpdateScheduleAction $action): RedirectResponse
    {
        $user = $request->user();
        $isSuperuser = (bool) $user?->isSuperuser();
        $schoolId = $user?->effectiveSchoolId();

        if ($user && ! $isSuperuser && ! $schoolId) {
            abort(403, 'Pembaruan jadwal memerlukan asosiasi sekolah yang valid.');
        }

        $schedule = ActivitySchedule::query()
            ->when(! $isSuperuser, fn ($query) => $query->where('school_id', $schoolId ?: -1))
            ->findOrFail($id);

        $this->authorize('manage', $schedule);

        $validated = $this->validateScheduleRequest($request, $schoolId, $isSuperuser, false);

        if ($user && $user->isGuru()) {
            $owned = Classroom::whereKey($validated['classroom_id'])
                ->where('homeroom_teacher_id', $user->id)
                ->exists();
            abort_unless($owned, 403, 'Anda hanya dapat menjadwalkan kelas yang ditugaskan kepada Anda.');
        }

        $todayWib = Carbon::now('Asia/Jakarta')->toDateString();
        $existingDate = $schedule->activity_date?->format('Y-m-d');
        if ($user && $user->isGuru() && (($existingDate && $existingDate < $todayWib) || Carbon::parse($validated['activity_date'])->toDateString() < $todayWib)) {
            throw ValidationException::withMessages([
                'activity_date' => 'Guru pembimbing tidak dapat mengubah jadwal yang sudah lewat atau memindahkannya ke masa lampau.',
            ]);
        }

        $action->execute($schedule, $validated, $user);

        return redirect()
            ->route('schedules.index', $this->buildRedirectParams($request, $isSuperuser))
            ->with('success', 'Jadwal praktikum berhasil diperbarui.');
    }

    /**
     * Remove the specified practicum schedule.
     */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $isSuperuser = (bool) $user?->isSuperuser();
        $schoolId = $user?->effectiveSchoolId();

        $schedule = ActivitySchedule::query()
            ->when(! $isSuperuser, fn ($query) => $query->where('school_id', $schoolId ?: -1))
            ->findOrFail($id);

        $this->authorize('manage', $schedule);

        $todayWib = Carbon::now('Asia/Jakarta')->toDateString();
        $existingDate = $schedule->activity_date?->format('Y-m-d');
        if ($user && $user->isGuru() && $existingDate && $existingDate < $todayWib) {
            return redirect()
                ->route('schedules.index', $this->buildRedirectParams($request, $isSuperuser))
                ->withErrors(['schedule' => 'Guru pembimbing tidak dapat menghapus jadwal yang sudah lewat.']);
        }

        DB::transaction(function () use ($schedule): void {
            $schedule->media()->update(['activity_schedule_id' => null]);
            $schedule->delete();
        });

        return redirect()
            ->route('schedules.index', $this->buildRedirectParams($request, $isSuperuser))
            ->with('success', 'Jadwal praktikum berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateScheduleRequest(Request $request, ?int $schoolId, bool $isSuperuser, bool $allowAllocations): array
    {
        $rules = [
            'title' => 'required|string|max:255',
            'device_id' => [
                'nullable',
                'integer',
                'exists:devices,id',
                function ($attribute, $value, $fail) use ($schoolId, $isSuperuser): void {
                    if ($value && ! $isSuperuser) {
                        if (! $schoolId) {
                            $fail('Unit Trainer Kit tersebut bukan milik sekolah Anda.');

                            return;
                        }
                        $device = Device::find($value);
                        if ($device && (int) $device->school_id !== (int) $schoolId) {
                            $fail('Unit Trainer Kit tersebut bukan milik sekolah Anda.');
                        }
                    }
                },
            ],
            'media_slot' => 'nullable|integer|in:1,2,3',
            'classroom_id' => [
                $request->user()?->isGuru() ? 'required' : 'nullable',
                'integer',
                'exists:classrooms,id',
                function ($attribute, $value, $fail) use ($schoolId, $isSuperuser): void {
                    if ($value && ! $isSuperuser) {
                        $classroom = Classroom::find($value);
                        if (! $schoolId || ! $classroom || (int) $classroom->school_id !== (int) $schoolId) {
                            $fail('Kelas tersebut bukan milik sekolah Anda.');
                        }
                    }
                },
            ],
            'student_group_id' => [
                'nullable',
                'integer',
                'exists:student_groups,id',
                function ($attribute, $value, $fail) use ($schoolId, $isSuperuser): void {
                    if ($value && ! $isSuperuser) {
                        $group = StudentGroup::find($value);
                        if (! $schoolId || ! $group || (int) $group->school_id !== (int) $schoolId) {
                            $fail('Kelompok siswa tersebut bukan milik sekolah Anda.');
                        }
                    }
                },
            ],
            'module_practicum_id' => 'nullable|integer|exists:module_practicums,id',
            'activity_date' => 'required|date',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'agenda' => 'nullable|string',
        ];

        if ($allowAllocations) {
            $rules['allocations'] = 'nullable|array';
            $rules['allocations.*.device_id'] = 'nullable|integer|exists:devices,id';
            $rules['allocations.*.student_group_id'] = 'nullable|integer|exists:student_groups,id';
        }

        return $request->validate($rules, [
            'title.required' => 'Judul atau nama kelas praktikum wajib diisi.',
            'activity_date.required' => 'Tanggal pelaksanaan praktikum wajib dipilih.',
            'start_time.required' => 'Jam mulai wajib diisi (format JJ:MM).',
            'end_time.required' => 'Jam selesai wajib diisi (format JJ:MM).',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRedirectParams(Request $request, bool $isSuperuser): array
    {
        return array_filter([
            'week' => $request->input('week') ?: null,
            'school_id' => $isSuperuser && $request->filled('school_id') ? $request->input('school_id') : null,
        ], static fn ($val): bool => $val !== null && $val !== '');
    }
}
