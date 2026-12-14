@extends('layouts.app')

@section('content')
@php
    $cropGroupsMap = ($cropGroups ?? collect())->mapWithKeys(function ($grp) {
        return [(string) $grp->id => [
            'id' => (int) $grp->id,
            'name' => (string) $grp->name,
            'category' => (string) $grp->category,
            'growing_days' => $grp->growing_days ? (int) $grp->growing_days : '',
            'optimal_ph_min' => (float) ($grp->optimal_ph_min ?? 6.0),
            'optimal_ph_max' => (float) ($grp->optimal_ph_max ?? 6.8),
            'optimal_ec_min' => (float) ($grp->optimal_ec_min ?? 1500),
            'optimal_ec_max' => (float) ($grp->optimal_ec_max ?? 2500),
            'optimal_temp_min' => (float) ($grp->optimal_temp_min ?? 22),
            'optimal_temp_max' => (float) ($grp->optimal_temp_max ?? 30),
            'optimal_moisture_min' => (float) ($grp->optimal_moisture_min ?? 60),
            'optimal_moisture_max' => (float) ($grp->optimal_moisture_max ?? 80),
            'optimal_n_min' => (float) ($grp->optimal_n_min ?? 80),
            'optimal_n_max' => (float) ($grp->optimal_n_max ?? 150),
            'optimal_p_min' => (float) ($grp->optimal_p_min ?? 30),
            'optimal_p_max' => (float) ($grp->optimal_p_max ?? 60),
            'optimal_k_min' => (float) ($grp->optimal_k_min ?? 100),
            'optimal_k_max' => (float) ($grp->optimal_k_max ?? 200),
        ]];
    })->all();
    $categoryPresetsMap = ($categoryCards ?? collect())->keyBy('category')->all();
    $initialExpandedGroups = ($nationalGroups ?? collect())->pluck('id')->map(fn ($id) => (int) $id)->take(3)->values()->all();
