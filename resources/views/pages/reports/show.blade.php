@extends('layouts.app')

@section('content')
@php
    $module = $report->module;
    $student = $report->user;
    $profile = $student?->profile;
    $studentClass = $profile?->classroom?->name ?? $profile?->class_grade ?? 'Kelas ATPH';
    $snap = $report->telemetry_snapshot ?? [];
    $hasTelemetry = ! empty($snap) && (
        ($snap['has_telemetry'] ?? null) === true
        || (! array_key_exists('has_telemetry', $snap) && (isset($snap['ph']) || isset($snap['moisture']) || isset($snap['humidity']) || isset($snap['ec'])))
    );
    $moistureVal = $snap['moisture'] ?? $snap['humidity'] ?? null;
    $provenance = $snap['provenance'] ?? null;
    $provenanceMeta = match ($provenance) {
        'hardware' => ['label' => 'Hardware', 'classes' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
        'simulation' => ['label' => 'Simulasi', 'classes' => 'bg-indigo-50 text-indigo-700 border-indigo-200'],
        'fixture' => ['label' => 'Fixture', 'classes' => 'bg-slate-100 text-slate-700 border-slate-200'],
        default => null,
    };

    $submittedAt = $report->latestAttempt?->submitted_at ?? $report->created_at;
    $submittedWib = $submittedAt ? $submittedAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y, H:i') : '—';
    $snapshotRecordedAt = ! empty($snap['recorded_at'])
        ? \Carbon\Carbon::parse($snap['recorded_at'])->timezone('Asia/Jakarta')->format('d/m/Y, H:i:s') . ' WIB'
        : null;

    $backUrl = route('reports.index', array_filter([
        'school_id' => ! empty($isSuperuser) && ! empty($selectedSchoolId) ? $selectedSchoolId : null,
    ]));

    $isGroupReport = $report->student_group_id !== null && $report->studentGroup !== null;
    $groupMembersList = $isGroupReport
        ? ($report->studentGroup->profiles ?? collect())->map(fn ($p) => $p->user?->name)->filter()->values()
        : collect();

    $k3GateEnabled = $module ? $module->usesK3Gate() : true;
    $rubricAspects = $module?->rubric ?? [];
    $initialScores = [];
    foreach ($rubricAspects as $aspect) {
        $aid = $aspect['id'] ?? '';
        if ($aid !== '') {
            $initialScores[$aid] = (int) old('rubric_scores.' . $aid, $report->rubric_scores[$aid] ?? 3);
        }
    }
    $rubricMetaForAlpine = collect($rubricAspects)->map(function ($a) use ($k3GateEnabled): array {
        $aid = (string) ($a['id'] ?? '');

        return [
            'id' => $aid,
            'weight' => (float) ($a['weight'] ?? 0),
            'isK3Gate' => $k3GateEnabled && (
                ($a['is_k3_gate'] ?? null) === true
                || (! array_key_exists('is_k3_gate', $a) && $aid === 'r1')
            ),
        ];
    })->values();

    $safetyChecklist = $module?->safety_checklist ?? [];
    $checkedSafetyIndices = collect($report->safety_checked_items['checked'] ?? [])->map(fn ($v) => (int) $v)->all();
    $safetyConfirmedAt = ! empty($report->safety_checked_items['confirmed_at'])
        ? \Carbon\Carbon::parse($report->safety_checked_items['confirmed_at'])->timezone('Asia/Jakarta')->format('d M Y, H:i') . ' WIB'
        : null;

    $schema = $module?->worksheet_schema ?? [];
    $schemaColumns = $schema['columns'] ?? [];
    $logRows = $report->log_entries['rows'] ?? [];
    $calcRows = $report->log_entries['calculations'] ?? [];
    $conclusionData = $report->conclusion_data ?? [];
    $evidencePhotos = $report->evidence_files['photos'] ?? [];
    $evidenceLink = $report->evidence_files['link'] ?? null;

    $guide = ($isEvaluator && ! empty($teacherGuide)) ? $teacherGuide : [];
    $answerKeys = $guide['answer_keys'] ?? [];
    $targetNotes = trim((string) ($guide['target_notes'] ?? ''));
    $prepChecklist = $guide['prep_checklist'] ?? [];
@endphp

<div class="space-y-6">
    <!-- Header -->
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end justify-between border-b border-slate-200/80 pb-4">
        <div class="min-w-0 space-y-1">
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('academic')],
                ['label' => 'Laporan Praktikum', 'url' => $backUrl],
                ['label' => 'Detail Laporan'],
            ]" />
            <div class="flex items-center gap-2 flex-wrap">
                <h1 class="text-page-title text-slate-900">
                    #{{ $module?->meeting_number ?? '—' }} {{ $module?->title ?? 'Modul Praktikum' }}
                </h1>
                @if($isGroupReport)
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-800 border border-indigo-200">
                        <i data-lucide="users" class="w-3.5 h-3.5"></i>
                        <span>Kelompok: {{ $report->studentGroup->name }}</span>
                    </span>
                @endif
                @if($report->status === 'graded')
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>Selesai Dinilai
                    </span>
                @elseif($report->status === 'submitted')
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>Menunggu Review
                    </span>
                @elseif($report->status === 'revision')
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-rose-50 text-rose-800 border border-rose-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>Perlu Revisi
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>Draft
                    </span>
                @endif

                @if($report->status === 'graded')
                    @if($report->k3_passed === false || $report->competency_status === 'not_competent_k3')
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-200">
                            Remedial K3
                        </span>
                    @elseif($report->competency_status === 'competent')
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-900 border border-emerald-200">
                            Kompeten (KKTP ≥ 75)
                        </span>
                    @elseif($report->competency_status === 'needs_guidance')
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-900 border border-amber-200">
                            Perlu Pendampingan (&lt; 75)
                        </span>
                    @endif
                @endif
            </div>
            <p class="text-supporting text-slate-500">
                <span class="font-semibold text-slate-700">{{ $student?->name ?? 'Siswa Praktikan' }}</span>
                · NIS <span class="font-tabular text-slate-700">{{ $profile?->identifier_number ?? '—' }}</span>
                · {{ $studentClass }}
                @if(($report->attempt_count ?? 0) > 0)
                    · Dikumpulkan <span class="font-tabular">{{ $submittedWib }} WIB</span>
                    (Percobaan ke-<span class="font-tabular">{{ $report->attempt_count }}</span>)
                @else
                    · Terakhir diperbarui <span class="font-tabular">{{ $submittedWib }} WIB</span> (Draft)
                @endif
            </p>
            @if($isGroupReport)
                <p class="text-[11px] text-indigo-800">
                    Ketua Kelompok: <span class="font-semibold">{{ $report->studentGroup->leader?->name ?? $student?->name ?? '—' }}</span>
                    @if($groupMembersList->isNotEmpty())
                        · Anggota ({{ $groupMembersList->count() }}): {{ $groupMembersList->implode(', ') }}
                    @endif
                </p>
            @endif
        </div>

        <div class="flex items-center gap-2 shrink-0 flex-wrap">
            <a
                href="{{ $backUrl }}"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-2xs transition-colors"
            >
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                <span>Kembali ke Daftar</span>
            </a>

            @if($module)
                <a
                    href="{{ route('modules.show', ['id' => $module->id, 'tab' => $isEvaluator ? 'rubric' : 'lks']) }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-2xs transition-colors"
                >
                    <i data-lucide="book-open" class="w-4 h-4 text-emerald-700"></i>
                    <span>Buka Modul</span>
                </a>
            @endif
        </div>
    </header>

    @if(session('success'))
        <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-medium flex items-center gap-2">
            <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600 shrink-0"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 text-xs space-y-1">
            <div class="font-semibold">Terdapat kesalahan pada input penilaian:</div>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Left Column: Verification Assistant, Telemetry Evidence, LKS Answers, Attempt History -->
        <div class="lg:col-span-7 space-y-6">
            @if($isEvaluator && ! empty($verificationSummary))
                @php
                    $vK3 = $verificationSummary['k3'] ?? [];
                    $vTel = $verificationSummary['telemetry'] ?? [];
                    $vLogs = $verificationSummary['logs'] ?? [];
                    $vAnalysis = $verificationSummary['analysis'] ?? [];
                    $vAtt = $verificationSummary['attachments'] ?? [];
                    $vTime = $verificationSummary['timeliness'] ?? [];

                    $k3CardBadge = match ($vK3['status'] ?? 'unchecked') {
                        'complete' => ['label' => 'Lengkap', 'cls' => 'bg-emerald-50 text-emerald-800 border-emerald-200'],
                        'partial' => ['label' => 'Sebagian', 'cls' => 'bg-amber-50 text-amber-800 border-amber-200'],
                        'not_configured' => ['label' => 'Opsional', 'cls' => 'bg-slate-100 text-slate-700 border-slate-200'],
                        default => ['label' => 'Belum Dicentang', 'cls' => 'bg-rose-50 text-rose-800 border-rose-200'],
                    };

                    $telWindowText = match ($vTel['in_schedule_window'] ?? null) {
                        true => 'Sesuai Sesi Jadwal',
                        false => 'Di Luar Jam Sesi',
                        default => ($vTel['has_telemetry'] ?? false) ? 'Tidak Terikat Jadwal' : 'Tanpa Data Sensor',
                    };
                    $telWindowCls = match ($vTel['in_schedule_window'] ?? null) {
                        true => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                        false => 'bg-amber-50 text-amber-800 border-amber-200',
                        default => 'bg-slate-100 text-slate-700 border-slate-200',
                    };

                    $timeBadgeCls = match ($vTime['status'] ?? 'no_schedule') {
                        'on_time' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                        'late' => 'bg-amber-50 text-amber-800 border-amber-200',
                        default => 'bg-slate-100 text-slate-700 border-slate-200',
                    };
                    $timeBadgeText = match ($vTime['status'] ?? 'no_schedule') {
                        'on_time' => 'Tepat Waktu',
                        'late' => 'Melewati Sesi',
                        'draft' => 'Draft',
                        default => 'Bebas Jadwal',
                    };
                @endphp
                <section class="p-4 sm:p-5 rounded-2xl bg-slate-50/80 border border-slate-200/90 space-y-3">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <h2 class="text-xs font-bold text-slate-800 uppercase tracking-wider flex items-center gap-2">
                            <i data-lucide="list-checks" class="w-4 h-4 text-emerald-700"></i>
                            <span>Asisten Verifikasi Kelengkapan LKS</span>
                        </h2>
                        <span class="text-[11px] text-slate-500">Ringkasan objektif pendukung penilaian rubrik</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-2.5 text-xs">
                        <div class="p-3 rounded-xl bg-white border border-slate-200/80 space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-medium text-slate-500">K3 Awal</span>
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold border {{ $k3CardBadge['cls'] }}">{{ $k3CardBadge['label'] }}</span>
                            </div>
                            <div class="font-tabular font-semibold text-slate-900">
                                {{ $vK3['checked'] ?? 0 }} / {{ $vK3['total'] ?? 0 }} item
                            </div>
                        </div>

                        <div class="p-3 rounded-xl bg-white border border-slate-200/80 space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-medium text-slate-500">Validitas Sensor</span>
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold border {{ $telWindowCls }}">{{ $telWindowText }}</span>
                            </div>
                            <div class="text-[11px] font-semibold text-slate-800 truncate">
                                {{ $vTel['device_code'] ? ('Kit ' . $vTel['device_code']) : 'Tanpa Kit' }}
                                · {{ match ($vTel['provenance'] ?? null) { 'hardware' => 'Hardware', 'simulation' => 'Simulasi', 'fixture' => 'Fixture', default => 'N/A' } }}
                            </div>
                        </div>

                        <div class="p-3 rounded-xl bg-white border border-slate-200/80 space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-medium text-slate-500">Ketepatan Waktu</span>
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold border {{ $timeBadgeCls }}">{{ $timeBadgeText }}</span>
                            </div>
                            <div class="text-[11px] text-slate-600 line-clamp-1" title="{{ $vTime['detail'] ?? '' }}">
                                {{ $vTime['detail'] ?? '—' }}
                            </div>
                        </div>

                        <div class="p-3 rounded-xl bg-white border border-slate-200/80 space-y-1">
                            <div class="text-[11px] font-medium text-slate-500">Log Tabel &amp; Hitungan</div>
                            <div class="font-tabular font-semibold text-slate-900">
                                {{ $vLogs['filled_rows'] ?? 0 }}{{ ($vLogs['min_rows'] ?? 0) > 0 ? (' / ' . $vLogs['min_rows']) : '' }} baris
                                @if($vLogs['has_calculations'] ?? false)
                                    <span class="text-[11px] font-normal text-slate-500">· {{ $vLogs['calc_rows'] ?? 0 }} hitung</span>
                                @endif
                            </div>
                        </div>

                        <div class="p-3 rounded-xl bg-white border border-slate-200/80 space-y-1">
                            <div class="text-[11px] font-medium text-slate-500">Analisis &amp; Kesimpulan</div>
                            <div class="font-tabular font-semibold text-slate-900">
                                {{ $vAnalysis['answered'] ?? 0 }} / {{ $vAnalysis['total'] ?? 0 }} soal
                                <span class="text-[11px] font-semibold {{ ($vAnalysis['has_conclusion'] ?? false) ? 'text-emerald-700' : 'text-amber-700' }}">
                                    · {{ ($vAnalysis['has_conclusion'] ?? false) ? 'Kesimpulan terisi' : 'Kesimpulan kosong' }}
                                </span>
                            </div>
                        </div>

                        <div class="p-3 rounded-xl bg-white border border-slate-200/80 space-y-1">
                            <div class="text-[11px] font-medium text-slate-500">Lampiran Bukti</div>
                            <div class="font-tabular font-semibold text-slate-900">
                                {{ $vAtt['photos_count'] ?? 0 }} foto
                                <span class="text-[11px] font-normal text-slate-500">
                                    · {{ ($vAtt['has_link'] ?? false) ? 'Tautan tersedia' : 'Tanpa tautan' }}
                                </span>
                            </div>
                        </div>
                    </div>
                </section>
            @endif

            <!-- 1. Telemetry Snapshot Evidence -->
            <section class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900 flex items-center gap-2">
                            <i data-lucide="cpu" class="w-4 h-4 text-emerald-700"></i>
                            <span>Bukti Snapshot Telemetri Sensor 7-in-1</span>
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            @if($report->device)
                                Unit <span class="font-tabular font-semibold text-slate-700">{{ $report->device->code }}</span>
                            @else
                                Tanpa alokasi unit Trainer Kit
                            @endif
                            @if($report->schedule)
                                · Sesi {{ $report->schedule->activity_date?->format('d/m/Y') }}
                                @if($report->schedule->start_time && $report->schedule->end_time)
                                    ({{ substr($report->schedule->start_time, 0, 5) }}–{{ substr($report->schedule->end_time, 0, 5) }} WIB)
                                @endif
                            @endif
                        </p>
                    </div>

                    <div class="flex items-center gap-2 flex-wrap">
                        @if($hasTelemetry && $provenanceMeta)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold border {{ $provenanceMeta['classes'] }}">
                                {{ $provenanceMeta['label'] }}
                            </span>
                        @endif

                        @php
                            $sessionDeviceId = $report->schedule?->device_id ?? $report->device_id;
                            $sessionDate = $report->schedule?->activity_date?->format('Y-m-d');
                        @endphp
                        @if($report->schedule && $sessionDeviceId && $sessionDate)
                            <a
                                href="{{ route('telemetry.history', array_filter([
                                    'school_id' => ! empty($isSuperuser) && ! empty($selectedSchoolId) ? $selectedSchoolId : null,
                                    'device_id' => $sessionDeviceId,
                                    'start_date' => $sessionDate,
                                    'end_date' => $sessionDate,
                                    'start_time' => $report->schedule->start_time ? substr($report->schedule->start_time, 0, 5) : null,
                                    'end_time' => $report->schedule->end_time ? substr($report->schedule->end_time, 0, 5) : null,
                                ])) }}"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-50 hover:bg-emerald-50 text-slate-700 hover:text-emerald-800 border border-slate-200 text-[11px] font-semibold transition-colors"
                            >
                                <i data-lucide="activity" class="w-3.5 h-3.5 text-emerald-600"></i>
                                <span>Log Telemetri Sesi</span>
                            </a>
                        @endif
                    </div>
                </div>

                @if($hasTelemetry)
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                        @php
                            $sensorTiles = [
                                ['label' => 'pH Tanah', 'value' => $snap['ph'] ?? null, 'unit' => 'pH'],
                                ['label' => 'Lengas / Moisture', 'value' => $moistureVal, 'unit' => '%'],
                                ['label' => 'EC / Salinitas', 'value' => $snap['ec'] ?? null, 'unit' => 'µS/cm'],
                                ['label' => 'Suhu Media', 'value' => $snap['temperature'] ?? null, 'unit' => '°C'],
                                ['label' => 'Nitrogen (N)', 'value' => $snap['nitrogen'] ?? null, 'unit' => 'mg/kg'],
                                ['label' => 'Fosfor (P)', 'value' => $snap['phosphorus'] ?? null, 'unit' => 'mg/kg'],
                                ['label' => 'Kalium (K)', 'value' => $snap['potassium'] ?? null, 'unit' => 'mg/kg'],
                            ];
                        @endphp
                        @foreach($sensorTiles as $tile)
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/70">
                                <div class="text-[11px] font-medium text-slate-500">{{ $tile['label'] }}</div>
                                <div class="text-base font-semibold text-slate-900 font-tabular mt-0.5">
                                    @if($tile['value'] !== null)
                                        {{ $tile['value'] }} <span class="text-[10px] font-normal text-slate-500">{{ $tile['unit'] }}</span>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                    @if($snapshotRecordedAt)
                        <div class="text-[11px] text-slate-500">
                            Waktu rekam sensor: <span class="font-tabular text-slate-700">{{ $snapshotRecordedAt }}</span>
                        </div>
                    @endif
                @else
                    <div class="p-4 rounded-xl bg-slate-50 border border-dashed border-slate-200 text-xs text-slate-500 flex items-center gap-2.5">
                        <i data-lucide="info" class="w-4 h-4 text-slate-400 shrink-0"></i>
                        <span>{{ $snap['message'] ?? 'Tidak ada snapshot telemetri sensor pada pengumpulan ini.' }}</span>
                    </div>
                @endif
            </section>

            <!-- 2. LKS Structured Worksheet Details -->
            <section
                @if($isEvaluator && (! empty($answerKeys) || $targetNotes !== ''))
                    x-data="{ showAnswerKey: false }"
                @endif
                class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-5"
            >
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900 flex items-center gap-2">
                            <i data-lucide="clipboard-list" class="w-4 h-4 text-emerald-700"></i>
                            <span>Lembar Kerja Siswa (LKS) Terstruktur</span>
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">Pemeriksaan K3 awal, log data, hitungan, analisis, dan kesimpulan praktikan</p>
                    </div>

                    @if($isEvaluator && (! empty($answerKeys) || $targetNotes !== ''))
                        <button
                            type="button"
                            @click="showAnswerKey = !showAnswerKey"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-[11px] font-semibold transition-colors cursor-pointer shrink-0"
                            :class="showAnswerKey ? 'bg-emerald-700 text-white border-emerald-700' : 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100'"
                        >
                            <i data-lucide="key-round" class="w-3.5 h-3.5"></i>
                            <span x-text="showAnswerKey ? 'Sembunyikan Acuan Guru' : 'Lihat Acuan Jawaban Guru'"></span>
                        </button>
                    @endif
                </div>

                @if($isEvaluator && $targetNotes !== '')
                    <div x-show="showAnswerKey" x-cloak class="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200 space-y-1 text-xs text-emerald-950">
                        <div class="font-bold flex items-center gap-1.5">
                            <i data-lucide="target" class="w-3.5 h-3.5 text-emerald-700"></i>
                            <span>Target Penilaian &amp; Catatan Koreksi Guru:</span>
                        </div>
                        <p class="leading-relaxed">{{ $targetNotes }}</p>
                    </div>
                @endif

                {{-- Bagian D: Checklist K3 Awal --}}
                @if(! empty($safetyChecklist))
                    <div class="space-y-2">
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                            <h3 class="text-xs font-bold text-slate-800">Bagian D — Pemeriksaan Awal Keselamatan Kerja (K3)</h3>
                            @if($safetyConfirmedAt)
                                <span class="text-[11px] font-tabular text-slate-500">Dikonfirmasi: {{ $safetyConfirmedAt }}</span>
                            @endif
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            @foreach($safetyChecklist as $idx => $safetyText)
                                @php $checked = in_array($idx, $checkedSafetyIndices, true); @endphp
                                <div class="flex items-start gap-2 p-2.5 rounded-lg border text-xs {{ $checked ? 'bg-emerald-50/50 border-emerald-200/80 text-slate-800' : 'bg-slate-50 border-slate-200/70 text-slate-500' }}">
                                    <i data-lucide="{{ $checked ? 'check-square' : 'square' }}" class="w-3.5 h-3.5 shrink-0 mt-0.5 {{ $checked ? 'text-emerald-600' : 'text-slate-400' }}"></i>
                                    <span>{{ $safetyText }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Bagian F: Tabel Log Hasil Praktikum --}}
                @if(! empty($logRows) || ! empty($schemaColumns))
                    <div class="space-y-2">
                        <h3 class="text-xs font-bold text-slate-800">{{ $schema['log_title'] ?? 'Bagian F — Log Hasil Praktikum' }}</h3>
                        @if(empty($logRows))
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-dashed border-slate-200 text-xs text-slate-500 italic">
                                Belum ada baris tabel pengamatan yang diisi oleh praktikan.
                            </div>
                        @else
                            @php
                                $displayCols = ! empty($schemaColumns)
                                    ? $schemaColumns
                                    : collect(array_keys($logRows[0] ?? []))->map(fn ($k) => ['key' => $k, 'label' => $k, 'type' => 'text'])->all();
                            @endphp
                            <div class="overflow-x-auto border border-slate-200 rounded-xl">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-slate-50 text-slate-600 text-[11px] border-b border-slate-200">
                                        <tr>
                                            <th class="py-2 px-2.5 text-center w-8 font-tabular">#</th>
                                            @foreach($displayCols as $col)
                                                <th class="py-2 px-3 font-semibold whitespace-nowrap">{{ $col['label'] ?? $col['key'] }}</th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach($logRows as $row)
                                            <tr class="hover:bg-slate-50/50">
                                                <td class="py-2 px-2.5 text-center font-tabular text-[11px] text-slate-400">{{ $loop->iteration }}</td>
                                                @foreach($displayCols as $col)
                                                    @php
                                                        $cKey = $col['key'];
                                                        $cVal = $row[$cKey] ?? '—';
                                                    @endphp
                                                    <td class="py-2 px-3 text-slate-700 {{ ($col['type'] ?? 'text') === 'number' ? 'font-tabular' : '' }}">
                                                        {{ $cVal !== '' ? $cVal : '—' }}
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @endif

                {{-- Bagian H: Tabel Perhitungan / Ringkasan Tindakan --}}
                @if(! empty($calcRows))
                    <div class="space-y-2">
                        <h3 class="text-xs font-bold text-slate-800">Bagian H — Perhitungan &amp; Ringkasan Tindakan</h3>
                        <div class="overflow-x-auto border border-slate-200 rounded-xl">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 text-slate-600 text-[11px] border-b border-slate-200">
                                    <tr>
                                        <th class="py-2 px-3 font-semibold">Parameter</th>
                                        <th class="py-2 px-3 font-semibold">Rumus / Substitusi</th>
                                        <th class="py-2 px-3 font-semibold">Hasil &amp; Satuan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($calcRows as $cRow)
                                        <tr>
                                            <td class="py-2 px-3 font-medium text-slate-800">{{ ($cRow['parameter'] ?? '') !== '' ? $cRow['parameter'] : '—' }}</td>
                                            <td class="py-2 px-3 font-mono text-[11px] text-slate-600">{{ ($cRow['formula'] ?? '') !== '' ? $cRow['formula'] : '—' }}</td>
                                            <td class="py-2 px-3 font-tabular font-semibold text-emerald-800">{{ ($cRow['result'] ?? '') !== '' ? $cRow['result'] : '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                {{-- Bagian G: Pertanyaan Analisis & Interpretasi --}}
                @php
                    $questions = $module?->lks_questions ?? [];
                    $answers = $report->lks_answers ?? [];
                    $mappedQuestionIds = collect($questions)->pluck('id')->filter()->all();
                    $extraAnswers = collect($answers)->reject(fn ($v, $k) => in_array($k, $mappedQuestionIds, true));
                @endphp

                <div class="space-y-3">
                    <h3 class="text-xs font-bold text-slate-800">Bagian G — Jawaban Pertanyaan Analisis</h3>

                    @if(empty($questions) && empty($answers))
                        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/70 text-xs text-slate-500 italic">
                            Belum ada jawaban LKS yang tercatat.
                        </div>
                    @else
                        <div class="space-y-3">
                            @foreach($questions as $q)
                                @php
                                    $qId = $q['id'] ?? null;
                                    $ans = $qId !== null ? ($answers[$qId] ?? null) : null;
                                    $keyText = ($isEvaluator && $qId !== null) ? ($answerKeys[$qId] ?? null) : null;
                                @endphp
                                <div class="p-3.5 rounded-xl bg-slate-50/80 border border-slate-200/70 space-y-2">
                                    <div class="text-xs font-semibold text-slate-800">
                                        {{ $loop->iteration }}. {{ $q['question'] ?? 'Pertanyaan LKS' }}
                                    </div>
                                    <div class="text-xs text-slate-700 leading-relaxed whitespace-pre-line pl-3 border-l-2 border-emerald-600">
                                        {{ $ans !== null && $ans !== '' ? $ans : '—' }}
                                    </div>
                                    @if($keyText)
                                        <div x-show="showAnswerKey" x-cloak class="p-2.5 rounded-lg bg-emerald-50 border border-emerald-200/80 text-[11px] text-emerald-950">
                                            <span class="font-bold">Acuan Kunci Guru:</span> {{ $keyText }}
                                        </div>
                                    @endif
                                </div>
                            @endforeach

                            @foreach($extraAnswers as $key => $val)
                                <div class="p-3.5 rounded-xl bg-slate-50/80 border border-slate-200/70 space-y-1">
                                    <div class="text-[11px] font-semibold text-slate-600 font-tabular">{{ $key }}</div>
                                    <div class="text-xs text-slate-700 whitespace-pre-line pl-3 border-l-2 border-slate-300">
                                        {{ is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : ($val ?: '—') }}
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- Bagian I: Kesimpulan Terstruktur --}}
                @php
                    $mainFindings = trim((string) ($conclusionData['main_findings'] ?? ''));
                    $limitations = trim((string) ($conclusionData['limitations'] ?? ''));
                    $followUp = trim((string) ($conclusionData['follow_up'] ?? ''));
                    $legacyObs = trim((string) ($report->observation_notes ?? ''));
                @endphp
                @if($mainFindings !== '' || $limitations !== '' || $followUp !== '' || $legacyObs !== '')
                    <div class="p-4 rounded-xl bg-emerald-50/40 border border-emerald-200/70 space-y-3">
                        <h3 class="text-xs font-bold text-emerald-950">Bagian I — Kesimpulan, Keterbatasan &amp; Tindak Lanjut</h3>
                        <div class="space-y-2.5 text-xs text-slate-700">
                            <div>
                                <div class="text-[11px] font-semibold text-slate-600">Temuan Utama Praktikum</div>
                                <p class="whitespace-pre-line mt-0.5">{{ $mainFindings !== '' ? $mainFindings : $legacyObs }}</p>
                            </div>
                            @if($limitations !== '' || $followUp !== '')
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                                    <div>
                                        <div class="text-[11px] font-semibold text-slate-600">Keterbatasan Data / Alat</div>
                                        <p class="whitespace-pre-line mt-0.5">{{ $limitations !== '' ? $limitations : '—' }}</p>
                                    </div>
                                    <div>
                                        <div class="text-[11px] font-semibold text-slate-600">Rencana Tindak Lanjut</div>
                                        <p class="whitespace-pre-line mt-0.5">{{ $followUp !== '' ? $followUp : '—' }}</p>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

                {{-- Bagian J: Lampiran Foto & Tautan --}}
                @if(! empty($evidencePhotos) || ! empty($evidenceLink))
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 space-y-3">
                        <h3 class="text-xs font-bold text-slate-800">Bagian J — Bukti Dokumentasi &amp; Lampiran</h3>
                        @if(! empty($evidencePhotos))
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                @foreach($evidencePhotos as $photoPath)
                                    <a
                                        href="{{ asset('storage/' . $photoPath) }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="group flex items-center gap-2.5 p-2 rounded-xl bg-white border border-slate-200 hover:border-emerald-400 transition-colors"
                                    >
                                        <img
                                            src="{{ asset('storage/' . $photoPath) }}"
                                            alt="Dokumentasi Praktikum"
                                            class="w-12 h-12 rounded-lg object-cover border border-slate-200 shrink-0"
                                        >
                                        <div class="min-w-0 text-xs">
                                            <div class="font-semibold text-emerald-800 group-hover:underline truncate">{{ basename($photoPath) }}</div>
                                            <div class="text-[11px] text-slate-500">Buka foto ukuran penuh</div>
                                        </div>
                                    </a>
                                @endforeach
                            </div>
                        @endif

                        @if(! empty($evidenceLink))
                            <div class="text-xs flex items-center gap-2 flex-wrap">
                                <span class="font-semibold text-slate-700">Tautan Bukti:</span>
                                <a href="{{ $evidenceLink }}" target="_blank" rel="noopener noreferrer" class="text-emerald-700 hover:underline break-all inline-flex items-center gap-1">
                                    <span>{{ $evidenceLink }}</span>
                                    <i data-lucide="external-link" class="w-3 h-3 shrink-0"></i>
                                </a>
                            </div>
                        @endif
                    </div>
                @endif

                @if($report->revision_notes)
                    <div class="p-3.5 rounded-xl bg-amber-50/60 border border-amber-200/70 space-y-1">
                        <div class="text-[11px] font-semibold text-amber-900">Catatan Perbaikan dari Siswa</div>
                        <p class="text-xs text-slate-700 whitespace-pre-line">{{ $report->revision_notes }}</p>
                    </div>
                @endif
            </section>

            <!-- 3. Attempt History -->
            <section class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-4">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900 flex items-center gap-2">
                        <i data-lucide="history" class="w-4 h-4 text-slate-600"></i>
                        <span>Riwayat Pengumpulan ({{ $report->attempts->count() }})</span>
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Arsip permanen setiap percobaan pengumpulan LKS siswa</p>
                </div>

                @if($report->attempts->isEmpty())
                    <p class="text-xs text-slate-400 italic">
                        Belum ada log percobaan terpisah; data saat ini tersimpan pada laporan utama.
                    </p>
                @else
                    <div class="space-y-2.5">
                        @foreach($report->attempts->sortByDesc('attempt_number') as $attempt)
                            @php
                                $aSnap = $attempt->telemetry_snapshot ?? [];
                                $aTime = $attempt->submitted_at
                                    ? $attempt->submitted_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y, H:i:s') . ' WIB'
                                    : '—';
                            @endphp
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/70 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                                <div class="space-y-0.5">
                                    <div class="font-semibold text-slate-800">
                                        Percobaan ke-{{ $attempt->attempt_number }}
                                        @if($attempt->device)
                                            <span class="font-tabular text-[11px] font-normal text-slate-500">· {{ $attempt->device->code }}</span>
                                        @endif
                                    </div>
                                    <div class="text-[11px] text-slate-500 font-tabular">{{ $aTime }}</div>
                                </div>
                                <div class="text-[11px] font-tabular text-slate-600">
                                    @if(! empty($aSnap['has_telemetry']))
                                        pH: {{ $aSnap['ph'] ?? '-' }} · Lengas: {{ $aSnap['humidity'] ?? $aSnap['moisture'] ?? '-' }}% · EC: {{ $aSnap['ec'] ?? '-' }}
                                    @else
                                        <span class="italic font-sans text-slate-400">Tanpa snapshot</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        <!-- Right Column: Grading / Revision Actions (Evaluator) or Grade Summary (Student) -->
        <div class="lg:col-span-5 space-y-6">
            @if($isEvaluator)
                @if($report->status === 'draft')
                    <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-start gap-2.5">
                        <i data-lucide="clock" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
                        <div class="space-y-0.5">
                            <div class="font-semibold">Laporan Masih Berstatus Draft</div>
                            <p class="text-[11px] text-amber-800">Praktikan menyimpan progres sementara dan belum menekan tombol pengumpulan final.</p>
                        </div>
                    </div>
                @endif

                <!-- Rubric Grading Form -->
                <section
                    x-data="{
                        scores: @js($initialScores),
                        aspects: @js($rubricMetaForAlpine),
                        k3GateEnabled: @js($k3GateEnabled),
                        get k3WillFail() {
                            if (! this.k3GateEnabled) return false;
                            return this.aspects.some((a) => a.isK3Gate && Number(this.scores[a.id] || 2) === 1);
                        },
                        get rawPreviewGrade() {
                            if (! this.aspects.length) return 80;
                            let totalWeight = 0;
                            let sum = 0;
                            const pctMap = { 4: 100, 3: 85, 2: 70, 1: 55 };
                            for (const a of this.aspects) {
                                const w = Number(a.weight || 0);
                                totalWeight += w;
                                const s = Number(this.scores[a.id] || 2);
                                sum += (pctMap[s] ?? 70) * (w / 100);
                            }
                            return totalWeight > 0 ? Math.round(sum * 10) / 10 : 80;
                        },
                        get previewGrade() {
                            const raw = this.rawPreviewGrade;
                            return this.k3WillFail ? Math.min(raw, 69) : raw;
                        },
                        get competencyPreviewLabel() {
                            if (this.k3WillFail) return 'Remedial K3 (Maks. 69)';
                            return this.previewGrade >= 75 ? 'Kompeten (KKTP ≥ 75)' : 'Perlu Pendampingan (< 75)';
                        }
                    }"
                    class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-4"
                >
                    <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-3">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Penilaian Rubrik 4-Skala</h2>
                            <p class="text-[11px] text-slate-500 mt-0.5">Skor 4=100 · 3=85 · 2=70 · 1=55 (KKTP ≥ 75)</p>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                                {{ $report->final_grade !== null ? 'Nilai Tersimpan / Pratinjau' : 'Pratinjau Nilai' }}
                            </div>
                            <div
                                class="text-xl font-bold font-tabular"
                                :class="k3WillFail ? 'text-rose-700' : (previewGrade >= 75 ? 'text-emerald-700' : 'text-amber-700')"
                            >
                                <span x-text="previewGrade"></span><span class="text-xs text-slate-400 font-normal">/100</span>
                            </div>
                            <div
                                class="text-[10px] font-semibold mt-0.5"
                                :class="k3WillFail ? 'text-rose-600' : (previewGrade >= 75 ? 'text-emerald-700' : 'text-amber-700')"
                                x-text="competencyPreviewLabel"
                            ></div>
                        </div>
                    </div>

                    <div
                        x-show="k3WillFail"
                        x-cloak
                        class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-[11px] text-rose-900 flex items-start gap-2"
                    >
                        <i data-lucide="shield-alert" class="w-4 h-4 text-rose-600 shrink-0 mt-0.5"></i>
                        <span>
                            <strong>Gerbang K3 Wajib Lulus:</strong> Nilai 1 pada aspek K3 menandai status <strong>Remedial K3</strong> dan otomatis menahan nilai akhir maksimal <strong>69.0</strong>.
                        </span>
                    </div>

                    <form method="POST" action="{{ route('reports.grade', $report->id) }}" class="space-y-4">
                        @csrf

                        @forelse($rubricAspects as $aspect)
                            @php
                                $aid = $aspect['id'] ?? ('aspect_' . $loop->index);
                                $isK3Aspect = $k3GateEnabled && (
                                    ($aspect['is_k3_gate'] ?? null) === true
                                    || (! array_key_exists('is_k3_gate', $aspect) && $aid === 'r1')
                                );
                            @endphp
                            <div class="p-3 rounded-xl {{ $isK3Aspect ? 'bg-amber-50/40 border-amber-200/80' : 'bg-slate-50 border-slate-200/70' }} border space-y-2">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <div class="flex items-center gap-1.5 min-w-0">
                                        <label for="rubric_{{ $aid }}" class="text-xs font-semibold text-slate-800">
                                            {{ $aspect['name'] ?? 'Aspek Penilaian' }}
                                        </label>
                                        @if($isK3Aspect)
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-200 shrink-0">
                                                Wajib Lulus K3
                                            </span>
                                        @endif
                                    </div>
                                    <span class="text-[10px] font-semibold font-tabular px-1.5 py-0.5 rounded bg-white border border-slate-200 text-slate-600 shrink-0">
                                        Bobot {{ $aspect['weight'] ?? 0 }}%
                                    </span>
                                </div>

                                <select
                                    id="rubric_{{ $aid }}"
                                    name="rubric_scores[{{ $aid }}]"
                                    x-model.number="scores['{{ $aid }}']"
                                    class="w-full text-xs px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-600 cursor-pointer"
                                >
                                    <option value="4">4 — Sangat Kompeten (100%)</option>
                                    <option value="3">3 — Kompeten (85%)</option>
                                    <option value="2">2 — Cukup Kompeten (70%)</option>
                                    <option value="1">1 — Belum Kompeten (55%)</option>
                                </select>

                                @if(! empty($aspect['criteria']))
                                    <div class="text-[11px] text-slate-500 space-y-0.5 pt-0.5">
                                        <div x-show="scores['{{ $aid }}'] == 4"><strong>Kriteria 4:</strong> {{ $aspect['criteria']['score4'] ?? '—' }}</div>
                                        <div x-show="scores['{{ $aid }}'] == 3"><strong>Kriteria 3:</strong> {{ $aspect['criteria']['score3'] ?? '—' }}</div>
                                        <div x-show="scores['{{ $aid }}'] == 2"><strong>Kriteria 2:</strong> {{ $aspect['criteria']['score2'] ?? '—' }}</div>
                                        <div x-show="scores['{{ $aid }}'] == 1"><strong>Kriteria 1:</strong> {{ $aspect['criteria']['score1'] ?? '—' }}</div>
                                    </div>
                                @endif
                            </div>
                        @empty
                            <input type="hidden" name="rubric_scores[_default]" value="3">
                            <p class="text-xs text-slate-500 italic">Modul ini belum mendefinisikan aspek rubrik kustom; nilai default 80 akan digunakan.</p>
                        @endforelse

                        <div>
                            <label for="teacher_feedback" class="block text-xs font-semibold text-slate-700 mb-1">
                                Umpan Balik Guru Pembimbing
                            </label>
                            <textarea
                                id="teacher_feedback"
                                name="teacher_feedback"
                                rows="3"
                                placeholder="Tuliskan catatan apresiasi atau poin perbaikan untuk praktikan..."
                                class="w-full text-xs p-2.5 rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                            >{{ old('teacher_feedback', $report->teacher_feedback) }}</textarea>
                        </div>

                        @if($report->gradeHistory->isNotEmpty() || $report->status === 'graded')
                            <div>
                                <label for="adjustment_reason" class="block text-xs font-semibold text-slate-700 mb-1">
                                    Alasan Penyesuaian Nilai <span class="font-normal text-slate-400">(opsional)</span>
                                </label>
                                <input
                                    type="text"
                                    id="adjustment_reason"
                                    name="adjustment_reason"
                                    value="{{ old('adjustment_reason') }}"
                                    placeholder="Misal: Penilaian ulang setelah revisi LKS"
                                    class="w-full text-xs px-3 py-2 rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-600"
                                >
                            </div>
                        @endif

                        <button
                            type="submit"
                            class="w-full py-2.5 px-4 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                        >
                            {{ $report->status === 'graded' ? 'Perbarui Nilai Rubrik' : 'Simpan Nilai & Selesaikan Penilaian' }}
                        </button>
                    </form>
                </section>

                <!-- Request Revision Form -->
                <section class="p-5 rounded-2xl bg-white border border-rose-200/80 shadow-2xs space-y-3">
                    <div>
                        <h2 class="text-sm font-semibold text-slate-900 flex items-center gap-2">
                            <i data-lucide="rotate-ccw" class="w-4 h-4 text-rose-600"></i>
                            <span>Minta Revisi LKS</span>
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Membuka kembali status laporan menjadi <span class="font-semibold text-rose-700">Perlu Revisi</span> agar siswa dapat memperbaiki dan mengirim ulang jawaban.
                        </p>
                    </div>

                    <form method="POST" action="{{ route('reports.request-revision', $report->id) }}" class="space-y-3">
                        @csrf
                        <div>
                            <label for="instructions" class="block text-xs font-semibold text-slate-700 mb-1">
                                Instruksi Revisi untuk Siswa <span class="text-rose-600">*</span>
                            </label>
                            <textarea
                                id="instructions"
                                name="instructions"
                                rows="2"
                                required
                                placeholder="Jelaskan bagian LKS atau pengamatan yang perlu dilengkapi siswa..."
                                class="w-full text-xs p-2.5 rounded-lg border border-slate-300 bg-white text-slate-800 focus:outline-none focus:ring-2 focus:ring-rose-500"
                            >{{ old('instructions') }}</textarea>
                        </div>
                        <button
                            type="submit"
                            class="w-full py-2 px-4 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-semibold transition-colors cursor-pointer"
                        >
                            Kirim Permintaan Revisi
                        </button>
                    </form>
                </section>
            @else
                <!-- Student Grade & Feedback Summary -->
                <section class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div>
                            <h2 class="text-sm font-semibold text-slate-900">Hasil Penilaian &amp; Feedback</h2>
                            <p class="text-[11px] text-slate-500 mt-0.5">Evaluasi dari guru pembimbing (KKTP ≥ 75)</p>
                        </div>
                        @if($report->final_grade !== null)
                            <div class="text-right">
                                <div class="text-2xl font-bold {{ $report->k3_passed === false ? 'text-rose-700' : ((float) $report->final_grade >= 75 ? 'text-emerald-700' : 'text-amber-700') }} font-tabular">
                                    {{ number_format($report->final_grade, 1) }}<span class="text-xs text-slate-400 font-normal">/100</span>
                                </div>
                                @if($report->k3_passed === false)
                                    <span class="inline-block text-[10px] font-bold text-rose-700">Remedial K3</span>
                                @elseif($report->competency_status === 'competent')
                                    <span class="inline-block text-[10px] font-semibold text-emerald-700">Kompeten</span>
                                @elseif($report->competency_status === 'needs_guidance')
                                    <span class="inline-block text-[10px] font-semibold text-amber-700">Perlu Pendampingan</span>
                                @endif
                            </div>
                        @else
                            <span class="text-xs font-medium text-slate-400">Belum dinilai</span>
                        @endif
                    </div>

                    @if($report->status === 'draft' && $module)
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                            <div class="text-xs font-semibold text-slate-800">Draft LKS Tersimpan</div>
                            <p class="text-xs text-slate-600">Laporan Anda masih dalam status draft dan belum dikirimkan ke guru pembimbing.</p>
                            <a
                                href="{{ route('modules.show', ['id' => $module->id, 'tab' => 'lks']) }}"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold transition-colors"
                            >
                                <span>Lanjutkan Pengisian LKS</span>
                                <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                            </a>
                        </div>
                    @elseif($report->status === 'revision')
                        <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 space-y-2">
                            <div class="text-xs font-semibold text-rose-900 flex items-center gap-1.5">
                                <i data-lucide="alert-circle" class="w-4 h-4 text-rose-600"></i>
                                <span>Laporan Perlu Diperbaiki</span>
                            </div>
                            <p class="text-xs text-rose-800">
                                {{ $report->teacher_feedback ?: 'Silakan perbaiki jawaban LKS Anda sesuai arahan guru pembimbing.' }}
                            </p>
                            @if($module)
                                <a
                                    href="{{ route('modules.show', ['id' => $module->id, 'tab' => 'lks']) }}"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold transition-colors"
                                >
                                    <span>Perbaiki &amp; Kirim Ulang LKS</span>
                                    <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                                </a>
                            @endif
                        </div>
                    @elseif($report->teacher_feedback)
                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70 space-y-1">
                            <div class="text-[11px] font-semibold text-slate-700">Catatan Guru Pembimbing</div>
                            <p class="text-xs text-slate-700 whitespace-pre-line">{{ $report->teacher_feedback }}</p>
                        </div>
                    @endif

                    @if(! empty($rubricAspects) && ! empty($report->rubric_scores))
                        <div class="space-y-2">
                            <div class="text-xs font-semibold text-slate-800">Rincian Skor Rubrik</div>
                            @foreach($rubricAspects as $aspect)
                                @php
                                    $aid = $aspect['id'] ?? '';
                                    $isK3Aspect = $k3GateEnabled && (
                                        ($aspect['is_k3_gate'] ?? null) === true
                                        || (! array_key_exists('is_k3_gate', $aspect) && $aid === 'r1')
                                    );
                                    $scoreVal = $report->rubric_scores[$aid] ?? null;
                                    $scoreLabel = match ((int) $scoreVal) {
                                        4 => '4 — Sangat Kompeten',
                                        3 => '3 — Kompeten',
                                        2 => '2 — Cukup Kompeten',
                                        1 => '1 — Belum Kompeten',
                                        default => '—',
                                    };
                                @endphp
                                <div class="flex items-center justify-between gap-2 p-2.5 rounded-lg bg-slate-50 border border-slate-200/70 text-xs">
                                    <span class="text-slate-700 font-medium">
                                        {{ $aspect['name'] ?? 'Aspek' }} ({{ $aspect['weight'] ?? 0 }}%)
                                        @if($isK3Aspect)
                                            <span class="ml-1 text-[10px] font-semibold text-amber-800">[K3]</span>
                                        @endif
                                    </span>
                                    <span class="font-semibold text-slate-900 font-tabular shrink-0">{{ $scoreLabel }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </section>
            @endif

            <!-- Grade History Audit Trail -->
            <section class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs space-y-3">
                <h2 class="text-sm font-semibold text-slate-900 flex items-center gap-2">
                    <i data-lucide="shield-check" class="w-4 h-4 text-emerald-700"></i>
                    <span>Riwayat Penilaian ({{ $report->gradeHistory->count() }})</span>
                </h2>

                @if($report->gradeHistory->isEmpty())
                    <p class="text-xs text-slate-400 italic">Belum ada catatan penilaian untuk laporan ini.</p>
                @else
                    <div class="space-y-2.5">
                        @foreach($report->gradeHistory as $gh)
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/70 space-y-1 text-xs">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-semibold text-slate-800">
                                        {{ $gh->transition === 'initial_grade' ? 'Penilaian Awal' : 'Penilaian Revisi' }}
                                    </span>
                                    <span class="font-bold text-emerald-700 font-tabular">
                                        {{ number_format($gh->final_grade, 1) }}/100
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-500">
                                    Oleh {{ $gh->teacher?->name ?? 'Guru' }} ·
                                    <span class="font-tabular">
                                        {{ $gh->graded_at ? $gh->graded_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y, H:i') . ' WIB' : '—' }}
                                    </span>
                                </div>
                                @if($gh->adjustment_reason)
                                    <div class="text-[11px] text-slate-600">
                                        <span class="font-semibold">Alasan:</span> {{ $gh->adjustment_reason }}
                                    </div>
                                @endif
                                @if($gh->teacher_feedback)
                                    <div class="text-[11px] text-slate-600 italic">"{{ $gh->teacher_feedback }}"</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
