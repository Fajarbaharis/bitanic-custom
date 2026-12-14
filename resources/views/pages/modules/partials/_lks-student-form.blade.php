@php
    $schema = $module->worksheet_schema ?? [];
    $columns = $schema['columns'] ?? [];
    $minRows = (int) ($schema['min_rows'] ?? 0);
    $defaultRowsCount = max(1, (int) ($schema['default_rows'] ?? ($minRows > 0 ? $minRows : 3)));
    $supportsSnapshotPull = (bool) ($schema['supports_snapshot_pull'] ?? false);
    $snapshotMapping = $schema['snapshot_mapping'] ?? [];
    $hasCalculations = (bool) ($schema['has_calculations'] ?? false);
    $safetyList = $module->safety_checklist ?? [];

    $isLocked = $currentReport && $currentReport->status === 'graded';
    $isDraftStatus = $currentReport && $currentReport->status === 'draft';
    $isRevisionStatus = $currentReport && $currentReport->status === 'revision';
    $isSubmittedStatus = $currentReport && $currentReport->status === 'submitted';

    $isGroupMode = (bool) ($groupSubmissionContext['is_group_mode'] ?? false);
    $groupObj = $groupSubmissionContext['group'] ?? null;
    $canEditLks = (bool) ($groupSubmissionContext['can_edit_lks'] ?? true);
    $groupBlockReason = $groupSubmissionContext['block_reason'] ?? null;

    $checkedSafetyIndices = collect(old('safety_checked_items', $currentReport?->safety_checked_items['checked'] ?? []))
        ->map(fn ($v) => (int) $v)
        ->all();

    $existingLogRows = old('log_entries.rows', $currentReport?->log_entries['rows'] ?? []);
    if (empty($existingLogRows) && ! empty($columns)) {
        $blankRow = [];
        foreach ($columns as $col) {
            $blankRow[$col['key']] = '';
        }
        $existingLogRows = array_fill(0, $defaultRowsCount, $blankRow);
    }

    $existingCalcRows = old('log_entries.calculations', $currentReport?->log_entries['calculations'] ?? []);
    if (empty($existingCalcRows) && $hasCalculations) {
        $existingCalcRows = [
            ['parameter' => '', 'formula' => '', 'result' => ''],
            ['parameter' => '', 'formula' => '', 'result' => ''],
        ];
    }

    $conclusion = $currentReport?->conclusion_data ?? [];
    $mainFindingsValue = old('conclusion_data.main_findings', $conclusion['main_findings'] ?? ($currentReport?->observation_notes ?? ''));
    $limitationsValue = old('conclusion_data.limitations', $conclusion['limitations'] ?? '');
    $followUpValue = old('conclusion_data.follow_up', $conclusion['follow_up'] ?? '');

    $existingEvidencePhotos = $currentReport?->evidence_files['photos'] ?? [];
    $existingEvidenceLink = old('evidence_link', $currentReport?->evidence_files['link'] ?? '');
    $preselectedScheduleId = old('activity_schedule_id', $currentReport?->activity_schedule_id ?? ($studentKitInfo['active_schedule'] ?? null)?->id ?? $activeSchedules->first()?->id);
    $resolvedScheduleModel = $activeSchedules->firstWhere('id', $preselectedScheduleId) ?? ($studentKitInfo['active_schedule'] ?? null);
    $preselectedDeviceId = old('device_id', $currentReport?->device_id ?? ($studentKitInfo['device'] ?? null)?->id ?? $resolvedScheduleModel?->device_id);
    $resolvedDeviceModel = $devices->firstWhere('id', $preselectedDeviceId) ?? ($studentKitInfo['device'] ?? null);
@endphp