@endphp
<div class="space-y-6" x-data="{
    viewMode: @js($viewMode ?? 'card'),
    selectedCategory: @js($selectedCategory ?? ''),
    createModalOpen: false,
    categoryModalOpen: false,
    categoryPhotoModalOpen: false,
    activeCategoryCard: {},
    categoryPhotoPreview: null,
    removeCategoryPhoto: false,
    openCategoryPhotoModal(card) {
        this.activeCategoryCard = card || {};
        this.categoryPhotoPreview = null;
        this.removeCategoryPhoto = false;
        this.categoryPhotoModalOpen = true;
    },
    editModalOpen: false,
    previewModalOpen: false,
    previewItem: {},
    createPhotoPreview: null,
    editPhotoPreview: null,
    removePhoto: false,
    activeItem: {},
    cropGroupsMap: @js($cropGroupsMap),
    categoryPresetsMap: @js($categoryPresetsMap),
    expandedGroups: @js($initialExpandedGroups),
    isGroupExpanded(id) {
        return this.expandedGroups.includes(Number(id));
    },
    toggleGroup(id) {
        const num = Number(id);
        const idx = this.expandedGroups.indexOf(num);
        if (idx === -1) {
            this.expandedGroups.push(num);
        } else {
            this.expandedGroups.splice(idx, 1);
        }
    },
    formItem: {
        parent_id: '',
        name: '',
        scientific_name: '',
        category: @js(($selectedCategory ?? '') !== '' ? $selectedCategory : 'Sayuran Buah'),
        target_scope: '{{ $tab === 'school' ? 'school' : 'national' }}',
        school_id: '{{ $schoolFilter ?? '' }}',
        growing_days: '',
        description: '',
        optimal_ph_min: '',
        optimal_ph_max: '',
        optimal_ec_min: '',
        optimal_ec_max: '',
        optimal_temp_min: '',
        optimal_temp_max: '',
        optimal_moisture_min: '',
        optimal_moisture_max: '',
        optimal_n_min: '',
        optimal_n_max: '',
        optimal_p_min: '',
        optimal_p_max: '',
        optimal_k_min: '',
        optimal_k_max: ''
    },
    applyParentDefaults(parentId) {
        const grp = this.cropGroupsMap[String(parentId)];
        if (!grp) return;
        this.formItem.category = grp.category;
        // Saat tambah baru, ambang batas & NPK dikosongkan agar diisi manual.
        this.formItem.growing_days = '';
        this.formItem.optimal_ph_min = '';
        this.formItem.optimal_ph_max = '';
        this.formItem.optimal_ec_min = '';
        this.formItem.optimal_ec_max = '';
        this.formItem.optimal_temp_min = '';
        this.formItem.optimal_temp_max = '';
        this.formItem.optimal_moisture_min = '';
        this.formItem.optimal_moisture_max = '';
        this.formItem.optimal_n_min = '';
        this.formItem.optimal_n_max = '';
        this.formItem.optimal_p_min = '';
        this.formItem.optimal_p_max = '';
        this.formItem.optimal_k_min = '';
        this.formItem.optimal_k_max = '';
    },
    applyCategoryPreset(catName) {
        const preset = this.categoryPresetsMap[String(catName)];
        if (!preset) return;
        this.formItem.category = preset.category;
        this.formItem.parent_id = preset.group_id ? String(preset.group_id) : '';
        this.formItem.growing_days = preset.growing_days || '';
        this.formItem.optimal_ph_min = preset.ph_min;
        this.formItem.optimal_ph_max = preset.ph_max;
        this.formItem.optimal_ec_min = preset.ec_min;
        this.formItem.optimal_ec_max = preset.ec_max;
        this.formItem.optimal_temp_min = preset.temp_min;
        this.formItem.optimal_temp_max = preset.temp_max;
        this.formItem.optimal_moisture_min = preset.moisture_min;
        this.formItem.optimal_moisture_max = preset.moisture_max;
        this.formItem.optimal_n_min = preset.n_min;
        this.formItem.optimal_n_max = preset.n_max;
        this.formItem.optimal_p_min = preset.p_min;
        this.formItem.optimal_p_max = preset.p_max;
        this.formItem.optimal_k_min = preset.k_min;
        this.formItem.optimal_k_max = preset.k_max;
    },
    resetForm(scope = '{{ $tab === 'school' ? 'school' : 'national' }}', parentId = '', presetCategory = '') {
        this.createPhotoPreview = null;
        if (this.$refs.createPhotoInput) {
            this.$refs.createPhotoInput.value = '';
        }
        const activeCat = presetCategory || this.selectedCategory || '';
        this.formItem = {
            parent_id: parentId ? String(parentId) : '',
            name: '',
            scientific_name: '',
            category: activeCat,
            target_scope: scope,
            school_id: '{{ $schoolFilter ?? '' }}',
            growing_days: '',
            description: '',
            optimal_ph_min: '',
            optimal_ph_max: '',
            optimal_ec_min: '',
            optimal_ec_max: '',
            optimal_temp_min: '',
            optimal_temp_max: '',
            optimal_moisture_min: '',
            optimal_moisture_max: '',
            optimal_n_min: '',
            optimal_n_max: '',
            optimal_p_min: '',
            optimal_p_max: '',
            optimal_k_min: '',
            optimal_k_max: ''
        };
        if (activeCat) {
            this.applyCategoryPreset(activeCat);
        }
        if (parentId) {
            this.formItem.parent_id = String(parentId);
            this.applyParentDefaults(parentId);
        }
        this.formItem.name = '';
        this.formItem.scientific_name = '';
        this.formItem.description = '';
        this.formItem.target_scope = scope;
        this.formItem.school_id = '{{ $schoolFilter ?? '' }}';
        if (activeCat) {
            this.formItem.category = activeCat;
        }
        // Saat tambah baru, biarkan ambang batas & NPK kosong (diisi manual bila diperlukan).
        this.formItem.growing_days = '';
        this.formItem.optimal_ph_min = '';
        this.formItem.optimal_ph_max = '';
        this.formItem.optimal_ec_min = '';
        this.formItem.optimal_ec_max = '';
        this.formItem.optimal_temp_min = '';
        this.formItem.optimal_temp_max = '';
        this.formItem.optimal_moisture_min = '';
        this.formItem.optimal_moisture_max = '';
        this.formItem.optimal_n_min = '';
        this.formItem.optimal_n_max = '';
        this.formItem.optimal_p_min = '';
        this.formItem.optimal_p_max = '';
        this.formItem.optimal_k_min = '';
        this.formItem.optimal_k_max = '';
    }
}">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            @php
                $breadcrumbItems = [
                    ['label' => \App\Support\BreadcrumbGroup::for('agronomy')],
                    ['label' => 'Jenis Tanaman', 'url' => route('master.crop-types.index', array_filter(['tab' => $tab ?? 'national', 'school_id' => $schoolFilter ?? null]))],
                ];
                if (!empty($isLevel2) && !empty($selectedCategory)) {
                    $breadcrumbItems[] = ['label' => $selectedCategory];
                } elseif (!empty($isLevel2) && !empty($search)) {
                    $breadcrumbItems[] = ['label' => 'Hasil Pencarian'];
                }
            @endphp
            <x-breadcrumb :items="$breadcrumbItems" />
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
                Master Data Jenis Tanaman
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                @if(!empty($isLevel2) && !empty($selectedCategory))
                    Daftar komoditas untuk kategori {{ $selectedCategory }} beserta standar parameter nutrisi praktikum ATPH 4.0
                @else
                    Pilih kategori terlebih dahulu untuk melihat daftar komoditas &amp; standar parameter nutrisi praktikum ATPH 4.0
                @endif
            </p>
        </div>

        @can('create', \App\Models\CropType::class)
            @if(Auth::user()->isSuperuser() && $tab === 'national' && ! $isLevel2)
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="categoryModalOpen = true"
                        class="px-3.5 py-2 rounded-xl bg-white hover:bg-emerald-50 text-emerald-800 border border-emerald-200 text-xs font-semibold shadow-2xs transition-colors flex items-center gap-1.5 cursor-pointer"
                    >
                        <i data-lucide="folder-plus" class="w-4 h-4"></i>
                        <span>Tambah Kategori Nasional</span>
                    </button>
                </div>
            @endif
        @endcan
    </div>

    @if(! Auth::user()->isSuperuser())
        <!-- Segmented Navigation Tabs (Nasional Read-Only vs Kustom Sekolah CRUD) -->
        <div class="border-b border-slate-200">
            <nav class="flex space-x-2 -mb-px" aria-label="Tabs">
                <a
                    href="{{ route('master.crop-types.index', array_merge(request()->except(['tab', 'page']), ['tab' => 'national'])) }}"
                    class="inline-flex items-center gap-2 py-3 px-4 border-b-2 text-xs font-semibold transition-colors {{ $tab === 'national' ? 'border-emerald-600 text-emerald-700 bg-emerald-50/50' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300' }}"
                >
                    <i data-lucide="shield-check" class="w-4 h-4 {{ $tab === 'national' ? 'text-emerald-600' : 'text-slate-400' }}"></i>
                    <span>Standar Nasional Bitanic</span>
                    <span class="ml-1 px-2 py-0.5 rounded-full text-[10px] font-bold font-tabular {{ $tab === 'national' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                        {{ $nationalCount }}
                    </span>
                </a>

                <a
                    href="{{ route('master.crop-types.index', array_merge(request()->except(['tab', 'page']), ['tab' => 'school'])) }}"
                    class="inline-flex items-center gap-2 py-3 px-4 border-b-2 text-xs font-semibold transition-colors {{ $tab === 'school' ? 'border-indigo-600 text-indigo-700 bg-indigo-50/50' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300' }}"
                >
                    <i data-lucide="sprout" class="w-4 h-4 {{ $tab === 'school' ? 'text-indigo-600' : 'text-slate-400' }}"></i>
                    <span>Varietas Unggulan Sekolah</span>
                    <span class="ml-1 px-2 py-0.5 rounded-full text-[10px] font-bold font-tabular {{ $tab === 'school' ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-100 text-slate-600' }}">
                        {{ $schoolCount }}
                    </span>
                </a>
            </nav>
        </div>
    @endif


    <!-- Filter & Search Toolbar -->
    <div
        class="bg-white border border-slate-200 rounded-xl p-3 flex flex-col md:flex-row md:items-center justify-between gap-3"
        x-data="{
            search: @js($search ?? ''),
            isSearching: false
        }"
        @turbo:submit-start.window="if ($event.detail?.form?.id === 'crop-types-filter-form') isSearching = true"
        @turbo:submit-end.window="if ($event.detail?.form?.id === 'crop-types-filter-form') isSearching = false"
    >
        <form
            id="crop-types-filter-form"
            method="GET"
            action="{{ route('master.crop-types.index') }}"
            x-ref="filterForm"
            data-turbo-frame="crop_types_table"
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
                    placeholder="{{ $isLevel2 ? 'Cari komoditas di kategori ini...' : 'Cari kategori...' }}"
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

            @if($isLevel2)
                <input type="hidden" name="category" value="{{ $selectedCategory }}" />
            @endif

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

        @if($isLevel2)
            <div class="flex items-center gap-3 shrink-0 w-full md:w-auto justify-between md:justify-end">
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
        @endif
    </div>

    <!-- Level 1 (Kategori) & Level 2 (Daftar Tanaman dalam Kategori) -->
    <turbo-frame id="crop_types_table" target="_top" class="block space-y-4">
    @if(! $isLevel2)
        <!-- LEVEL 1: Kartu Kategori Tanaman -->
        @if($categoryCards->isEmpty())
            <div class="rounded-2xl bg-white border border-slate-200/90 shadow-2xs py-12 px-4 text-center">
                <p class="text-xs text-slate-500">Belum ada kategori tanaman tersedia.</p>
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                @foreach($categoryCards as $catCard)
                    <div class="rounded-2xl bg-white border border-slate-200/90 shadow-2xs overflow-hidden flex flex-col justify-between hover:border-emerald-300/80 transition-colors">
                        <div>
                            <!-- Photo Header (matching /master/soil-types style) -->
                            <div class="relative h-40 bg-slate-100 border-b border-slate-100 overflow-hidden group">
                                @if(!empty($catCard['photo_url']))
                                    <button
                                        type="button"
                                        @click="previewItem = { name: @js($catCard['category']), scientific_name: 'Kategori Standar Nasional', category: @js($catCard['category']), photo_url: @js($catCard['photo_url']), description: @js($catCard['description'] ?? '') }; previewModalOpen = true"
                                        class="w-full h-full block cursor-pointer"
                                        title="Klik untuk memperbesar foto kategori"
                                    >
                                        <img
                                            src="{{ $catCard['photo_url'] }}"
                                            alt="{{ $catCard['category'] }}"
                                            class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                                            loading="lazy"
                                        />
                                        <div class="absolute inset-0 bg-slate-900/25 opacity-0 group-hover:opacity-100 flex items-center justify-center transition-opacity text-white">
                                            <span class="px-2.5 py-1 rounded-lg bg-slate-900/70 text-[11px] font-semibold inline-flex items-center gap-1">
                                                <i data-lucide="zoom-in" class="w-3.5 h-3.5"></i>
                                                <span>Perbesar</span>
                                            </span>
                                        </div>
                                    </button>
                                @else
                                    <a
                                        href="{{ route('master.crop-types.index', array_filter(['tab' => $tab, 'category' => $catCard['category'], 'school_id' => $schoolFilter, 'view' => $viewMode])) }}"
                                        data-turbo-frame="_top"
                                        class="w-full h-full flex flex-col items-center justify-center text-slate-400 gap-1.5 bg-slate-50 hover:bg-slate-100/70 transition-colors"
                                    >
                                        <i data-lucide="sprout" class="w-8 h-8 {{ $tab === 'national' ? 'text-emerald-600/70' : 'text-indigo-500/70' }}"></i>
                                        <span class="text-[11px] font-medium">Belum ada foto kategori</span>
                                    </a>
                                @endif

                                <div class="absolute top-2.5 left-2.5 pointer-events-none">
                                    @if($tab === 'national')
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-white/95 text-emerald-800 border border-emerald-200/80 shadow-2xs">
                                            <i data-lucide="shield-check" class="w-3 h-3 text-emerald-600"></i>
                                            Standar Nasional
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-white/95 text-indigo-800 border border-indigo-200/80 shadow-2xs">
                                            <i data-lucide="building-2" class="w-3 h-3 text-indigo-600"></i>
                                            Varietas Sekolah
                                        </span>
                                    @endif
                                </div>

                                <span class="absolute top-2.5 right-2.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold font-tabular shadow-2xs pointer-events-none {{ $catCard['count'] > 0 ? ($tab === 'national' ? 'bg-white/95 text-emerald-800 border border-emerald-200' : 'bg-white/95 text-indigo-800 border border-indigo-200') : 'bg-white/90 text-slate-500 border border-slate-200' }}">
                                    {{ $catCard['count'] }} Tanaman
                                </span>
                            </div>

                            <a
                                href="{{ route('master.crop-types.index', array_filter(['tab' => $tab, 'category' => $catCard['category'], 'school_id' => $schoolFilter, 'view' => $viewMode])) }}"
                                data-turbo-frame="_top"
                                class="block p-4 space-y-3 group"
                            >
                                <div>
                                    <h2 class="text-sm font-bold text-slate-900 group-hover:text-emerald-800 transition-colors">
                                        {{ $catCard['category'] }}
                                    </h2>
                                    <p class="text-[11px] text-slate-500 mt-1 line-clamp-2">
                                        {{ $catCard['description'] ?: 'Kelompok komoditas ' . $catCard['category'] . '.' }}
                                    </p>
                                </div>
                            </a>
                        </div>

                        <div class="px-4 py-3 border-t border-slate-100 flex items-center justify-between gap-2">
                            @if(Auth::user()->isSuperuser() && !empty($catCard['group_id']))
                                <button
                                    type="button"
                                    @click="openCategoryPhotoModal(@js($catCard))"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 hover:text-emerald-800 text-[11px] font-semibold transition-colors cursor-pointer"
                                >
                                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                    <span>{{ !empty($catCard['photo_url']) ? 'Ubah & Foto' : 'Ubah / Upload Foto' }}</span>
                                </button>
                            @else
                                <span></span>
                            @endif

                            <a
                                href="{{ route('master.crop-types.index', array_filter(['tab' => $tab, 'category' => $catCard['category'], 'school_id' => $schoolFilter, 'view' => $viewMode])) }}"
                                data-turbo-frame="_top"
                                class="inline-flex items-center gap-1 text-xs font-semibold {{ $tab === 'national' ? 'text-emerald-700 hover:text-emerald-900' : 'text-indigo-700 hover:text-indigo-900' }}"
                            >
                                <span>{{ $tab === 'school' && $catCard['count'] === 0 ? 'Buka' : 'Lihat Daftar' }}</span>
                                <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    @else
        <!-- LEVEL 2: Breadcrumb Kembali + Daftar Tanaman -->
        <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 rounded-xl bg-slate-50 border border-slate-200/80">
            <div class="flex items-center gap-2 text-xs">
                <a
                    href="{{ route('master.crop-types.index', array_filter(['tab' => $tab, 'school_id' => $schoolFilter, 'view' => $viewMode])) }}"
                    data-turbo-frame="_top"
                    class="inline-flex items-center gap-1.5 font-semibold text-slate-600 hover:text-emerald-800 transition-colors"
                >
                    <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>
                    <span>Semua Kategori</span>
                </a>
                <span class="text-slate-300">/</span>
                <span class="font-bold text-slate-900">
                    {{ $selectedCategory !== '' ? $selectedCategory : 'Hasil Pencarian: "' . $search . '"' }}
                </span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold font-tabular bg-white border border-slate-200 text-slate-700">
                    {{ $cropTypes->total() }} item
                </span>
            </div>

            @if($selectedCategory !== '' && Auth::user()->can('create', \App\Models\CropType::class))
                @if($tab === 'national' && Auth::user()->isSuperuser())
                    <button
                        type="button"
                        @click="resetForm('national', '', @js($selectedCategory)); createModalOpen = true"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-[11px] font-semibold transition-colors cursor-pointer"
                    >
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                        <span>Tambah Tanaman</span>
                    </button>
                @elseif($tab === 'school')
                    <button
                        type="button"
                        @click="resetForm('school', '', @js($selectedCategory)); createModalOpen = true"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-indigo-700 hover:bg-indigo-800 text-white text-[11px] font-semibold transition-colors cursor-pointer"
                    >
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                        <span>Tambah Tanaman</span>
                    </button>
                @endif
            @endif
        </div>

    <!-- Mode 1: Tabel -->
    <div x-show="viewMode === 'table'" class="rounded-2xl bg-white border border-slate-200/90 shadow-2xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-600 font-medium bg-slate-50/70">
                        <th class="py-3 px-4">Komoditas & Nama Latin</th>
                        <th class="py-3 px-4">Kategori & Umur</th>
                        <th class="py-3 px-4">Rentang pH Ideal</th>
                        <th class="py-3 px-4">Rentang EC (µS/cm)</th>
                        <th class="py-3 px-4">Suhu Ideal (°C)</th>
                        <th class="py-3 px-4">Kelembapan (%)</th>
                        <th class="py-3 px-4">Target NPK (mg/kg)</th>
                        @if(Auth::user()->isSuperuser() || $tab === 'school')
                            <th class="py-3 px-4 text-right">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($cropTypes as $crop)
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td class="py-3.5 px-4">
                                <div class="flex items-center gap-3">
                                    @if($crop->photo_url)
                                        <button
                                            type="button"
                                            @click="previewItem = {{ json_encode($crop) }}; previewModalOpen = true"
                                            class="relative group w-12 h-12 rounded-xl overflow-hidden border border-slate-200 bg-slate-100 flex-shrink-0 cursor-pointer shadow-2xs hover:ring-2 hover:ring-emerald-500 transition-all"
                                            title="Klik untuk memperbesar foto komoditas"
                                        >
                                            <img src="{{ $crop->photo_url }}" alt="{{ $crop->name }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-200" loading="lazy" />
                                            <div class="absolute inset-0 bg-slate-900/35 opacity-0 group-hover:opacity-100 flex items-center justify-center transition-opacity text-white">
                                                <i data-lucide="zoom-in" class="w-4 h-4"></i>
                                            </div>
                                        </button>
                                    @else
                                        <div class="w-12 h-12 rounded-xl border border-emerald-200/80 bg-emerald-50/70 flex items-center justify-center flex-shrink-0 text-emerald-700/80" title="Belum ada foto komoditas">
                                            <i data-lucide="sprout" class="w-5 h-5"></i>
                                        </div>
                                    @endif
                                    <div class="min-w-0">
                                        <div class="font-semibold text-slate-900 text-sm leading-snug">{{ $crop->name }}</div>
                                        <div class="italic text-[11px] text-slate-400 mt-0.5">{{ $crop->scientific_name ?? '—' }}</div>
                                        <div class="mt-1">
                                            @if($tab === 'national')
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200/80">
                                                    <i data-lucide="shield-check" class="w-3 h-3 text-emerald-600"></i> Standar Nasional
                                                </span>
                                            @else
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-semibold bg-indigo-50 text-indigo-800 border border-indigo-200/80">
                                                    <i data-lucide="building-2" class="w-3 h-3 text-indigo-600"></i> {{ $crop->school?->name ?? 'Varietas Sekolah' }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3.5 px-4">
                                <span class="inline-block px-2 py-0.5 rounded text-[10px] font-medium bg-slate-100 text-slate-800 border border-slate-200">
                                    {{ $crop->category }}
                                </span>
                                @if($crop->growing_days)
                                    <div class="text-[11px] text-slate-500 mt-1 font-tabular">
                                        {{ $crop->growing_days }} HST
                                    </div>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 font-tabular font-medium text-slate-800">
                                {{ number_format($crop->optimal_ph_min, 1) }} – {{ number_format($crop->optimal_ph_max, 1) }}
                            </td>
                            <td class="py-3.5 px-4 font-tabular font-medium text-slate-800">
                                {{ number_format($crop->optimal_ec_min, 0) }} – {{ number_format($crop->optimal_ec_max, 0) }}
                            </td>
                            <td class="py-3.5 px-4 font-tabular font-medium text-slate-800">
                                {{ number_format($crop->optimal_temp_min, 0) }}° – {{ number_format($crop->optimal_temp_max, 0) }}°
                            </td>
                            <td class="py-3.5 px-4 font-tabular font-medium text-slate-800">
                                {{ number_format($crop->optimal_moisture_min, 0) }}% – {{ number_format($crop->optimal_moisture_max, 0) }}%
                            </td>
                            <td class="py-3.5 px-4 font-tabular text-[11px] text-slate-600">
                                <span title="Nitrogen">N: {{ number_format($crop->optimal_n_min, 0) }}-{{ number_format($crop->optimal_n_max, 0) }}</span> |
                                <span title="Fosfor">P: {{ number_format($crop->optimal_p_min, 0) }}-{{ number_format($crop->optimal_p_max, 0) }}</span> |
                                <span title="Kalium">K: {{ number_format($crop->optimal_k_min, 0) }}-{{ number_format($crop->optimal_k_max, 0) }}</span>
                            </td>
                            @if(Auth::user()->isSuperuser() || $tab === 'school')
                                <td class="py-3.5 px-4 text-right">
                                    <div class="flex items-center justify-end gap-1.5">
                                        @can('update', $crop)
                                            <button
                                                type="button"
                                                @click="activeItem = {{ json_encode($crop) }}; editPhotoPreview = null; removePhoto = false; if($refs.editPhotoInput) $refs.editPhotoInput.value = ''; editModalOpen = true"
                                                class="p-1.5 rounded-lg text-slate-500 hover:text-emerald-700 hover:bg-slate-100 transition-colors cursor-pointer"
                                                title="Ubah"
                                            >
                                                <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                            </button>
                                        @endcan

                                        @can('delete', $crop)
                                            <button
                                                type="button"
                                                @click="$dispatch('open-confirm-modal', {
                                                    actionUrl: '{{ route('master.crop-types.destroy', $crop->id) }}',
                                                    method: 'DELETE',
                                                    theme: 'danger',
                                                    countdown: 5,
                                                    title: 'Hapus Jenis Tanaman',
                                                    badge: 'Tindakan Kritis & Permanen',
                                                    itemName: '{{ $crop->name }} ({{ $crop->scientific_name }})',
                                                    itemDetails: 'Menghapus master referensi jenis tanaman ini secara permanen. Tindakan ini tidak dapat dibatalkan.',
                                                    confirmText: 'Ya, Hapus Permanen Sekarang'
                                                })"
                                                class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                                title="Hapus"
                                                aria-label="Hapus {{ $crop->name }}"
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
                            <td colspan="{{ (Auth::user()->isSuperuser() || $tab === 'school') ? 8 : 7 }}" class="py-12 px-4 text-center">

                                @if($tab === 'school')
                                    <div class="max-w-md mx-auto space-y-3">
                                        <div class="w-12 h-12 rounded-2xl bg-indigo-50 border border-indigo-100 flex items-center justify-center mx-auto text-indigo-600">
                                            <i data-lucide="sprout" class="w-6 h-6"></i>
                                        </div>
                                        <h3 class="text-sm font-bold text-slate-800">Belum Ada Varietas Tanaman Khusus Sekolah</h3>
                                        <p class="text-xs text-slate-500 leading-relaxed">
                                            Sekolah Anda dapat langsung menggunakan 22 Komoditas Standar Nasional Bitanic untuk seluruh modul praktikum, atau mendaftarkan varietas tanaman lokal greenhouse sendiri.
                                        </p>
                                        @can('create', \App\Models\CropType::class)
                                            <div class="pt-2">
                                                <button
                                                    type="button"
                                                    @click="resetForm('school'); createModalOpen = true"
                                                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-700 hover:bg-indigo-800 text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                                                >
                                                    <i data-lucide="plus" class="w-4 h-4"></i>
                                                    <span>Daftarkan Varietas Sekolah</span>
                                                </button>
                                            </div>
                                        @endcan
                                    </div>
                                @else
                                    <div class="text-slate-400 text-xs py-4">
                                        Belum ada data jenis tanaman standar nasional ditemukan.
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-table-pagination :paginator="$cropTypes" />
    </div>

    <!-- Mode 2: Kartu (Fokus Foto & Komoditas) -->
    <div x-show="viewMode === 'card'" x-cloak class="space-y-4">
        @if($cropTypes->isEmpty())
            <div class="rounded-2xl bg-white border border-slate-200/90 shadow-2xs py-12 px-4 text-center">
                @if($tab === 'school')
                    <div class="max-w-md mx-auto space-y-3">
                        <div class="w-12 h-12 rounded-2xl bg-indigo-50 border border-indigo-100 flex items-center justify-center mx-auto text-indigo-600">
                            <i data-lucide="sprout" class="w-6 h-6"></i>
                        </div>
                        <h3 class="text-sm font-bold text-slate-800">Belum Ada Varietas Tanaman Khusus Sekolah</h3>
                        <p class="text-xs text-slate-500 leading-relaxed">
                            Sekolah Anda dapat langsung menggunakan Komoditas Standar Nasional Bitanic atau mendaftarkan varietas tanaman lokal greenhouse sendiri.
                        </p>
                        @can('create', \App\Models\CropType::class)
                            <div class="pt-2">
                                <button
                                    type="button"
                                    @click="resetForm('school'); createModalOpen = true"
                                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-700 hover:bg-indigo-800 text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                                >
                                    <i data-lucide="plus" class="w-4 h-4"></i>
                                    <span>Daftarkan Varietas Sekolah</span>
                                </button>
                            </div>
                        @endcan
                    </div>
                @else
                    <div class="text-slate-400 text-xs py-4">
                        Belum ada data jenis tanaman standar nasional ditemukan.
                    </div>
                @endif
            </div>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                @foreach($cropTypes as $crop)
                    <div class="rounded-2xl bg-white border border-slate-200/90 shadow-2xs overflow-hidden flex flex-col justify-between hover:border-emerald-300/80 transition-colors">
                        <div>
                            <!-- Photo Header -->
                            <div class="relative h-40 bg-slate-100 border-b border-slate-100 overflow-hidden group">
                                @if($crop->photo_url)
                                    <button
                                        type="button"
                                        @click="previewItem = {{ json_encode($crop) }}; previewModalOpen = true"
                                        class="w-full h-full block cursor-pointer"
                                        title="Klik untuk memperbesar foto komoditas"
                                    >
                                        <img src="{{ $crop->photo_url }}" alt="{{ $crop->name }}" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300" loading="lazy" />
                                        <div class="absolute inset-0 bg-slate-900/25 opacity-0 group-hover:opacity-100 flex items-center justify-center transition-opacity text-white">
                                            <span class="px-2.5 py-1 rounded-lg bg-slate-900/70 text-[11px] font-semibold inline-flex items-center gap-1">
                                                <i data-lucide="zoom-in" class="w-3.5 h-3.5"></i>
                                                <span>Perbesar</span>
                                            </span>
                                        </div>
                                    </button>
                                @else
                                    <div class="w-full h-full bg-emerald-50/40 flex flex-col items-center justify-center gap-1.5 text-emerald-700/70">
                                        <i data-lucide="sprout" class="w-8 h-8"></i>
                                        <span class="text-[11px] font-medium text-slate-400">Belum ada foto komoditas</span>
                                    </div>
                                @endif

                                <div class="absolute top-2.5 left-2.5">
                                    @if($tab === 'national')
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-white/95 text-emerald-800 border border-emerald-200/80 shadow-2xs">
                                            <i data-lucide="shield-check" class="w-3 h-3 text-emerald-600"></i> Standar Nasional
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-white/95 text-indigo-800 border border-indigo-200/80 shadow-2xs">
                                            <i data-lucide="building-2" class="w-3 h-3 text-indigo-600"></i> {{ $crop->school?->name ?? 'Varietas Sekolah' }}
                                        </span>
                                    @endif
                                </div>

                                @if($crop->growing_days)
                                    <div class="absolute top-2.5 right-2.5">
                                        <span class="px-2 py-0.5 rounded-md bg-slate-900/75 text-white font-tabular text-[10px] font-semibold">
                                            {{ $crop->growing_days }} HST
                                        </span>
                                    </div>
                                @endif
                            </div>

                            <!-- Card Body -->
                            <div class="p-4 space-y-3">
                                <div>
                                    <h3 class="text-sm font-bold text-slate-900 leading-snug">{{ $crop->name }}</h3>
                                    @if($crop->scientific_name)
                                        <p class="italic text-[11px] text-slate-400 mt-0.5">{{ $crop->scientific_name }}</p>
                                    @endif
                                    @if($crop->description)
                                        <p class="text-[11px] text-slate-600 leading-relaxed mt-1.5 line-clamp-2">{{ $crop->description }}</p>
                                    @endif
                                </div>

                                <div class="grid grid-cols-2 gap-1.5 pt-1 font-tabular text-[10px]">
                                    <div class="px-2.5 py-1.5 rounded-lg bg-slate-50 border border-slate-200/60 flex items-center justify-between gap-1">
                                        <span class="text-slate-400 font-medium">pH</span>
                                        <span class="font-semibold text-slate-800">{{ number_format($crop->optimal_ph_min, 1) }}–{{ number_format($crop->optimal_ph_max, 1) }}</span>
                                    </div>
                                    <div class="px-2.5 py-1.5 rounded-lg bg-slate-50 border border-slate-200/60 flex items-center justify-between gap-1">
                                        <span class="text-slate-400 font-medium">Lengas</span>
                                        <span class="font-semibold text-slate-800">{{ number_format($crop->optimal_moisture_min, 0) }}–{{ number_format($crop->optimal_moisture_max, 0) }}%</span>
                                    </div>
                                    <div class="px-2.5 py-1.5 rounded-lg bg-slate-50 border border-slate-200/60 flex items-center justify-between gap-1">
                                        <span class="text-slate-400 font-medium">EC</span>
                                        <span class="font-semibold text-slate-800">{{ number_format($crop->optimal_ec_min, 0) }}–{{ number_format($crop->optimal_ec_max, 0) }}</span>
                                    </div>
                                    <div class="px-2.5 py-1.5 rounded-lg bg-slate-50 border border-slate-200/60 flex items-center justify-between gap-1">
                                        <span class="text-slate-400 font-medium">Suhu</span>
                                        <span class="font-semibold text-slate-800">{{ number_format($crop->optimal_temp_min, 0) }}–{{ number_format($crop->optimal_temp_max, 0) }}°C</span>
                                    </div>
                                </div>

                                <div class="px-2.5 py-1.5 rounded-lg bg-slate-50 border border-slate-200/60 text-[10px] text-slate-600 font-tabular text-center">
                                    N: {{ number_format($crop->optimal_n_min, 0) }}-{{ number_format($crop->optimal_n_max, 0) }} ·
                                    P: {{ number_format($crop->optimal_p_min, 0) }}-{{ number_format($crop->optimal_p_max, 0) }} ·
                                    K: {{ number_format($crop->optimal_k_min, 0) }}-{{ number_format($crop->optimal_k_max, 0) }} mg/kg
                                </div>
                            </div>
                        </div>

                        @if(Auth::user()->isSuperuser() || $tab === 'school')
                            <div class="px-4 py-2.5 bg-slate-50/70 border-t border-slate-100 flex items-center justify-between gap-2">
                                @can('update', $crop)
                                    <button
                                        type="button"
                                        @click="activeItem = {{ json_encode($crop) }}; editPhotoPreview = null; removePhoto = false; if($refs.editPhotoInput) $refs.editPhotoInput.value = ''; editModalOpen = true"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-white hover:bg-emerald-50 text-slate-700 hover:text-emerald-800 border border-slate-200 hover:border-emerald-200 text-[11px] font-semibold transition-colors cursor-pointer"
                                    >
                                        <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                        <span>{{ $crop->photo_url ? 'Ubah & Foto' : 'Ubah / Upload Foto' }}</span>
                                    </button>
                                @else
                                    <span></span>
                                @endcan

                                @can('delete', $crop)
                                    <button
                                        type="button"
                                        @click="$dispatch('open-confirm-modal', {
                                            actionUrl: '{{ route('master.crop-types.destroy', $crop->id) }}',
                                            method: 'DELETE',
                                            theme: 'danger',
                                            countdown: 5,
                                            title: 'Hapus Jenis Tanaman',
                                            badge: 'Tindakan Kritis & Permanen',
                                            itemName: '{{ $crop->name }} ({{ $crop->scientific_name }})',
                                            itemDetails: 'Menghapus master referensi jenis tanaman ini secara permanen. Tindakan ini tidak dapat dibatalkan.',
                                            confirmText: 'Ya, Hapus Permanen Sekarang'
                                        })"
                                        class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                        title="Hapus"
                                        aria-label="Hapus {{ $crop->name }}"
                                    >
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                @endcan
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            @if($cropTypes->hasPages())
                <div class="rounded-2xl bg-white border border-slate-200/90 shadow-2xs overflow-hidden">
                    <x-table-pagination :paginator="$cropTypes" />
                </div>
            @endif
        @endif
    </div>
    @endif
    </turbo-frame>

    <!-- Modal Tambah Jenis Tanaman -->
    <div x-cloak x-show="createModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs">
        <div class="w-full max-w-xl bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden max-h-[90vh] flex flex-col">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">
                        <span x-text="formItem.target_scope === 'national' ? 'Tambah Standar Nasional Jenis Tanaman' : 'Tambah Varietas Tanaman Sekolah'"></span>
                    </h3>
                    <p class="text-[11px] text-slate-500">
                        <span x-text="formItem.target_scope === 'national' ? 'Data ini akan menjadi acuan baku nasional untuk seluruh sekolah.' : 'Data ini akan tersimpan khusus untuk laboratorium sekolah Anda.'"></span>
                    </p>
                </div>
                <button type="button" @click="createModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
            </div>
            <form method="POST" action="{{ route('master.crop-types.store') }}" enctype="multipart/form-data" class="p-5 space-y-3.5 text-xs overflow-y-auto">
                @csrf
                <input type="hidden" name="target_scope" x-model="formItem.target_scope" />
                <input type="hidden" name="parent_id" :value="formItem.parent_id" />
                <input type="hidden" name="return_category" value="{{ $selectedCategory }}" />
                <input type="hidden" name="tab" value="{{ $tab }}" />

                @if(Auth::user()->isSuperuser())
                    <template x-if="formItem.target_scope === 'school'">
                        <div class="space-y-1 p-3 rounded-xl bg-indigo-50/70 border border-indigo-100">
                            <label class="font-semibold text-indigo-900">Pilih Sekolah Pemilik Varietas <span class="text-rose-500">*</span></label>
                            <select name="school_id" x-model="formItem.school_id" required class="w-full px-3 py-2 rounded-xl bg-white border border-indigo-200 text-slate-800 focus:ring-1 focus:ring-indigo-500">
                                <option value="">-- Pilih Sekolah --</option>
                                @foreach($schools as $sch)
                                    <option value="{{ $sch->id }}">{{ $sch->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </template>
                @endif

                @if(($cropGroups ?? collect())->isNotEmpty())
                    <!-- Preset Cepat (Hanya auto-isi nilai standar agronomi di form) -->
                    <div x-show="!selectedCategory" class="space-y-1 p-3 rounded-xl bg-emerald-50/60 border border-emerald-200/70">
                        <label class="font-semibold text-emerald-950">Isi Cepat dari Preset Kategori (Opsional)</label>
                        <select
                            x-model="formItem.parent_id"
                            @change="applyParentDefaults(formItem.parent_id)"
                            class="w-full px-3 py-2 rounded-xl bg-white border border-emerald-200 text-slate-800 focus:ring-1 focus:ring-emerald-500 cursor-pointer"
                        >
                            <option value="">-- Isi Manual / Gunakan Nilai Default --</option>
                            @foreach($cropGroups as $grp)
                                <option value="{{ $grp->id }}">{{ $grp->category }} — {{ $grp->name }}</option>
                            @endforeach
                        </select>
                        <p class="text-[10px] text-emerald-800">
                            Preset hanya membantu memilih kategori. Ambang batas lingkungan, tanah, dan NPK dikosongkan agar diisi manual sesuai kebutuhan.
                        </p>
                    </div>
                @endif

                <div class="grid grid-cols-2 gap-3">
                    <div class="col-span-2 sm:col-span-1 space-y-1">
                        <label class="font-semibold text-slate-700">Nama Tanaman / Komoditas <span class="text-rose-500">*</span></label>
                        <input type="text" name="name" x-model="formItem.name" required placeholder="Contoh: Cabai Katokkon Toraja" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500" />
                    </div>
                    <div class="col-span-2 sm:col-span-1 space-y-1">
                        <label class="font-semibold text-slate-700">Nama Latin / Ilmiah</label>
                        <input type="text" name="scientific_name" x-model="formItem.scientific_name" placeholder="Capsicum chinense" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500 italic" />
                    </div>
                    <div class="space-y-1">
                        <label class="font-semibold text-slate-700">Kategori</label>
                        <input type="hidden" name="category" :value="formItem.category" />
                        <div class="w-full px-3 py-2 rounded-xl bg-slate-100 border border-slate-200 text-slate-700 text-xs font-semibold min-h-[38px] flex items-center">
                            <span x-text="formItem.category || 'Pilih kategori dari halaman kategori terlebih dahulu'"></span>
                        </div>
                        <p class="text-[10px] text-slate-500">Kategori mengikuti kategori yang sedang dibuka.</p>
                    </div>
                    <div class="space-y-1">
                        <label class="font-semibold text-slate-700">Umur Panen (Hari / HST)</label>
                        <input type="number" name="growing_days" x-model="formItem.growing_days" placeholder="Contoh: 90" min="1" max="365" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500 font-tabular" />
                    </div>
                </div>

                <!-- Foto Komoditas (Opsional) -->
                <div class="space-y-1.5 p-3 rounded-xl bg-slate-50 border border-slate-200/80">
                    <label class="font-semibold text-slate-700 flex items-center justify-between">
                        <span>Foto Komoditas / Varietas Tanaman</span>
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
                            <p class="text-[10px] text-slate-400 mt-1">Dokumentasi morfologi daun, bunga, atau buah komoditas</p>
                        </div>
                    </div>
                </div>

                <div class="space-y-1">
                    <label class="font-semibold text-slate-700">Deskripsi & Karakteristik Agronomi</label>
                    <textarea name="description" x-model="formItem.description" rows="2" placeholder="Sensitivitas genangan air, kebutuhan cahaya, kebiasaan pertumbuhan..." class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500"></textarea>
                </div>

                <div class="pt-2 border-t border-slate-100">
                    <div class="flex items-center justify-between mb-2">
                        <span class="font-semibold text-slate-800 text-[11px] uppercase tracking-wider block">Ambang Batas Lingkungan & Tanah Ideal</span>
                        <span class="text-[10px] text-slate-400">Opsional, isi manual bila diperlukan</span>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                        <div class="space-y-1">
                            <label class="text-[11px] font-medium text-slate-600">pH Min - Max</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="0.1" name="optimal_ph_min" x-model="formItem.optimal_ph_min" placeholder="6.0" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                                <span>-</span>
                                <input type="number" step="0.1" name="optimal_ph_max" x-model="formItem.optimal_ph_max" placeholder="6.8" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                            </div>
                            <p class="text-[10px] text-slate-400">Umum: 5.5 – 7.2</p>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] font-medium text-slate-600">EC Min - Max (µS)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="50" name="optimal_ec_min" x-model="formItem.optimal_ec_min" placeholder="1200" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                                <span>-</span>
                                <input type="number" step="50" name="optimal_ec_max" x-model="formItem.optimal_ec_max" placeholder="2400" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                            </div>
                            <p class="text-[10px] text-slate-400">Umum: 1000 – 2500</p>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] font-medium text-slate-600">Suhu (°C)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="1" name="optimal_temp_min" x-model="formItem.optimal_temp_min" placeholder="20" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                                <span>-</span>
                                <input type="number" step="1" name="optimal_temp_max" x-model="formItem.optimal_temp_max" placeholder="30" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                            </div>
                            <p class="text-[10px] text-slate-400">Umum: 20 – 32 °C</p>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] font-medium text-slate-600">Kelembapan (%)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="1" name="optimal_moisture_min" x-model="formItem.optimal_moisture_min" placeholder="55" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                                <span>-</span>
                                <input type="number" step="1" name="optimal_moisture_max" x-model="formItem.optimal_moisture_max" placeholder="75" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                            </div>
                            <p class="text-[10px] text-slate-400">Umum: 50 – 80%</p>
                        </div>
                    </div>
                </div>

                <div class="pt-2 border-t border-slate-100">
                    <span class="font-semibold text-slate-800 text-[11px] uppercase tracking-wider block mb-2">Kandungan NPK Ideal (mg/kg)</span>
                    <div class="grid grid-cols-3 gap-2">
                        <div class="space-y-1">
                            <label class="text-[11px] text-slate-600">Nitrogen (N)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="5" name="optimal_n_min" x-model="formItem.optimal_n_min" placeholder="80" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                                <span>-</span>
                                <input type="number" step="5" name="optimal_n_max" x-model="formItem.optimal_n_max" placeholder="150" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] text-slate-600">Fosfor (P)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="5" name="optimal_p_min" x-model="formItem.optimal_p_min" placeholder="30" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                                <span>-</span>
                                <input type="number" step="5" name="optimal_p_max" x-model="formItem.optimal_p_max" placeholder="60" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] text-slate-600">Kalium (K)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="5" name="optimal_k_min" x-model="formItem.optimal_k_min" placeholder="100" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                                <span>-</span>
                                <input type="number" step="5" name="optimal_k_max" x-model="formItem.optimal_k_max" placeholder="200" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" @click="createModalOpen = false" class="px-3.5 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-semibold cursor-pointer">Simpan Data</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Ubah Jenis Tanaman -->
    <div x-cloak x-show="editModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs">
        <div class="w-full max-w-xl bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden max-h-[90vh] flex flex-col">
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <h3 class="text-sm font-bold text-slate-900">Ubah Master Jenis Tanaman</h3>
                <button type="button" @click="editModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
            </div>
            <form method="POST" :action="'/master/crop-types/' + activeItem.id" enctype="multipart/form-data" class="p-5 space-y-3.5 text-xs overflow-y-auto">
                @csrf
                @method('PUT')
                <input type="hidden" name="tab" value="{{ $tab }}" />

                <div class="grid grid-cols-2 gap-3">
                    <div class="col-span-2 sm:col-span-1 space-y-1">
                        <label class="font-semibold text-slate-700">Nama Tanaman <span class="text-rose-500">*</span></label>
                        <input type="text" name="name" x-model="activeItem.name" required class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500" />
                    </div>
                    <div class="col-span-2 sm:col-span-1 space-y-1">
                        <label class="font-semibold text-slate-700">Nama Latin/Ilmiah</label>
                        <input type="text" name="scientific_name" x-model="activeItem.scientific_name" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500 italic" />
                    </div>
                    <div class="space-y-1">
                        <label class="font-semibold text-slate-700">Kategori <span class="text-rose-500">*</span></label>
                        <input type="text" name="category" x-model="activeItem.category" required list="cropCategoriesListEdit" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500" />
                        <datalist id="cropCategoriesListEdit">
                            <option value="Sayuran Buah">
                            <option value="Sayuran Daun">
                            <option value="Buah Semusim">
                            <option value="Tanaman Pangan">
                            <option value="Tanaman Biofarmaka">
                            <option value="Tanaman Hias">
                            <option value="Tanaman Perkebunan">
                        </datalist>
                    </div>
                    <div class="space-y-1">
                        <label class="font-semibold text-slate-700">Umur Panen (Hari / HST)</label>
                        <input type="number" name="growing_days" x-model="activeItem.growing_days" min="1" max="365" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500 font-tabular" />
                    </div>
                </div>

                <!-- Foto Komoditas (Edit & Remove) -->
                <div class="space-y-1.5 p-3 rounded-xl bg-slate-50 border border-slate-200/80">
                    <label class="font-semibold text-slate-700 flex items-center justify-between">
                        <span>Foto Komoditas / Varietas Tanaman</span>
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
                    <label class="font-semibold text-slate-700">Deskripsi & Catatan Agronomi</label>
                    <textarea name="description" x-model="activeItem.description" rows="2" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500"></textarea>
                </div>

                <div class="pt-2 border-t border-slate-100">
                    <span class="font-semibold text-slate-800 text-[11px] uppercase tracking-wider block mb-2">Parameter Fisik Lingkungan & Tanah</span>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                        <div class="space-y-1">
                            <label class="text-[11px] text-slate-600">pH Min - Max</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="0.1" name="optimal_ph_min" x-model="activeItem.optimal_ph_min" required class="w-full px-1.5 py-1 rounded bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                                <span>-</span>
                                <input type="number" step="0.1" name="optimal_ph_max" x-model="activeItem.optimal_ph_max" required class="w-full px-1.5 py-1 rounded bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] text-slate-600">EC Min - Max (µS)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="50" name="optimal_ec_min" x-model="activeItem.optimal_ec_min" required class="w-full px-1.5 py-1 rounded bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                                <span>-</span>
                                <input type="number" step="50" name="optimal_ec_max" x-model="activeItem.optimal_ec_max" required class="w-full px-1.5 py-1 rounded bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] text-slate-600">Suhu (°C)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="1" name="optimal_temp_min" x-model="activeItem.optimal_temp_min" required class="w-full px-1.5 py-1 rounded bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                                <span>-</span>
                                <input type="number" step="1" name="optimal_temp_max" x-model="activeItem.optimal_temp_max" required class="w-full px-1.5 py-1 rounded bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] text-slate-600">Kelembapan (%)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="1" name="optimal_moisture_min" x-model="activeItem.optimal_moisture_min" required class="w-full px-1.5 py-1 rounded bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                                <span>-</span>
                                <input type="number" step="1" name="optimal_moisture_max" x-model="activeItem.optimal_moisture_max" required class="w-full px-1.5 py-1 rounded bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pt-2 border-t border-slate-100">
                    <span class="font-semibold text-slate-800 text-[11px] uppercase tracking-wider block mb-2">Kandungan NPK Ideal (mg/kg)</span>
                    <div class="grid grid-cols-3 gap-2">
                        <div class="space-y-1">
                            <label class="text-[11px] text-slate-600">Nitrogen (N)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="5" name="optimal_n_min" x-model="activeItem.optimal_n_min" class="w-full px-1.5 py-1 rounded bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                                <span>-</span>
                                <input type="number" step="5" name="optimal_n_max" x-model="activeItem.optimal_n_max" class="w-full px-1.5 py-1 rounded bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] text-slate-600">Fosfor (P)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="5" name="optimal_p_min" x-model="activeItem.optimal_p_min" class="w-full px-1.5 py-1 rounded bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                                <span>-</span>
                                <input type="number" step="5" name="optimal_p_max" x-model="activeItem.optimal_p_max" class="w-full px-1.5 py-1 rounded bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] text-slate-600">Kalium (K)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="5" name="optimal_k_min" x-model="activeItem.optimal_k_min" class="w-full px-1.5 py-1 rounded bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                                <span>-</span>
                                <input type="number" step="5" name="optimal_k_max" x-model="activeItem.optimal_k_max" class="w-full px-1.5 py-1 rounded bg-slate-50 border border-slate-200 text-center font-tabular text-xs" />
                            </div>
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
                    <p class="text-[11px] font-mono text-slate-500" x-text="previewItem.scientific_name || previewItem.category"></p>
                </div>
                <button type="button" @click="previewModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer text-base">✕</button>
            </div>
            <div class="p-4 bg-slate-950 flex items-center justify-center min-h-64 max-h-[70vh]">
                <img :src="previewItem.photo_url" :alt="previewItem.name" class="max-h-[60vh] w-auto max-w-full object-contain rounded-lg shadow" />
            </div>
            <div class="p-4 text-xs text-slate-600 border-t border-slate-100 bg-white">
                <p class="font-medium text-slate-800" x-text="previewItem.description || ('Spesimen varietas komoditas ' + (previewItem.category || 'pertanian'))"></p>
            </div>
        </div>
    </div>

    @if(Auth::user()->isSuperuser())
        <!-- Modal Tambah Kategori Nasional (Khusus Superuser) -->
        <div x-cloak x-show="categoryModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs">
            <div class="w-full max-w-lg bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden max-h-[90vh] flex flex-col">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900">Tambah Kategori Tanaman Nasional</h3>
                        <p class="text-[11px] text-slate-500">Kategori ini akan tampil di halaman depan Master Jenis Tanaman dan menjadi preset standar bagi seluruh sekolah.</p>
                    </div>
                    <button type="button" @click="categoryModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
                </div>
                <form method="POST" action="{{ route('master.crop-types.store') }}" class="p-5 space-y-3.5 text-xs overflow-y-auto">
                    @csrf
                    <input type="hidden" name="create_mode" value="category" />
                    <input type="hidden" name="target_scope" value="national" />

                    <div class="space-y-1">
                        <label class="font-semibold text-slate-700">Nama Kategori Tanaman <span class="text-rose-500">*</span></label>
                        <input type="text" name="category_name" required placeholder="Contoh: Sayuran Hidroponik / Tanaman Rempah" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500" />
                    </div>

                    <div class="space-y-1">
                        <label class="font-semibold text-slate-700">Deskripsi Singkat Kategori</label>
                        <textarea name="description" rows="2" placeholder="Karakteristik umum kelompok tanaman ini..." class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500"></textarea>
                    </div>

                    <div class="pt-2 border-t border-slate-100 space-y-2">
                        <p class="text-[11px] text-slate-500">
                            <strong>Template Default (Auto-Fill):</strong> Nilai di bawah hanya dipakai untuk mengisi otomatis form saat membuat tanaman baru, tidak digunakan saat pemantauan sensor langsung.
                        </p>
                        <div class="grid grid-cols-2 gap-2.5">
                        <div class="space-y-1">
                            <label class="text-[11px] font-medium text-slate-600">pH Ideal (Min – Max)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="0.1" name="optimal_ph_min" placeholder="6.0" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                                <span>-</span>
                                <input type="number" step="0.1" name="optimal_ph_max" placeholder="6.8" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] font-medium text-slate-600">Kelembapan (%)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="1" name="optimal_moisture_min" placeholder="60" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                                <span>-</span>
                                <input type="number" step="1" name="optimal_moisture_max" placeholder="80" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] font-medium text-slate-600">EC (µS/cm)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="50" name="optimal_ec_min" placeholder="1500" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                                <span>-</span>
                                <input type="number" step="50" name="optimal_ec_max" placeholder="2500" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] font-medium text-slate-600">Suhu (°C)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="1" name="optimal_temp_min" placeholder="22" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                                <span>-</span>
                                <input type="number" step="1" name="optimal_temp_max" placeholder="30" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                            </div>
                        </div>
                    </div>
                    </div>

                    <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                        <button type="button" @click="categoryModalOpen = false" class="px-3.5 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold cursor-pointer">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-semibold cursor-pointer">Simpan Kategori</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Ubah Kategori Tanaman Nasional (Foto & Standar Parameter) -->
        <div x-cloak x-show="categoryPhotoModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs">
            <div class="w-full max-w-xl bg-white rounded-2xl shadow-xl border border-slate-200 overflow-hidden max-h-[90vh] flex flex-col">
                <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900">Ubah Kategori Tanaman Nasional</h3>
                        <p class="text-[11px] text-slate-500">Perbarui foto kategori, deskripsi, dan parameter standar bawaan untuk kelompok ini.</p>
                    </div>
                    <button type="button" @click="categoryPhotoModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
                </div>
                <form
                    method="POST"
                    :action="'/master/crop-types/' + activeCategoryCard.group_id"
                    enctype="multipart/form-data"
                    class="p-5 space-y-3.5 text-xs overflow-y-auto"
                >
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="stay_level1" value="1">
                    <input type="hidden" name="remove_photo" :value="removeCategoryPhoto ? '1' : '0'">

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="space-y-1">
                            <label class="font-semibold text-slate-700">Nama Grup Kategori *</label>
                            <input type="text" name="name" x-model="activeCategoryCard.group_name" required class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800" />
                        </div>
                        <div class="space-y-1">
                            <label class="font-semibold text-slate-700">Label Kategori *</label>
                            <input type="text" name="category" x-model="activeCategoryCard.category" required class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800" />
                        </div>
                    </div>

                    <!-- Foto Kategori -->
                    <div class="space-y-1.5">
                        <label class="font-semibold text-slate-700">Foto Kategori <span class="font-normal text-slate-400">(Opsional, Maks. 2MB)</span></label>
                        <div class="flex items-center gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200">
                            <div class="w-20 h-16 rounded-lg border border-slate-200 bg-white overflow-hidden flex items-center justify-center shrink-0">
                                <template x-if="categoryPhotoPreview">
                                    <img :src="categoryPhotoPreview" class="w-full h-full object-cover" />
                                </template>
                                <template x-if="!categoryPhotoPreview && activeCategoryCard.photo_url && !removeCategoryPhoto">
                                    <img :src="activeCategoryCard.photo_url" class="w-full h-full object-cover" />
                                </template>
                                <template x-if="!categoryPhotoPreview && (!activeCategoryCard.photo_url || removeCategoryPhoto)">
                                    <i data-lucide="sprout" class="w-6 h-6 text-slate-400"></i>
                                </template>
                            </div>
                            <div class="flex-1 space-y-1.5">
                                <input
                                    type="file"
                                    name="photo"
                                    accept="image/jpeg,image/png,image/webp,image/jpg"
                                    @change="const f = $event.target.files[0]; if (f) { categoryPhotoPreview = URL.createObjectURL(f); removeCategoryPhoto = false; }"
                                    class="block w-full text-[11px] text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-emerald-50 file:text-emerald-800 hover:file:bg-emerald-100 cursor-pointer"
                                />
                                <template x-if="activeCategoryCard.photo_url && !categoryPhotoPreview">
                                    <button
                                        type="button"
                                        @click="removeCategoryPhoto = !removeCategoryPhoto"
                                        class="text-[11px] font-semibold text-rose-600 hover:text-rose-800 cursor-pointer"
                                        x-text="removeCategoryPhoto ? 'Batalkan hapus foto' : 'Hapus foto saat ini'"
                                    ></button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="sm:col-span-2 space-y-1">
                            <label class="font-semibold text-slate-700">Deskripsi Kategori</label>
                            <textarea name="description" rows="2" x-model="activeCategoryCard.description" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800"></textarea>
                        </div>
                        <div class="space-y-1">
                            <label class="font-semibold text-slate-700">Umur Panen Default (Hari)</label>
                            <input type="number" name="growing_days" min="1" max="365" x-model="activeCategoryCard.growing_days" class="w-full px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-800 font-tabular" />
                        </div>
                    </div>

                    <p class="text-[11px] text-slate-500 pt-1">
                        <strong>Template Default (Auto-Fill):</strong> Nilai sensor di bawah hanya menjadi nilai isi otomatis saat membuat tanaman baru, bukan acuan monitoring langsung.
                    </p>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 pt-1">
                        <div class="space-y-1">
                            <label class="text-[11px] font-medium text-slate-600">pH Min–Max</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="0.1" name="optimal_ph_min" x-model="activeCategoryCard.ph_min" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                                <span>-</span>
                                <input type="number" step="0.1" name="optimal_ph_max" x-model="activeCategoryCard.ph_max" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] font-medium text-slate-600">Lengas (%)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="1" name="optimal_moisture_min" x-model="activeCategoryCard.moisture_min" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                                <span>-</span>
                                <input type="number" step="1" name="optimal_moisture_max" x-model="activeCategoryCard.moisture_max" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] font-medium text-slate-600">EC (µS/cm)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="50" name="optimal_ec_min" x-model="activeCategoryCard.ec_min" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                                <span>-</span>
                                <input type="number" step="50" name="optimal_ec_max" x-model="activeCategoryCard.ec_max" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                            </div>
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] font-medium text-slate-600">Suhu (°C)</label>
                            <div class="flex items-center gap-1">
                                <input type="number" step="1" name="optimal_temp_min" x-model="activeCategoryCard.temp_min" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                                <span>-</span>
                                <input type="number" step="1" name="optimal_temp_max" x-model="activeCategoryCard.temp_max" required class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular" />
                            </div>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                        <button type="button" @click="categoryPhotoModalOpen = false" class="px-3.5 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold cursor-pointer">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-semibold cursor-pointer">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection
