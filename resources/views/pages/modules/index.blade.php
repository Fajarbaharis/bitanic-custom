@extends('layouts.app')

@section('content')
<div class="space-y-6">
    <!-- Unboxed Header & Contextual Toolbar matching approved Bitanic baseline -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="space-y-1">
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('modules')],
                ['label' => 'Modul Praktikum'],
            ]" />
            <h1 class="text-2xl font-bold text-slate-900 tracking-tight font-sans">
                Modul Praktikum
            </h1>
            <p class="text-xs text-slate-500">
                {{ $isSuperuser ? 'Materi dan panduan kegiatan praktikum pertanian presisi • Standar Kurikulum Merdeka ATPH 4.0' : 'Materi dan panduan kegiatan praktikum pertanian presisi • 12 Modul Kurikulum Merdeka ATPH 4.0 & Modul Kustom Sekolah' }}
            </p>
        </div>

        <div class="flex items-center gap-3 shrink-0 flex-wrap">
            @can('create', App\Models\ModulePracticum::class)
                <a
                    href="{{ route('modules.create') }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-2xs transition-colors"
                >
                    <i data-lucide="plus-circle" class="w-4 h-4"></i>
                    <span>{{ $isSuperuser ? 'Tambah Modul Praktikum' : 'Tambah Modul Kustom' }}</span>
                </a>
            @endcan
        </div>
    </div>

    {{-- Segmented Navigation Tabs (National Core & School Custom) --}}
    <div class="flex items-center justify-between border-b border-slate-200/90 gap-4">
        <div class="flex items-center gap-2 overflow-x-auto">
            @if($usesNationalModules ?? true)
                <a
                    href="{{ route('modules.index', array_merge(request()->query(), ['tab' => 'national'])) }}"
                    class="pb-3 px-3 text-xs font-bold transition-all relative flex items-center gap-2 shrink-0 {{ $tab === 'national' ? 'text-emerald-700 border-b-2 border-emerald-600' : 'text-slate-500 hover:text-slate-800' }}"
                >
                    <i data-lucide="award" class="w-4 h-4"></i>
                    <span>Standar Nasional (12 Inti)</span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold tabular-nums {{ $tab === 'national' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                        {{ $nationalCount }}
                    </span>
                </a>
            @endif

            <a
                href="{{ route('modules.index', array_merge(request()->query(), ['tab' => 'school'])) }}"
                class="pb-3 px-3 text-xs font-bold transition-all relative flex items-center gap-2 shrink-0 {{ $tab === 'school' ? 'text-emerald-700 border-b-2 border-emerald-600' : 'text-slate-500 hover:text-slate-800' }}"
            >
                <i data-lucide="building-2" class="w-4 h-4"></i>
                <span>Modul Kustom Sekolah</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold tabular-nums {{ $tab === 'school' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                    {{ $schoolCount }}
                </span>
            </a>
        </div>
    </div>

    <x-validation-errors title="Terdapat kesalahan:" :exclude="['module']" />

    <!-- Turbo Frame for Filter & Grid -->
    <turbo-frame id="modules_grid" target="_top" class="block space-y-4">
        <!-- Filter Toolbar -->
        <div
            class="bg-white border border-slate-200 rounded-xl p-3 flex flex-col md:flex-row md:items-center justify-between gap-3"
            x-data="{
                search: @js($search ?? ''),
                isSearching: false
            }"
            @turbo:submit-start.window="if ($event.detail?.form?.id === 'modules-filter-form') isSearching = true"
            @turbo:submit-end.window="if ($event.detail?.form?.id === 'modules-filter-form') isSearching = false"
        >
            <form
                id="modules-filter-form"
                method="GET"
                action="{{ route('modules.index') }}"
                data-turbo-frame="modules_grid"
                data-turbo-action="replace"
                class="w-full flex-1 flex flex-col sm:flex-row gap-3"
            >
                <input type="hidden" name="tab" value="{{ $tab }}">

                <div class="relative flex-1">
                    <i data-lucide="search" x-show="!isSearching" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    <svg x-show="isSearching" x-cloak class="w-4 h-4 text-emerald-600 animate-spin absolute left-3 top-1/2 -translate-y-1/2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <input
                        type="text"
                        name="q"
                        x-model="search"
                        @input.debounce.450ms="$el.form.requestSubmit()"
                        value="{{ $search }}"
                        placeholder="Cari judul modul atau capaian..."
                        class="w-full pl-9 pr-8 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                    />
                    <button
                        type="button"
                        x-show="search && search.length > 0"
                        x-cloak
                        @click="search = ''; $nextTick(() => { $el.form.requestSubmit(); })"
                        class="absolute right-3 top-1/2 -translate-y-1/2 p-0.5 rounded-full text-slate-400 hover:text-slate-600 hover:bg-slate-200 transition-colors cursor-pointer"
                        title="Bersihkan pencarian"
                    >
                        <i data-lucide="x" class="w-3.5 h-3.5"></i>
                    </button>
                </div>

                @if($isSuperuser && $tab === 'school' && $schools->isNotEmpty())
                    <div class="sm:w-52">
                        <select
                            name="school_id"
                            onchange="this.form.requestSubmit()"
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26] cursor-pointer"
                        >
                            <option value="">Semua Sekolah Mitra</option>
                            @foreach($schools as $sch)
                                <option value="{{ $sch->id }}" {{ (string) $selectedSchoolId === (string) $sch->id ? 'selected' : '' }}>
                                    {{ $sch->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif

                @if($allBadges->isNotEmpty())
                    <div class="sm:w-52">
                        <select
                            name="badge"
                            onchange="this.form.requestSubmit()"
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26] cursor-pointer"
                        >
                            <option value="">Semua Kompetensi / Badge</option>
                            @foreach($allBadges as $badge)
                                <option value="{{ $badge }}" {{ $badgeFilter === $badge ? 'selected' : '' }}>
                                    {{ $badge }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </form>

            <div class="text-xs text-slate-500 font-tabular shrink-0 self-end md:self-center">
                Total: <span class="font-bold text-slate-800">{{ $modules->count() }}</span> Modul Ditampilkan
            </div>
        </div>

        <!-- Modules Grid -->
        @if($modules->isEmpty())
            <div class="p-12 text-center bg-white rounded-2xl border border-slate-200/80 shadow-2xs space-y-3">
                <div class="w-12 h-12 mx-auto rounded-full bg-slate-100 flex items-center justify-center text-slate-400">
                    <i data-lucide="book-open" class="w-6 h-6"></i>
                </div>
                <h3 class="text-sm font-semibold text-slate-900">
                    {{ $tab === 'national' ? 'Tidak Ada Modul Standar Nasional yang Cocok' : 'Belum Ada Modul Kustom Sekolah' }}
                </h3>
                <p class="text-xs text-slate-500 max-w-sm mx-auto">
                    @if(!empty($search) || !empty($badgeFilter))
                        Tidak ditemukan modul praktikum yang cocok dengan pencarian kata kunci atau filter kompetensi yang dipilih.
                    @elseif($tab === 'school')
                        Sekolah Anda belum menambahkan modul praktikum kustom. Guru dapat membuat modul praktikum kustom baru yang disesuaikan dengan silabus sekolah.
                    @else
                        Modul Kurikulum Merdeka standar nasional belum tersedia.
                    @endif
                </p>
                @if($tab === 'school')
                    @can('create', App\Models\ModulePracticum::class)
                        <div class="pt-2">
                            <a
                                href="{{ route('modules.create') }}"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-2xs transition-colors"
                            >
                                <i data-lucide="plus-circle" class="w-4 h-4"></i>
                                <span>Buat Modul Kustom Baru</span>
                            </a>
                        </div>
                    @endcan
                @endif
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-5">
                @foreach($modules as $module)
                    @php
                        $report = $userReports->get($module->id);
                        $isCompleted = $report && $report->status === 'graded';
                        $isSubmitted = $report && $report->status === 'submitted';
                        $isSiswaUser = Auth::check() && Auth::user()->isSiswa();
                        $isModuleScheduled = $isSiswaUser && in_array((int) $module->id, $scheduledModuleIds ?? [], true);
                        $latestModuleSchedule = $isSiswaUser ? ($studentSchedulesByModule->get($module->id)?->first() ?? null) : null;
                    @endphp
                    <div class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:border-emerald-300 hover:shadow-xs transition-all flex flex-col justify-between space-y-4">
                        <div class="space-y-3">
                            <!-- Top Card Header: Sequence, Provenance & Subject Category -->
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <div class="flex items-center gap-1.5">
                                    <span class="text-xs font-semibold text-slate-500 tabular-nums">
                                        Modul {{ str_pad($module->meeting_number, 2, '0', STR_PAD_LEFT) }}
                                    </span>
                                    @if($module->isGlobal())
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200/60" title="Kurikulum Standar Bitanic Core">
                                            Standar Nasional
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200" title="Modul Kustom Milik {{ $module->school?->name ?? 'Sekolah' }}">
                                            Kustom: {{ Str::limit($module->school?->name ?? 'Sekolah', 15) }}
                                        </span>
                                    @endif
                                </div>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-medium bg-slate-100 text-slate-700">
                                    {{ $module->badge }}
                                </span>
                            </div>

                            <!-- Title & Subtitle -->
                            <div class="space-y-1">
                                <h3 class="text-sm font-semibold text-slate-900 leading-snug line-clamp-2">
                                    {{ $module->title }}
                                </h3>
                                <p class="text-xs text-slate-500 line-clamp-2 leading-relaxed">
                                    {{ $module->subtitle }}
                                </p>
                            </div>

                            <!-- Concise Learning Target Summary -->
                            <div class="p-3 rounded-xl bg-slate-50/75 border border-slate-100 text-xs text-slate-600 line-clamp-2 leading-relaxed">
                                <span class="font-medium text-slate-800">Capaian:</span> {{ $module->capaian_pembelajaran }}
                            </div>

                            @if($isSiswaUser && $latestModuleSchedule)
                                <div class="flex items-center gap-1.5 text-[11px] text-emerald-800 bg-emerald-50/70 border border-emerald-200/70 rounded-lg px-2.5 py-1.5">
                                    <i data-lucide="calendar" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                                    <span class="truncate font-medium">
                                        Jadwal: {{ $latestModuleSchedule->activity_date?->format('d/m/Y') }}
                                        @if($latestModuleSchedule->device)
                                            · {{ $latestModuleSchedule->device->code }}
                                        @endif
                                    </span>
                                </div>
                            @endif
                        </div>

                        <!-- Footer Card: Duration, Status, Action -->
                        <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-2 flex-wrap">
                            <div class="flex items-center gap-1.5 text-xs text-slate-500 tabular-nums font-normal">
                                <i data-lucide="clock" class="w-3.5 h-3.5 text-slate-400"></i>
                                <span>{{ $module->duration_minutes }} menit</span>
                            </div>

                            <div class="flex items-center gap-2">
                                @if($isCompleted)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200 tabular-nums">
                                        <i data-lucide="check" class="w-3 h-3"></i>
                                        <span>Nilai: {{ $report->final_grade }}</span>
                                    </span>
                                @elseif($isSubmitted)
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-amber-50 text-amber-700 border border-amber-200">
                                        Menunggu Nilai
                                    </span>
                                @elseif($isSiswaUser && $isModuleScheduled)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span>Laporan Terbuka</span>
                                    </span>
                                @elseif($isSiswaUser)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-500 border border-slate-200">
                                        <i data-lucide="lock" class="w-3 h-3"></i>
                                        <span>Belum Dijadwalkan</span>
                                    </span>
                                @endif

                                @if(! $isSuperuser && $module->isGlobal())
                                    @can('clone', $module)
                                        <form method="POST" action="{{ route('modules.clone', $module->id) }}" data-turbo-frame="_top" class="inline">
                                            @csrf
                                            <button
                                                type="submit"
                                                title="Duplikasi menjadi Modul Kustom Sekolah"
                                                class="p-1.5 rounded-lg border border-slate-200 hover:bg-emerald-50 text-slate-600 hover:text-emerald-700 hover:border-emerald-200 transition-colors cursor-pointer"
                                            >
                                                <i data-lucide="copy" class="w-3.5 h-3.5"></i>
                                            </button>
                                        </form>
                                    @endcan
                                @endif

                                @can('update', $module)
                                    <a
                                        href="{{ route('modules.edit', $module->id) }}"
                                        title="Edit Modul"
                                        class="p-1.5 rounded-lg border border-slate-200 hover:bg-slate-50 text-slate-600 hover:text-indigo-700 transition-colors"
                                    >
                                        <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                    </a>
                                @endcan

                                <a
                                    href="{{ route('modules.show', $module->id) }}"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-2xs transition-colors shrink-0"
                                >
                                    <span>Buka Modul</span>
                                    <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </turbo-frame>
</div>
@endsection
