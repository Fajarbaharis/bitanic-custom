@extends('layouts.app')

@section('content')
@php
    $isEvaluator = $user && ($user->isGuru() || $user->isSuperuser() || $user->isAdmin());
    $isSiswa = (bool) $user?->isSiswa();
    $hasActiveFilters = (bool) ($normalizedStatus || $currentModuleId || $currentClass || ($currentSearch ?? '') !== '');

    $baseFilterParams = array_filter([
        'school_id' => ! empty($isSuperuser) && ! empty($selectedSchoolId) ? $selectedSchoolId : null,
        'module_id' => $currentModuleId ?: null,
        'class' => ! $isSiswa && $currentClass ? $currentClass : null,
        'q' => ! $isSiswa && ($currentSearch ?? '') !== '' ? $currentSearch : null,
    ], fn ($v) => $v !== null && $v !== '');

    $exportUrl = route('reports.export', array_filter([
        ...$baseFilterParams,
        'status' => $normalizedStatus ?: null,
    ], fn ($v) => $v !== null && $v !== ''));
@endphp

<div class="space-y-6">
    <!-- Page Header -->
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end justify-between border-b border-slate-200/80 pb-4">
        <div class="min-w-0">
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('academic')],
                ['label' => 'Laporan Praktikum'],
            ]" />
            <h1 class="text-page-title text-slate-900">
                {{ $isSiswa ? 'Laporan Praktikum Saya' : 'Laporan Praktikum' }}
            </h1>
            <p class="text-supporting text-slate-500 mt-1">
                {{ $isSiswa
                    ? 'Pantau status pengumpulan LKS, bukti telemetri sensor, catatan revisi, dan nilai rubrik Anda.'
                    : 'Pengumpulan, pemeriksaan LKS digital, verifikasi bukti telemetri, dan penilaian rubrik 4-skala siswa.' }}
            </p>
        </div>

        <div class="flex items-center gap-2.5 shrink-0 flex-wrap">
            @if(! empty($isSuperuser) && $schools->isNotEmpty())
                <form method="GET" action="{{ route('reports.index') }}" class="flex items-center gap-2">
                    <label for="school_id" class="text-xs font-medium text-slate-600">Sekolah:</label>
                    <select
                        id="school_id"
                        name="school_id"
                        onchange="this.form.requestSubmit()"
                        class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-600 shadow-2xs cursor-pointer"
                    >
                        <option value="">Semua Sekolah</option>
                        @foreach($schools as $school)
                            <option value="{{ $school->id }}" @selected((string) $selectedSchoolId === (string) $school->id)>
                                {{ $school->name }}
                            </option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>
    </header>

    <!-- Turbo Frame: Quick Status Tabs + Filter Bar + Reports Table -->
    <turbo-frame id="reports_table" target="_top" class="block space-y-4">
        <!-- Filter Bar -->
        <div
            class="bg-white border border-slate-200/80 rounded-2xl p-3.5 sm:p-4 shadow-2xs"
            x-data="{ search: @js($currentSearch ?? ''), isSearching: false }"
            @turbo:submit-start.window="if ($event.detail?.form?.id === 'reports-filter-form') isSearching = true"
            @turbo:submit-end.window="if ($event.detail?.form?.id === 'reports-filter-form') isSearching = false"
        >
            @php
                $statusTabs = [
                    ['key' => '', 'label' => 'Semua Status', 'count' => $stats['total']],
                    ['key' => 'submitted', 'label' => 'Menunggu Review', 'count' => $stats['submitted']],
                    ['key' => 'revision', 'label' => 'Perlu Revisi', 'count' => $stats['revision']],
                    ['key' => 'graded', 'label' => 'Selesai Dinilai', 'count' => $stats['graded']],
                ];
                if (! $isSiswa) {
                    $statusTabs[] = ['key' => 'not_submitted', 'label' => 'Belum Kumpul', 'count' => (int) ($stats['not_submitted'] ?? 0)];
                }
                if ($stats['draft'] > 0 || $normalizedStatus === 'draft') {
                    $statusTabs[] = ['key' => 'draft', 'label' => 'Draft', 'count' => $stats['draft']];
                }
            @endphp

            <form
                id="reports-filter-form"
                method="GET"
                action="{{ route('reports.index') }}"
                data-turbo-frame="reports_table"
                data-turbo-action="replace"
                class="flex flex-col lg:flex-row lg:items-center gap-2.5"
            >
                @if($isSuperuser && $selectedSchoolId)
                    <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
                @endif

                @if(! $isSiswa)
                    <div class="relative flex-1 min-w-[240px]">
                        <template x-if="!isSearching">
                            <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                        </template>
                        <template x-if="isSearching">
                            <svg class="w-4 h-4 text-emerald-600 animate-spin absolute left-3 top-1/2 -translate-y-1/2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                        </template>
                        <input
                            type="text"
                            id="q"
                            name="q"
                            x-model="search"
                            @input.debounce.450ms="$el.form.requestSubmit()"
                            placeholder="Cari nama siswa, NISN, atau kelompok..."
                            aria-label="Cari nama siswa, NISN, atau kelompok"
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg pl-9 pr-8 py-2 text-slate-800 placeholder:text-slate-400 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                        >
                        <button
                            type="button"
                            x-show="search.length > 0"
                            x-cloak
                            @click="search = ''; $nextTick(() => $el.form.requestSubmit())"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 p-0.5 rounded-full text-slate-400 hover:text-slate-600 hover:bg-slate-200 transition-colors cursor-pointer"
                            title="Bersihkan pencarian"
                            aria-label="Bersihkan pencarian"
                        >
                            <i data-lucide="x" class="w-3.5 h-3.5"></i>
                        </button>
                    </div>
                @endif

                <div class="grid grid-cols-1 sm:grid-cols-3 lg:flex lg:items-center gap-2.5 shrink-0">
                    <div class="lg:w-44">
                        <select
                            id="status"
                            name="status"
                            onchange="this.form.requestSubmit()"
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-2 focus:ring-emerald-600 cursor-pointer"
                            aria-label="Filter status laporan"
                        >
                            @foreach($statusTabs as $tab)
                                <option value="{{ $tab['key'] }}" @selected((string) ($normalizedStatus ?? '') === (string) $tab['key'])>
                                    {{ $tab['label'] }} ({{ $tab['count'] }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="lg:w-56">
                        <select
                            id="module_id"
                            name="module_id"
                            onchange="this.form.requestSubmit()"
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-2 focus:ring-emerald-600 cursor-pointer"
                            aria-label="Filter modul praktikum"
                        >
                            <option value="">Semua Modul Praktikum</option>
                            @foreach($modules as $m)
                                <option value="{{ $m->id }}" @selected((string) $currentModuleId === (string) $m->id)>
                                    #{{ $m->meeting_number }} — {{ $m->title }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    @if(! $isSiswa && isset($classrooms) && $classrooms->isNotEmpty())
                        <div class="lg:w-40">
                            <select
                                id="class"
                                name="class"
                                onchange="this.form.requestSubmit()"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-2 focus:ring-emerald-600 cursor-pointer"
                                aria-label="Filter kelas"
                            >
                                <option value="">Semua Kelas</option>
                                @foreach($classrooms as $cls)
                                    <option value="{{ $cls->name }}" @selected((string) $currentClass === (string) $cls->name || (string) $currentClass === (string) $cls->id)>
                                        {{ $cls->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>

                @if($hasActiveFilters)
                    <a
                        href="{{ route('reports.index', array_filter(['school_id' => $isSuperuser && $selectedSchoolId ? $selectedSchoolId : null])) }}"
                        data-turbo-frame="reports_table"
                        data-turbo-action="replace"
                        class="inline-flex items-center justify-center px-2.5 py-2 text-xs font-semibold text-rose-600 hover:text-rose-700 hover:bg-rose-50 rounded-lg transition-colors"
                    >
                        Reset Filter
                    </a>
                @endif
            </form>
        </div>

        <!-- Reports List / Table Card -->
        <div class="rounded-2xl bg-white border border-slate-200/80 shadow-2xs overflow-hidden">
            <!-- Desktop Table View -->
            <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-200/80 bg-slate-50/80 text-slate-500 font-bold uppercase tracking-wider text-[11px]">
                            @if(! $isSiswa)
                                <th class="py-3 px-4">Praktikan</th>
                            @endif
                            <th class="py-3 px-4">Modul &amp; Perangkat</th>
                            <th class="py-3 px-4">Snapshot Telemetri</th>
                            @if($isSiswa)
                                <th class="py-3 px-4">Catatan Guru</th>
                            @endif
                            <th class="py-3 px-4">Waktu Kumpul</th>
                            <th class="py-3 px-4 text-center">Status</th>
                            <th class="py-3 px-4 text-center">Nilai</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse($reports as $r)
                            @php
                                $snap = $r->telemetry_snapshot ?? [];
                                $hasTelemetry = ! empty($snap) && (
                                    ($snap['has_telemetry'] ?? null) === true
                                    || (! array_key_exists('has_telemetry', $snap) && (isset($snap['ph']) || isset($snap['moisture']) || isset($snap['humidity']) || isset($snap['ec'])))
                                );
                                $moistureVal = $snap['moisture'] ?? $snap['humidity'] ?? null;
                                $provenance = $snap['provenance'] ?? null;
                                $provenanceBadge = match ($provenance) {
                                    'hardware' => ['label' => 'Hardware', 'classes' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                                    'simulation' => ['label' => 'Simulasi', 'classes' => 'bg-indigo-50 text-indigo-700 border-indigo-200'],
                                    'fixture' => ['label' => 'Fixture', 'classes' => 'bg-slate-100 text-slate-700 border-slate-200'],
                                    default => null,
                                };
                                $studentName = $r->user->name ?? 'Siswa Praktikan';
                                $studentClass = $r->user?->profile?->classroom?->name ?? $r->user?->profile?->class_grade ?? 'Kelas ATPH';
                                $submittedAt = $r->latestAttempt?->submitted_at ?? $r->created_at;
                                $submittedWib = $submittedAt ? $submittedAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') : '—';
                                $attemptNum = (int) ($r->attempt_count ?? 1);
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                @if(! $isSiswa)
                                     <td class="py-3 px-4">
                                         <div class="min-w-0">
                                             <div class="font-semibold text-slate-900 truncate">{{ $studentName }}</div>
                                             <div class="text-[11px] text-slate-500 mt-0.5 flex items-center gap-1.5 whitespace-nowrap">
                                                 <span class="font-tabular">{{ $r->user->profile->identifier_number ?? 'NISN —' }}</span>
                                                 <span class="text-slate-300">&bull;</span>
                                                 <span>{{ $studentClass }}</span>
                                             </div>
                                             @if($r->studentGroup)
                                                 <div class="text-[10px] text-indigo-700 font-medium mt-0.5 truncate">
                                                     Kelompok: {{ $r->studentGroup->name }}@if($r->getAttribute('is_group_member_proxy')) · Anggota @endif
                                                 </div>
                                             @endif
                                         </div>
                                     </td>
                                 @endif

                                 <td class="py-3 px-4">
                                     @if($r->status === 'not_submitted')
                                         <span class="text-slate-400 italic text-[11px]">Belum ada laporan masuk</span>
                                     @else
                                         <div class="font-medium text-slate-900 line-clamp-1" title="#{{ $r->module->meeting_number ?? '-' }} {{ $r->module->title ?? '-' }}">
                                             #{{ $r->module->meeting_number ?? '-' }} {{ $r->module->title ?? '-' }}
                                         </div>
                                         <div class="flex items-center gap-1.5 mt-0.5 text-[11px] text-slate-500 flex-wrap">
                                             <span>{{ $r->module->badge ?? 'Praktikum' }}</span>
                                             @if($isSiswa && $r->studentGroup)
                                                 <span class="text-slate-300">&bull;</span>
                                                 <span class="text-indigo-700 font-medium">Kelompok: {{ $r->studentGroup->name }}</span>
                                             @endif
                                             @if($r->device)
                                                 <span class="text-slate-300">&bull;</span>
                                                 <span class="font-mono text-slate-600">{{ $r->device->code }}</span>
                                             @endif
                                             @if($r->schedule)
                                                 <span class="text-slate-300">&bull;</span>
                                                 <span class="font-tabular whitespace-nowrap">
                                                     {{ $r->schedule->activity_date?->format('d/m/Y') }}@if($r->schedule->start_time && $r->schedule->end_time) ({{ substr($r->schedule->start_time, 0, 5) }}-{{ substr($r->schedule->end_time, 0, 5) }})@endif
                                                 </span>
                                             @endif
                                         </div>
                                     @endif
                                 </td>

                                 <td class="py-3 px-4">
                                     @if($r->status === 'not_submitted')
                                         <span class="text-slate-400 text-[11px]">—</span>
                                     @elseif($hasTelemetry)
                                         <div class="font-tabular text-[11px] text-slate-700 whitespace-nowrap">
                                             <span class="text-slate-400">pH</span> {{ $snap['ph'] ?? '-' }}
                                             <span class="text-slate-300 mx-1">&middot;</span>
                                             <span class="text-slate-400">Lengas</span> {{ $moistureVal ?? '-' }}%
                                             <span class="text-slate-300 mx-1">&middot;</span>
                                             <span class="text-slate-400">EC</span> {{ $snap['ec'] ?? '-' }}
                                         </div>
                                         @if($provenanceBadge)
                                             <div class="mt-0.5">
                                                 <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium border whitespace-nowrap {{ $provenanceBadge['classes'] }}">
                                                     {{ $provenanceBadge['label'] }}
                                                 </span>
                                             </div>
                                         @endif
                                     @else
                                         <span class="text-slate-400 italic text-[11px]">
                                             {{ $snap['message'] ?? 'Tidak ada snapshot' }}
                                         </span>
                                     @endif
                                 </td>

                                 @if($isSiswa)
                                     <td class="py-3 px-4 max-w-xs">
                                         @if($r->teacher_feedback)
                                             <p class="text-[11px] text-slate-700 line-clamp-2" title="{{ $r->teacher_feedback }}">
                                                 {{ $r->teacher_feedback }}
                                             </p>
                                         @else
                                             <span class="text-[11px] text-slate-400 italic">Belum ada catatan</span>
                                         @endif
                                     </td>
                                 @endif

                                 <td class="py-3 px-4 whitespace-nowrap">
                                     @if($r->status === 'not_submitted')
                                         <span class="text-slate-400 text-[11px]">—</span>
                                     @else
                                         <div class="font-tabular text-[11px] text-slate-700 font-medium">
                                             {{ $submittedWib }} WIB
                                         </div>
                                         @if($attemptNum > 1)
                                             <div class="text-[10px] text-slate-400 mt-0.5 font-tabular">
                                                 Percobaan ke-{{ $attemptNum }}
                                             </div>
                                         @endif
                                     @endif
                                 </td>

                                <td class="py-3 px-4 text-center whitespace-nowrap">
                                    @if($r->status === 'graded')
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>Selesai Dinilai
                                        </span>
                                    @elseif($r->status === 'submitted')
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>Menunggu Review
                                        </span>
                                    @elseif($r->status === 'revision')
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 text-rose-800 border border-rose-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>Perlu Revisi
                                        </span>
                                    @elseif($r->status === 'not_submitted')
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>Belum Mengumpulkan
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>Draft
                                        </span>
                                    @endif

                                    @if($r->status === 'graded')
                                        @if($r->k3_passed === false)
                                            <div class="mt-1">
                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800">
                                                    Remedial K3
                                                </span>
                                            </div>
                                        @elseif($r->competency_status === 'needs_guidance')
                                            <div class="mt-1">
                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                                                    Perlu Pendampingan
                                                </span>
                                            </div>
                                        @endif
                                    @endif
                                </td>

                                <td class="py-3 px-4 text-center font-tabular font-semibold text-sm whitespace-nowrap">
                                    @if($r->final_grade !== null)
                                        <span class="{{ $r->k3_passed === false ? 'text-rose-700' : 'text-slate-900' }}">{{ rtrim(rtrim(number_format((float) $r->final_grade, 1), '0'), '.') }}</span>
                                        <span class="text-[11px] text-slate-400 font-normal">/100</span>
                                    @else
                                        <span class="text-slate-400 font-normal text-xs">—</span>
                                    @endif
                                </td>

                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    @if($r->status === 'not_submitted')
                                        <span class="text-[11px] text-slate-400 italic">Menunggu siswa</span>
                                    @else
                                        <div class="inline-flex items-center justify-end gap-1.5">
                                            @php
                                                $sessionDeviceId = $r->schedule?->device_id ?? $r->device_id;
                                                $sessionDate = $r->schedule?->activity_date?->format('Y-m-d');
                                            @endphp
                                            @if($r->schedule && $sessionDeviceId && $sessionDate)
                                                <a
                                                    href="{{ route('telemetry.history', array_filter([
                                                        'school_id' => ! empty($isSuperuser) && ! empty($selectedSchoolId) ? $selectedSchoolId : null,
                                                        'device_id' => $sessionDeviceId,
                                                        'start_date' => $sessionDate,
                                                        'end_date' => $sessionDate,
                                                        'start_time' => $r->schedule->start_time ? substr($r->schedule->start_time, 0, 5) : null,
                                                        'end_time' => $r->schedule->end_time ? substr($r->schedule->end_time, 0, 5) : null,
                                                    ])) }}"
                                                    class="p-1.5 rounded-lg bg-white hover:bg-emerald-50 text-slate-500 hover:text-emerald-700 border border-slate-200 transition-colors inline-flex items-center justify-center"
                                                    title="Lihat riwayat telemetri sensor selama sesi praktikum"
                                                    aria-label="Lihat Telemetri"
                                                >
                                                    <i data-lucide="activity" class="w-3.5 h-3.5"></i>
                                                </a>
                                            @endif

                                            @if($isSiswa && in_array($r->status, ['revision', 'draft'], true))
                                                <a
                                                    href="{{ route('modules.show', ['id' => $r->module_id ?? 1, 'tab' => 'lks']) }}"
                                                    class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-semibold text-xs transition-colors inline-flex items-center gap-1"
                                                >
                                                    <span>{{ $r->status === 'revision' ? 'Perbaiki' : 'Lanjutkan' }}</span>
                                                </a>
                                            @endif

                                            <a
                                                href="{{ route('reports.show', $r->id) }}"
                                                class="px-2.5 py-1.5 rounded-lg {{ $isEvaluator && $r->status === 'submitted' ? 'bg-[#0c3c26] hover:bg-[#082819] text-white' : 'bg-slate-100 hover:bg-emerald-50 hover:text-emerald-800 text-slate-700' }} font-semibold text-xs transition-colors inline-flex items-center gap-1"
                                            >
                                                <span>
                                                    @if($isEvaluator)
                                                        {{ $r->status === 'graded' ? 'Ubah Nilai' : 'Periksa' }}
                                                    @else
                                                        Detail
                                                    @endif
                                                </span>
                                                <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                                            </a>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $isSiswa ? 7 : 7 }}" class="py-12 px-4 text-center text-slate-400">
                                    <div class="w-12 h-12 rounded-2xl bg-slate-50 border border-slate-200 text-slate-400 flex items-center justify-center mx-auto mb-3">
                                        <i data-lucide="file-text" class="w-6 h-6"></i>
                                    </div>
                                    <h3 class="text-sm font-semibold text-slate-800">Belum Ada Laporan Praktikum</h3>
                                    <p class="text-xs text-slate-500 mt-1 max-w-sm mx-auto">
                                        @if($hasActiveFilters)
                                            Tidak ada laporan praktikum yang sesuai dengan kombinasi filter atau pencarian saat ini.
                                        @else
                                            Pengumpulan laporan praktikum akan tampil di sini setelah siswa mengumpulkan LKS dari modul praktikum.
                                        @endif
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Mobile Card List View (< 768px) -->
            <div class="md:hidden divide-y divide-slate-100">
                @forelse($reports as $r)
                    @php
                        $snap = $r->telemetry_snapshot ?? [];
                        $hasTelemetry = ! empty($snap) && (
                            ($snap['has_telemetry'] ?? null) === true
                            || (! array_key_exists('has_telemetry', $snap) && (isset($snap['ph']) || isset($snap['moisture']) || isset($snap['humidity']) || isset($snap['ec'])))
                        );
                        $moistureVal = $snap['moisture'] ?? $snap['humidity'] ?? null;
                        $provenance = $snap['provenance'] ?? null;
                        $provenanceLabel = match ($provenance) {
                            'hardware' => 'Hardware',
                            'simulation' => 'Simulasi',
                            'fixture' => 'Fixture',
                            default => null,
                        };
                        $studentClass = $r->user?->profile?->classroom?->name ?? $r->user?->profile?->class_grade ?? 'Kelas ATPH';
                        $submittedAt = $r->latestAttempt?->submitted_at ?? $r->created_at;
                        $submittedWib = $submittedAt ? $submittedAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') : '—';
                    @endphp
                    <div class="p-4 space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                @if(! $isSiswa)
                                    <div class="text-sm font-semibold text-slate-900 truncate">{{ $r->user->name ?? 'Siswa Praktikan' }}</div>
                                    <div class="text-[11px] text-slate-500">
                                        <span class="font-tabular">{{ $r->user->profile->identifier_number ?? 'NISN —' }}</span> · {{ $studentClass }}
                                    </div>
                                @endif
                                @if($r->studentGroup)
                                    <div class="text-[10px] text-indigo-700 font-medium mt-0.5">
                                        Kelompok: {{ $r->studentGroup->name }}@if(! $isSiswa && $r->getAttribute('is_group_member_proxy')) · Anggota @endif
                                    </div>
                                @endif
                                <div class="text-xs font-semibold text-slate-800 {{ ! $isSiswa ? 'mt-1.5' : '' }}">
                                    @if($r->status === 'not_submitted')
                                        <span class="text-slate-400 italic font-normal">Belum ada laporan masuk</span>
                                    @else
                                        #{{ $r->module->meeting_number ?? '-' }} {{ $r->module->title ?? '-' }}
                                    @endif
                                </div>
                            </div>

                            <div class="shrink-0 text-right">
                                @if($r->final_grade !== null)
                                    <div class="text-base font-bold {{ $r->k3_passed === false ? 'text-rose-700' : 'text-slate-900' }} font-tabular">
                                        {{ rtrim(rtrim(number_format((float) $r->final_grade, 1), '0'), '.') }}<span class="text-[11px] text-slate-400 font-normal">/100</span>
                                    </div>
                                @endif
                                @if($r->status === 'graded')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">Selesai Dinilai</span>
                                @elseif($r->status === 'submitted')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">Menunggu Review</span>
                                @elseif($r->status === 'revision')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 text-rose-800 border border-rose-200">Perlu Revisi</span>
                                @elseif($r->status === 'not_submitted')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">Belum Mengumpulkan</span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">Draft</span>
                                @endif

                                @if($r->status === 'graded' && $r->k3_passed === false)
                                    <div class="mt-1">
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800">Remedial K3</span>
                                    </div>
                                @endif
                            </div>
                        </div>

                        @if($r->status !== 'not_submitted')
                            <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-tabular text-slate-600">
                                @if($hasTelemetry)
                                    <span class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200">pH: {{ $snap['ph'] ?? '-' }}</span>
                                    <span class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200">Lengas: {{ $moistureVal ?? '-' }}%</span>
                                    <span class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200">EC: {{ $snap['ec'] ?? '-' }}</span>
                                    @if($provenanceLabel)
                                        <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-sans font-semibold text-[10px]">{{ $provenanceLabel }}</span>
                                    @endif
                                @else
                                    <span class="text-slate-400 italic font-sans">{{ $snap['message'] ?? 'Tidak ada snapshot' }}</span>
                                @endif
                            </div>

                            @if($isSiswa && $r->teacher_feedback)
                                <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200/70 text-[11px] text-slate-700">
                                    <span class="font-semibold text-slate-800">Catatan Guru:</span> {{ $r->teacher_feedback }}
                                </div>
                            @endif

                            <div class="flex items-center justify-between gap-2 pt-1">
                                <span class="text-[11px] text-slate-500 font-tabular">
                                    {{ $submittedWib }} WIB · Ke-{{ $r->attempt_count ?? 1 }}
                                </span>
                                <a
                                    href="{{ route('reports.show', $r->id) }}"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg {{ $isEvaluator && $r->status === 'submitted' ? 'bg-[#0c3c26] text-white' : 'bg-slate-100 text-slate-700' }} text-xs font-semibold"
                                >
                                    <span>{{ $isEvaluator ? ($r->status === 'graded' ? 'Lihat Nilai' : 'Periksa & Nilai') : 'Lihat Detail' }}</span>
                                    <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                                </a>
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="py-10 px-4 text-center text-slate-400">
                        <p class="text-sm font-semibold text-slate-800">Belum Ada Laporan Praktikum</p>
                        <p class="text-xs text-slate-500 mt-1">
                            {{ $hasActiveFilters ? 'Tidak ada laporan yang cocok dengan filter aktif.' : 'Laporan yang dikumpulkan siswa akan tampil di sini.' }}
                        </p>
                    </div>
                @endforelse
            </div>

            <x-table-pagination :paginator="$reports" class="border-t border-slate-100" />
        </div>
    </turbo-frame>
</div>
@endsection
