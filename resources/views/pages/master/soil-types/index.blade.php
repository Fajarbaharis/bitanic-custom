@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="{
    viewMode: @js($viewMode ?? 'card'),
    createModalOpen: false,
    editModalOpen: false,
    previewModalOpen: false,
    previewItem: {},
    createPhotoPreview: null,
    editPhotoPreview: null,
    removePhoto: false,
    activeItem: {},
    formItem: {
        name: '',
        code: '',
        characteristics: '',
        description: '',
        target_scope: '{{ $tab === 'school' ? 'school' : 'national' }}',
        school_id: '{{ $schoolFilter ?? '' }}',
        ideal_ph_min: '',
        ideal_ph_max: '',
        ideal_ec_min: '',
        ideal_ec_max: '',
        ideal_moisture_min: '',
        ideal_moisture_max: ''
    },
    resetForm(scope = '{{ $tab === 'school' ? 'school' : 'national' }}') {
        this.createPhotoPreview = null;
        if (this.$refs.createPhotoInput) {
            this.$refs.createPhotoInput.value = '';
        }
        this.formItem = {
            name: '',
            code: '',
            characteristics: '',
            description: '',
            target_scope: scope,
            school_id: '{{ $schoolFilter ?? '' }}',
            ideal_ph_min: '',
            ideal_ph_max: '',
            ideal_ec_min: '',
            ideal_ec_max: '',
            ideal_moisture_min: '',
            ideal_moisture_max: ''
        };
    }
}">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('agronomy')],
                ['label' => 'Jenis Tanah'],
            ]" />
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
                Master Data Jenis Tanah & Media Tanam
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                Katalog acuan karakteristik media tanam & standar agronomi praktikum ATPH 4.0
            </p>
        </div>

        @can('create', \App\Models\SoilType::class)
            {{-- Tombol Tambah hanya tampil jika Superuser (di kedua tab) ATAU jika Admin/Guru saat berada di Tab Racikan Sekolah --}}
            @if(Auth::user()->isSuperuser() || $tab === 'school')
                <div class="flex items-center gap-2.5">
                    @if(Auth::user()->isSuperuser())
                        @if($tab === 'school')
                            <button
                                type="button"
                                @click="resetForm('school'); createModalOpen = true"
                                class="px-3.5 py-2 rounded-xl bg-indigo-700 hover:bg-indigo-800 text-white text-xs font-semibold shadow-xs transition-colors flex items-center gap-1.5 cursor-pointer"
                            >
                                <i data-lucide="plus" class="w-4 h-4"></i>
                                <span>Tambah Racikan Sekolah</span>
                            </button>
                        @else
                            <button
                                type="button"
                                @click="resetForm('national'); createModalOpen = true"
                                class="px-3.5 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold shadow-xs transition-colors flex items-center gap-1.5 cursor-pointer"
                            >
                                <i data-lucide="plus" class="w-4 h-4"></i>
                                <span>Tambah Standar Nasional</span>
                            </button>
                        @endif
                    @else
                        <button
                            type="button"
                            @click="resetForm('school'); createModalOpen = true"
                            class="px-3.5 py-2 rounded-xl bg-indigo-700 hover:bg-indigo-800 text-white text-xs font-semibold shadow-xs transition-colors flex items-center gap-1.5 cursor-pointer"
                        >
                            <i data-lucide="plus" class="w-4 h-4"></i>
                            <span>Tambah Racikan Sekolah</span>
                        </button>
                    @endif
                </div>
            @endif
        @endcan
    </div>

    @if(! Auth::user()->isSuperuser())
        <!-- Segmented Navigation Tabs -->
        <div class="border-b border-slate-200">
            <nav class="flex space-x-2 -mb-px" aria-label="Tabs">
                <a
                    href="{{ route('master.soil-types.index', array_merge(request()->except(['tab', 'page']), ['tab' => 'national'])) }}"
                    class="inline-flex items-center gap-2 py-3 px-4 border-b-2 text-xs font-semibold transition-colors {{ $tab === 'national' ? 'border-emerald-600 text-emerald-700 bg-emerald-50/50' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300' }}"
                >
                    <i data-lucide="shield-check" class="w-4 h-4 {{ $tab === 'national' ? 'text-emerald-600' : 'text-slate-400' }}"></i>
                    <span>Standar Nasional Bitanic</span>
                    <span class="ml-1 px-2 py-0.5 rounded-full text-[10px] font-bold font-tabular {{ $tab === 'national' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                        {{ $nationalCount }}
                    </span>
                </a>

                <a
                    href="{{ route('master.soil-types.index', array_merge(request()->except(['tab', 'page']), ['tab' => 'school'])) }}"
                    class="inline-flex items-center gap-2 py-3 px-4 border-b-2 text-xs font-semibold transition-colors {{ $tab === 'school' ? 'border-indigo-600 text-indigo-700 bg-indigo-50/50' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300' }}"
                >
                    <i data-lucide="flask-conical" class="w-4 h-4 {{ $tab === 'school' ? 'text-indigo-600' : 'text-slate-400' }}"></i>
                    <span>Racikan Khusus Sekolah</span>
                    <span class="ml-1 px-2 py-0.5 rounded-full text-[10px] font-bold font-tabular {{ $tab === 'school' ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-100 text-slate-600' }}">
                        {{ $schoolCount }}
                    </span>
                </a>
            </nav>
        </div>
    @endif


    <!-- Filter & Search Toolbar -->
    <div
        class="bg-white border border-slate-200 rounded-xl p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
        x-data="{
            search: @js($search ?? ''),
            isSearching: false
        }"
        @turbo:submit-start.window="if ($event.detail?.form?.id === 'soil-types-filter-form') isSearching = true"
        @turbo:submit-end.window="if ($event.detail?.form?.id === 'soil-types-filter-form') isSearching = false"
    >
        <form
            id="soil-types-filter-form"
            method="GET"
            action="{{ route('master.soil-types.index') }}"
            x-ref="filterForm"
            data-turbo-frame="soil_types_table"
            data-turbo-action="replace"
            class="w-full flex-1 flex flex-col sm:flex-row gap-3"
        >
            <input type="hidden" name="tab" value="{{ $tab }}" />
            <input type="hidden" name="view" :value="viewMode" />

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
                    placeholder="Cari nama jenis tanah, kode, atau tekstur..."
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

            <!-- Filter Sekolah Khusus Superuser di Tab Sekolah -->
            @if($tab === 'school' && Auth::user()->isSuperuser() && $schools->isNotEmpty())
                <div class="sm:w-52">
                    <select
                        name="school_id"
                        onchange="this.form.requestSubmit()"
                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26] cursor-pointer"
                    >
                        <option value="">Semua Sekolah (Nasional)</option>
                        @foreach($schools as $sch)
                            <option value="{{ $sch->id }}" {{ (string)$schoolFilter === (string)$sch->id ? 'selected' : '' }}>
                                {{ $sch->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif
        </form>

        <div class="flex items-center gap-3 shrink-0 w-full sm:w-auto justify-between sm:justify-end">
            <div class="text-xs text-slate-500 font-mono">
                Total: <span class="font-bold text-slate-800 font-tabular">{{ $tab === 'national' ? $nationalCount : $schoolCount }}</span> Jenis Tanah
            </div>

            <div class="inline-flex items-center p-1 rounded-xl bg-slate-100 border border-slate-200/80" role="group" aria-label="Mode tampilan">
                <button
                    type="button"
                    @click="if (viewMode !== 'card') { viewMode = 'card'; $nextTick(() => $refs.filterForm?.requestSubmit()); }"
                    :class="viewMode === 'card' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500 hover:text-slate-800'"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-semibold transition-all cursor-pointer"
                    title="Tampilan Kartu (12 per halaman)"
                >
                    <i data-lucide="layout-grid" class="w-3.5 h-3.5"></i>
                    <span>Kartu</span>
                </button>
                <button
                    type="button"
                    @click="if (viewMode !== 'table') { viewMode = 'table'; $nextTick(() => $refs.filterForm?.requestSubmit()); }"
                    :class="viewMode === 'table' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500 hover:text-slate-800'"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-semibold transition-all cursor-pointer"
                    title="Tampilan Tabel (10 per halaman)"
                >
                    <i data-lucide="table-2" class="w-3.5 h-3.5"></i>
                    <span>Tabel</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Table & Card Modes -->
    <turbo-frame id="soil_types_table" target="_top" class="block space-y-4">
    <!-- Mode 1: Tabel (Default) -->
    <div x-show="viewMode === 'table'" class="rounded-2xl bg-white border border-slate-200/90 shadow-2xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-600 font-medium bg-slate-50/70">
                        <th class="py-3 px-4">Kode & Nama Jenis Tanah</th>
                        <th class="py-3 px-4">Karakteristik & Tekstur</th>
                        <th class="py-3 px-4">Rentang pH Ideal</th>
                        <th class="py-3 px-4">Rentang EC (µS/cm)</th>
                        <th class="py-3 px-4">Kelembapan Ideal (%)</th>
                        @if(Auth::user()->isSuperuser() || $tab === 'school')
                            <th class="py-3 px-4 text-right">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($soilTypes as $soil)
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td class="py-3.5 px-4">
                                <div class="flex items-center gap-3">
                                    @if($soil->photo_url)
                                        <button
                                            type="button"
                                            @click="previewItem = {{ json_encode($soil) }}; previewModalOpen = true"
                                            class="relative group w-12 h-12 rounded-xl overflow-hidden border border-slate-200 bg-slate-100 flex-shrink-0 cursor-pointer shadow-2xs hover:ring-2 hover:ring-emerald-500 transition-all"
                                            title="Klik untuk memperbesar foto spesimen"
                                        >
                                            <img src="{{ $soil->photo_url }}" alt="{{ $soil->name }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-200" loading="lazy" />
                                            <div class="absolute inset-0 bg-slate-900/35 opacity-0 group-hover:opacity-100 flex items-center justify-center transition-opacity text-white">
                                                <i data-lucide="zoom-in" class="w-4 h-4"></i>
                                            </div>
                                        </button>
                                    @else
                                        <div class="w-12 h-12 rounded-xl border border-amber-200/70 bg-amber-50/60 flex items-center justify-center flex-shrink-0 text-amber-700/80" title="Belum ada foto spesimen">
                                            <i data-lucide="layers" class="w-5 h-5"></i>
                                        </div>
                                    @endif
                                    <div class="min-w-0">
                                        <div class="font-semibold text-slate-900 text-sm leading-snug">{{ $soil->name }}</div>
                                        <div class="font-mono text-[11px] text-slate-400 mt-0.5">{{ $soil->code ?? '—' }}</div>
                                        <div class="mt-1">
                                            @if($tab === 'national')
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200/80">
                                                    <i data-lucide="shield-check" class="w-3 h-3 text-emerald-600"></i> Standar Nasional
                                                </span>
                                            @else
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-semibold bg-indigo-50 text-indigo-800 border border-indigo-200/80">
                                                    <i data-lucide="building-2" class="w-3 h-3 text-indigo-600"></i> {{ $soil->school?->name ?? 'Racikan Sekolah' }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3.5 px-4 text-slate-600 max-w-xs leading-relaxed">
                                {{ $soil->characteristics ?? $soil->description ?? '—' }}
                            </td>
                            <td class="py-3.5 px-4 font-tabular font-medium text-slate-800">
                                {{ number_format($soil->ideal_ph_min, 1) }} – {{ number_format($soil->ideal_ph_max, 1) }}
                            </td>
                            <td class="py-3.5 px-4 font-tabular font-medium text-slate-800">
                                {{ number_format($soil->ideal_ec_min, 0) }} – {{ number_format($soil->ideal_ec_max, 0) }}
                            </td>
                            <td class="py-3.5 px-4 font-tabular font-medium text-slate-800">
                                {{ number_format($soil->ideal_moisture_min, 0) }}% – {{ number_format($soil->ideal_moisture_max, 0) }}%
                            </td>
                            @if(Auth::user()->isSuperuser() || $tab === 'school')
                                <td class="py-3.5 px-4 text-right">
                                    <div class="flex items-center justify-end gap-1.5">
                                        @can('update', $soil)
                                            <button
                                                type="button"
                                                @click="activeItem = {{ json_encode($soil) }}; editPhotoPreview = null; removePhoto = false; if($refs.editPhotoInput) $refs.editPhotoInput.value = ''; editModalOpen = true"
                                                class="p-1.5 rounded-lg text-slate-500 hover:text-emerald-700 hover:bg-slate-100 transition-colors cursor-pointer"
                                                title="Ubah"
                                            >
                                                <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                            </button>
                                        @endcan

                                        @can('delete', $soil)
                                            <button
                                                type="button"
                                                @click="$dispatch('open-confirm-modal', {
                                                    actionUrl: '{{ route('master.soil-types.destroy', $soil->id) }}',
                                                    method: 'DELETE',
                                                    theme: 'danger',
                                                    countdown: 5,
                                                    title: 'Hapus Master Jenis Tanah',
                                                    badge: 'Tindakan Kritis & Permanen',
                                                    itemName: '{{ $soil->name }} ({{ $soil->code }})',
                                                    itemDetails: 'Menghapus master referensi jenis tanah ini secara permanen. Tindakan ini tidak dapat dibatalkan.',
                                                    confirmText: 'Ya, Hapus Permanen Sekarang'
                                                })"
                                                class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                                title="Hapus"
                                                aria-label="Hapus {{ $soil->name }}"
                                            >
                                                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                            </button>
                                        @endcan
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ (Auth::user()->isSuperuser() || $tab === 'school') ? 6 : 5 }}" class="py-12 px-4 text-center">

                                @if($tab === 'school')
                                    <div class="max-w-md mx-auto space-y-3">
                                        <div class="w-12 h-12 rounded-2xl bg-indigo-50 border border-indigo-100 flex items-center justify-center mx-auto text-indigo-600">
                                            <i data-lucide="flask-conical" class="w-6 h-6"></i>
                                        </div>
                                        <h3 class="text-sm font-bold text-slate-800">Belum Ada Racikan Media Khusus Sekolah</h3>
                                        <p class="text-xs text-slate-500 leading-relaxed">
                                            Sekolah Anda dapat langsung menggunakan 11 Jenis Tanah Standar Nasional Bitanic untuk seluruh modul praktikum, atau membuat racikan formula media tanam sendiri di greenhouse.
                                        </p>
                                        @can('create', \App\Models\SoilType::class)
                                            <div class="pt-2">
                                                <button
                                                    type="button"
                                                    @click="resetForm('school'); createModalOpen = true"
                                                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-700 hover:bg-indigo-800 text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                                                >
                                                    <i data-lucide="plus" class="w-4 h-4"></i>
                                                    <span>Buat Racikan Media Sekolah</span>
                                                </button>
                                            </div>
                                        @endcan
                                    </div>
                                @else
                                    <div class="text-slate-400 text-xs py-4">
                                        Belum ada data jenis tanah standar nasional ditemukan.
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-table-pagination :paginator="$soilTypes" />
    </div>

    <!-- Mode 2: Kartu (Fokus Foto & Spesimen) -->
    <div x-show="viewMode === 'card'" x-cloak class="space-y-4">
        @if($soilTypes->isEmpty())
            <div class="rounded-2xl bg-white border border-slate-200/90 shadow-2xs py-12 px-4 text-center">
                @if($tab === 'school')
                    <div class="max-w-md mx-auto space-y-3">
                        <div class="w-12 h-12 rounded-2xl bg-indigo-50 border border-indigo-100 flex items-center justify-center mx-auto text-indigo-600">
                            <i data-lucide="flask-conical" class="w-6 h-6"></i>
                        </div>
                        <h3 class="text-sm font-bold text-slate-800">Belum Ada Racikan Media Khusus Sekolah</h3>
                        <p class="text-xs text-slate-500 leading-relaxed">
                            Sekolah Anda dapat langsung menggunakan Jenis Tanah Standar Nasional Bitanic atau membuat racikan sendiri.
                        </p>
                        @can('create', \App\Models\SoilType::class)
                            <div class="pt-2">
                                <button
                                    type="button"
                                    @click="resetForm('school'); createModalOpen = true"
                                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-700 hover:bg-indigo-800 text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                                >
                                    <i data-lucide="plus" class="w-4 h-4"></i>
                                    <span>Buat Racikan Media Sekolah</span>
                                </button>
                            </div>
                        @endcan
                    </div>
                @else
                    <div class="text-slate-400 text-xs py-4">
                        Belum ada data jenis tanah standar nasional ditemukan.
                    </div>
                @endif
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                @foreach($soilTypes as $soil)
                    <div class="rounded-2xl bg-white border border-slate-200/90 shadow-2xs overflow-hidden flex flex-col justify-between hover:border-emerald-300/80 transition-colors">
                        <div>
                            <!-- Photo Header -->
                            <div class="relative h-40 bg-slate-100 border-b border-slate-100 overflow-hidden group">
                                @if($soil->photo_url)
                                    <button
                                        type="button"
                                        @click="previewItem = {{ json_encode($soil) }}; previewModalOpen = true"
                                        class="w-full h-full block cursor-pointer"
                                        title="Klik untuk memperbesar foto spesimen"
                                    >
                                        <img src="{{ $soil->photo_url }}" alt="{{ $soil->name }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300" loading="lazy" />
                                        <div class="absolute inset-0 bg-slate-900/25 opacity-0 group-hover:opacity-100 flex items-center justify-center transition-opacity text-white">
                                            <span class="px-2.5 py-1 rounded-lg bg-slate-900/70 text-[11px] font-semibold inline-flex items-center gap-1">
                                                <i data-lucide="zoom-in" class="w-3.5 h-3.5"></i>
                                                <span>Perbesar</span>
                                            </span>
                                        </div>
                                    </button>
                                @else
                                    <div class="w-full h-full bg-amber-50/40 flex flex-col items-center justify-center gap-1.5 text-amber-700/70">
                                        <i data-lucide="layers" class="w-8 h-8"></i>
                                        <span class="text-[11px] font-medium text-slate-400">Belum ada foto spesimen</span>
                                    </div>
                                @endif

                                <div class="absolute top-2.5 left-2.5">
                                    @if($tab === 'national')
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-white/95 text-emerald-800 border border-emerald-200/80 shadow-2xs">
                                            <i data-lucide="shield-check" class="w-3 h-3 text-emerald-600"></i> Standar Nasional
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-white/95 text-indigo-800 border border-indigo-200/80 shadow-2xs">
                                            <i data-lucide="building-2" class="w-3 h-3 text-indigo-600"></i> {{ $soil->school?->name ?? 'Racikan Sekolah' }}
                                        </span>
                                    @endif
                                </div>

                                @if($soil->code)
                                    <div class="absolute top-2.5 right-2.5">
                                        <span class="px-2 py-0.5 rounded-md bg-slate-900/75 text-white font-mono text-[10px] font-semibold">
                                            {{ $soil->code }}
                                        </span>
                                    </div>
                                @endif
                            </div>

                            <!-- Card Body -->
                            <div class="p-4 space-y-3">
                                <div>
                                    <h3 class="text-sm font-bold text-slate-900 leading-snug">{{ $soil->name }}</h3>
                                    <p class="text-[11px] text-slate-500 mt-1 line-clamp-2 leading-relaxed">
                                        {{ $soil->characteristics ?? $soil->description ?? 'Tidak ada catatan tekstur tambahan.' }}
                                    </p>
                                </div>

                                <div class="grid grid-cols-3 gap-1.5 pt-1 text-center font-tabular">
                                    <div class="p-2 rounded-xl bg-slate-50 border border-slate-200/70">
                                        <div class="text-[10px] text-slate-400 font-medium">pH Ideal</div>
                                        <div class="text-[11px] font-bold text-slate-800 mt-0.5">
                                            {{ number_format($soil->ideal_ph_min, 1) }}–{{ number_format($soil->ideal_ph_max, 1) }}
                                        </div>
                                    </div>
                                    <div class="p-2 rounded-xl bg-slate-50 border border-slate-200/70">
                                        <div class="text-[10px] text-slate-400 font-medium">EC (µS)</div>
                                        <div class="text-[11px] font-bold text-slate-800 mt-0.5">
                                            {{ number_format($soil->ideal_ec_min, 0) }}–{{ number_format($soil->ideal_ec_max, 0) }}
                                        </div>
                                    </div>
                                    <div class="p-2 rounded-xl bg-slate-50 border border-slate-200/70">
                                        <div class="text-[10px] text-slate-400 font-medium">Lengas</div>
                                        <div class="text-[11px] font-bold text-slate-800 mt-0.5">
                                            {{ number_format($soil->ideal_moisture_min, 0) }}–{{ number_format($soil->ideal_moisture_max, 0) }}%
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        @if(Auth::user()->isSuperuser() || $tab === 'school')
                            <div class="px-4 py-2.5 bg-slate-50/70 border-t border-slate-100 flex items-center justify-between gap-2">
                                @can('update', $soil)
                                    <button
                                        type="button"
                                        @click="activeItem = {{ json_encode($soil) }}; editPhotoPreview = null; removePhoto = false; if($refs.editPhotoInput) $refs.editPhotoInput.value = ''; editModalOpen = true"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-white hover:bg-emerald-50 text-slate-700 hover:text-emerald-800 border border-slate-200 hover:border-emerald-200 text-[11px] font-semibold transition-colors cursor-pointer"
                                    >
                                        <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                        <span>{{ $soil->photo_url ? 'Ubah & Foto' : 'Ubah / Upload Foto' }}</span>
                                    </button>
                                @else
                                    <span></span>
                                @endcan

                                @can('delete', $soil)
                                    <button
                                        type="button"
                                        @click="$dispatch('open-confirm-modal', {
                                            actionUrl: '{{ route('master.soil-types.destroy', $soil->id) }}',
                                            method: 'DELETE',
                                            theme: 'danger',
                                            countdown: 5,
                                            title: 'Hapus Master Jenis Tanah',
                                            badge: 'Tindakan Kritis & Permanen',
                                            itemName: '{{ $soil->name }} ({{ $soil->code }})',
                                            itemDetails: 'Menghapus master referensi jenis tanah ini secara permanen. Tindakan ini tidak dapat dibatalkan.',
                                            confirmText: 'Ya, Hapus Permanen Sekarang'
                                        })"
                                        class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                        title="Hapus"
                                        aria-label="Hapus {{ $soil->name }}"
                                    >
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                @endcan
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            @if($soilTypes->hasPages())
                <div class="rounded-2xl bg-white border border-slate-200/90 shadow-2xs overflow-hidden">
                    <x-table-pagination :paginator="$soilTypes" />
                </div>
            @endif
        @endif
    </div>
    </turbo-frame>

    <!-- Modal Tambah Jenis Tanah / Racikan -->
    <div x-cloak x-show="createModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs">
        <div class="w-full max-w-lg bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">
                        <span x-text="formItem.target_scope === 'national' ? 'Tambah Standar Nasional Jenis Tanah' : 'Tambah Racikan Media Tanam Sekolah'"></span>
                    </h3>
                    <p class="text-[11px] text-slate-500">
                        <span x-text="formItem.target_scope === 'national' ? 'Data ini akan menjadi acuan baku nasional untuk seluruh sekolah.' : 'Data ini akan tersimpan khusus untuk laboratorium sekolah Anda.'"></span>
                    </p>
                </div>
                <button type="button" @click="createModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
            </div>
            <form method="POST" action="{{ route('master.soil-types.store') }}" enctype="multipart/form-data" class="p-5 space-y-3.5 text-xs">
                @csrf
                <input type="hidden" name="target_scope" x-model="formItem.target_scope" />
                <input type="hidden" name="tab" value="{{ $tab }}" />

                @if(Auth::user()->isSuperuser())
                    <template x-if="formItem.target_scope === 'school'">
                        <div class="space-y-1 p-3 rounded-xl bg-indigo-50/70 border border-indigo-100">
                            <label class="font-semibold text-indigo-900">Pilih Sekolah Pemilik Racikan <span class="text-rose-500">*</span></label>
                            <select name="school_id" x-model="formItem.school_id" required class="w-full px-3 py-2 rounded-xl bg-white border border-indigo-200 text-slate-800 focus:ring-1 focus:ring-indigo-500">
                                <option value="">-- Pilih Sekolah --</option>
                                @foreach($schools as $sch)
                                    <option value="{{ $sch->id }}">{{ $sch->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </template>
                @endif

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2 space-y-1">
                        <label class="font-semibold text-slate-700">Nama Jenis Tanah / Formula Media <span class="text-rose-500">*</span></label>
                        <input type="text" name="name" x-model="formItem.name" required placeholder="Contoh: Substrat Kompos Daun Gamal + Arang Sekam" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500" />
                    </div>
                    <div class="space-y-1">
                        <label class="font-semibold text-slate-700">Kode Acuan</label>
                        <input type="text" name="code" x-model="formItem.code" placeholder="SOIL-KUS-01" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500 font-mono" />
                    </div>
                </div>

                <!-- Foto Spesimen (Opsional) -->
                <div class="space-y-1.5 p-3 rounded-xl bg-slate-50 border border-slate-200/80">
                    <label class="font-semibold text-slate-700 flex items-center justify-between">
                        <span>Foto Spesimen Tanah / Media Tanam</span>
                        <span class="text-[10px] text-slate-400 font-normal">Opsional (Maks. 2MB, JPG/PNG/WebP)</span>
                    </label>
                    <div class="flex items-center gap-3">
                        <template x-if="createPhotoPreview">
                            <div class="relative w-14 h-14 rounded-xl overflow-hidden border border-emerald-300 shadow-2xs flex-shrink-0">
                                <img :src="createPhotoPreview" class="w-full h-full object-cover" />
                                <button
                                    type="button"
                                    @click="createPhotoPreview = null; if($refs.createPhotoInput) $refs.createPhotoInput.value = ''"
                                    class="absolute top-1 right-1 p-0.5 rounded-full bg-slate-900/75 text-white hover:bg-rose-600 transition-colors"
                                    title="Batal pilih foto"
                                >
                                    <i data-lucide="x" class="w-3 h-3"></i>
                                </button>
                            </div>
                        </template>
                        <template x-if="!createPhotoPreview">
                            <div class="w-14 h-14 rounded-xl border border-dashed border-slate-300 bg-white flex items-center justify-center flex-shrink-0 text-slate-400">
                                <i data-lucide="image-plus" class="w-5 h-5"></i>
                            </div>
                        </template>
                        <div class="flex-1">
                            <input
                                type="file"
                                name="photo"
                                x-ref="createPhotoInput"
                                accept="image/png,image/jpeg,image/webp,image/jpg"
                                @change="const file = $event.target.files[0]; if(file) { createPhotoPreview = URL.createObjectURL(file); }"
                                class="block w-full text-xs text-slate-600 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 cursor-pointer"
                            />
                            <p class="text-[10px] text-slate-400 mt-1">Dokumentasi fisik visual tekstur tanah atau racikan media tanam</p>
                        </div>
                    </div>
                </div>

                <div class="space-y-1">
                    <label class="font-semibold text-slate-700">Karakteristik & Tekstur</label>
                    <textarea name="characteristics" x-model="formItem.characteristics" rows="2" placeholder="Porositas, permeabilitas, drainase air, aerasi perakaran..." class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500"></textarea>
                </div>

                <div class="grid grid-cols-3 gap-2 pt-2 border-t border-slate-100">
                    <div class="space-y-1">
                        <label class="font-semibold text-slate-700">pH Min - Max</label>
                        <div class="flex items-center gap-1">
                            <input type="number" step="0.1" name="ideal_ph_min" x-model="formItem.ideal_ph_min" placeholder="6.0" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                            <span>-</span>
                            <input type="number" step="0.1" name="ideal_ph_max" x-model="formItem.ideal_ph_max" placeholder="7.0" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                        </div>
                        <p class="text-[10px] text-slate-400">Umum: 6.0 – 7.2</p>
                    </div>
                    <div class="space-y-1">
                        <label class="font-semibold text-slate-700">EC Min - Max (µS)</label>
                        <div class="flex items-center gap-1">
                            <input type="number" step="50" name="ideal_ec_min" x-model="formItem.ideal_ec_min" placeholder="600" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                            <span>-</span>
                            <input type="number" step="50" name="ideal_ec_max" x-model="formItem.ideal_ec_max" placeholder="2000" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                        </div>
                        <p class="text-[10px] text-slate-400">600 – 2200 µS</p>
                    </div>
                    <div class="space-y-1">
                        <label class="font-semibold text-slate-700">Kelembapan (%)</label>
                        <div class="flex items-center gap-1">
                            <input type="number" step="1" name="ideal_moisture_min" x-model="formItem.ideal_moisture_min" placeholder="50" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                            <span>-</span>
                            <input type="number" step="1" name="ideal_moisture_max" x-model="formItem.ideal_moisture_max" placeholder="70" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                        </div>
                        <p class="text-[10px] text-slate-400">50 – 70%</p>
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" @click="createModalOpen = false" class="px-3.5 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-semibold cursor-pointer">Simpan Data</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Ubah Jenis Tanah -->
    <div x-cloak x-show="editModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs">
        <div class="w-full max-w-lg bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <h3 class="text-sm font-bold text-slate-900">Ubah Master Jenis Tanah</h3>
                <button type="button" @click="editModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
            </div>
            <form method="POST" :action="'/master/soil-types/' + activeItem.id" enctype="multipart/form-data" class="p-5 space-y-3.5 text-xs">
                @csrf
                @method('PUT')
                <input type="hidden" name="tab" value="{{ $tab }}" />

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2 space-y-1">
                        <label class="font-semibold text-slate-700">Nama Jenis Tanah <span class="text-rose-500">*</span></label>
                        <input type="text" name="name" x-model="activeItem.name" required class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500" />
                    </div>
                    <div class="space-y-1">
                        <label class="font-semibold text-slate-700">Kode Acuan</label>
                        <input type="text" name="code" x-model="activeItem.code" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500 font-mono" />
                    </div>
                </div>

                <!-- Foto Spesimen (Edit & Remove) -->
                <div class="space-y-1.5 p-3 rounded-xl bg-slate-50 border border-slate-200/80">
                    <label class="font-semibold text-slate-700 flex items-center justify-between">
                        <span>Foto Spesimen Tanah / Media Tanam</span>
                        <span class="text-[10px] text-slate-400 font-normal">Opsional (Maks. 2MB)</span>
                    </label>
                    <div class="flex items-center gap-3">
                        <template x-if="editPhotoPreview">
                            <div class="relative w-14 h-14 rounded-xl overflow-hidden border border-emerald-300 shadow-2xs flex-shrink-0">
                                <img :src="editPhotoPreview" class="w-full h-full object-cover" />
                                <button
                                    type="button"
                                    @click="editPhotoPreview = null; if($refs.editPhotoInput) $refs.editPhotoInput.value = ''"
                                    class="absolute top-1 right-1 p-0.5 rounded-full bg-slate-900/75 text-white hover:bg-rose-600 transition-colors"
                                    title="Batal pilih foto baru"
                                >
                                    <i data-lucide="x" class="w-3 h-3"></i>
                                </button>
                            </div>
                        </template>
                        <template x-if="!editPhotoPreview && activeItem.photo_url && !removePhoto">
                            <div class="relative w-14 h-14 rounded-xl overflow-hidden border border-slate-200 shadow-2xs flex-shrink-0">
                                <img :src="activeItem.photo_url" class="w-full h-full object-cover" />
                            </div>
                        </template>
                        <template x-if="!editPhotoPreview && (!activeItem.photo_url || removePhoto)">
                            <div class="w-14 h-14 rounded-xl border border-dashed border-slate-300 bg-white flex items-center justify-center flex-shrink-0 text-slate-400">
                                <i data-lucide="image-plus" class="w-5 h-5"></i>
                            </div>
                        </template>
                        <div class="flex-1 space-y-1.5">
                            <input
                                type="file"
                                name="photo"
                                x-ref="editPhotoInput"
                                accept="image/png,image/jpeg,image/webp,image/jpg"
                                @change="const file = $event.target.files[0]; if(file) { editPhotoPreview = URL.createObjectURL(file); removePhoto = false; }"
                                class="block w-full text-xs text-slate-600 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 cursor-pointer"
                            />
                            <template x-if="activeItem.photo_url">
                                <label class="inline-flex items-center gap-1.5 text-[11px] text-rose-600 font-medium cursor-pointer">
                                    <input type="checkbox" name="remove_photo" value="1" x-model="removePhoto" class="rounded text-rose-600 focus:ring-rose-500" />
                                    <span>Hapus foto saat ini</span>
                                </label>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="space-y-1">
                    <label class="font-semibold text-slate-700">Karakteristik & Tekstur</label>
                    <textarea name="characteristics" x-model="activeItem.characteristics" rows="2" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500"></textarea>
                </div>

                <div class="grid grid-cols-3 gap-2 pt-2 border-t border-slate-100">
                    <div class="space-y-1">
                        <label class="font-semibold text-slate-700">pH Min - Max</label>
                        <div class="flex items-center gap-1">
                            <input type="number" step="0.1" name="ideal_ph_min" x-model="activeItem.ideal_ph_min" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                            <span>-</span>
                            <input type="number" step="0.1" name="ideal_ph_max" x-model="activeItem.ideal_ph_max" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                        </div>
                    </div>
                    <div class="space-y-1">
                        <label class="font-semibold text-slate-700">EC Min - Max (µS)</label>
                        <div class="flex items-center gap-1">
                            <input type="number" step="50" name="ideal_ec_min" x-model="activeItem.ideal_ec_min" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                            <span>-</span>
                            <input type="number" step="50" name="ideal_ec_max" x-model="activeItem.ideal_ec_max" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                        </div>
                    </div>
                    <div class="space-y-1">
                        <label class="font-semibold text-slate-700">Kelembapan Min - Max (%)</label>
                        <div class="flex items-center gap-1">
                            <input type="number" step="1" name="ideal_moisture_min" x-model="activeItem.ideal_moisture_min" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                            <span>-</span>
                            <input type="number" step="1" name="ideal_moisture_max" x-model="activeItem.ideal_moisture_max" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                        </div>
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" @click="editModalOpen = false" class="px-3.5 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-semibold cursor-pointer">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Lightbox / Pratinjau Foto Resolusi Penuh -->
    <div x-cloak x-show="previewModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/70 backdrop-blur-xs">
        <div class="w-full max-w-lg bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-3 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                <div>
                    <h3 class="text-sm font-bold text-slate-900" x-text="previewItem.name"></h3>
                    <p class="text-[11px] font-mono text-slate-500" x-text="previewItem.code || 'Tanpa Kode Acuan'"></p>
                </div>
                <button type="button" @click="previewModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer text-base">✕</button>
            </div>
            <div class="p-4 bg-slate-950 flex items-center justify-center min-h-64 max-h-[70vh]">
                <img :src="previewItem.photo_url" :alt="previewItem.name" class="max-h-[60vh] w-auto max-w-full object-contain rounded-lg shadow" />
            </div>
            <div class="p-4 text-xs text-slate-600 border-t border-slate-100 bg-white">
                <p class="font-medium text-slate-800" x-text="previewItem.characteristics || previewItem.description || 'Spesimen acuan media tanam Bitanic'"></p>
            </div>
        </div>
    </div>
</div>
@endsection
