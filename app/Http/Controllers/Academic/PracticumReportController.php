<?php

namespace App\Http\Controllers\Academic;

use App\Actions\Practicum\AuthorizeReportRevisionAction;
use App\Actions\Practicum\GradeStudentReportAction;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\ModulePracticum;
use App\Models\StudentReport;
use App\Models\User;
use App\Services\Academic\PracticumVerificationSummaryService;
use App\Services\Tenancy\SchoolContextResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PracticumReportController extends Controller
{
    /**
     * Display the student practicum worksheet (LKS) hub.
     */
    public function index(Request $request, SchoolContextResolver $contextResolver): View
    {
        $statusFilter = $this->normalizeStatusFilter($request->query('status'));
        $moduleIdFilter = $request->query('module_id');
        $classFilter = $request->query('class') ?? $request->query('classroom_id');
        $searchQuery = trim((string) $request->query('q', ''));

        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);

        $targetSchoolId = $context->targetSchoolId;
        $selectedSchoolId = $context->selectedSchoolId;
        $schools = $context->schools;
        $isSuperuser = $context->isSuperuser;

        $perPage = $this->resolvePerPage($request, 10);

        if ($user?->isSiswa()) {
            $baseQuery = $this->buildFilteredBaseQuery(
                $user,
                $targetSchoolId,
                $classFilter,
                $moduleIdFilter,
                $searchQuery
            );

            $statsRow = (clone $baseQuery)->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'submitted' THEN 1 ELSE 0 END) as submitted,
                SUM(CASE WHEN status = 'graded' THEN 1 ELSE 0 END) as graded,
                SUM(CASE WHEN status = 'revision' THEN 1 ELSE 0 END) as revision,
                SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft,
                AVG(final_grade) as avg_grade
            ")->first();

            $stats = [
                'total' => (int) ($statsRow->total ?? 0),
                'submitted' => (int) ($statsRow->submitted ?? 0),
                'graded' => (int) ($statsRow->graded ?? 0),
                'revision' => (int) ($statsRow->revision ?? 0),
                'draft' => (int) ($statsRow->draft ?? 0),
                'not_submitted' => 0,
                'avg_grade' => $statsRow->avg_grade !== null ? (float) $statsRow->avg_grade : null,
            ];

            $query = (clone $baseQuery)
                ->with(['user.profile.classroom', 'studentGroup.leader', 'module', 'teacher', 'device', 'schedule', 'evidenceReading', 'latestAttempt'])
                ->latest('updated_at')
                ->latest('id');

            $this->applyStatusFilter($query, $statusFilter);
            $reports = $query->paginate($perPage)->withQueryString();
        } else {
            $students = $this->buildScopedStudentsQuery(
                $user,
                $targetSchoolId,
                $classFilter,
                $searchQuery
            )->get();

            $studentIds = $students->pluck('id')->all();
            $groupIds = $students->pluck('profile.student_group_id')->filter()->unique()->values()->all();

            $reportsByUser = $studentIds === []
                ? collect()
                : StudentReport::query()
                    ->with(['module', 'studentGroup.leader', 'teacher', 'device', 'schedule', 'evidenceReading', 'latestAttempt'])
                    ->whereIn('user_id', $studentIds)
                    ->when($moduleIdFilter, fn ($q) => $q->where('module_id', (int) $moduleIdFilter))
                    ->latest('updated_at')
                    ->latest('id')
                    ->get()
                    ->groupBy('user_id');

            $groupReportsByGroup = $groupIds === []
                ? collect()
                : StudentReport::query()
                    ->with(['module', 'studentGroup.leader', 'teacher', 'device', 'schedule', 'evidenceReading', 'latestAttempt'])
                    ->whereIn('student_group_id', $groupIds)
                    ->when($moduleIdFilter, fn ($q) => $q->where('module_id', (int) $moduleIdFilter))
                    ->latest('updated_at')
                    ->latest('id')
                    ->get()
                    ->groupBy('student_group_id');

            $allRows = collect();
            foreach ($students as $student) {
                $studentReports = $reportsByUser->get($student->id);
                $groupId = $student->profile?->student_group_id;
                $groupReports = $groupId ? $groupReportsByGroup->get($groupId) : null;

                if ($studentReports && $studentReports->isNotEmpty()) {
                    foreach ($studentReports as $rep) {
                        $rep->setRelation('user', $student);
                        $allRows->push($rep);
                    }
                } elseif ($groupReports && $groupReports->isNotEmpty()) {
                    foreach ($groupReports as $grep) {
                        $cloned = clone $grep;
                        $cloned->setRelation('user', $student);
                        $cloned->setAttribute('is_group_member_proxy', true);
                        $allRows->push($cloned);
                    }
                } else {
                    $placeholder = new StudentReport([
                        'user_id' => $student->id,
                        'status' => 'not_submitted',
                    ]);
                    $placeholder->setRelation('user', $student);
                    $allRows->push($placeholder);
                }
            }

            $avgGrade = $allRows->whereNotNull('final_grade')->avg('final_grade');
            $stats = [
                'total' => $allRows->count(),
                'submitted' => $allRows->where('status', 'submitted')->count(),
                'graded' => $allRows->where('status', 'graded')->count(),
                'revision' => $allRows->where('status', 'revision')->count(),
                'draft' => $allRows->where('status', 'draft')->count(),
                'not_submitted' => $allRows->where('status', 'not_submitted')->count(),
                'avg_grade' => $avgGrade !== null ? (float) $avgGrade : null,
            ];

            $filteredRows = $statusFilter !== null
                ? $allRows->where('status', $statusFilter)->values()
                : $allRows->sortByDesc(fn (StudentReport $r): int => $r->exists ? ($r->updated_at?->timestamp ?? 1) : 0)->values();

            $page = LengthAwarePaginator::resolveCurrentPage();
            $reports = new LengthAwarePaginator(
                $filteredRows->forPage($page, $perPage)->values(),
                $filteredRows->count(),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
        }

        $modules = ModulePracticum::forSchool($targetSchoolId)->orderBy('meeting_number')->get();
        $classrooms = Classroom::when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->when($user?->isGuru(), fn ($q) => $q->where('homeroom_teacher_id', $user->id))
            ->orderBy('name')
            ->get();

        return view('pages.reports.practicum-reports', [
            'user' => $user,
            'reports' => $reports,
            'modules' => $modules,
            'classrooms' => $classrooms,
            'stats' => $stats,
            'currentStatus' => $request->query('status'),
            'normalizedStatus' => $statusFilter,
            'currentModuleId' => $moduleIdFilter,
            'currentClass' => $classFilter,
            'currentSearch' => $searchQuery,
            'selectedSchoolId' => $selectedSchoolId,
            'schools' => $schools,
            'isSuperuser' => $isSuperuser,
        ]);
    }

    /**
     * Display detailed view of a single student practicum report with LKS answers, telemetry, attempts, and grading panel.
     */
    public function show(
        Request $request,
        int $reportId,
        SchoolContextResolver $contextResolver,
        PracticumVerificationSummaryService $verificationService
    ): View {
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);

        $report = StudentReport::with([
            'user.profile.classroom',
            'studentGroup.leader',
            'studentGroup.profiles.user',
            'module',
            'teacher',
            'device',
            'schedule.classroom',
            'evidenceReading',
            'latestAttempt',
            'attempts.device',
            'attempts.schedule',
            'attempts.evidenceReading',
            'gradeHistory.teacher',
        ])->findOrFail($reportId);

        $this->authorize('view', $report);

        $isEvaluator = $user && ($user->isGuru() || $user->isSuperuser() || $user->isAdmin());
        $verificationSummary = $verificationService->summarize($report);

        return view('pages.reports.show', [
            'user' => $user,
            'report' => $report,
            'isEvaluator' => $isEvaluator,
            'verificationSummary' => $verificationSummary,
            'teacherGuide' => $isEvaluator ? $report->module?->teacher_guide : null,
            'selectedSchoolId' => $context->selectedSchoolId,
            'isSuperuser' => $context->isSuperuser,
        ]);
    }

    /**
     * Grade a student practicum report directly from the reports hub detail page.
     */
    public function grade(
        Request $request,
        int $reportId,
        GradeStudentReportAction $action,
        SchoolContextResolver $contextResolver
    ): RedirectResponse {
        $teacher = $request->user();
        $contextResolver->resolve($request, $teacher);

        $request->validate([
            'rubric_scores' => 'required|array',
            'rubric_scores.*' => 'required|integer|between:1,4',
            'teacher_feedback' => 'nullable|string|max:5000',
            'adjustment_reason' => 'nullable|string|max:2000',
        ]);

        $report = StudentReport::with(['module', 'user'])->findOrFail($reportId);
        $this->authorize('grade', $report);

        $action->execute(
            $report,
            $teacher,
            $request->input('rubric_scores'),
            $request->input('teacher_feedback'),
            $request->input('adjustment_reason')
        );

        return redirect()->route('reports.show', $report->id)
            ->with('success', 'Nilai rubrik kompetensi untuk '.$report->user?->name.' berhasil disimpan.');
    }

    /**
     * Authorize a revision request directly from the reports hub detail page.
     */
    public function requestRevision(
        Request $request,
        int $reportId,
        AuthorizeReportRevisionAction $action,
        SchoolContextResolver $contextResolver
    ): RedirectResponse {
        $teacher = $request->user();
        $contextResolver->resolve($request, $teacher);

        $request->validate([
            'instructions' => 'required|string|max:2000',
        ]);

        $report = StudentReport::with(['module', 'user'])->findOrFail($reportId);
        $this->authorize('requestRevision', $report);

        $action->execute($report, $teacher, $request->input('instructions'));

        return redirect()->route('reports.show', $report->id)
            ->with('success', 'Permintaan revisi berhasil dikirimkan kepada '.$report->user?->name.'.');
    }

    /**
     * Export practicum reports recap as CSV.
     */
    public function exportCsv(Request $request, SchoolContextResolver $contextResolver): StreamedResponse
    {
        $statusFilter = $this->normalizeStatusFilter($request->query('status'));
        $moduleIdFilter = $request->query('module_id');
        $classFilter = $request->query('class') ?? $request->query('classroom_id');
        $searchQuery = trim((string) $request->query('q', ''));

        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);

        $targetSchoolId = $context->targetSchoolId;
        $filename = 'rekap_laporan_praktikum_'.now('Asia/Jakarta')->format('Ymd_His').'.csv';

        $baseQuery = $this->buildFilteredBaseQuery(
            $user,
            $targetSchoolId,
            $classFilter,
            $moduleIdFilter,
            $searchQuery
        );

        $this->applyStatusFilter($baseQuery, $statusFilter);

        return response()->streamDownload(function () use ($baseQuery) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF"); // UTF-8 BOM

            fputcsv($handle, [
                'Nama Siswa',
                'NIS / Identitas',
                'Kelas',
                'Mode / Kelompok',
                'Modul Praktikum',
                'Pertemuan Ke',
                'Percobaan Ke',
                'Provenance Sensor',
                'Waktu Pengumpulan (WIB)',
                'Status Laporan',
                'Status K3',
                'Status KKTP',
                'Nilai Akhir',
                'Feedback Guru',
            ]);

            $baseQuery->with(['user.profile.classroom', 'studentGroup', 'module', 'teacher', 'latestAttempt'])
                ->latest('updated_at')
                ->latest('id')
                ->chunk(100, function ($chunk) use ($handle) {
                    foreach ($chunk as $report) {
                        $profile = $report->user?->profile;
                        $statusLabel = match ($report->status) {
                            'graded' => 'Selesai Dinilai',
                            'submitted' => 'Menunggu Review',
                            'revision' => 'Perlu Revisi',
                            'draft' => 'Draft',
                            default => ucfirst($report->status ?? 'Draft'),
                        };

                        $submittedAt = $report->latestAttempt?->submitted_at ?? $report->created_at;
                        $submittedWib = $submittedAt
                            ? $submittedAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s')
                            : '—';

                        $snapshot = $report->telemetry_snapshot ?? [];
                        $provenance = match ($snapshot['provenance'] ?? null) {
                            'hardware' => 'Hardware',
                            'simulation' => 'Simulasi',
                            'fixture' => 'Fixture',
                            default => ! empty($snapshot['has_telemetry']) ? 'Tidak Diketahui' : '—',
                        };

                        $modeLabel = $report->studentGroup
                            ? 'Kelompok: '.$report->studentGroup->name
                            : 'Individu';

                        $k3Label = match ($report->k3_passed) {
                            true => 'Lulus K3',
                            false => 'Remedial K3',
                            default => '—',
                        };

                        $kktpLabel = match ($report->competency_status) {
                            'competent' => 'Kompeten',
                            'needs_guidance' => 'Perlu Pendampingan',
                            'not_competent_k3' => 'Belum Kompeten (K3)',
                            default => '—',
                        };

                        fputcsv($handle, [
                            $this->sanitizeCsvCell($report->user?->name ?? '—'),
                            $this->sanitizeCsvCell($profile?->identifier_number ?? '—'),
                            $this->sanitizeCsvCell($profile?->classroom?->name ?? ($profile?->class_grade ?? '—')),
                            $this->sanitizeCsvCell($modeLabel),
                            $this->sanitizeCsvCell($report->module?->title ?? '—'),
                            $report->module?->meeting_number ?? '—',
                            $report->attempt_count ?? 0,
                            $provenance,
                            $submittedWib,
                            $statusLabel,
                            $k3Label,
                            $kktpLabel,
                            $report->final_grade !== null ? number_format((float) $report->final_grade, 1) : '—',
                            $this->sanitizeCsvCell($report->teacher_feedback ?? '—'),
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Build the base StudentReport query scoped by school tenancy, classroom, module, and search query.
     *
     * @return Builder<StudentReport>
     */
    protected function buildFilteredBaseQuery(
        ?User $user,
        ?int $targetSchoolId,
        mixed $classFilter,
        mixed $moduleIdFilter = null,
        string $searchQuery = ''
    ): Builder {
        $baseQuery = StudentReport::query();

        if ($user?->isSiswa()) {
            $user->loadMissing('profile');
            $groupId = $user->profile?->student_group_id;

            $baseQuery->where(function (Builder $q) use ($user, $groupId): void {
                $q->where('user_id', $user->id);
                if ($groupId) {
                    $q->orWhere('student_group_id', $groupId);
                }
            });
        } elseif ($targetSchoolId) {
            $baseQuery->whereHas('user', fn ($u) => $u->where('school_id', $targetSchoolId));
        }

        if ($user?->isGuru()) {
            $baseQuery->whereHas('user.profile.classroom', fn ($c) => $c->where('homeroom_teacher_id', $user->id));
        }

        if ($classFilter && ! $user?->isSiswa()) {
            $isNumericClass = is_numeric($classFilter);
            $baseQuery->whereHas('user.profile', function ($p) use ($classFilter, $isNumericClass) {
                $p->where(function ($q) use ($classFilter, $isNumericClass) {
                    $q->where('class_grade', $classFilter)
                        ->orWhereHas('classroom', fn ($cq) => $cq->where('name', $classFilter));
                    if ($isNumericClass) {
                        $q->orWhere('classroom_id', (int) $classFilter);
                    }
                });
            });
        }

        if ($moduleIdFilter) {
            $baseQuery->where('module_id', (int) $moduleIdFilter);
        }

        if ($searchQuery !== '' && ! $user?->isSiswa()) {
            $needle = '%'.mb_strtolower($searchQuery).'%';
            $baseQuery->where(function (Builder $q) use ($needle): void {
                $q->whereHas('user', function ($u) use ($needle) {
                    $u->whereRaw('LOWER(name) LIKE ?', [$needle])
                        ->orWhereHas('profile', fn ($p) => $p->whereRaw('LOWER(identifier_number) LIKE ?', [$needle]));
                })->orWhereHas('studentGroup', fn ($g) => $g->whereRaw('LOWER(name) LIKE ?', [$needle]));
            });
        }

        return $baseQuery;
    }

    /**
     * Build the scoped student User query for evaluator directory views.
     *
     * @return Builder<User>
     */
    protected function buildScopedStudentsQuery(
        ?User $user,
        ?int $targetSchoolId,
        mixed $classFilter,
        string $searchQuery = ''
    ): Builder {
        $studentQuery = User::query()
            ->where('role', 'siswa')
            ->with(['profile.classroom', 'profile.studentGroup.leader'])
            ->when($targetSchoolId !== null, fn (Builder $q) => $q->where('school_id', $targetSchoolId))
            ->when($user?->isGuru(), fn (Builder $q) => $q->whereHas('profile.classroom', fn (Builder $c) => $c->where('homeroom_teacher_id', $user->id)));

        if ($classFilter) {
            $isNumericClass = is_numeric($classFilter);
            $studentQuery->whereHas('profile', function (Builder $p) use ($classFilter, $isNumericClass): void {
                $p->where(function (Builder $q) use ($classFilter, $isNumericClass): void {
                    $q->where('class_grade', $classFilter)
                        ->orWhereHas('classroom', fn (Builder $cq) => $cq->where('name', $classFilter));
                    if ($isNumericClass) {
                        $q->orWhere('classroom_id', (int) $classFilter);
                    }
                });
            });
        }

        if ($searchQuery !== '') {
            $needle = '%'.mb_strtolower($searchQuery).'%';
            $studentQuery->where(function (Builder $u) use ($needle): void {
                $u->whereRaw('LOWER(name) LIKE ?', [$needle])
                    ->orWhereHas('profile', fn (Builder $p) => $p->whereRaw('LOWER(identifier_number) LIKE ?', [$needle]))
                    ->orWhereHas('profile.studentGroup', fn (Builder $g) => $g->whereRaw('LOWER(name) LIKE ?', [$needle]));
            });
        }

        return $studentQuery->orderBy('name');
    }

    /**
     * Normalize incoming status query values into canonical DB enum statuses.
     */
    protected function normalizeStatusFilter(mixed $statusFilter): ?string
    {
        if (! is_string($statusFilter) || $statusFilter === '') {
            return null;
        }

        return match ($statusFilter) {
            'submitted', 'graded', 'revision', 'draft', 'not_submitted' => $statusFilter,
            'revision_needed' => 'revision',
            default => null,
        };
    }

    /**
     * Apply normalized status filter to the report query.
     *
     * @param  Builder<StudentReport>  $query
     */
    protected function applyStatusFilter(Builder $query, ?string $normalizedStatus): void
    {
        if ($normalizedStatus !== null) {
            $query->where('status', $normalizedStatus);
        }
    }

    /**
     * Sanitize cell against CSV Formula Injection (CWE-1236).
     */
    protected function sanitizeCsvCell(mixed $value): string
    {
        if ($value === null) {
            return '—';
        }

        $str = (string) $value;
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$str;
        }

        return $str;
    }
}
