@php
    $isSuperuser = Auth::user()->isSuperuser();
    $isEditMode = (bool) ($isEdit ?? false);
    $mod = $module ?? null;

    // Determine initial tab (jump to first tab containing server-side validation errors)
    $identityErrorKeys = ['title', 'subtitle', 'meeting_number', 'duration_minutes', 'activity_mode', 'submission_mode', 'k3_gate_enabled', 'badge', 'school_id', 'is_global', 'pdf_file'];
    $curriculumErrorKeys = ['capaian_pembelajaran', 'tujuan_pembelajaran', 'alat_bahan', 'safety_checklist', 'theory_summary'];
    $technicalErrorKeys = ['wiring_pinout', 'steps'];
    $evaluationErrorKeys = ['rubric', 'lks_questions', 'teacher_guide'];

    $errorKeys = isset($errors) ? $errors->keys() : [];
    $hasTabError = [
        'identity' => collect($errorKeys)->contains(fn ($k) => collect($identityErrorKeys)->contains(fn ($p) => $k === $p || str_starts_with($k, $p . '.'))),
        'curriculum' => collect($errorKeys)->contains(fn ($k) => collect($curriculumErrorKeys)->contains(fn ($p) => $k === $p || str_starts_with($k, $p . '.'))),
        'technical' => collect($errorKeys)->contains(fn ($k) => collect($technicalErrorKeys)->contains(fn ($p) => $k === $p || str_starts_with($k, $p . '.'))),
        'evaluation' => collect($errorKeys)->contains(fn ($k) => collect($evaluationErrorKeys)->contains(fn ($p) => $k === $p || str_starts_with($k, $p . '.'))),
    ];

    $initialTab = 'identity';
    foreach (['identity', 'curriculum', 'technical', 'evaluation'] as $tabKey) {
        if ($hasTabError[$tabKey]) {
            $initialTab = $tabKey;
            break;
        }
    }

    // Initial field values (blank on create for both National and School Custom modes)
    $defaultIsGlobal = $isEditMode ? (bool) $mod->is_global : $isSuperuser;
    $resolvedIsGlobal = filter_var(old('is_global', $defaultIsGlobal ? '1' : '0'), FILTER_VALIDATE_BOOLEAN);
    $resolvedSchoolId = (string) old('school_id', $isEditMode ? ($mod->school_id ?? '') : '');
    $resolvedDuration = old('duration_minutes', $isEditMode ? $mod->duration_minutes : '');
    $resolvedActivityMode = old('activity_mode', $isEditMode ? ($mod->activity_mode ?? '') : '');
    $resolvedSubmissionMode = old('submission_mode', $isEditMode ? ($mod->submission_mode ?? 'individual') : 'individual');
    if (! in_array($resolvedSubmissionMode, ['individual', 'group'], true)) {
        $resolvedSubmissionMode = 'individual';
    }
    $resolvedK3GateEnabled = filter_var(old('k3_gate_enabled', $isEditMode ? ($mod->usesK3Gate() ? '1' : '0') : '1'), FILTER_VALIDATE_BOOLEAN);

    $existingGuide = $isEditMode ? ($mod->teacher_guide ?? []) : [];
    $prepChecklistSeed = old('teacher_guide.prep_checklist', ! empty($existingGuide['prep_checklist']) ? $existingGuide['prep_checklist'] : ['']);
    $targetNotesSeed = (string) old('teacher_guide.target_notes', $existingGuide['target_notes'] ?? '');
    $answerKeysSeed = (array) old('teacher_guide.answer_keys', $existingGuide['answer_keys'] ?? []);

    $blankWiring = [['pin' => '', 'port' => '', 'component' => '', 'functionDesc' => '']];
    $blankSteps = [['stepNumber' => 1, 'title' => '', 'instruction' => '']];
    $blankRubric = [[
        'id' => 'r1',
        'name' => '',
        'weight' => '',
        'is_k3_gate' => true,
        'criteria' => ['score4' => '', 'score3' => '', 'score2' => '', 'score1' => ''],
    ]];
    $blankQuestions = [['id' => 'q1', 'question' => '']];

    $defaultTujuan = $isEditMode ? ($mod->tujuan_pembelajaran ?: ['']) : [''];
    $defaultAlat = $isEditMode ? ($mod->alat_bahan ?: ['']) : [''];
    $defaultSafety = $isEditMode ? ($mod->safety_checklist ?: ['']) : [''];
    $defaultWiring = $isEditMode ? ($mod->wiring_pinout ?: $blankWiring) : $blankWiring;
    $defaultSteps = $isEditMode ? ($mod->steps ?: $blankSteps) : $blankSteps;
    $defaultRubric = $isEditMode ? ($mod->rubric ?: $blankRubric) : $blankRubric;
    $defaultQuestions = $isEditMode ? ($mod->lks_questions ?: $blankQuestions) : $blankQuestions;

    $tujuanSeed = old('tujuan_pembelajaran', $defaultTujuan);
    $alatSeed = old('alat_bahan', $defaultAlat);
    $safetySeed = old('safety_checklist', $defaultSafety);
    $wiringSeed = old('wiring_pinout', $defaultWiring);
    $stepsSeed = old('steps', $defaultSteps);
    $rubricSeed = old('rubric', $defaultRubric);
    $questionsSeed = old('lks_questions', $defaultQuestions);

    $hasExistingWiring = collect($wiringSeed)->contains(
        fn ($w) => is_array($w) && (
            trim((string) ($w['pin'] ?? '')) !== ''
            || trim((string) ($w['port'] ?? '')) !== ''
            || trim((string) ($w['component'] ?? '')) !== ''
            || trim((string) ($w['functionDesc'] ?? '')) !== ''
        )
    );
@endphp

<form
    method="POST"
    action="{{ $formAction }}"
    enctype="multipart/form-data"
    novalidate
    x-data="moduleForm()"
    @submit="handleSubmit($event)"
    class="space-y-5"