<div class="p-6 rounded-2xl bg-white border border-slate-200 shadow-sm space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <h3 class="text-sm font-bold text-slate-900">Form Pengisian Laporan Praktikum (LKS)</h3>
                <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold border {{ $isGroupMode ? 'bg-indigo-50 text-indigo-800 border-indigo-200' : 'bg-slate-100 text-slate-700 border-slate-200' }}">
                    Mode: {{ $isGroupMode ? 'Kelompok (Ketua)' : 'Individu' }}
                </span>
            </div>
            <p class="text-xs text-slate-500 mt-0.5">
                Lengkapi pemeriksaan K3 awal, log pengamatan terstruktur, analisis, serta kesimpulan berbasis data aktual.
            </p>
        </div>

        @if($currentReport)
            <div class="flex items-center gap-2 flex-wrap">
                @if(($currentReport->attempt_count ?? 0) > 0)
                    <span class="px-2 py-0.5 rounded text-[11px] font-tabular font-medium bg-slate-100 text-slate-700">
                        Percobaan ke-{{ $currentReport->attempt_count }}
                    </span>
                @endif
                @php
                    $statusBadgeClasses = match ($currentReport->status) {
                        'graded' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                        'submitted' => 'bg-amber-100 text-amber-800 border-amber-200',
                        'revision' => 'bg-rose-100 text-rose-800 border-rose-200',
                        default => 'bg-slate-100 text-slate-700 border-slate-200',
                    };
                    $statusLabel = match ($currentReport->status) {
                        'graded' => 'Selesai Dinilai',
                        'submitted' => 'Menunggu Review Guru',
                        'revision' => 'Perlu Revisi',
                        'draft' => 'Draft Tersimpan',
                        default => ucfirst($currentReport->status ?? 'Draft'),
                    };
                @endphp
                <span class="px-2.5 py-1 rounded-lg border text-xs font-semibold {{ $statusBadgeClasses }}">
                    {{ $statusLabel }}
                    @if($currentReport->final_grade !== null)
                        · Nilai: <span class="font-tabular">{{ number_format((float) $currentReport->final_grade, 1) }}</span>
                    @endif
                </span>
            </div>
        @endif
    </div>

    {{-- Group Mode Info Banner --}}
    @if($isGroupMode)
        <div class="p-4 rounded-xl border {{ $groupBlockReason && ! $isLocked ? 'bg-amber-50/70 border-amber-200' : 'bg-indigo-50/60 border-indigo-200' }} space-y-1.5">
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <div class="flex items-center gap-2 text-xs font-bold {{ $groupBlockReason && ! $isLocked ? 'text-amber-900' : 'text-indigo-950' }}">
                    <i data-lucide="users" class="w-4 h-4 shrink-0"></i>
                    <span>
                        @if($groupObj)
                            Kelompok: {{ $groupObj->name }}
                            @if($groupObj->leader)
                                · Ketua: {{ $groupObj->leader->name }}
                            @endif
                        @else
                            Mode Praktik Kelompok
                        @endif
                    </span>
                </div>
                @if($groupSubmissionContext['is_leader'] ?? false)
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                        Anda Ketua Kelompok (Akses Input Penuh)
                    </span>
                @endif
            </div>
            @if($groupBlockReason)
                <p class="text-xs text-amber-900 leading-relaxed">{{ $groupBlockReason }}</p>
            @endif
        </div>
    @endif

    {{-- Graded Lock / K3 / KKTP Status Banner --}}
    @if($isLocked)
        <div class="p-4 rounded-xl border {{ $currentReport->k3_passed === false ? 'border-rose-200 bg-rose-50/60' : 'border-emerald-200 bg-emerald-50/60' }} space-y-2">
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <div class="flex items-center gap-2 font-bold text-xs {{ $currentReport->k3_passed === false ? 'text-rose-900' : 'text-emerald-900' }}">
                    <i data-lucide="shield-check" class="w-4 h-4 shrink-0"></i>
                    <span>Laporan Terkunci — Penilaian Selesai</span>
                </div>
                <div class="flex items-center gap-1.5">
                    @if($currentReport->k3_passed === false)
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-300">
                            K3 Belum Lulus (Wajib Remedial)
                        </span>
                    @elseif($currentReport->competency_status === 'competent')
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">
                            Tuntas KKTP (Kompeten)
                        </span>
                    @elseif($currentReport->competency_status === 'needs_guidance')
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">
                            Di Bawah KKTP (Perlu Pendampingan)
                        </span>
                    @endif
                </div>
            </div>
            <p class="text-xs {{ $currentReport->k3_passed === false ? 'text-rose-800' : 'text-emerald-800' }}">
                Laporan ini telah dinilai dengan nilai akhir <strong class="font-tabular">{{ number_format((float) $currentReport->final_grade, 1) }}/100</strong> dan terkunci demi integritas akademik.
            </p>
            @if($currentReport->teacher_feedback)
                <div class="pt-2 border-t border-slate-200/70 text-xs text-slate-800">
                    <span class="font-bold">Umpan Balik Guru:</span> {{ $currentReport->teacher_feedback }}
                </div>
            @endif
        </div>
    @elseif($isRevisionStatus)
        <div class="p-4 rounded-xl border border-rose-200 bg-rose-50/70 space-y-1.5">
            <div class="flex items-center gap-2 text-xs font-bold text-rose-900">
                <i data-lucide="rotate-ccw" class="w-4 h-4 text-rose-600"></i>
                <span>Instruksi Revisi dari Guru Pembimbing</span>
            </div>
            <p class="text-xs text-rose-800 whitespace-pre-line">{{ $currentReport->teacher_feedback ?: 'Silakan lengkapi kembali bagian pengamatan/analisis dan kirim ulang laporan.' }}</p>
        </div>
    @elseif($isDraftStatus)
        <div class="p-3.5 rounded-xl border border-amber-200 bg-amber-50/70 text-xs text-amber-900 flex items-center gap-2">
            <i data-lucide="save" class="w-4 h-4 text-amber-600 shrink-0"></i>
            <span>Laporan ini masih tersimpan sebagai <strong>Draft</strong> dan belum masuk ke daftar review guru. Jangan lupa klik <strong>Kumpulkan Laporan</strong> setelah selesai.</span>
        </div>
    @endif

    {{-- Telemetry Snapshot Card --}}
    @if($currentReport && ! empty($currentReport->telemetry_snapshot))
        @include('pages.modules.partials._telemetry-snapshot-card', ['report' => $currentReport])
    @endif

    @if(empty($canStudentSubmitLks))
        <div class="p-6 rounded-2xl bg-slate-50 border border-slate-200 text-center space-y-2.5">
            <div class="w-11 h-11 rounded-2xl bg-white border border-slate-200 text-slate-400 flex items-center justify-center mx-auto shadow-2xs">
                <i data-lucide="lock" class="w-5 h-5"></i>
            </div>
            <h4 class="text-sm font-bold text-slate-900">Pengisian Laporan Belum Dibuka</h4>
            <p class="text-xs text-slate-500 max-w-md mx-auto leading-relaxed">
                Modul praktikum ini belum dijadwalkan untuk kelas atau kelompok Anda. Pengisian LKS otomatis terbuka setelah modul dijadwalkan oleh Guru atau Admin Sekolah.
            </p>
        </div>
    @else
        <form
            method="POST"
            action="{{ route('modules.submit-lks', $module->id) }}"
            enctype="multipart/form-data"
            x-data="lksWorksheetForm()"
            class="space-y-6"
        >
            @csrf
            <input type="hidden" name="submission_intent" x-model="submitIntent">
            @if(! empty($safetyList))
                <input type="hidden" name="enforce_safety_checklist" value="1">
            @endif

            {{-- 1. Checklist Keselamatan Kerja (K3) & Pemeriksaan Awal --}}
            @if(! empty($safetyList))
                <div class="p-4 rounded-xl bg-amber-50/50 border border-amber-200/80 space-y-3">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <div class="flex items-center gap-2">
                            <i data-lucide="shield-alert" class="w-4 h-4 text-amber-700"></i>
                            <span class="text-xs font-bold text-slate-900">Bagian D — Pemeriksaan Awal &amp; K3 (Wajib Lulus)</span>
                        </div>
                        <span class="text-[11px] font-semibold font-tabular text-amber-800">
                            <span x-text="safetyCheckedCount"></span>/{{ count($safetyList) }} diperiksa
                        </span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach($safetyList as $idx => $item)
                            <label class="flex items-start gap-2.5 p-2.5 rounded-lg bg-white border border-amber-200/70 text-xs text-slate-700 {{ $canEditLks ? 'cursor-pointer hover:border-emerald-400' : 'opacity-75 cursor-not-allowed' }}">
                                <input
                                    type="checkbox"
                                    name="safety_checked_items[]"
                                    value="{{ $idx }}"
                                    @checked(in_array($idx, $checkedSafetyIndices, true))
                                    @change="recountSafety()"
                                    {{ ! $canEditLks ? 'disabled' : '' }}
                                    class="mt-0.5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-600"
                                >
                                <span class="leading-snug">{{ $item }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- 2. Integrasi Sesi Praktikum & Trainer Kit IoT --}}
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/90 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <i data-lucide="radio" class="w-4 h-4 text-emerald-600"></i>
                        <span class="text-xs font-bold text-slate-900">Alokasi Sesi Praktikum &amp; Trainer Kit IoT</span>
                    </div>

                    @if(isset($studentKitInfo))
                        @if($studentKitInfo['device'])
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                <span>Terhubung: {{ $studentKitInfo['device']->code }} ({{ $studentKitInfo['source'] === 'schedule' ? 'Jadwal Aktif' : 'Alokasi Kelompok/Profil' }})</span>
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-amber-50 text-amber-800 border border-amber-200">
                                <i data-lucide="alert-circle" class="w-3 h-3"></i>
                                <span>Belum ada alokasi unit Kit/Jadwal aktif</span>
                            </span>
                        @endif
                    @endif
                </div>

                @if(auth()->user()?->isSiswa())
                    <input type="hidden" name="activity_schedule_id" value="{{ $preselectedScheduleId }}">
                    <input type="hidden" name="device_id" value="{{ $preselectedDeviceId }}">

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="p-3 rounded-lg border border-slate-200 bg-white">
                            <div class="text-[11px] font-semibold text-slate-500">Sesi Jadwal Praktikum</div>
                            @if($resolvedScheduleModel)
                                <div class="text-xs font-bold text-slate-900 mt-1">
                                    {{ $resolvedScheduleModel->activity_date?->format('d/m/Y') }} • {{ substr((string) $resolvedScheduleModel->start_time, 0, 5) }}–{{ substr((string) $resolvedScheduleModel->end_time, 0, 5) }} WIB
                                </div>
                                <div class="text-[11px] text-slate-600 mt-0.5">
                                    {{ $resolvedScheduleModel->classroom?->name ?? 'Kelas Terjadwal' }}
                                </div>
                            @else
                                <div class="text-xs text-slate-500 mt-1">Terhubung otomatis sesuai jadwal praktikum kelas Anda.</div>
                            @endif
                        </div>

                        <div class="p-3 rounded-lg border border-slate-200 bg-white">
                            <div class="text-[11px] font-semibold text-slate-500">Unit Trainer Kit IoT (7-in-1 Sensor)</div>
                            @if($resolvedDeviceModel)
                                <div class="flex items-center gap-2 mt-1">
                                    <span class="text-xs font-bold text-slate-900 font-mono">{{ $resolvedDeviceModel->code }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ $resolvedDeviceModel->is_online ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200' }}">
                                        {{ $resolvedDeviceModel->is_online ? 'Online' : 'Offline' }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-600 mt-0.5">{{ $resolvedDeviceModel->name }}</div>
                            @else
                                <div class="text-xs text-amber-700 mt-1">Unit Trainer Kit belum dialokasikan pada jadwal/kelompok ini.</div>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="activity_schedule_id" class="block text-[11px] font-semibold text-slate-700 mb-1">
                                Sesi Jadwal Praktikum
                            </label>
                            <select
                                name="activity_schedule_id"
                                id="activity_schedule_id"
                                {{ ! $canEditLks ? 'disabled' : '' }}
                                class="w-full text-xs p-2.5 rounded-lg border border-slate-200 bg-white text-slate-800 focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 outline-none {{ ! $canEditLks ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : '' }}"
                            >
                                <option value="">-- Hubungkan Jadwal Praktikum (Opsional) --</option>
                                @foreach($activeSchedules as $sch)
                                    <option value="{{ $sch->id }}" {{ (string) $preselectedScheduleId === (string) $sch->id ? 'selected' : '' }}>
                                        {{ $sch->activity_date?->format('d/m/Y') }} • {{ $sch->classroom?->name ?? 'Semua Kelas' }} • {{ substr($sch->start_time, 0, 5) }}-{{ substr($sch->end_time, 0, 5) }} ({{ $sch->device?->code ?? 'Tanpa Kit' }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="device_id" class="block text-[11px] font-semibold text-slate-700 mb-1">
                                Unit Trainer Kit IoT (7-in-1 Sensor)
                            </label>
                            <select
                                name="device_id"
                                id="device_id"
                                x-model="selectedDeviceId"
                                {{ ! $canEditLks ? 'disabled' : '' }}
                                class="w-full text-xs p-2.5 rounded-lg border border-slate-200 bg-white text-slate-800 focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 outline-none {{ ! $canEditLks ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : '' }}"
                            >
                                <option value="">-- Pilih Stasiun IoT Telemetri (Opsional) --</option>
                                @foreach($devices as $dev)
                                    <option value="{{ $dev->id }}" {{ (string) $preselectedDeviceId === (string) $dev->id ? 'selected' : '' }}>
                                        {{ $dev->code }} — {{ $dev->name }} ({{ $dev->is_online ? 'Online' : 'Offline' }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                @endif
            </div>

            {{-- 3. Bagian F — Log Hasil Praktikum (Tabel Terstruktur) --}}
            @if(! empty($columns))
                <div class="p-4 rounded-xl bg-white border border-slate-200 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <h4 class="text-xs font-bold text-slate-900">{{ $schema['log_title'] ?? 'Bagian F — Log Hasil Praktikum' }}</h4>
                            @if(! empty($schema['log_hint']))
                                <p class="text-[11px] text-slate-500 mt-0.5">{{ $schema['log_hint'] }}</p>
                            @endif
                        </div>

                        @if($canEditLks)
                            <div class="flex items-center gap-2 shrink-0 flex-wrap">
                                @if($supportsSnapshotPull)
                                    <button
                                        type="button"
                                        @click="pullTelemetryRow()"
                                        :disabled="pullingTelemetry"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-[11px] font-semibold transition-colors cursor-pointer disabled:opacity-50"
                                    >
                                        <i data-lucide="download-cloud" class="w-3.5 h-3.5"></i>
                                        <span x-text="pullingTelemetry ? 'Mengambil Data...' : 'Tarik Data Sensor Kit'"></span>
                                    </button>
                                @endif
                                <button
                                    type="button"
                                    @click="addLogRow()"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold transition-colors cursor-pointer"
                                >
                                    <span>+ Tambah Baris</span>
                                </button>
                            </div>
                        @endif
                    </div>

                    <div x-show="telemetryNotice" x-cloak class="p-2.5 rounded-lg text-[11px] border" :class="telemetryNoticeOk ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-amber-50 border-amber-200 text-amber-800'" x-text="telemetryNotice"></div>

                    <div class="overflow-x-auto border border-slate-200 rounded-xl">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 text-slate-600 text-[11px] border-b border-slate-200">
                                <tr>
                                    <th class="py-2 px-2.5 w-8 text-center font-tabular">#</th>
                                    @foreach($columns as $col)
                                        <th class="py-2 px-2.5 font-semibold whitespace-nowrap">{{ $col['label'] }}</th>
                                    @endforeach
                                    @if($canEditLks)
                                        <th class="py-2 px-2 w-9 text-center"></th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="(row, rIdx) in logRows" :key="rIdx">
                                    <tr class="hover:bg-slate-50/50">
                                        <td class="py-2 px-2 text-center text-[11px] font-tabular text-slate-400" x-text="rIdx + 1"></td>
                                        @foreach($columns as $col)
                                            <td class="py-1.5 px-2 min-w-[110px]">
                                                @if(($col['type'] ?? 'text') === 'select' && ! empty($col['options']))
                                                    <select
                                                        :name="'log_entries[rows][' + rIdx + '][{{ $col['key'] }}]'"
                                                        x-model="row['{{ $col['key'] }}']"
                                                        {{ ! $canEditLks ? 'disabled' : '' }}
                                                        class="w-full text-xs px-2 py-1.5 rounded-lg border border-slate-200 bg-white focus:border-emerald-600 outline-none"
                                                    >
                                                        <option value="">-- Pilih --</option>
                                                        @foreach($col['options'] as $opt)
                                                            <option value="{{ $opt }}">{{ $opt }}</option>
                                                        @endforeach
                                                    </select>
                                                @else
                                                    <input
                                                        type="text"
                                                        :name="'log_entries[rows][' + rIdx + '][{{ $col['key'] }}]'"
                                                        x-model="row['{{ $col['key'] }}']"
                                                        placeholder="{{ $col['placeholder'] ?? '' }}"
                                                        {{ ! $canEditLks ? 'readonly' : '' }}
                                                        class="w-full text-xs px-2.5 py-1.5 rounded-lg border border-slate-200 {{ ($col['type'] ?? 'text') === 'number' ? 'font-tabular' : '' }} {{ ! $canEditLks ? 'bg-slate-50 text-slate-600' : 'bg-white focus:border-emerald-600' }} outline-none"
                                                    >
                                                @endif
                                            </td>
                                        @endforeach
                                        @if($canEditLks)
                                            <td class="py-1.5 px-1.5 text-center">
                                                <button
                                                    type="button"
                                                    @click="removeLogRow(rIdx)"
                                                    x-show="logRows.length > 1"
                                                    title="Hapus baris"
                                                    class="p-1 rounded text-slate-400 hover:text-rose-600 hover:bg-rose-50 cursor-pointer"
                                                >
                                                    <i data-lucide="x" class="w-3.5 h-3.5"></i>
                                                </button>
                                            </td>
                                        @endif
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    @if($minRows > 0)
                        <p class="text-[11px] text-slate-400 font-tabular">Target minimal pencatatan modul ini: {{ $minRows }} baris data.</p>
                    @endif
                </div>
            @endif

            {{-- 4. Bagian H — Perhitungan / Ringkasan Tindakan (Opsional per Modul) --}}
            @if($hasCalculations)
                <div class="p-4 rounded-xl bg-white border border-slate-200 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h4 class="text-xs font-bold text-slate-900">Bagian H — Perhitungan &amp; Ringkasan Tindakan</h4>
                            <p class="text-[11px] text-slate-500 mt-0.5">{{ $schema['calculation_hint'] ?? 'Tuliskan parameter hitung, rumus/substitusi, serta hasil beserta satuannya.' }}</p>
                        </div>
                        @if($canEditLks)
                            <button
                                type="button"
                                @click="addCalcRow()"
                                class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold cursor-pointer shrink-0"
                            >
                                + Tambah Hitungan
                            </button>
                        @endif
                    </div>

                    <div class="space-y-2">
                        <template x-for="(c, cIdx) in calcRows" :key="cIdx">
                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center p-2.5 rounded-lg bg-slate-50 border border-slate-200/70">
                                <div class="sm:col-span-3">
                                    <input
                                        type="text"
                                        :name="'log_entries[calculations][' + cIdx + '][parameter]'"
                                        x-model="c.parameter"
                                        placeholder="Parameter (mis. ETc)"
                                        {{ ! $canEditLks ? 'readonly' : '' }}
                                        class="w-full text-xs px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white outline-none focus:border-emerald-600"
                                    >
                                </div>
                                <div class="sm:col-span-5">
                                    <input
                                        type="text"
                                        :name="'log_entries[calculations][' + cIdx + '][formula]'"
                                        x-model="c.formula"
                                        placeholder="Rumus / substitusi (mis. 0.8 × 4 mm/hari)"
                                        {{ ! $canEditLks ? 'readonly' : '' }}
                                        class="w-full text-xs px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white font-mono outline-none focus:border-emerald-600"
                                    >
                                </div>
                                <div class="sm:col-span-3">
                                    <input
                                        type="text"
                                        :name="'log_entries[calculations][' + cIdx + '][result]'"
                                        x-model="c.result"
                                        placeholder="Hasil + satuan (3.2 mm/hari)"
                                        {{ ! $canEditLks ? 'readonly' : '' }}
                                        class="w-full text-xs px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white font-tabular font-semibold outline-none focus:border-emerald-600"
                                    >
                                </div>
                                @if($canEditLks)
                                    <div class="sm:col-span-1 text-right">
                                        <button
                                            type="button"
                                            @click="removeCalcRow(cIdx)"
                                            x-show="calcRows.length > 1"
                                            class="p-1 text-slate-400 hover:text-rose-600 cursor-pointer"
                                            title="Hapus baris hitung"
                                        >
                                            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </template>
                    </div>
                </div>
            @endif

            {{-- 5. Bagian G — Pertanyaan Analisis & Interpretasi --}}
            <div class="space-y-4">
                <h4 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Bagian G — Pertanyaan Analisis &amp; Interpretasi</h4>
                @forelse($module->lks_questions ?? [] as $q)
                    @php
                        $savedAns = $currentReport->lks_answers[$q['id']] ?? '';
                    @endphp
                    <div class="space-y-1.5">
                        <label class="block text-xs font-bold text-slate-800">
                            {{ $loop->iteration }}. {{ $q['question'] }}
                        </label>
                        <textarea
                            name="lks_answers[{{ $q['id'] }}]"
                            rows="3"
                            {{ ! $canEditLks ? 'disabled' : '' }}
                            class="w-full text-xs p-3 rounded-lg border border-slate-300 focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 outline-none transition-all placeholder:text-slate-400 {{ ! $canEditLks ? 'bg-slate-100 text-slate-600 cursor-not-allowed' : 'bg-white' }}"
                            placeholder="Tuliskan jawaban analisis berbasis data pengamatan..."
                        >{{ old('lks_answers.'.$q['id'], $savedAns) }}</textarea>
                    </div>
                @empty
                    <div class="space-y-1.5">
                        <label class="block text-xs font-bold text-slate-800">
                            Ringkasan Analisis &amp; Interpretasi Hasil Praktikum
                        </label>
                        <textarea
                            name="lks_answers[catatan_analisis]"
                            rows="3"
                            {{ ! $canEditLks ? 'disabled' : '' }}
                            class="w-full text-xs p-3 rounded-lg border border-slate-300 focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 outline-none transition-all placeholder:text-slate-400 {{ ! $canEditLks ? 'bg-slate-100 text-slate-600 cursor-not-allowed' : 'bg-white' }}"
                            placeholder="Tuliskan interpretasi data pengamatan atau hasil pengujian modul ini..."
                        >{{ old('lks_answers.catatan_analisis', $currentReport->lks_answers['catatan_analisis'] ?? '') }}</textarea>
                    </div>
                @endforelse
            </div>

            {{-- 6. Bagian I — Kesimpulan, Kualitas Data & Keterbatasan --}}
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
                <h4 class="text-xs font-bold text-slate-900">Bagian I — Kesimpulan, Kualitas Data &amp; Keterbatasan</h4>
                <div class="space-y-3">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 mb-1">1. Hasil Utama / Temuan Praktikum</label>
                        <textarea
                            name="conclusion_data[main_findings]"
                            rows="2"
                            {{ ! $canEditLks ? 'disabled' : '' }}
                            class="w-full text-xs p-2.5 rounded-lg border border-slate-300 bg-white focus:border-emerald-600 outline-none {{ ! $canEditLks ? 'bg-slate-100 text-slate-600' : '' }}"
                            placeholder="Ringkasan hasil utama yang diperoleh dari pengamatan..."
                        >{{ $mainFindingsValue }}</textarea>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-1">2. Keterbatasan (Sensor, Sampel, Waktu, Simulasi)</label>
                            <textarea
                                name="conclusion_data[limitations]"
                                rows="2"
                                {{ ! $canEditLks ? 'disabled' : '' }}
                                class="w-full text-xs p-2.5 rounded-lg border border-slate-300 bg-white focus:border-emerald-600 outline-none {{ ! $canEditLks ? 'bg-slate-100 text-slate-600' : '' }}"
                                placeholder="Misal: memakai mode simulasi, probe perlu dikalibrasi ulang, atau keterbatasan jumlah sampel..."
                            >{{ $limitationsValue }}</textarea>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-1">3. Rencana Perbaikan / Tindak Lanjut</label>
                            <textarea
                                name="conclusion_data[follow_up]"
                                rows="2"
                                {{ ! $canEditLks ? 'disabled' : '' }}
                                class="w-full text-xs p-2.5 rounded-lg border border-slate-300 bg-white focus:border-emerald-600 outline-none {{ ! $canEditLks ? 'bg-slate-100 text-slate-600' : '' }}"
                                placeholder="Langkah perbaikan pada praktik berikutnya..."
                            >{{ $followUpValue }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 7. Bagian J — Bukti & Lampiran Pendukung --}}
            <div class="p-4 rounded-xl bg-white border border-slate-200 space-y-3">
                <div>
                    <h4 class="text-xs font-bold text-slate-900">Bagian J — Bukti Dokumentasi &amp; Lampiran</h4>
                    <p class="text-[11px] text-slate-500 mt-0.5">{{ $schema['evidence_prompt'] ?? 'Unggah foto dokumentasi praktikum (maks. 2 foto, JPG/PNG/WEBP ≤ 3 MB) atau tautan dokumen/presentasi.' }}</p>
                </div>

                @if(! empty($existingEvidencePhotos))
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        @foreach($existingEvidencePhotos as $photoPath)
                            <div class="p-2 rounded-lg border border-slate-200 bg-slate-50 flex items-center justify-between gap-2">
                                <a href="{{ asset('storage/' . $photoPath) }}" target="_blank" class="flex items-center gap-2 min-w-0 text-xs text-emerald-700 hover:underline font-medium">
                                    <img src="{{ asset('storage/' . $photoPath) }}" alt="Bukti Foto" class="w-10 h-10 object-cover rounded border border-slate-200 shrink-0">
                                    <span class="truncate">{{ basename($photoPath) }}</span>
                                </a>
                                @if($canEditLks)
                                    <label class="inline-flex items-center gap-1 text-[11px] text-rose-600 shrink-0 cursor-pointer">
                                        <input type="checkbox" name="remove_evidence_photos[]" value="{{ $photoPath }}" class="rounded border-slate-300 text-rose-600">
                                        <span>Hapus</span>
                                    </label>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                @if($canEditLks)
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-1">Unggah Foto Bukti (Opsional, maks. 2 file)</label>
                            <input
                                type="file"
                                name="evidence_photos[]"
                                accept="image/jpeg,image/png,image/webp"
                                multiple
                                class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 border border-slate-200 rounded-lg p-1.5"
                            >
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 mb-1">Tautan Bukti / Slide / Folder (Opsional)</label>
                            <input
                                type="url"
                                name="evidence_link"
                                value="{{ $existingEvidenceLink }}"
                                placeholder="https://drive.google.com/..."
                                class="w-full text-xs px-3 py-2 rounded-lg border border-slate-300 bg-white focus:border-emerald-600 outline-none"
                            >
                        </div>
                    </div>
                @elseif($existingEvidenceLink)
                    <div class="text-xs">
                        <span class="font-semibold text-slate-700">Tautan Bukti:</span>
                        <a href="{{ $existingEvidenceLink }}" target="_blank" rel="noopener noreferrer" class="text-emerald-700 hover:underline break-all">{{ $existingEvidenceLink }}</a>
                    </div>
                @endif
            </div>

            @if($currentReport && $currentReport->status === 'revision' && $canEditLks)
                <div class="space-y-1.5">
                    <label class="block text-xs font-bold text-slate-800">Catatan Perbaikan dari Anda (Opsional)</label>
                    <textarea
                        name="revision_notes"
                        rows="2"
                        class="w-full text-xs p-2.5 rounded-lg border border-slate-300 bg-white focus:border-emerald-600 outline-none"
                        placeholder="Jelaskan perubahan yang sudah Anda perbaiki sesuai instruksi guru..."
                    >{{ old('revision_notes', $currentReport->revision_notes ?? '') }}</textarea>
                </div>
            @endif

            @if($canEditLks)
                <div class="pt-3 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <p class="text-[11px] text-slate-400">
                        * Snapshot telemetri 7-in-1 saat klik <strong>Kumpulkan Laporan</strong> otomatis dikunci sebagai bukti autentik.
                    </p>
                    <div class="flex items-center gap-2 shrink-0 justify-end">
                        @if(! $isSubmittedStatus)
                            <button
                                type="submit"
                                formnovalidate
                                @click="submitIntent = 'draft'"
                                class="px-4 py-2.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors inline-flex items-center gap-1.5 cursor-pointer"
                            >
                                <i data-lucide="save" class="w-3.5 h-3.5"></i>
                                <span>Simpan Draft</span>
                            </button>
                        @endif
                        <button
                            type="submit"
                            @click="submitIntent = 'submit'"
                            class="px-5 py-2.5 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-bold shadow-sm transition-colors inline-flex items-center gap-2 cursor-pointer"
                        >
                            <i data-lucide="send" class="w-3.5 h-3.5"></i>
                            <span>{{ $isRevisionStatus ? 'Kumpulkan Revisi Laporan' : 'Kumpulkan Laporan Praktikum' }}</span>
                        </button>
                    </div>
                </div>
            @endif
        </form>
    @endif
</div>

@if(! empty($canStudentSubmitLks))
<script>
function lksWorksheetForm() {
    return {
        submitIntent: 'submit',
        selectedDeviceId: @js((string) ($preselectedDeviceId ?? '')),
        safetyCheckedCount: {{ count($checkedSafetyIndices) }},
        logRows: @json($existingLogRows),
        calcRows: @json($existingCalcRows),
        columnKeys: @json(collect($columns)->pluck('key')->values()),
        snapshotMapping: @json($snapshotMapping),
        pullingTelemetry: false,
        telemetryNotice: '',
        telemetryNoticeOk: true,

        recountSafety() {
            const boxes = this.$root.querySelectorAll('input[name="safety_checked_items[]"]:checked');
            this.safetyCheckedCount = boxes.length;
        },
        addLogRow() {
            const row = {};
            this.columnKeys.forEach((k) => { row[k] = ''; });
            this.logRows.push(row);
        },
        removeLogRow(idx) {
            if (this.logRows.length > 1) {
                this.logRows.splice(idx, 1);
            }
        },
        addCalcRow() {
            this.calcRows.push({ parameter: '', formula: '', result: '' });
        },
        removeCalcRow(idx) {
            if (this.calcRows.length > 1) {
                this.calcRows.splice(idx, 1);
            }
        },
        async pullTelemetryRow() {
            this.pullingTelemetry = true;
            this.telemetryNotice = '';
            try {
                const url = new URL(@js(route('iot.live')), window.location.origin);
                if (this.selectedDeviceId) {
                    url.searchParams.set('device_id', this.selectedDeviceId);
                }
                const resp = await fetch(url.toString(), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const payload = await resp.json();
                if (!resp.ok || payload.blocked_by_schedule) {
                    this.telemetryNoticeOk = false;
                    this.telemetryNotice = payload.message || 'Penarikan data otomatis hanya tersedia saat jadwal praktikum sedang berlangsung. Anda tetap dapat mencatat pembacaan panel secara manual.';
                    return;
                }
                if (!payload.has_device || !payload.has_telemetry) {
                    this.telemetryNoticeOk = false;
                    this.telemetryNotice = 'Belum ada transmisi data telemetri dari Trainer Kit Anda. Catat pembacaan panel secara manual atau tulis NA bila tidak tersedia.';
                    return;
                }

                const t = payload.telemetry || {};
                const formatSummary = `N:${t.nitrogen ?? 'NA'} P:${t.phosphorus ?? 'NA'} K:${t.potassium ?? 'NA'} pH:${t.ph ?? 'NA'} EC:${t.ec ?? 'NA'} T:${t.temperature ?? 'NA'} M:${t.humidity ?? 'NA'}`;
                const lookup = {
                    nitrogen: t.nitrogen ?? 'NA',
                    phosphorus: t.phosphorus ?? 'NA',
                    potassium: t.potassium ?? 'NA',
                    ph: t.ph ?? 'NA',
                    ec: t.ec ?? 'NA',
                    temperature: t.temperature ?? 'NA',
                    humidity: t.humidity ?? 'NA',
                    recorded_at_short: payload.recorded_at_short || '—',
                    provenance_label: payload.provenance_label || 'Sensor',
                    device_summary: payload.device_code || ('Kit #' + (payload.device_id || '')),
                    web_panel: 'Web & Panel',
                    metrics_summary: formatSummary,
                };

                const targetRowIdx = this.logRows.findIndex((r) =>
                    Object.values(r).every((val) => String(val ?? '').trim() === '')
                );
                const row = targetRowIdx >= 0 ? this.logRows[targetRowIdx] : (() => {
                    const fresh = {};
                    this.columnKeys.forEach((k) => { fresh[k] = ''; });
                    this.logRows.push(fresh);
                    return fresh;
                })();

                for (const [colKey, sourceKey] of Object.entries(this.snapshotMapping)) {
                    if (Object.prototype.hasOwnProperty.call(lookup, sourceKey)) {
                        row[colKey] = String(lookup[sourceKey]);
                    }
                }

                this.telemetryNoticeOk = true;
                this.telemetryNotice = `Data sensor (${payload.provenance_label || 'Sensor'} · ${payload.recorded_at_short || ''}) berhasil dimasukkan ke tabel log.`;
            } catch (err) {
                this.telemetryNoticeOk = false;
                this.telemetryNotice = 'Gagal terhubung ke layanan telemetri. Silakan catat angka dari panel secara manual.';
            } finally {
                this.pullingTelemetry = false;
            }
        },
    };
}
</script>
@endif
