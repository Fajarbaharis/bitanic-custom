<?php

namespace App\Http\Controllers\Academic;

use App\Actions\Practicum\AuthorizeReportRevisionAction;
use App\Actions\Practicum\CloneModulePracticumAction;
use App\Actions\Practicum\CreateModulePracticumAction;
use App\Actions\Practicum\DeleteModulePracticumAction;
use App\Actions\Practicum\GradeStudentReportAction;
use App\Actions\Practicum\SubmitStudentReportAction;
use App\Actions\Practicum\UpdateModulePracticumAction;
use App\Http\Controllers\Controller;
use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\ModulePracticum;
use App\Models\School;
use App\Models\StudentReport;
use App\Services\Academic\ScheduleContextResolver;
use App\Services\Tenancy\SchoolContextResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ModulePracticumController extends Controller
{
    /**
     * Display the Vocational Curriculum Catalog with scoping & filtering.
     */
    public function index(Request $request): View
    {
        $user = Auth::user();
        /** @var SchoolContextResolver $resolver */
        $resolver = app(SchoolContextResolver::class);
        $context = $resolver->resolve($request, $user);

        $targetSchoolId = $context->targetSchoolId;
        $selectedSchoolId = $context->selectedSchoolId;
        $schools = $context->schools;
        $isSuperuser = $context->isSuperuser;

        $usesNationalModules = $isSuperuser
            ? true
            : ModulePracticum::usesNationalModules($targetSchoolId ?? $user?->effectiveSchoolId());

        $tab = $request->query('tab', $usesNationalModules ? 'national' : 'school');
        if (! $usesNationalModules) {
            $tab = 'school';
        } elseif (! in_array($tab, ['national', 'school'], true)) {
            $tab = 'national';
        }

        $search = trim((string) $request->query('q', ''));
        $lowerSearch = mb_strtolower($search, 'UTF-8');
        $badgeFilter = trim((string) $request->query('badge', ''));

        // Tab counts
        $nationalCount = $usesNationalModules ? ModulePracticum::where('is_global', true)->count() : 0;
        $schoolCountQuery = ModulePracticum::where('is_global', false);
        if ($isSuperuser) {
            if ($targetSchoolId !== null) {
                $schoolCountQuery->where('school_id', $targetSchoolId);
            } else {
                $schoolCountQuery->whereNotNull('school_id');
            }
        } else {
            $schoolCountQuery->where('school_id', $user?->effectiveSchoolId());
        }
        $schoolCount = $schoolCountQuery->count();

        // Main Query
        $query = ModulePracticum::with(['school', 'creator'])->orderBy('meeting_number');

        if ($tab === 'national') {
            $query->where('is_global', true);
        } else {
            $query->where('is_global', false);
            if ($isSuperuser) {
                if ($targetSchoolId !== null) {
                    $query->where('school_id', $targetSchoolId);
                } else {
                    $query->whereNotNull('school_id');
                }
            } else {
                $query->where('school_id', $user?->effectiveSchoolId());
            }
        }

        if ($search !== '') {
            $query->where(function ($sub) use ($lowerSearch) {
                $sub->whereRaw('LOWER(title) LIKE ?', ["%{$lowerSearch}%"])
                    ->orWhereRaw('LOWER(subtitle) LIKE ?', ["%{$lowerSearch}%"])
                    ->orWhereRaw('LOWER(capaian_pembelajaran) LIKE ?', ["%{$lowerSearch}%"]);
            });
        }

        if ($badgeFilter !== '') {
            $query->where('badge', $badgeFilter);
        }

        $modules = $query->get();

        // All available badges for the filter dropdown
        $badgeQuery = ModulePracticum::query()->distinct()->whereNotNull('badge');
        if (! $usesNationalModules && ! $isSuperuser) {
            $badgeQuery->where('is_global', false)->where('school_id', $user?->effectiveSchoolId());
        }
        $allBadges = $badgeQuery->pluck('badge')->sort()->values();

        // User reports for completion badges if student
        $userReports = $user ? StudentReport::where('user_id', $user->id)->get()->keyBy('module_id') : collect();

        $scheduledModuleIds = [];
        $studentSchedulesByModule = collect();
        if ($user && $user->isSiswa()) {
            $scheduleResolver = app(ScheduleContextResolver::class);
            $todayStr = $scheduleResolver->nowWib()->toDateString();

            $studentSchedulesQuery = ActivitySchedule::with(['device', 'classroom', 'studentGroup'])
                ->whereNotNull('module_practicum_id')
                ->orderByDesc('activity_date')
                ->orderByDesc('start_time');
            $scheduleResolver->scopeQueryForStudent($studentSchedulesQuery, $user);

            $allStudentSchedules = $studentSchedulesQuery->get();
            $scheduledModuleIds = $allStudentSchedules
                ->filter(fn (ActivitySchedule $s) => $s->activity_date && $s->activity_date->toDateString() <= $todayStr)
                ->pluck('module_practicum_id')
                ->filter()
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            $studentSchedulesByModule = $allStudentSchedules->groupBy('module_practicum_id');
        }

        return view('pages.modules.index', [
            'modules' => $modules,
            'userReports' => $userReports,
            'scheduledModuleIds' => $scheduledModuleIds,
            'studentSchedulesByModule' => $studentSchedulesByModule,
            'tab' => $tab,
            'usesNationalModules' => $usesNationalModules,
            'nationalCount' => $nationalCount,
            'schoolCount' => $schoolCount,
            'schools' => $schools,
            'selectedSchoolId' => $selectedSchoolId,
            'targetSchoolId' => $targetSchoolId,
            'isSuperuser' => $isSuperuser,
            'search' => $search,
            'badgeFilter' => $badgeFilter,
            'allBadges' => $allBadges,
        ]);
    }

    /**
     * Show form to create a new practicum module.
     */
    public function create(): View
    {
        $this->authorize('create', ModulePracticum::class);
        $user = Auth::user();

        $schools = $user->isSuperuser() ? School::where('status', 'active')->orderBy('name')->get() : collect();

        // Suggest next meeting number
        $schoolId = $user->isSuperuser() ? null : $user->effectiveSchoolId();
        $maxMeeting = ModulePracticum::where('school_id', $schoolId)->max('meeting_number');
        if (! $maxMeeting) {
            $maxMeeting = ($schoolId && ! ModulePracticum::usesNationalModules((int) $schoolId))
                ? 0
                : (ModulePracticum::where('is_global', true)->max('meeting_number') ?? 12);
        }
        $nextMeetingNumber = $maxMeeting + 1;

        $nationalTemplates = ModulePracticum::where('is_global', true)
            ->orderBy('meeting_number')
            ->get(['id', 'meeting_number', 'title', 'badge']);

        return view('pages.modules.create', [
            'schools' => $schools,
            'nextMeetingNumber' => $nextMeetingNumber,
            'suggestedBadges' => $this->suggestedBadges(),
            'nationalTemplates' => $nationalTemplates,
        ]);
    }

    /**
     * Store newly created practicum module.
     */
    public function store(Request $request, CreateModulePracticumAction $action): RedirectResponse
    {
        $this->authorize('create', ModulePracticum::class);

        $validated = $this->validateModulePayload($request);

        if ($request->hasFile('pdf_file')) {
            $validated['pdf_path'] = $request->file('pdf_file')->store('modules', 'public');
        }

        $module = $action->execute($request->user(), $validated);

        return redirect()->route('modules.show', $module->id)
            ->with('success', "Modul Praktikum #{$module->meeting_number} \"{$module->title}\" berhasil dibuat.");
    }

    /**
     * Display comprehensive details of a practicum module.
     */
    public function show(Request $request, int $id, ScheduleContextResolver $scheduleResolver): View
    {
        $module = ModulePracticum::with(['school', 'creator', 'studentReports.user'])->findOrFail($id);
        $user = Auth::user();

        if (! Gate::allows('view', $module)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat modul praktikum ini.');
        }

        if ($user && $user->role !== 'superuser' && ! $user->effectiveSchoolId()) {
            abort(403, 'Akses modul dan laporan memerlukan asosiasi sekolah yang valid.');
        }

        $schoolId = $user?->effectiveSchoolId() ?? $module->school_id;

        // Active schedules & devices for student filling LKS
        $activeSchedules = collect();
        $devices = collect();
        $studentKitInfo = null;
        $groupSubmissionContext = null;
        $currentReport = null;

        if ($user && $schoolId) {
            $devices = Device::where('school_id', $schoolId)->where('is_active', true)->orderBy('code')->get();

            $scheduleQuery = ActivitySchedule::with(['device', 'classroom', 'studentGroup'])
                ->where('school_id', $schoolId)
                ->where('module_practicum_id', $module->id)
                ->latest('activity_date');

            if ($user->isSiswa()) {
                $scheduleResolver->scopeQueryForStudent($scheduleQuery, $user);
            } elseif ($user->isGuru()) {
                $scheduleQuery->whereHas('classroom', fn ($cq) => $cq->where('homeroom_teacher_id', $user->id));
            }

            $activeSchedules = $scheduleQuery->take(10)->get();
        }

        $canStudentSubmitLks = false;
        if ($user && $user->isSiswa()) {
            $user->loadMissing(['profile.studentGroup.leader', 'profile.studentGroup.profiles.user', 'profile.classroom']);
            $profile = $user->profile;
            $assignedKitCode = $profile?->assigned_kit_id;
            $resolvedDevice = null;
            if ($assignedKitCode) {
                $resolvedDevice = is_numeric($assignedKitCode)
                    ? Device::where('id', (int) $assignedKitCode)->orWhere('code', (string) $assignedKitCode)->first()
                    : Device::where('code', (string) $assignedKitCode)->first();
            }

            $activeScheduleToday = $scheduleResolver->findActiveNowForStudent($user, $module->id);

            $studentKitInfo = [
                'device' => $activeScheduleToday?->device ?? $resolvedDevice,
                'active_schedule' => $activeScheduleToday,
                'source' => $activeScheduleToday ? 'schedule' : ($resolvedDevice ? 'profile' : null),
            ];

            $todayStr = $scheduleResolver->nowWib()->toDateString();
            $studentModuleScheduleQuery = ActivitySchedule::where('module_practicum_id', $module->id)
                ->whereDate('activity_date', '<=', $todayStr);
            $scheduleResolver->scopeQueryForStudent($studentModuleScheduleQuery, $user);
            $canStudentSubmitLks = $studentModuleScheduleQuery->exists();

            $studentGroup = $profile?->studentGroup;
            if ($module->isGroupMode()) {
                $currentReport = $studentGroup
                    ? StudentReport::with(['attempts', 'studentGroup.leader', 'teacher'])
                        ->where('module_id', $module->id)
                        ->where('student_group_id', $studentGroup->id)
                        ->first()
                    : null;

                $isLeader = $studentGroup !== null
                    && $studentGroup->leader_id !== null
                    && (int) $studentGroup->leader_id === (int) $user->id;

                $blockReason = null;
                if (! $studentGroup) {
                    $blockReason = 'Anda belum tergabung ke dalam kelompok praktikum. Hubungi guru pembimbing untuk penempatan kelompok.';
                } elseif (! $studentGroup->leader_id) {
                    $blockReason = "Kelompok \"{$studentGroup->name}\" belum memiliki Ketua Kelompok yang ditunjuk oleh guru pembimbing.";
                } elseif (! $isLeader) {
                    $leaderName = $studentGroup->leader?->name ?? 'Ketua Kelompok';
                    $blockReason = "Mode kelompok aktif: pengisian dan pengumpulan LKS dilakukan oleh Ketua Kelompok ({$leaderName}) agar tidak terjadi pengiriman ganda.";
                }

                $groupSubmissionContext = [
                    'is_group_mode' => true,
                    'group' => $studentGroup,
                    'leader' => $studentGroup?->leader,
                    'is_leader' => $isLeader,
                    'can_edit_lks' => $canStudentSubmitLks && $isLeader && (! $currentReport || $currentReport->status !== 'graded'),
                    'block_reason' => $blockReason,
                ];
            } else {
                $currentReport = StudentReport::with(['attempts', 'teacher'])
                    ->where('user_id', $user->id)
                    ->where('module_id', $module->id)
                    ->first();

                $groupSubmissionContext = [
                    'is_group_mode' => false,
                    'group' => $studentGroup,
                    'leader' => $studentGroup?->leader,
                    'is_leader' => true,
                    'can_edit_lks' => $canStudentSubmitLks && (! $currentReport || $currentReport->status !== 'graded'),
                    'block_reason' => null,
                ];
            }
        }

        // For Teacher/Superuser/Admin grading overview
        $canGrade = $user && ($user->isGuru() || $user->isSuperuser() || $user->isAdmin());
        $classrooms = collect();
        $selectedClassroomId = $request->query('classroom_id');

        if ($canGrade && $schoolId) {
            $classrooms = Classroom::where('school_id', $schoolId)
                ->when($user->isGuru(), fn ($q) => $q->where('homeroom_teacher_id', $user->id))
                ->orderBy('name')
                ->get();
        }

        $allReportsQuery = $canGrade
            ? StudentReport::with(['user.profile.classroom', 'studentGroup.leader', 'schedule.classroom', 'device'])
                ->where('module_id', $module->id)
                ->when(! $user->isSuperuser(), fn ($q) => $q->whereHas('user', fn ($sq) => $sq->where('school_id', $user->effectiveSchoolId())))
                ->when($user->isGuru(), function ($q) use ($user) {
                    $q->whereHas('user.profile.classroom', fn ($cq) => $cq->where('homeroom_teacher_id', $user->id));
                })
                ->when(! empty($selectedClassroomId), function ($q) use ($selectedClassroomId) {
                    $q->whereHas('user.profile', fn ($pq) => $pq->where('classroom_id', (int) $selectedClassroomId));
                })
                ->latest()
            : null;

        $allReports = $allReportsQuery ? $allReportsQuery->get() : collect();

        return view('pages.modules.show', [
            'module' => $module,
            'currentReport' => $currentReport,
            'allReports' => $allReports,
            'activeSchedules' => $activeSchedules,
            'devices' => $devices,
            'classrooms' => $classrooms,
            'selectedClassroomId' => $selectedClassroomId,
            'studentKitInfo' => $studentKitInfo,
            'canStudentSubmitLks' => $canStudentSubmitLks,
            'groupSubmissionContext' => $groupSubmissionContext,
            'canViewTeacherGuide' => (bool) $canGrade,
            'teacherGuide' => $canGrade ? $module->teacher_guide : null,
        ]);
    }

    /**
     * Show form to edit an existing practicum module.
     */
    public function edit(int $id): View
    {
        $module = ModulePracticum::with(['school', 'creator'])->findOrFail($id);
        $this->authorize('update', $module);

        $schools = Auth::user()->isSuperuser() ? School::where('status', 'active')->orderBy('name')->get() : collect();

        return view('pages.modules.edit', [
            'module' => $module,
            'schools' => $schools,
            'suggestedBadges' => $this->suggestedBadges(),
        ]);
    }

    /**
     * Update an existing practicum module.
     */
    public function update(Request $request, int $id, UpdateModulePracticumAction $action): RedirectResponse
    {
        $module = ModulePracticum::findOrFail($id);
        $this->authorize('update', $module);

        $validated = $this->validateModulePayload($request, $module);

        if ($request->hasFile('pdf_file')) {
            $validated['pdf_path'] = $request->file('pdf_file')->store('modules', 'public');
        }

        $updated = $action->execute($module, $request->user(), $validated);

        return redirect()->route('modules.show', $updated->id)
            ->with('success', "Perubahan Modul #{$updated->meeting_number} \"{$updated->title}\" berhasil disimpan.");
    }

    /**
     * Destroy a practicum module.
     */
    public function destroy(int $id, DeleteModulePracticumAction $action): RedirectResponse
    {
        $module = ModulePracticum::findOrFail($id);
        $this->authorize('delete', $module);

        try {
            $action->execute($module);

            return redirect()->route('modules.index')
                ->with('success', "Modul \"{$module->title}\" berhasil dihapus.");
        } catch (ValidationException $e) {
            $firstMessage = collect($e->errors())->flatten()->first() ?? 'Modul tidak dapat dihapus.';

            return back()
                ->with('error', $firstMessage)
                ->withErrors($e->errors());
        }
    }

    /**
     * Clone a module into a custom school module.
     */
    public function clone(Request $request, int $id, CloneModulePracticumAction $action): RedirectResponse
    {
        $source = ModulePracticum::findOrFail($id);
        $this->authorize('clone', $source);

        $user = $request->user();
        if ($user->isSuperuser() && ! $source->school_id) {
            $request->validate([
                'school_id' => 'required|integer|exists:schools,id',
            ], [
                'school_id.required' => 'Pilih sekolah tujuan untuk menduplikasi modul standar nasional menjadi modul kustom.',
            ]);
        }

        $targetSchoolId = $request->input('school_id');
        $cloned = $action->execute($source, $user, $targetSchoolId ? (int) $targetSchoolId : null);

        return redirect()->route('modules.edit', $cloned->id)
            ->with('success', "Modul \"{$source->title}\" berhasil diduplikasi menjadi Modul Kustom Sekolah #{$cloned->meeting_number}. Anda dapat menyesuaikan konten di bawah ini.");
    }

    /**
     * Handle student LKS submission or draft save.
     */
    public function submitLks(Request $request, int $id, SubmitStudentReportAction $action): RedirectResponse
    {
        $intent = $request->input('submission_intent', 'submit') === 'draft' ? 'draft' : 'submit';

        $request->validate([
            'submission_intent' => 'nullable|in:draft,submit',
            'lks_answers' => $intent === 'draft' ? 'nullable|array' : 'required|array',
            'safety_checked_items' => 'nullable|array',
            'safety_checked_items.*' => 'integer|min:0',
            'enforce_safety_checklist' => 'nullable|boolean',
            'log_entries' => 'nullable|array',
            'conclusion_data' => 'nullable|array',
            'conclusion_data.main_findings' => 'nullable|string|max:5000',
            'conclusion_data.limitations' => 'nullable|string|max:5000',
            'conclusion_data.follow_up' => 'nullable|string|max:5000',
            'observation_notes' => 'nullable|string',
            'device_id' => 'nullable|integer|exists:devices,id',
            'activity_schedule_id' => 'nullable|integer|exists:activity_schedules,id',
            'evidence_reading_id' => 'nullable|integer|exists:telemetry_readings,id',
            'revision_notes' => 'nullable|string|max:2000',
            'evidence_photos' => 'nullable|array|max:2',
            'evidence_photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:3072',
            'remove_evidence_photos' => 'nullable|array',
            'remove_evidence_photos.*' => 'string|max:500',
            'evidence_link' => 'nullable|url|max:1000',
        ], [
            'evidence_photos.max' => 'Maksimal 2 foto bukti yang dapat diunggah sekaligus.',
            'evidence_photos.*.image' => 'Lampiran bukti harus berupa berkas gambar (JPG, PNG, atau WEBP).',
            'evidence_photos.*.max' => 'Ukuran setiap foto bukti maksimal 3 MB.',
            'evidence_link.url' => 'Tautan bukti harus berupa URL yang valid (diawali http:// atau https://).',
        ]);

        $module = ModulePracticum::findOrFail($id);
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        $uploadedPhotos = [];
        if ($request->hasFile('evidence_photos')) {
            $schoolSegment = $user->school_id ?? 'shared';
            foreach ((array) $request->file('evidence_photos') as $photo) {
                if ($photo && $photo->isValid()) {
                    $uploadedPhotos[] = $photo->store("practicum-evidence/{$schoolSegment}/{$module->id}", 'public');
                }
            }
        }

        $evidenceFilesInput = [];
        if ($uploadedPhotos !== []) {
            $evidenceFilesInput['photos'] = $uploadedPhotos;
        }
        if ($request->filled('remove_evidence_photos')) {
            $evidenceFilesInput['remove_photos'] = $request->input('remove_evidence_photos');
        }
        if ($request->has('evidence_link')) {
            $evidenceFilesInput['link'] = $request->input('evidence_link');
        }

        $resolvedScheduleId = $request->input('activity_schedule_id');
        $resolvedDeviceId = $request->input('device_id');

        if ($user->isSiswa() && (empty($resolvedScheduleId) || empty($resolvedDeviceId))) {
            $scheduleResolver = app(ScheduleContextResolver::class);
            $activeSchedule = $scheduleResolver->findActiveNowForStudent($user, $module->id);

            if (! $activeSchedule) {
                $fallbackQuery = ActivitySchedule::with('device')
                    ->where('module_practicum_id', $module->id)
                    ->whereDate('activity_date', '<=', $scheduleResolver->nowWib()->toDateString())
                    ->latest('activity_date');
                $scheduleResolver->scopeQueryForStudent($fallbackQuery, $user);
                $activeSchedule = $fallbackQuery->first();
            }

            if (empty($resolvedScheduleId) && $activeSchedule) {
                $resolvedScheduleId = $activeSchedule->id;
            }
            if (empty($resolvedDeviceId)) {
                $resolvedDeviceId = $activeSchedule?->device_id;
                if (empty($resolvedDeviceId) && $user->profile?->assigned_kit_id) {
                    $kitVal = $user->profile->assigned_kit_id;
                    $resolvedDeviceId = is_numeric($kitVal)
                        ? (int) $kitVal
                        : Device::where('code', (string) $kitVal)->value('id');
                }
            }
        }

        $action->execute($user, $module, [
            'submission_intent' => $intent,
            'lks_answers' => $request->input('lks_answers', []),
            'safety_checked_items' => $request->input('safety_checked_items', []),
            'enforce_safety_checklist' => $request->boolean('enforce_safety_checklist'),
            'log_entries' => $request->input('log_entries'),
            'conclusion_data' => $request->input('conclusion_data'),
            'observation_notes' => $request->input('observation_notes'),
            'device_id' => $resolvedDeviceId,
            'activity_schedule_id' => $resolvedScheduleId,
            'evidence_reading_id' => $request->input('evidence_reading_id'),
            'revision_notes' => $request->input('revision_notes'),
            'evidence_files' => $evidenceFilesInput !== [] ? $evidenceFilesInput : null,
        ]);

        $successMessage = $intent === 'draft'
            ? 'Draft LKS Modul #'.$module->meeting_number.' berhasil disimpan sementara.'
            : 'Laporan & LKS Modul #'.$module->meeting_number.' berhasil dikumpulkan.';

        return redirect()->route('modules.show', ['id' => $module->id, 'tab' => 'lks'])
            ->with('success', $successMessage);
    }

    /**
     * Handle teacher rubric grading.
     */
    public function grade(Request $request, int $reportId, GradeStudentReportAction $action): RedirectResponse
    {
        $request->validate([
            'rubric_scores' => 'required|array',
            'rubric_scores.*' => 'required|integer|between:1,4',
            'teacher_feedback' => 'nullable|string|max:5000',
            'adjustment_reason' => 'nullable|string|max:2000',
            'classroom_id' => 'nullable|integer',
        ]);

        $report = StudentReport::with(['module', 'user'])->findOrFail($reportId);
        $teacher = $request->user();

        $this->authorize('grade', $report);

        $action->execute(
            $report,
            $teacher,
            $request->input('rubric_scores'),
            $request->input('teacher_feedback'),
            $request->input('adjustment_reason')
        );

        $redirectParams = array_filter([
            'id' => $report->module_id,
            'tab' => 'rubric',
            'classroom_id' => $request->input('classroom_id'),
        ]);

        return redirect()->route('modules.show', $redirectParams)
            ->with('success', 'Nilai rubrik kompetensi untuk siswa berhasil disimpan.');
    }

    /**
     * Authorize a revision request for a student report.
     */
    public function requestRevision(
        Request $request,
        int $reportId,
        AuthorizeReportRevisionAction $action
    ): RedirectResponse {
        $request->validate([
            'instructions' => 'required|string|max:2000',
            'classroom_id' => 'nullable|integer',
        ]);

        $report = StudentReport::with(['module', 'user'])->findOrFail($reportId);
        $teacher = $request->user();

        $this->authorize('requestRevision', $report);

        $action->execute($report, $teacher, $request->input('instructions'));

        $redirectParams = array_filter([
            'id' => $report->module_id,
            'tab' => 'rubric',
            'classroom_id' => $request->input('classroom_id'),
        ]);

        return redirect()->route('modules.show', $redirectParams)
            ->with('success', 'Permintaan revisi berhasil dikirimkan kepada siswa.');
    }

    /**
     * Validate store/update module payloads consistently including rubric weights and tenancy bounds.
     */
    private function validateModulePayload(Request $request, ?ModulePracticum $existing = null): array
    {
        $user = $request->user();
        $requiresSchool = false;

        if ($user && $user->isSuperuser()) {
            if ($existing === null) {
                $requiresSchool = ! $request->boolean('is_global');
            } elseif ($request->has('is_global')) {
                $requiresSchool = ! $request->boolean('is_global');
            } elseif (! $existing->is_global && $request->has('school_id')) {
                $requiresSchool = true;
            }
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'subtitle' => 'nullable|string|max:500',
            'meeting_number' => 'nullable|integer|min:1',
            'duration_minutes' => 'required|integer|min:15|max:600',
            'activity_mode' => 'nullable|string|max:120',
            'submission_mode' => 'nullable|in:individual,group',
            'k3_gate_enabled' => 'nullable|boolean',
            'badge' => 'required|string|max:50',
            'capaian_pembelajaran' => 'nullable|string',
            'tujuan_pembelajaran' => 'nullable|array',
            'alat_bahan' => 'nullable|array',
            'safety_checklist' => 'nullable|array',
            'safety_checklist.*' => 'nullable|string|max:500',
            'theory_summary' => 'nullable|string',
            'wiring_pinout' => 'nullable|array',
            'steps' => 'nullable|array',
            'rubric' => 'nullable|array',
            'rubric.*.id' => 'nullable|string|max:64',
            'rubric.*.name' => 'nullable|string|max:255',
            'rubric.*.weight' => 'nullable|integer|min:0|max:100',
            'rubric.*.is_k3_gate' => 'nullable|boolean',
            'rubric.*.criteria' => 'nullable|array',
            'rubric.*.criteria.*' => 'nullable|string|max:500',
            'lks_questions' => 'nullable|array',
            'lks_questions.*.id' => 'nullable|string|max:64',
            'lks_questions.*.question' => 'nullable|string|max:2000',
            'teacher_guide' => 'nullable|array',
            'teacher_guide.prep_checklist' => 'nullable|array',
            'teacher_guide.prep_checklist.*' => 'nullable|string|max:500',
            'teacher_guide.target_notes' => 'nullable|string|max:2000',
            'teacher_guide.answer_keys' => 'nullable|array',
            'teacher_guide.answer_keys.*' => 'nullable|string|max:2000',
            'school_id' => [
                Rule::requiredIf($requiresSchool),
                'nullable',
                'integer',
                'exists:schools,id',
            ],
            'is_global' => 'nullable|boolean',
            'remove_pdf' => 'nullable|boolean',
            'pdf_file' => 'nullable|file|mimes:pdf|max:20480',
        ], [
            'school_id.required' => 'Sekolah mitra wajib dipilih untuk Mode Kustom Sekolah.',
        ]);

        $activeRubrics = array_values(array_filter(
            (array) ($validated['rubric'] ?? []),
            fn ($item) => is_array($item) && trim((string) ($item['name'] ?? '')) !== ''
        ));

        if (count($activeRubrics) > 0) {
            foreach ($activeRubrics as $item) {
                if ((int) ($item['weight'] ?? 0) < 1) {
                    throw ValidationException::withMessages([
                        'rubric' => 'Setiap kriteria rubrik yang diisi harus memiliki bobot minimal 1%.',
                    ]);
                }
            }

            $totalWeight = array_sum(array_map(fn ($item) => (int) ($item['weight'] ?? 0), $activeRubrics));
            if ($totalWeight !== 100) {
                throw ValidationException::withMessages([
                    'rubric' => "Total bobot seluruh kriteria rubrik aktif harus berjumlah 100% (saat ini {$totalWeight}%).",
                ]);
            }
        }

        return $validated;
    }

    /**
     * Collect suggested module category badges for form autocomplete/quick-pick.
     */
    private function suggestedBadges(): Collection
    {
        $defaults = collect([
            'Hardware & K3',
            'Hardware & Agronomi',
            'Agronomi & Pupuk',
            'Irigasi & Aktuator',
            'Hidroponik & Fertigasi',
            'IoT & Modbus',
            'Analitik Sensor',
        ]);

        $existing = ModulePracticum::query()
            ->distinct()
            ->whereNotNull('badge')
            ->pluck('badge')
            ->filter(fn ($b) => trim((string) $b) !== '');

        return $defaults->merge($existing)->unique()->sort()->values();
    }
}