>
    @csrf
    @if($isEditMode)
        @method('PUT')
    @endif

    {{-- Client-side validation banner --}}
    <div
        x-show="clientError"
        x-cloak
        role="alert"
        class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-start justify-between gap-3"
    >
        <div class="flex items-start gap-2">
            <svg class="w-4 h-4 text-rose-600 shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <span class="font-medium" x-text="clientError"></span>
        </div>
        <button type="button" @click="clientError = ''" class="text-rose-500 hover:text-rose-700 font-semibold text-[11px] shrink-0">Tutup</button>
    </div>

    {{-- 4-Tab Structured Navigation Bar --}}
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-1.5">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-1.5" role="tablist" aria-label="Bagian Form Modul Praktikum">
            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'identity'"
                @click="activeTab = 'identity'"
                :class="activeTab === 'identity'
                    ? 'bg-[#0c3c26] text-white shadow-xs'
                    : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'"
                class="px-3 py-2.5 rounded-xl text-left transition-colors flex items-center justify-between gap-2 cursor-pointer"
            >
                <div class="flex items-center gap-2 min-w-0">
                    <span
                        :class="activeTab === 'identity' ? 'bg-white/15 text-white' : 'bg-slate-100 text-slate-600'"
                        class="w-6 h-6 rounded-lg text-[11px] font-bold font-tabular flex items-center justify-center shrink-0"
                    >1</span>
                    <div class="min-w-0">
                        <div class="text-xs font-semibold truncate">{{ $isSuperuser ? 'Identitas & Cakupan' : 'Info Dasar Modul' }}</div>
                        <div class="text-[10px] truncate" :class="activeTab === 'identity' ? 'text-emerald-100/90' : 'text-slate-400'">
                            @if($isSuperuser)
                                <span x-text="isGlobal ? 'Standar Nasional' : 'Kustom Sekolah'"></span>
                            @else
                                <span>Judul, Durasi &amp; PDF</span>
                            @endif
                        </div>
                    </div>
                </div>
                @if($hasTabError['identity'])
                    <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0" title="Terdapat kesalahan pada bagian ini"></span>
                @endif
            </button>

            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'curriculum'"
                @click="activeTab = 'curriculum'"
                :class="activeTab === 'curriculum'
                    ? 'bg-[#0c3c26] text-white shadow-xs'
                    : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'"
                class="px-3 py-2.5 rounded-xl text-left transition-colors flex items-center justify-between gap-2 cursor-pointer"
            >
                <div class="flex items-center gap-2 min-w-0">
                    <span
                        :class="activeTab === 'curriculum' ? 'bg-white/15 text-white' : 'bg-slate-100 text-slate-600'"
                        class="w-6 h-6 rounded-lg text-[11px] font-bold font-tabular flex items-center justify-center shrink-0"
                    >2</span>
                    <div class="min-w-0">
                        <div class="text-xs font-semibold truncate">Kurikulum, Alat &amp; K3</div>
                        <div class="text-[10px] truncate font-tabular" :class="activeTab === 'curriculum' ? 'text-emerald-100/90' : 'text-slate-400'">
                            <span x-text="tujuanFilledCount + ' Tujuan • ' + safetyFilledCount + ' K3'"></span>
                        </div>
                    </div>
                </div>
                @if($hasTabError['curriculum'])
                    <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0" title="Terdapat kesalahan pada bagian ini"></span>
                @endif
            </button>

            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'technical'"
                @click="activeTab = 'technical'"
                :class="activeTab === 'technical'
                    ? 'bg-[#0c3c26] text-white shadow-xs'
                    : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'"
                class="px-3 py-2.5 rounded-xl text-left transition-colors flex items-center justify-between gap-2 cursor-pointer"
            >
                <div class="flex items-center gap-2 min-w-0">
                    <span
                        :class="activeTab === 'technical' ? 'bg-white/15 text-white' : 'bg-slate-100 text-slate-600'"
                        class="w-6 h-6 rounded-lg text-[11px] font-bold font-tabular flex items-center justify-center shrink-0"
                    >3</span>
                    <div class="min-w-0">
                        <div class="text-xs font-semibold truncate">Langkah Kerja (SOP)</div>
                        <div class="text-[10px] truncate font-tabular" :class="activeTab === 'technical' ? 'text-emerald-100/90' : 'text-slate-400'">
                            <span x-text="stepsFilledCount + ' Langkah Kerja'"></span>
                        </div>
                    </div>
                </div>
                @if($hasTabError['technical'])
                    <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0" title="Terdapat kesalahan pada bagian ini"></span>
                @endif
            </button>

            <button
                type="button"
                role="tab"
                :aria-selected="activeTab === 'evaluation'"
                @click="activeTab = 'evaluation'"
                :class="activeTab === 'evaluation'
                    ? 'bg-[#0c3c26] text-white shadow-xs'
                    : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'"
                class="px-3 py-2.5 rounded-xl text-left transition-colors flex items-center justify-between gap-2 cursor-pointer"
            >
                <div class="flex items-center gap-2 min-w-0">
                    <span
                        :class="activeTab === 'evaluation' ? 'bg-white/15 text-white' : 'bg-slate-100 text-slate-600'"
                        class="w-6 h-6 rounded-lg text-[11px] font-bold font-tabular flex items-center justify-center shrink-0"
                    >4</span>
                    <div class="min-w-0">
                        <div class="text-xs font-semibold truncate">Evaluasi &amp; LKS</div>
                        <div class="text-[10px] truncate font-tabular" :class="activeTab === 'evaluation' ? 'text-emerald-100/90' : 'text-slate-400'">
                            <span x-text="(activeRubricCount > 0 ? ('Bobot ' + totalRubricWeight + '%') : 'Rubrik Opsional') + ' • ' + questionsFilledCount + ' Soal'"></span>
                        </div>
                    </div>
                </div>
                @if($hasTabError['evaluation'])
                    <span class="w-2 h-2 rounded-full bg-rose-500 shrink-0" title="Terdapat kesalahan pada bagian ini"></span>
                @endif
            </button>
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- TAB 1: INFO DASAR MODUL                                               --}}
    {{-- ===================================================================== --}}
    <div x-show="activeTab === 'identity'" class="space-y-5">
        @if($isSuperuser)
            {{-- Cakupan & Mode Modul (Nasional vs Kustom Sekolah) --}}
            <div class="p-5 sm:p-6 bg-white rounded-2xl border border-slate-200/90 shadow-2xs space-y-4">
                <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="shield-check" class="w-4 h-4 text-emerald-600"></i>
                        <span>Cakupan &amp; Kepemilikan Modul</span>
                    </h2>
                    <span
                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border"
                        :class="isGlobal ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-indigo-50 text-indigo-700 border-indigo-200'"
                        x-text="isGlobal ? 'Mode Standar Nasional' : 'Mode Kustom Sekolah'"
                    ></span>
                </div>

                <input type="hidden" name="is_global" :value="isGlobal ? '1' : '0'" />

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <button
                        type="button"
                        @click="setScope(true)"
                        :class="isGlobal
                            ? 'border-emerald-600 bg-emerald-50/60 ring-1 ring-emerald-600'
                            : 'border-slate-200 bg-slate-50/50 hover:bg-slate-50'"
                        class="p-4 rounded-xl border text-left transition-all cursor-pointer flex items-start gap-3"
                    >
                        <div
                            :class="isGlobal ? 'bg-emerald-600 text-white' : 'bg-white border border-slate-300 text-slate-400'"
                            class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 mt-0.5"
                        >
                            <i data-lucide="award" class="w-4 h-4"></i>
                        </div>
                        <div class="space-y-0.5">
                            <div class="text-xs font-bold text-slate-900">Standar Nasional (Global)</div>
                            <p class="text-[11px] text-slate-500 leading-relaxed">
                                Tersedia untuk seluruh sekolah mitra dan publik sebagai kurikulum inti ATPH 4.0 Bitanic.
                            </p>
                        </div>
                    </button>

                    <button
                        type="button"
                        @click="setScope(false)"
                        :class="!isGlobal
                            ? 'border-indigo-600 bg-indigo-50/50 ring-1 ring-indigo-600'
                            : 'border-slate-200 bg-slate-50/50 hover:bg-slate-50'"
                        class="p-4 rounded-xl border text-left transition-all cursor-pointer flex items-start gap-3"
                    >
                        <div
                            :class="!isGlobal ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-300 text-slate-400'"
                            class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 mt-0.5"
                        >
                            <i data-lucide="building-2" class="w-4 h-4"></i>
                        </div>
                        <div class="space-y-0.5">
                            <div class="text-xs font-bold text-slate-900">Kustom Sekolah Mitra</div>
                            <p class="text-[11px] text-slate-500 leading-relaxed">
                                Eksklusif untuk satu sekolah mitra tertentu. Hanya guru &amp; siswa sekolah tersebut yang dapat mengakses.
                            </p>
                        </div>
                    </button>
                </div>

                <div x-show="!isGlobal" x-cloak class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-1.5">
                    <label for="school_id" class="text-xs font-semibold text-slate-700 block">
                        Sekolah Mitra Pemilik Modul <span class="text-rose-500">*</span>
                    </label>
                    <select
                        name="school_id"
                        id="school_id"
                        x-model="schoolId"
                        :disabled="isGlobal"
                        class="w-full px-3 py-2 text-xs rounded-xl bg-white border border-slate-200 text-slate-800 focus:ring-1 focus:ring-indigo-500 focus:border-indigo-500"
                    >
                        <option value="">-- Pilih Sekolah Mitra --</option>
                        @foreach($schools as $sch)
                            <option value="{{ $sch->id }}">{{ $sch->name }}</option>
                        @endforeach
                    </select>
                    <p class="text-[11px] text-slate-500">Wajib dipilih agar modul terisolasi secara aman pada sekolah mitra terkait.</p>
                </div>
            </div>
        @endif

        {{-- Info Dasar Modul --}}
        <div class="p-5 sm:p-6 bg-white rounded-2xl border border-slate-200/90 shadow-2xs space-y-4">
            <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2 border-b border-slate-100 pb-3">
                <i data-lucide="info" class="w-4 h-4 text-emerald-600"></i>
                <span>Info Dasar Modul</span>
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                {{-- Baris 1: Judul Modul (9) + Nomor Pertemuan (3) --}}
                <div class="space-y-1.5 md:col-span-9">
                    <label for="title" class="text-xs font-semibold text-slate-700 block">
                        Judul Modul <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        id="title"
                        name="title"
                        x-model="title"
                        placeholder="Contoh: Praktik Pemupukan Organik Cair & Pengamatan Pertumbuhan"
                        class="w-full px-3.5 py-2.5 text-xs rounded-xl bg-slate-50/70 border border-slate-300/80 text-slate-800 placeholder-slate-400 focus:bg-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none transition-colors"
                    />
                </div>

                <div class="space-y-1.5 md:col-span-3">
                    <label for="meeting_number" class="text-xs font-semibold text-slate-700 block">
                        Nomor Pertemuan <span class="font-normal text-slate-400">(Opsional)</span>
                    </label>
                    <input
                        type="number"
                        id="meeting_number"
                        name="meeting_number"
                        value="{{ old('meeting_number', $isEditMode ? $mod->meeting_number : '') }}"
                        min="1"
                        placeholder="Otomatis: #{{ $nextMeetingNumber }}"
                        class="w-full px-3.5 py-2.5 text-xs rounded-xl bg-slate-50/70 border border-slate-300/80 text-slate-800 placeholder-slate-400 font-tabular focus:bg-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none transition-colors"
                    />
                </div>

                {{-- Baris 2: Subjudul / Deskripsi Ringkas (12) --}}
                <div class="space-y-1.5 md:col-span-12">
                    <label for="subtitle" class="text-xs font-semibold text-slate-700 block">
                        Subjudul / Deskripsi Ringkas <span class="font-normal text-slate-400">(Opsional)</span>
                    </label>
                    <input
                        type="text"
                        id="subtitle"
                        name="subtitle"
                        value="{{ old('subtitle', $isEditMode ? $mod->subtitle : '') }}"
                        placeholder="Contoh: Panduan ringkas persiapan media, pengamatan parameter tanah, dan evaluasi hasil praktik siswa"
                        class="w-full px-3.5 py-2.5 text-xs rounded-xl bg-slate-50/70 border border-slate-300/80 text-slate-800 placeholder-slate-400 focus:bg-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none transition-colors"
                    />
                </div>

                {{-- Baris 3: Topik/Kategori (5) + Mode Kegiatan (4) + Durasi (3) --}}
                <div class="space-y-1.5 md:col-span-5">
                    <label for="badge" class="text-xs font-semibold text-slate-700 block">
                        Topik / Kategori Modul <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        id="badge"
                        name="badge"
                        x-model="badge"
                        placeholder="Misal: Agronomi, Hidroponik, atau Hardware"
                        class="w-full px-3.5 py-2.5 text-xs rounded-xl bg-slate-50/70 border border-slate-300/80 text-slate-800 placeholder-slate-400 focus:bg-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none transition-colors"
                    />
                </div>

                <div class="space-y-1.5 md:col-span-4">
                    <label for="activity_mode" class="text-xs font-semibold text-slate-700 block">
                        Mode Kegiatan <span class="font-normal text-slate-400">(Opsional)</span>
                    </label>
                    <input
                        type="text"
                        id="activity_mode"
                        name="activity_mode"
                        value="{{ old('activity_mode', $resolvedActivityMode) }}"
                        placeholder="Misal: Praktikum agronomi / Teori + diskusi"
                        class="w-full px-3.5 py-2.5 text-xs rounded-xl bg-slate-50/70 border border-slate-300/80 text-slate-800 placeholder-slate-400 focus:bg-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none transition-colors"
                    />
                </div>

                <div class="space-y-1.5 md:col-span-3">
                    <div class="flex items-center justify-between gap-2">
                        <label for="duration_minutes" class="text-xs font-semibold text-slate-700">
                            Durasi <span class="text-rose-500">*</span>
                        </label>
                        <span
                            x-show="parseInt(durationMinutes, 10) > 0"
                            x-cloak
                            class="text-[10px] font-semibold font-tabular text-emerald-700 bg-emerald-50 border border-emerald-200/80 px-1.5 py-0.5 rounded-md"
                            x-text="'≈ ' + Math.max(1, Math.round(parseInt(durationMinutes, 10) / 45)) + ' JP'"
                        ></span>
                    </div>
                    <div class="relative">
                        <input
                            type="number"
                            id="duration_minutes"
                            name="duration_minutes"
                            x-model="durationMinutes"
                            min="15"
                            max="600"
                            step="15"
                            placeholder="135"
                            class="w-full pl-3.5 pr-14 py-2.5 text-xs rounded-xl bg-slate-50/70 border border-slate-300/80 text-slate-800 placeholder-slate-400 font-tabular focus:bg-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none transition-colors"
                        />
                        <span class="absolute right-3.5 top-1/2 -translate-y-1/2 text-[11px] font-medium text-slate-400 pointer-events-none">
                            menit
                        </span>
                    </div>
                </div>

                {{-- Baris 4: Mode Pengumpulan LKS & Gerbang Wajib Lulus K3 --}}
                <div class="space-y-1.5 md:col-span-6">
                    <span class="text-xs font-semibold text-slate-700 block">Mode Pengumpulan LKS Siswa</span>
                    <input type="hidden" name="submission_mode" :value="submissionMode" />
                    <div class="grid grid-cols-2 gap-2">
                        <button
                            type="button"
                            @click="submissionMode = 'individual'"
                            :class="submissionMode === 'individual'
                                ? 'border-emerald-600 bg-emerald-50/70 text-emerald-950 ring-1 ring-emerald-600'
                                : 'border-slate-200 bg-slate-50/60 text-slate-600 hover:bg-slate-50'"
                            class="px-3 py-2 rounded-xl border text-left transition-all cursor-pointer"
                        >
                            <div class="text-xs font-bold">Individu</div>
                            <div class="text-[10px] text-slate-500">Setiap siswa kirim LKS</div>
                        </button>
                        <button
                            type="button"
                            @click="submissionMode = 'group'"
                            :class="submissionMode === 'group'
                                ? 'border-indigo-600 bg-indigo-50/70 text-indigo-950 ring-1 ring-indigo-600'
                                : 'border-slate-200 bg-slate-50/60 text-slate-600 hover:bg-slate-50'"
                            class="px-3 py-2 rounded-xl border text-left transition-all cursor-pointer"
                        >
                            <div class="text-xs font-bold">Kelompok (Ketua)</div>
                            <div class="text-[10px] text-slate-500">Hanya Ketua yang kirim</div>
                        </button>
                    </div>
                </div>

                <div class="space-y-1.5 md:col-span-6">
                    <span class="text-xs font-semibold text-slate-700 block">Kebijakan Penilaian K3 &amp; KKTP</span>
                    <input type="hidden" name="k3_gate_enabled" :value="k3GateEnabled ? '1' : '0'" />
                    <label class="flex items-start gap-2.5 p-2.5 rounded-xl border border-amber-200/80 bg-amber-50/50 cursor-pointer hover:bg-amber-50 transition-colors">
                        <input
                            type="checkbox"
                            x-model="k3GateEnabled"
                            class="mt-0.5 rounded border-amber-400 text-amber-700 focus:ring-amber-600 cursor-pointer"
                        />
                        <span class="text-[11px] leading-snug text-slate-700">
                            <strong class="text-amber-950 block">Aktifkan Gerbang K3 Wajib Lulus</strong>
                            Jika aspek K3 bernilai 1 (Belum Kompeten), nilai akhir otomatis ditahan maks. 69 (Remedial K3).
                        </span>
                    </label>
                </div>
            </div>
        </div>

        {{-- Berkas Panduan Praktikum (PDF Dropzone) --}}
        <div class="p-5 sm:p-6 bg-white rounded-2xl border border-slate-200/90 shadow-2xs space-y-3">
            <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2 border-b border-slate-100 pb-3">
                <i data-lucide="file-text" class="w-4 h-4 text-emerald-600"></i>
                <span>Berkas Panduan / Modul PDF <span class="font-normal text-xs text-slate-400">(Opsional)</span></span>
            </h2>

            @if($isEditMode && $mod->pdf_path)
                <input type="hidden" name="remove_pdf" :value="removePdf ? '1' : '0'" />
                <div
                    class="p-3.5 rounded-xl border flex flex-col sm:flex-row sm:items-center justify-between gap-3 transition-colors"
                    :class="removePdf ? 'bg-rose-50/70 border-rose-200' : 'bg-emerald-50/50 border-emerald-200'"
                >
                    <div class="flex items-center gap-2.5 min-w-0">
                        <i data-lucide="file-check" class="w-4 h-4 shrink-0" :class="removePdf ? 'text-rose-600' : 'text-emerald-700'"></i>
                        <div class="min-w-0">
                            <div class="text-xs font-semibold truncate" :class="removePdf ? 'text-rose-800 line-through' : 'text-emerald-900'">
                                {{ basename($mod->pdf_path) }}
                            </div>
                            <div class="text-[11px]" :class="removePdf ? 'text-rose-700' : 'text-emerald-700'">
                                <span x-show="!removePdf">PDF aktif terpasang dan dapat dibaca siswa di halaman modul.</span>
                                <span x-show="removePdf" x-cloak>PDF ini akan dilepas/dihapus saat perubahan disimpan.</span>
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <a
                            href="{{ asset('storage/' . $mod->pdf_path) }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 text-[11px] font-semibold text-slate-700 hover:bg-slate-50 transition-colors"
                        >
                            Lihat PDF
                        </a>
                        <button
                            type="button"
                            @click="removePdf = !removePdf"
                            class="px-2.5 py-1.5 rounded-lg border text-[11px] font-semibold transition-colors cursor-pointer"
                            :class="removePdf ? 'bg-white border-slate-300 text-slate-700 hover:bg-slate-50' : 'bg-rose-50 border-rose-200 text-rose-700 hover:bg-rose-100'"
                            x-text="removePdf ? 'Batalkan Hapus' : 'Lepas PDF'"
                        ></button>
                    </div>
                </div>
            @endif

            <div
                @dragover.prevent="pdfDragOver = true"
                @dragleave.prevent="pdfDragOver = false"
                @drop.prevent="handlePdfDrop($event)"
                :class="pdfDragOver ? 'border-emerald-500 bg-emerald-50/40' : 'border-slate-300 bg-slate-50/70'"
                class="p-4 rounded-xl border-2 border-dashed transition-colors space-y-2.5"
            >
                <input
                    type="file"
                    id="pdf_file"
                    name="pdf_file"
                    x-ref="pdfInput"
                    accept=".pdf,application/pdf"
                    @change="handlePdfFile($event.target.files[0])"
                    class="sr-only"
                />

                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-white border border-slate-200 flex items-center justify-center text-emerald-700 shrink-0">
                            <i data-lucide="upload-cloud" class="w-4 h-4"></i>
                        </div>
                        <div class="min-w-0">
                            <template x-if="!selectedPdfName">
                                <div>
                                    <div class="text-xs font-semibold text-slate-800">
                                        {{ $isEditMode && $mod->pdf_path ? 'Unggah PDF baru untuk mengganti berkas saat ini' : 'Pilih atau tarik file PDF panduan praktikum ke sini' }}
                                    </div>
                                    <p class="text-[11px] text-slate-500">Format PDF (maks. 20 MB) agar siswa bisa langsung membaca modul di portal.</p>
                                </div>
                            </template>
                            <template x-if="selectedPdfName">
                                <div>
                                    <div class="text-xs font-semibold text-emerald-800 truncate" x-text="selectedPdfName"></div>
                                    <p class="text-[11px] text-emerald-700 font-tabular" x-text="'Siap diunggah • ' + selectedPdfSize"></p>
                                </div>
                            </template>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <button
                            type="button"
                            x-show="selectedPdfName"
                            x-cloak
                            @click="clearSelectedPdf()"
                            class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-[11px] font-semibold text-slate-600 transition-colors cursor-pointer"
                        >
                            Batal Pilih
                        </button>
                        <button
                            type="button"
                            @click="$refs.pdfInput.click()"
                            class="px-3.5 py-2 rounded-xl bg-white border border-slate-300 hover:border-emerald-400 hover:text-emerald-700 text-xs font-semibold text-slate-700 transition-colors cursor-pointer"
                            x-text="selectedPdfName ? 'Ganti File' : 'Pilih File PDF'"
                        ></button>
                    </div>
                </div>

                <p x-show="pdfError" x-text="pdfError" x-cloak class="text-[11px] font-medium text-rose-600"></p>
            </div>
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- TAB 2: KURIKULUM, ALAT & K3                                           --}}
    {{-- ===================================================================== --}}
    <div x-show="activeTab === 'curriculum'" x-cloak class="space-y-5">
        {{-- Capaian & Indikator Tujuan Pembelajaran --}}
        <div class="p-5 sm:p-6 bg-white rounded-2xl border border-slate-200/90 shadow-2xs space-y-4">
            <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2 border-b border-slate-100 pb-3">
                <i data-lucide="target" class="w-4 h-4 text-emerald-600"></i>
                <span>Capaian &amp; Tujuan Pembelajaran</span>
            </h2>

            <div class="space-y-1">
                <label for="capaian_pembelajaran" class="text-xs font-semibold text-slate-700">
                    Capaian Pembelajaran (CP)
                </label>
                <textarea
                    id="capaian_pembelajaran"
                    name="capaian_pembelajaran"
                    rows="3"
                    placeholder="Contoh: Peserta didik mampu melakukan sampling media tanam secara konsisten dan menganalisis hasilnya dengan aman."
                    class="w-full px-3 py-2 text-xs rounded-xl bg-slate-50/70 border border-slate-300/80 text-slate-800 focus:bg-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none"
                >{{ old('capaian_pembelajaran', $isEditMode ? $mod->capaian_pembelajaran : '') }}</textarea>
            </div>

            <div class="space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <label class="text-xs font-semibold text-slate-700">Tujuan Pembelajaran (Bagian A)</label>
                    <button
                        type="button"
                        @click="addTujuan()"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-[11px] font-semibold text-emerald-700 transition-colors cursor-pointer"
                    >
                        <span>+ Tambah Tujuan</span>
                    </button>
                </div>

                <div class="space-y-2">
                    <template x-for="(item, index) in tujuanList" :key="item._uid">
                        <div class="flex items-center gap-1.5 sm:gap-2">
                            <span class="text-xs font-bold text-slate-400 w-6 text-right font-tabular shrink-0" x-text="(index + 1) + '.'"></span>
                            <input
                                type="text"
                                name="tujuan_pembelajaran[]"
                                x-model="item.value"
                                placeholder="Contoh: Membuat tiga sampel media tanam dengan perlakuan berbeda"
                                class="flex-1 px-3 py-2 text-xs rounded-xl bg-slate-50/70 border border-slate-300/80 text-slate-800 focus:bg-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none"
                            />
                            <div class="flex items-center gap-0.5 shrink-0">
                                <button
                                    type="button"
                                    @click="moveItem(tujuanList, index, -1)"
                                    :disabled="index === 0"
                                    title="Geser ke atas"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 disabled:opacity-30 cursor-pointer disabled:cursor-not-allowed"
                                >
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="18 15 12 9 6 15"/></svg>
                                </button>
                                <button
                                    type="button"
                                    @click="moveItem(tujuanList, index, 1)"
                                    :disabled="index === tujuanList.length - 1"
                                    title="Geser ke bawah"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 disabled:opacity-30 cursor-pointer disabled:cursor-not-allowed"
                                >
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </button>
                                <button
                                    type="button"
                                    @click="removeTujuan(index)"
                                    x-show="tujuanList.length > 1"
                                    title="Hapus tujuan"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                >
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        {{-- Alat, Bahan & Materi Inti --}}
        <div class="p-5 sm:p-6 bg-white rounded-2xl border border-slate-200/90 shadow-2xs space-y-4">
            <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2 border-b border-slate-100 pb-3">
                <i data-lucide="layers" class="w-4 h-4 text-emerald-600"></i>
                <span>Alat, Bahan &amp; Materi Inti (Bagian B &amp; C)</span>
            </h2>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                <div class="space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <label class="text-xs font-semibold text-slate-700">Daftar Alat, Bahan &amp; Prasyarat</label>
                        <button
                            type="button"
                            @click="addAlat()"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-[11px] font-semibold text-emerald-700 transition-colors cursor-pointer"
                        >
                            <span>+ Tambah Alat/Bahan</span>
                        </button>
                    </div>

                    <div class="space-y-2">
                        <template x-for="(item, index) in alatList" :key="item._uid">
                            <div class="flex items-center gap-2">
                                <input
                                    type="text"
                                    name="alat_bahan[]"
                                    x-model="item.value"
                                    placeholder="Contoh: 3 pot/media tanah, label tahan air, spatula, sensor"
                                    class="flex-1 px-3 py-2 text-xs rounded-xl bg-slate-50/70 border border-slate-300/80 text-slate-800 focus:bg-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none"
                                />
                                <button
                                    type="button"
                                    @click="removeAlat(index)"
                                    x-show="alatList.length > 1"
                                    title="Hapus alat/bahan"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                >
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                </button>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="space-y-1">
                    <label for="theory_summary" class="text-xs font-semibold text-slate-700">Materi Inti &amp; Teori Terapan</label>
                    <textarea
                        id="theory_summary"
                        name="theory_summary"
                        rows="6"
                        placeholder="Ringkasan materi, rumus penting, dan batas interpretasi data yang perlu dipahami siswa..."
                        class="w-full px-3 py-2 text-xs rounded-xl bg-slate-50/70 border border-slate-300/80 text-slate-800 focus:bg-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none"
                    >{{ old('theory_summary', $isEditMode ? $mod->theory_summary : '') }}</textarea>
                </div>
            </div>
        </div>

        {{-- Keselamatan Kerja (K3) & Pemeriksaan Awal (Bagian D PDF) --}}
        <div class="p-5 sm:p-6 bg-white rounded-2xl border border-slate-200/90 shadow-2xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="shield-alert" class="w-4 h-4 text-emerald-600"></i>
                        <span>Keselamatan Kerja (K3) &amp; Pemeriksaan Awal <span class="font-normal text-xs text-slate-400">(Opsional)</span></span>
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Daftar pemeriksaan keselamatan sebelum siswa memulai praktik (Bagian D Worksheet).</p>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <button
                        type="button"
                        @click="loadSafetyPreset()"
                        class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-[11px] font-semibold text-slate-700 transition-colors cursor-pointer"
                    >
                        Muat Checklist K3 Standar BITANIC
                    </button>
                    <button
                        type="button"
                        @click="addSafety()"
                        class="px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-[11px] font-semibold text-emerald-700 transition-colors cursor-pointer"
                    >
                        + Tambah Poin K3
                    </button>
                </div>
            </div>

            <div class="space-y-2">
                <template x-for="(item, index) in safetyList" :key="item._uid">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-bold text-slate-400 w-6 text-right font-tabular shrink-0" x-text="(index + 1) + '.'"></span>
                        <input
                            type="text"
                            name="safety_checklist[]"
                            x-model="item.value"
                            placeholder="Contoh: Tempat kerja rapi, jalur air terpisah dari listrik dan tidak ada kabel rusak."
                            class="flex-1 px-3 py-2 text-xs rounded-xl bg-slate-50/70 border border-slate-300/80 text-slate-800 focus:bg-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 outline-none"
                        />
                        <button
                            type="button"
                            @click="removeSafety(index)"
                            x-show="safetyList.length > 1"
                            title="Hapus poin K3"
                            class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- TAB 3: LANGKAH KERJA (SOP) & WIRING OPSIONAL                          --}}
    {{-- ===================================================================== --}}
    <div x-show="activeTab === 'technical'" x-cloak class="space-y-5">
        {{-- Langkah Kerja Praktikum (SOP Lab) - Utama --}}
        <div class="p-5 sm:p-6 bg-white rounded-2xl border border-slate-200/90 shadow-2xs space-y-4">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="list-ordered" class="w-4 h-4 text-emerald-600"></i>
                        <span>Prosedur Langkah Kerja Praktikum (Bagian E)</span>
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Urutan kegiatan yang harus dikerjakan siswa selama praktik.</p>
                </div>
                <button
                    type="button"
                    @click="addStep()"
                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-[11px] font-semibold text-emerald-700 transition-colors cursor-pointer shrink-0"
                >
                    <span>+ Tambah Langkah</span>
                </button>
            </div>

            <div class="space-y-3">
                <template x-for="(s, index) in stepsList" :key="s._uid">
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2 flex-1 min-w-0">
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold font-tabular bg-emerald-600 text-white shrink-0" x-text="'Langkah #' + (index + 1)"></span>
                                <input
                                    type="hidden"
                                    :name="'steps[' + index + '][stepNumber]'"
                                    :value="index + 1"
                                />
                                <input
                                    type="text"
                                    :name="'steps[' + index + '][title]'"
                                    x-model="s.title"
                                    placeholder="Judul Langkah (misal: Pengukuran Sampel Media Tanam)"
                                    class="flex-1 min-w-0 px-2.5 py-1.5 text-xs font-semibold rounded-lg bg-white border border-slate-200 focus:ring-1 focus:ring-emerald-500"
                                />
                            </div>
                            <div class="flex items-center gap-0.5 shrink-0">
                                <button
                                    type="button"
                                    @click="moveItem(stepsList, index, -1)"
                                    :disabled="index === 0"
                                    title="Geser langkah ke atas"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-white disabled:opacity-30 cursor-pointer disabled:cursor-not-allowed"
                                >
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="18 15 12 9 6 15"/></svg>
                                </button>
                                <button
                                    type="button"
                                    @click="moveItem(stepsList, index, 1)"
                                    :disabled="index === stepsList.length - 1"
                                    title="Geser langkah ke bawah"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-white disabled:opacity-30 cursor-pointer disabled:cursor-not-allowed"
                                >
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </button>
                                <button
                                    type="button"
                                    @click="removeStep(index)"
                                    x-show="stepsList.length > 1"
                                    title="Hapus langkah"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                >
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                </button>
                            </div>
                        </div>
                        <textarea
                            :name="'steps[' + index + '][instruction]'"
                            x-model="s.instruction"
                            rows="2"
                            placeholder="Instruksi detail langkah yang harus dikerjakan siswa..."
                            class="w-full px-3 py-2 text-xs rounded-lg bg-white border border-slate-200 text-slate-800 focus:ring-1 focus:ring-emerald-500"
                        ></textarea>
                    </div>
                </template>
            </div>
        </div>

        {{-- Skema Wiring & Port Hardware (Opsional & Terlipat Default) --}}
        <div class="p-5 sm:p-6 bg-white rounded-2xl border border-slate-200/90 shadow-2xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="cpu" class="w-4 h-4 text-slate-500"></i>
                        <span>Skema Koneksi Kabel / Pinout Hardware <span class="font-normal text-xs text-slate-400">(Opsional)</span></span>
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Hanya perlu diisi jika modul praktikum membahas penyambungan kabel/terminal khusus pada Trainer Kit.</p>
                </div>
                <button
                    type="button"
                    @click="showWiring = !showWiring"
                    class="self-start sm:self-center px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-semibold text-slate-700 transition-colors cursor-pointer shrink-0"
                    x-text="showWiring ? 'Sembunyikan Tabel Wiring' : 'Tambahkan Skema Wiring'"
                ></button>
            </div>

            <div x-show="showWiring" x-cloak class="pt-3 border-t border-slate-100 space-y-3">
                <div class="flex items-center justify-end gap-2 flex-wrap">
                    <button
                        type="button"
                        @click="loadWiringPreset()"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-[11px] font-semibold text-slate-700 transition-colors cursor-pointer"
                    >
                        <span>Muat Preset BITANIC Kit</span>
                    </button>
                    <button
                        type="button"
                        @click="addWiring()"
                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-[11px] font-semibold text-emerald-700 transition-colors cursor-pointer"
                    >
                        <span>+ Tambah Baris</span>
                    </button>
                </div>

                {{-- Desktop Column Headers --}}
                <div class="hidden md:grid md:grid-cols-12 gap-2 px-3 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                    <div class="md:col-span-3">Pin / Terminal</div>
                    <div class="md:col-span-3">Port Fisik</div>
                    <div class="md:col-span-3">Komponen</div>
                    <div class="md:col-span-3">Fungsi Sinyal / Arus</div>
                </div>

                <div class="space-y-2.5">
                    <template x-for="(w, index) in wiringList" :key="w._uid">
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-2 p-3 rounded-xl bg-slate-50 border border-slate-200/80 items-center">
                            <div class="md:col-span-3 space-y-1">
                                <span class="md:hidden text-[10px] font-bold uppercase text-slate-400 block">Pin / Terminal</span>
                                <input
                                    type="text"
                                    :name="'wiring_pinout[' + index + '][pin]'"
                                    x-model="w.pin"
                                    placeholder="RS485_A / B"
                                    class="w-full px-2.5 py-1.5 text-xs rounded-lg bg-white border border-slate-200 font-mono text-emerald-800"
                                />
                            </div>
                            <div class="md:col-span-3 space-y-1">
                                <span class="md:hidden text-[10px] font-bold uppercase text-slate-400 block">Port Fisik</span>
                                <input
                                    type="text"
                                    :name="'wiring_pinout[' + index + '][port]'"
                                    x-model="w.port"
                                    placeholder="Terminal Block 2"
                                    class="w-full px-2.5 py-1.5 text-xs rounded-lg bg-white border border-slate-200 font-mono"
                                />
                            </div>
                            <div class="md:col-span-3 space-y-1">
                                <span class="md:hidden text-[10px] font-bold uppercase text-slate-400 block">Komponen</span>
                                <input
                                    type="text"
                                    :name="'wiring_pinout[' + index + '][component]'"
                                    x-model="w.component"
                                    placeholder="Modul MAX485"
                                    class="w-full px-2.5 py-1.5 text-xs rounded-lg bg-white border border-slate-200"
                                />
                            </div>
                            <div class="md:col-span-3 flex items-center gap-1.5">
                                <div class="flex-1 space-y-1">
                                    <span class="md:hidden text-[10px] font-bold uppercase text-slate-400 block">Fungsi Sinyal / Arus</span>
                                    <input
                                        type="text"
                                        :name="'wiring_pinout[' + index + '][functionDesc]'"
                                        x-model="w.functionDesc"
                                        placeholder="Komunikasi data Modbus"
                                        class="w-full px-2.5 py-1.5 text-xs rounded-lg bg-white border border-slate-200"
                                    />
                                </div>
                                <button
                                    type="button"
                                    @click="removeWiring(index)"
                                    x-show="wiringList.length > 1"
                                    title="Hapus baris wiring"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer shrink-0 self-end md:self-center"
                                >
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- TAB 4: EVALUASI & LKS                                                 --}}
    {{-- ===================================================================== --}}
    <div x-show="activeTab === 'evaluation'" x-cloak class="space-y-5">
        {{-- Rubrik Penilaian 4-Skala --}}
        <div class="p-5 sm:p-6 bg-white rounded-2xl border border-slate-200/90 shadow-2xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="award" class="w-4 h-4 text-emerald-600"></i>
                        <span>Rubrik Penilaian Guru 4-Skala (Bagian K)</span>
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Skala konversi 4=100 · 3=85 · 2=70 · 1=55 (KKTP ≥ 75). Total bobot kriteria aktif harus tepat 100%.</p>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold font-tabular border"
                        :class="activeRubricCount === 0
                            ? 'bg-slate-100 text-slate-600 border-slate-200'
                            : (totalRubricWeight === 100
                                ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                                : 'bg-rose-50 text-rose-700 border-rose-200')"
                    >
                        <span x-text="activeRubricCount === 0 ? 'Rubrik: Opsional' : ('Total Bobot: ' + totalRubricWeight + '%')"></span>
                    </span>
                    <button
                        type="button"
                        @click="loadStandardRubric()"
                        class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-[11px] font-semibold text-slate-700 transition-colors cursor-pointer"
                    >
                        Gunakan Rubrik Standar PDF (4 Aspek)
                    </button>
                    <button
                        type="button"
                        @click="distributeWeights()"
                        x-show="activeRubricCount > 0"
                        class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-[11px] font-semibold text-slate-700 transition-colors cursor-pointer"
                    >
                        Bagi Rata 100%
                    </button>
                    <button
                        type="button"
                        @click="addRubric()"
                        class="px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-[11px] font-semibold text-emerald-700 transition-colors cursor-pointer"
                    >
                        + Tambah Kriteria
                    </button>
                </div>
            </div>

            <div class="space-y-3">
                <template x-for="(r, index) in rubricList" :key="r._uid">
                    <div class="rounded-xl bg-slate-50 border border-slate-200/80 overflow-hidden">
                        <div class="p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                            <div class="flex items-center gap-2 flex-1 min-w-0">
                                <input
                                    type="hidden"
                                    :name="'rubric[' + index + '][id]'"
                                    :value="r.id"
                                />
                                <input
                                    type="hidden"
                                    :name="'rubric[' + index + '][is_k3_gate]'"
                                    :value="r.isK3Gate ? '1' : '0'"
                                />
                                <button
                                    type="button"
                                    @click="r.expanded = !r.expanded"
                                    :aria-expanded="r.expanded ? 'true' : 'false'"
                                    title="Buka/Tutup deskriptor 4-skala"
                                    class="px-2 py-1 rounded-md text-[10px] font-semibold text-slate-600 bg-white border border-slate-200 hover:bg-slate-100 transition-colors cursor-pointer shrink-0 inline-flex items-center gap-1"
                                >
                                    <svg
                                        class="w-3 h-3 transition-transform"
                                        :class="r.expanded ? 'rotate-180' : ''"
                                        viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    ><polyline points="6 9 12 15 18 9"/></svg>
                                    <span>Skor 1–4</span>
                                </button>
                                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-slate-200 text-slate-700 shrink-0" x-text="'#' + (index + 1)"></span>
                                <input
                                    type="text"
                                    :name="'rubric[' + index + '][name]'"
                                    x-model="r.name"
                                    placeholder="Nama Aspek Penilaian (misal: Keselamatan dan ketaatan SOP)"
                                    class="flex-1 min-w-0 px-3 py-1.5 text-xs font-semibold rounded-lg bg-white border border-slate-200 focus:ring-1 focus:ring-emerald-500"
                                />
                            </div>

                            <div class="flex items-center justify-between sm:justify-end gap-2 shrink-0 flex-wrap">
                                <label
                                    x-show="k3GateEnabled"
                                    class="inline-flex items-center gap-1.5 px-2 py-1 rounded-lg border text-[10px] font-semibold cursor-pointer"
                                    :class="r.isK3Gate ? 'bg-amber-100 border-amber-300 text-amber-950' : 'bg-white border-slate-200 text-slate-600'"
                                    title="Tandai aspek ini sebagai syarat Wajib Lulus K3"
                                >
                                    <input type="checkbox" x-model="r.isK3Gate" class="rounded border-amber-400 text-amber-700 focus:ring-amber-600 cursor-pointer" />
                                    <span>Wajib K3</span>
                                </label>

                                <div class="flex items-center gap-1">
                                    <label class="text-[11px] text-slate-500 font-medium">Bobot:</label>
                                    <input
                                        type="number"
                                        :name="'rubric[' + index + '][weight]'"
                                        x-model="r.weight"
                                        min="1"
                                        max="100"
                                        placeholder="25"
                                        class="w-16 px-2 py-1.5 text-xs text-center rounded-lg bg-white border border-slate-200 font-bold font-tabular focus:ring-1 focus:ring-emerald-500"
                                    />
                                    <span class="text-xs font-semibold text-slate-500">%</span>
                                </div>

                                <div class="flex items-center gap-0.5">
                                    <button
                                        type="button"
                                        @click="moveItem(rubricList, index, -1)"
                                        :disabled="index === 0"
                                        title="Geser kriteria ke atas"
                                        class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-white disabled:opacity-30 cursor-pointer disabled:cursor-not-allowed"
                                    >
                                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="18 15 12 9 6 15"/></svg>
                                    </button>
                                    <button
                                        type="button"
                                        @click="moveItem(rubricList, index, 1)"
                                        :disabled="index === rubricList.length - 1"
                                        title="Geser kriteria ke bawah"
                                        class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-white disabled:opacity-30 cursor-pointer disabled:cursor-not-allowed"
                                    >
                                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                    </button>
                                    <button
                                        type="button"
                                        @click="removeRubric(index)"
                                        x-show="rubricList.length > 1"
                                        title="Hapus kriteria"
                                        class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                    >
                                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                    </button>
                                </div>
                            </div>
                        </div>

                        {{-- 4 Kriteria Level Skor (tetap berada di DOM untuk submit) --}}
                        <div x-show="r.expanded" class="px-3.5 pb-3.5 pt-2 border-t border-slate-200/70 space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] text-slate-500">Deskripsi capaian untuk masing-masing skor (opsional):</span>
                                <button
                                    type="button"
                                    @click="fillCriterionDescriptors(r)"
                                    class="text-[11px] font-semibold text-emerald-700 hover:text-emerald-800 cursor-pointer"
                                >
                                    Isi Deskriptor Standar
                                </button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5 text-xs">
                                <div class="space-y-1">
                                    <span class="font-bold text-emerald-800 text-[11px] block">Skor 4 (100%) — Sangat Kompeten</span>
                                    <textarea
                                        :name="'rubric[' + index + '][criteria][score4]'"
                                        x-model="r.criteria.score4"
                                        rows="2"
                                        placeholder="Deskripsi pencapaian mandiri, tepat, dan aman..."
                                        class="w-full px-2.5 py-1.5 text-[11px] rounded-lg bg-white border border-slate-200 focus:ring-1 focus:ring-emerald-500"
                                    ></textarea>
                                </div>
                                <div class="space-y-1">
                                    <span class="font-bold text-sky-800 text-[11px] block">Skor 3 (85%) — Kompeten</span>
                                    <textarea
                                        :name="'rubric[' + index + '][criteria][score3]'"
                                        x-model="r.criteria.score3"
                                        rows="2"
                                        placeholder="Deskripsi pencapaian baik dengan koreksi kecil..."
                                        class="w-full px-2.5 py-1.5 text-[11px] rounded-lg bg-white border border-slate-200 focus:ring-1 focus:ring-emerald-500"
                                    ></textarea>
                                </div>
                                <div class="space-y-1">
                                    <span class="font-bold text-amber-800 text-[11px] block">Skor 2 (70%) — Cukup Kompeten</span>
                                    <textarea
                                        :name="'rubric[' + index + '][criteria][score2]'"
                                        x-model="r.criteria.score2"
                                        rows="2"
                                        placeholder="Deskripsi aspek yang masih perlu bimbingan..."
                                        class="w-full px-2.5 py-1.5 text-[11px] rounded-lg bg-white border border-slate-200 focus:ring-1 focus:ring-emerald-500"
                                    ></textarea>
                                </div>
                                <div class="space-y-1">
                                    <span class="font-bold text-rose-800 text-[11px] block">Skor 1 (55%) — Belum Kompeten</span>
                                    <textarea
                                        :name="'rubric[' + index + '][criteria][score1]'"
                                        x-model="r.criteria.score1"
                                        rows="2"
                                        placeholder="Deskripsi belum memenuhi standar..."
                                        class="w-full px-2.5 py-1.5 text-[11px] rounded-lg bg-white border border-slate-200 focus:ring-1 focus:ring-emerald-500"
                                    ></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        {{-- Pertanyaan Analisis & Interpretasi (Bagian G LKS) + Kunci Acuan Guru --}}
        <div class="p-5 sm:p-6 bg-white rounded-2xl border border-slate-200/90 shadow-2xs space-y-4">
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="help-circle" class="w-4 h-4 text-emerald-600"></i>
                        <span>Pertanyaan Analisis &amp; Interpretasi LKS (Bagian G)</span>
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Pertanyaan analisis hasil praktikum yang akan dijawab siswa. Kunci acuan di bawah setiap soal hanya tampil untuk guru.</p>
                </div>
                <button
                    type="button"
                    @click="addQuestion()"
                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-[11px] font-semibold text-emerald-700 transition-colors cursor-pointer shrink-0"
                >
                    <span>+ Tambah Pertanyaan</span>
                </button>
            </div>

            <div class="space-y-3">
                <template x-for="(q, index) in questionsList" :key="q._uid">
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 space-y-2">
                        <div class="flex items-start gap-2">
                            <span class="px-2 py-1 rounded-md text-xs font-mono font-bold bg-slate-200 text-slate-700 shrink-0 mt-0.5" x-text="'Q' + (index + 1)"></span>
                            <input
                                type="hidden"
                                :name="'lks_questions[' + index + '][id]'"
                                :value="q.id"
                            />
                            <textarea
                                :name="'lks_questions[' + index + '][question]'"
                                x-model="q.question"
                                rows="2"
                                placeholder="Tuliskan pertanyaan analisis atau interpretasi untuk dijawab siswa..."
                                class="flex-1 px-3 py-1.5 text-xs rounded-lg bg-white border border-slate-200 focus:ring-1 focus:ring-emerald-500"
                            ></textarea>
                            <div class="flex flex-col sm:flex-row items-center gap-0.5 shrink-0">
                                <button
                                    type="button"
                                    @click="moveItem(questionsList, index, -1)"
                                    :disabled="index === 0"
                                    title="Geser ke atas"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-white disabled:opacity-30 cursor-pointer disabled:cursor-not-allowed"
                                >
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="18 15 12 9 6 15"/></svg>
                                </button>
                                <button
                                    type="button"
                                    @click="moveItem(questionsList, index, 1)"
                                    :disabled="index === questionsList.length - 1"
                                    title="Geser ke bawah"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-white disabled:opacity-30 cursor-pointer disabled:cursor-not-allowed"
                                >
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </button>
                                <button
                                    type="button"
                                    @click="removeQuestion(index)"
                                    x-show="questionsList.length > 1"
                                    title="Hapus pertanyaan"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                >
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                </button>
                            </div>
                        </div>

                        <div class="pl-0 sm:pl-9">
                            <label class="block text-[10px] font-semibold text-emerald-900 mb-1">
                                Kunci Acuan Jawaban Guru (Opsional · Tersembunyi dari Siswa)
                            </label>
                            <textarea
                                :name="'teacher_guide[answer_keys][' + q.id + ']'"
                                x-model="q.answerKey"
                                rows="2"
                                placeholder="Ringkasan poin jawaban ideal untuk membantu guru saat mengoreksi LKS..."
                                class="w-full px-3 py-1.5 text-[11px] rounded-lg bg-emerald-50/40 border border-emerald-200/80 text-slate-800 placeholder-slate-400 focus:bg-white focus:ring-1 focus:ring-emerald-500"
                            ></textarea>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        {{-- Panduan Persiapan & Catatan Target Guru (Rahasia Pengajar) --}}
        <div class="p-5 sm:p-6 bg-white rounded-2xl border border-emerald-200/80 shadow-2xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="key-round" class="w-4 h-4 text-emerald-700"></i>
                        <span>Panduan Persiapan &amp; Target Guru <span class="font-normal text-xs text-slate-400">(Opsional · Khusus Pengajar)</span></span>
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5">Tidak pernah ditampilkan ke akun siswa. Muncul di pratinjau guru dan panel pemeriksaan laporan.</p>
                </div>
            </div>

            <div class="space-y-1.5">
                <label for="teacher_guide_target_notes" class="text-xs font-semibold text-slate-700 block">
                    Catatan Target &amp; Fokus Koreksi Guru
                </label>
                <textarea
                    id="teacher_guide_target_notes"
                    name="teacher_guide[target_notes]"
                    x-model="teacherTargetNotes"
                    rows="2"
                    placeholder="Contoh: Pastikan siswa mencantumkan satuan aktual (ppm, mS/cm, %), membedakan simulasi vs hardware, dan tidak memalsukan pembacaan sensor..."
                    class="w-full px-3.5 py-2.5 text-xs rounded-xl bg-slate-50/70 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500"
                ></textarea>
            </div>

            <div class="space-y-2.5">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold text-slate-700">Daftar Cek Persiapan Lab Sebelum Kelas</span>
                    <button
                        type="button"
                        @click="addPrepItem()"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-[11px] font-semibold text-emerald-700 transition-colors cursor-pointer"
                    >
                        <span>+ Tambah Item Persiapan</span>
                    </button>
                </div>

                <div class="space-y-2">
                    <template x-for="(prep, pIdx) in prepList" :key="prep._uid">
                        <div class="flex items-center gap-2">
                            <span class="w-6 text-center text-[11px] font-tabular font-semibold text-slate-400" x-text="(pIdx + 1) + '.'"></span>
                            <input
                                type="text"
                                name="teacher_guide[prep_checklist][]"
                                x-model="prep.value"
                                placeholder="Misal: Kabel listrik & jalur air meja kit diperiksa kering sebelum kelas dimulai"
                                class="flex-1 px-3 py-1.5 text-xs rounded-lg bg-slate-50 border border-slate-200 focus:bg-white focus:ring-1 focus:ring-emerald-500"
                            />
                            <button
                                type="button"
                                @click="removePrepItem(pIdx)"
                                x-show="prepList.length > 1"
                                title="Hapus item persiapan"
                                class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                            >
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                            </button>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- STICKY SUMMARY & ACTION BAR                                           --}}
    {{-- ===================================================================== --}}
    <div class="sticky bottom-3 z-20 p-3.5 sm:p-4 bg-white/95 backdrop-blur-xs rounded-2xl border border-slate-200 shadow-md flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-2.5 flex-wrap text-[11px] text-slate-600">
            <span class="font-tabular">
                <strong class="text-slate-800" x-text="stepsFilledCount"></strong> Langkah •
                <template x-if="activeRubricCount === 0">
                    <span class="text-slate-500">Rubrik: Opsional</span>
                </template>
                <template x-if="activeRubricCount > 0">
                    <span>
                        Rubrik <strong :class="totalRubricWeight === 100 ? 'text-emerald-700' : 'text-rose-600'" x-text="totalRubricWeight + '%'"></strong>
                    </span>
                </template>
                • <strong class="text-slate-800" x-text="questionsFilledCount"></strong> Soal LKS
            </span>
        </div>

        <div class="flex items-center justify-between sm:justify-end gap-2 flex-wrap">
            <div class="flex items-center gap-1.5">
                <button
                    type="button"
                    x-show="activeTab !== 'identity'"
                    @click="prevTab()"
                    class="px-3 py-2 text-xs font-semibold rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 transition-colors cursor-pointer"
                >
                    ← Sebelumnya
                </button>
                <button
                    type="button"
                    x-show="activeTab !== 'evaluation'"
                    @click="nextTab()"
                    class="px-3 py-2 text-xs font-semibold rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 transition-colors cursor-pointer"
                    x-text="nextTabLabel"
                ></button>
            </div>

            <div class="flex items-center gap-2">
                <a
                    href="{{ $isEditMode ? route('modules.show', $mod->id) : route('modules.index') }}"
                    class="px-3.5 py-2 text-xs font-semibold rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 transition-colors"
                >
                    Batal
                </a>

                <button
                    type="submit"
                    class="px-4 sm:px-5 py-2 text-xs font-semibold rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition-colors inline-flex items-center gap-1.5 cursor-pointer"
                >
                    <i data-lucide="check" class="w-4 h-4"></i>
                    <span>{{ $isEditMode ? 'Simpan Perubahan' : 'Simpan Modul' }}</span>
                </button>
            </div>
        </div>
    </div>
</form>

<script>
function moduleForm() {
    let uidCounter = 1;
    const nextUid = () => 'uid_' + (uidCounter++);

    const normalizeStrings = (arr) => (Array.isArray(arr) && arr.length ? arr : ['']).map((v) => ({
        _uid: nextUid(),
        value: typeof v === 'string' ? v : (v?.value ?? ''),
    }));

    const normalizeWiring = (arr) => (Array.isArray(arr) && arr.length ? arr : [{}]).map((w) => ({
        _uid: nextUid(),
        pin: w?.pin ?? '',
        port: w?.port ?? '',
        component: w?.component ?? '',
        functionDesc: w?.functionDesc ?? '',
    }));

    const normalizeSteps = (arr) => (Array.isArray(arr) && arr.length ? arr : [{}]).map((s, idx) => ({
        _uid: nextUid(),
        stepNumber: s?.stepNumber ?? (idx + 1),
        title: typeof s === 'string' ? s : (s?.title ?? ''),
        instruction: typeof s === 'string' ? '' : (s?.instruction ?? ''),
    }));

    const normalizeRubric = (arr) => (Array.isArray(arr) && arr.length ? arr : [{}]).map((r, idx) => {
        const hasAnyDescriptor = Boolean(
            (r?.criteria?.score4 || '').trim()
            || (r?.criteria?.score3 || '').trim()
            || (r?.criteria?.score2 || '').trim()
            || (r?.criteria?.score1 || '').trim()
        );
        const resolvedId = r?.id ? String(r.id) : ('r' + (idx + 1));
        return {
            _uid: nextUid(),
            id: resolvedId,
            name: r?.name ?? '',
            weight: (r?.weight !== undefined && r?.weight !== null && r?.weight !== '') ? Number(r.weight) : '',
            isK3Gate: r?.is_k3_gate !== undefined ? Boolean(r.is_k3_gate) : (resolvedId === 'r1'),
            expanded: idx === 0 && hasAnyDescriptor,
            criteria: {
                score4: r?.criteria?.score4 ?? '',
                score3: r?.criteria?.score3 ?? '',
                score2: r?.criteria?.score2 ?? '',
                score1: r?.criteria?.score1 ?? '',
            },
        };
    });

    const normalizeQuestions = (arr, answerKeysMap) => (Array.isArray(arr) && arr.length ? arr : [{}]).map((q, idx) => {
        const resolvedId = q?.id ? String(q.id) : ('q' + (idx + 1));
        return {
            _uid: nextUid(),
            id: resolvedId,
            question: q?.question ?? '',
            answerKey: (answerKeysMap && typeof answerKeysMap[resolvedId] === 'string') ? answerKeysMap[resolvedId] : '',
        };
    });

    return {
        tabs: ['identity', 'curriculum', 'technical', 'evaluation'],
        activeTab: @js($initialTab),
        clientError: '',
        isSuperuser: {{ $isSuperuser ? 'true' : 'false' }},
        isGlobal: {{ $resolvedIsGlobal ? 'true' : 'false' }},
        schoolId: @js($resolvedSchoolId),
        title: @js((string) old('title', $isEditMode ? $mod->title : '')),
        badge: @js((string) old('badge', $isEditMode ? $mod->badge : '')),
        durationMinutes: @js((string) $resolvedDuration),
        submissionMode: @js($resolvedSubmissionMode),
        k3GateEnabled: {{ $resolvedK3GateEnabled ? 'true' : 'false' }},
        teacherTargetNotes: @js($targetNotesSeed),
        pdfError: '',
        pdfDragOver: false,
        selectedPdfName: '',
        selectedPdfSize: '',
        removePdf: {{ old('remove_pdf') ? 'true' : 'false' }},
        showWiring: {{ $hasExistingWiring ? 'true' : 'false' }},

        tujuanList: normalizeStrings(@json($tujuanSeed)),
        alatList: normalizeStrings(@json($alatSeed)),
        safetyList: normalizeStrings(@json($safetySeed)),
        prepList: normalizeStrings(@json($prepChecklistSeed)),
        wiringList: normalizeWiring(@json($wiringSeed)),
        stepsList: normalizeSteps(@json($stepsSeed)),
        rubricList: normalizeRubric(@json($rubricSeed)),
        questionsList: normalizeQuestions(@json($questionsSeed), @json($answerKeysSeed)),

        get nextTabLabel() {
            const labels = {
                identity: 'Lanjut: Kurikulum & K3 →',
                curriculum: 'Lanjut: Langkah Kerja →',
                technical: 'Lanjut: Evaluasi & LKS →',
            };
            return labels[this.activeTab] || 'Berikutnya →';
        },
        get tujuanFilledCount() {
            return this.tujuanList.filter((i) => (i.value || '').trim() !== '').length;
        },
        get alatFilledCount() {
            return this.alatList.filter((i) => (i.value || '').trim() !== '').length;
        },
        get safetyFilledCount() {
            return this.safetyList.filter((i) => (i.value || '').trim() !== '').length;
        },
        get wiringFilledCount() {
            return this.wiringList.filter((w) => (w.pin || '').trim() !== '' || (w.port || '').trim() !== '' || (w.component || '').trim() !== '').length;
        },
        get stepsFilledCount() {
            return this.stepsList.filter((s) => (s.title || '').trim() !== '' || (s.instruction || '').trim() !== '').length;
        },
        get questionsFilledCount() {
            return this.questionsList.filter((q) => (q.question || '').trim() !== '').length;
        },
        get activeRubricCount() {
            return this.rubricList.filter((r) => (r.name || '').trim() !== '').length;
        },
        get totalRubricWeight() {
            return this.rubricList.reduce((sum, r) => {
                if ((r.name || '').trim() === '') return sum;
                return sum + (parseInt(r.weight, 10) || 0);
            }, 0);
        },

        setScope(globalFlag) {
            this.isGlobal = Boolean(globalFlag);
            if (this.isGlobal) {
                this.schoolId = '';
            }
        },

        handlePdfFile(file) {
            this.pdfError = '';
            if (!file) return;
            if (file.type && file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) {
                this.pdfError = 'Berkas harus berformat PDF (.pdf).';
                this.clearSelectedPdf();
                return;
            }
            if (file.size > 20 * 1024 * 1024) {
                const mb = (file.size / (1024 * 1024)).toFixed(1);
                this.pdfError = `Ukuran berkas (${mb} MB) melebihi batas maksimal 20 MB. Silakan kompres PDF terlebih dahulu.`;
                this.clearSelectedPdf();
                return;
            }
            this.selectedPdfName = file.name;
            this.selectedPdfSize = file.size >= 1024 * 1024
                ? (file.size / (1024 * 1024)).toFixed(1) + ' MB'
                : Math.max(1, Math.round(file.size / 1024)) + ' KB';
            this.removePdf = false;
        },

        handlePdfDrop(event) {
            this.pdfDragOver = false;
            const file = event.dataTransfer?.files?.[0];
            if (!file) return;
            const dt = new DataTransfer();
            dt.items.add(file);
            if (this.$refs.pdfInput) {
                this.$refs.pdfInput.files = dt.files;
            }
            this.handlePdfFile(file);
        },

        clearSelectedPdf() {
            if (this.$refs.pdfInput) {
                this.$refs.pdfInput.value = '';
            }
            this.selectedPdfName = '';
            this.selectedPdfSize = '';
        },

        prevTab() {
            const idx = this.tabs.indexOf(this.activeTab);
            if (idx > 0) this.activeTab = this.tabs[idx - 1];
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        nextTab() {
            const idx = this.tabs.indexOf(this.activeTab);
            if (idx < this.tabs.length - 1) this.activeTab = this.tabs[idx + 1];
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        moveItem(list, index, delta) {
            const target = index + delta;
            if (target < 0 || target >= list.length) return;
            const [item] = list.splice(index, 1);
            list.splice(target, 0, item);
        },

        addTujuan() {
            this.tujuanList.push({ _uid: nextUid(), value: '' });
        },
        removeTujuan(index) {
            this.tujuanList.splice(index, 1);
        },

        addAlat() {
            this.alatList.push({ _uid: nextUid(), value: '' });
        },
        removeAlat(index) {
            this.alatList.splice(index, 1);
        },

        addSafety() {
            this.safetyList.push({ _uid: nextUid(), value: '' });
        },
        removeSafety(index) {
            this.safetyList.splice(index, 1);
        },
        loadSafetyPreset() {
            const defaults = [
                'Tempat kerja rapi, jalur air terpisah dari listrik dan tidak ada kabel rusak.',
                'Instruksi guru dan manual perangkat sudah dibaca.',
                'Identitas sensor, satuan, waktu dan kondisi koneksi diperiksa.',
                'Bahan kimia/pupuk atau pompa hanya digunakan bila diizinkan dan aman.',
            ];
            const isSingleEmpty = this.safetyList.length === 1 && !(this.safetyList[0].value || '').trim();
            if (isSingleEmpty) {
                this.safetyList = defaults.map((v) => ({ _uid: nextUid(), value: v }));
                return;
            }
            const existing = new Set(this.safetyList.map((s) => (s.value || '').trim().toLowerCase()));
            defaults.forEach((v) => {
                if (!existing.has(v.toLowerCase())) {
                    this.safetyList.push({ _uid: nextUid(), value: v });
                }
            });
        },

        addPrepItem() {
            this.prepList.push({ _uid: nextUid(), value: '' });
        },
        removePrepItem(index) {
            this.prepList.splice(index, 1);
        },

        addWiring() {
            this.wiringList.push({ _uid: nextUid(), pin: '', port: '', component: '', functionDesc: '' });
        },
        removeWiring(index) {
            this.wiringList.splice(index, 1);
        },
        loadWiringPreset() {
            const presets = [
                { pin: 'VCC_EXT', port: 'Terminal Block 1', component: 'Catu Daya 12V DC', functionDesc: 'Sumber daya utama probe terisolasi' },
                { pin: 'RS485_A / B', port: 'Terminal Block 2', component: 'Modul MAX485', functionDesc: 'Jalur diferensial transmisi Modbus RTU' },
                { pin: 'RLY_1 s.d 4', port: 'Relay Board 4-CH', component: 'Relay 10A 250VAC', functionDesc: 'Kontrol pompa, valve, kipas, lampu' },
            ];
            const isSingleEmpty = this.wiringList.length === 1
                && !this.wiringList[0].pin
                && !this.wiringList[0].port
                && !this.wiringList[0].component;

            if (isSingleEmpty) {
                this.wiringList = presets.map((p) => ({ _uid: nextUid(), ...p }));
                return;
            }

            const existingPins = new Set(this.wiringList.map((w) => (w.pin || '').trim().toLowerCase()));
            presets.forEach((p) => {
                if (!existingPins.has(p.pin.toLowerCase())) {
                    this.wiringList.push({ _uid: nextUid(), ...p });
                }
            });
        },

        addStep() {
            this.stepsList.push({ _uid: nextUid(), stepNumber: this.stepsList.length + 1, title: '', instruction: '' });
        },
        removeStep(index) {
            this.stepsList.splice(index, 1);
        },

        addRubric() {
            const maxNum = this.rubricList.reduce((max, r) => {
                const m = /^r(\d+)$/i.exec(r.id || '');
                return m ? Math.max(max, parseInt(m[1], 10)) : max;
            }, this.rubricList.length);
            const remaining = Math.max(0, 100 - this.totalRubricWeight);

            this.rubricList.push({
                _uid: nextUid(),
                id: 'r' + (maxNum + 1),
                name: '',
                weight: (this.totalRubricWeight > 0 && remaining > 0) ? remaining : '',
                isK3Gate: false,
                expanded: false,
                criteria: { score4: '', score3: '', score2: '', score1: '' },
            });
        },
        removeRubric(index) {
            this.rubricList.splice(index, 1);
        },
        distributeWeights() {
            if (!this.rubricList.length) return;
            const count = this.rubricList.length;
            const base = Math.floor(100 / count);
            let remainder = 100 - (base * count);
            this.rubricList.forEach((r) => {
                r.weight = base + (remainder > 0 ? 1 : 0);
                if (remainder > 0) remainder--;
            });
        },
        fillCriterionDescriptors(r) {
            r.criteria = {
                score4: 'Mandiri, tepat, dan aman sesuai SOP tanpa pelanggaran K3.',
                score3: 'Baik dan sesuai prosedur dengan sedikit koreksi dari guru.',
                score2: 'Cukup, namun masih memerlukan bimbingan dalam pelaksanaan atau pencatatan.',
                score1: 'Belum memenuhi standar prosedur atau keselamatan kerja.',
            };
        },
        loadStandardRubric() {
            const standardAspects = [
                {
                    id: 'r1',
                    name: 'Keselamatan dan ketaatan SOP',
                    weight: 25,
                    isK3Gate: true,
                    criteria: {
                        score4: 'Menerapkan seluruh prosedur K3 secara mandiri, tepat, dan aman tanpa pelanggaran.',
                        score3: 'Mematuhi SOP dan K3 dengan baik dengan sedikit koreksi dari guru.',
                        score2: 'Masih memerlukan bimbingan dalam menerapkan aturan K3 atau urutan SOP.',
                        score1: 'Belum memenuhi standar keselamatan kerja (wajib lulus K3 tanpa pengecualian).',
                    },
                },
                {
                    id: 'r2',
                    name: 'Akurasi pencatatan dan satuan',
                    weight: 25,
                    isK3Gate: false,
                    criteria: {
                        score4: 'Mencatat data lengkap dengan satuan, waktu, dan identitas sampel/alat secara tepat.',
                        score3: 'Pencatatan data baik dan akurat dengan koreksi minor pada format atau satuan.',
                        score2: 'Data tercatat namun satuan kurang konsisten atau masih memerlukan bimbingan.',
                        score1: 'Data tidak lengkap, tanpa satuan, atau tidak dapat ditelusuri.',
                    },
                },
                {
                    id: 'r3',
                    name: 'Penguasaan materi dan analisis',
                    weight: 25,
                    isK3Gate: false,
                    criteria: {
                        score4: 'Menganalisis temuan dengan logis, menjelaskan keterbatasan data, dan tepat konsep.',
                        score3: 'Memahami materi inti dan menjawab pertanyaan analisis dengan baik.',
                        score2: 'Pemahaman masih terbatas pada deskripsi dasar dan memerlukan bimbingan.',
                        score1: 'Belum mampu menghubungkan data pengamatan dengan konsep agronomi/sistem.',
                    },
                },
                {
                    id: 'r4',
                    name: 'Kelengkapan luaran dan kerja sama',
                    weight: 25,
                    isK3Gate: false,
                    criteria: {
                        score4: 'Seluruh luaran lengkap, rapi, tepat waktu, dan pembagian peran kelompok berjalan baik.',
                        score3: 'Luaran lengkap dengan perbaikan minor dan koordinasi tim berjalan baik.',
                        score2: 'Sebagian luaran belum lengkap atau kerja sama kelompok kurang merata.',
                        score1: 'Luaran belum terkumpul dan tidak berpartisipasi aktif dalam kelompok.',
                    },
                },
            ];

            this.rubricList = standardAspects.map((item) => ({
                _uid: nextUid(),
                ...item,
                expanded: false,
            }));
        },

        addQuestion() {
            const maxNum = this.questionsList.reduce((max, q) => {
                const m = /^q(\d+)$/i.exec(q.id || '');
                return m ? Math.max(max, parseInt(m[1], 10)) : max;
            }, this.questionsList.length);

            this.questionsList.push({
                _uid: nextUid(),
                id: 'q' + (maxNum + 1),
                question: '',
                answerKey: '',
            });
        },
        removeQuestion(index) {
            this.questionsList.splice(index, 1);
        },

        handleSubmit(event) {
            this.clientError = '';

            if ((this.title || '').trim() === '') {
                event.preventDefault();
                this.activeTab = 'identity';
                this.clientError = 'Judul Modul wajib diisi sebelum menyimpan.';
                this.$nextTick(() => document.getElementById('title')?.focus());
                return;
            }

            if ((this.badge || '').trim() === '') {
                event.preventDefault();
                this.activeTab = 'identity';
                this.clientError = 'Topik / Kategori Modul wajib diisi.';
                this.$nextTick(() => document.getElementById('badge')?.focus());
                return;
            }

            const dur = parseInt(this.durationMinutes, 10);
            if (!dur || dur < 15 || dur > 600) {
                event.preventDefault();
                this.activeTab = 'identity';
                this.clientError = 'Durasi modul harus berada di antara 15 hingga 600 menit.';
                this.$nextTick(() => document.getElementById('duration_minutes')?.focus());
                return;
            }

            if (this.isSuperuser && !this.isGlobal && !this.schoolId) {
                event.preventDefault();
                this.activeTab = 'identity';
                this.clientError = 'Sekolah mitra wajib dipilih ketika Mode Kustom Sekolah aktif.';
                this.$nextTick(() => document.getElementById('school_id')?.focus());
                return;
            }

            if (this.activeRubricCount > 0 && this.totalRubricWeight !== 100) {
                event.preventDefault();
                this.activeTab = 'evaluation';
                this.clientError = `Total bobot seluruh kriteria rubrik aktif harus 100% (saat ini ${this.totalRubricWeight}%). Gunakan tombol "Bagi Rata 100%" atau sesuaikan bobot.`;
                return;
            }
        },
    };
}
</script>
