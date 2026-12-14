@php
    $assignSoilBoundsMap = ($soilTypes ?? collect())->mapWithKeys(function ($soil) {
        return [(string) $soil->id => [
            'name' => $soil->name,
            'is_global' => (bool) $soil->is_global,
            'ph_min' => $soil->ideal_ph_min !== null ? (float) $soil->ideal_ph_min : null,
            'ph_max' => $soil->ideal_ph_max !== null ? (float) $soil->ideal_ph_max : null,
            'moisture_min' => $soil->ideal_moisture_min !== null ? (float) $soil->ideal_moisture_min : null,
            'moisture_max' => $soil->ideal_moisture_max !== null ? (float) $soil->ideal_moisture_max : null,
            'ph' => ($soil->ideal_ph_min !== null && $soil->ideal_ph_max !== null)
                ? number_format((float) $soil->ideal_ph_min, 1).'–'.number_format((float) $soil->ideal_ph_max, 1)
                : null,
            'moisture' => ($soil->ideal_moisture_min !== null && $soil->ideal_moisture_max !== null)
                ? number_format((float) $soil->ideal_moisture_min, 0).'–'.number_format((float) $soil->ideal_moisture_max, 0).'%'
                : null,
            'ec' => ($soil->ideal_ec_min !== null && $soil->ideal_ec_max !== null)
                ? number_format((float) $soil->ideal_ec_min, 0).'–'.number_format((float) $soil->ideal_ec_max, 0).' µS/cm'
                : null,
        ]];
    })->all();

    $assignCropBoundsMap = ($cropTypes ?? collect())->mapWithKeys(function ($c) {
        $parent = $c->parent;
        $phMin = $c->optimal_ph_min ?? $parent?->optimal_ph_min;
        $phMax = $c->optimal_ph_max ?? $parent?->optimal_ph_max;
        $moistMin = $c->optimal_moisture_min ?? $parent?->optimal_moisture_min;
        $moistMax = $c->optimal_moisture_max ?? $parent?->optimal_moisture_max;

        return [mb_strtolower(trim((string) $c->name), 'UTF-8') => [
            'id' => (int) $c->id,
            'name' => (string) $c->name,
            'category' => (string) ($c->category ?: ($parent?->category ?? 'Sayuran Buah')),
            'is_global' => (bool) $c->is_global,
            'growing_days' => $c->growing_days ?? $parent?->growing_days,
            'ph_min' => $phMin !== null ? (float) $phMin : null,
            'ph_max' => $phMax !== null ? (float) $phMax : null,
            'moisture_min' => $moistMin !== null ? (float) $moistMin : null,
            'moisture_max' => $moistMax !== null ? (float) $moistMax : null,
        ]];
    })->all();

    $assignCropCatalogItems = ($cropTypes ?? collect())
        ->map(fn ($c) => [
            'id' => (int) $c->id,
            'name' => (string) $c->name,
            'scientific_name' => (string) ($c->scientific_name ?? ''),
            'category' => (string) ($c->category ?: ($c->parent?->category ?? 'Komoditas Lainnya')),
            'is_global' => (bool) $c->is_global,
        ])
        ->values()
        ->all();

    $assignCategoryPresets = $cropCategories ?? [];
    if (empty($assignCategoryPresets) && ! empty($assignCropCatalogItems)) {
        $assignCategoryPresets = collect($assignCropCatalogItems)->pluck('category')->unique()->sort()->values()->map(fn ($cat) => [
            'category' => $cat,
            'growing_days' => 60,
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 6.8,
            'optimal_moisture_min' => 55,
            'optimal_moisture_max' => 75,
            'optimal_ec_min' => 1500,
            'optimal_ec_max' => 2500,
            'optimal_temp_min' => 22,
            'optimal_temp_max' => 30,
            'optimal_n_min' => 100,
            'optimal_n_max' => 180,
            'optimal_p_min' => 40,
            'optimal_p_max' => 80,
            'optimal_k_min' => 120,
            'optimal_k_max' => 220,
        ])->all();
    }

    $assignGlobalSoils = ($soilTypes ?? collect())->where('is_global', true);
    $assignSchoolSoils = ($soilTypes ?? collect())->where('is_global', false);
@endphp

<div
    x-show="assignModalOpen"
    x-cloak
    x-transition.opacity.duration.150ms
    class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-[1px]"
    role="dialog"
    aria-modal="true"
    aria-labelledby="assign-media-modal-title"
>
    <!-- Backdrop locked: klik di luar kotak tidak menutup popup -->
    <div class="fixed inset-0"></div>

    <div
        class="relative w-full max-w-4xl max-h-[90vh] bg-white rounded-2xl border border-slate-200 shadow-2xl flex flex-col overflow-hidden"
        @assign-modal-reset.window="resetAssignForm($event.detail)"
        x-data="{
            assignMode: @js(old('assign_mode', 'quick_create')),
            selectedMediaId: @js((string) old('media_id', '')),
            mediaSearch: '',
            quickName: @js((string) old('name', '')),
            quickSoilId: @js((string) old('soil_type_id', '')),
            quickPlantedAt: @js((string) old('planted_at', now()->format('Y-m-d'))),
            quickPlantingMode: @js((string) old('planting_mode', 'crop')),
            quickCropSelectionMode: @js((string) old('crop_selection_mode', 'catalog')),
            quickSelectedCategory: @js((string) old('custom_crop_category', '')),
            quickCropId: @js((string) old('crop_type_id', '')),
            quickPlant: @js((string) old('plant', '')),
            quickCropSelectValue: @js(old('crop_selection_mode') === 'custom_new' ? '__custom_new__' : (string) old('crop_type_id', '')),
            quickShowNpk: false,
            quickSoilBoundsMap: @js($assignSoilBoundsMap),
            quickCropBoundsMap: @js($assignCropBoundsMap),
            quickCustomCrop: {
                name: @js((string) old('custom_crop_name', '')),
                growing_days: @js(old('custom_growing_days', 60)),
                ph_min: @js(old('custom_ph_min', 6.0)),
                ph_max: @js(old('custom_ph_max', 6.8)),
                moisture_min: @js(old('custom_moisture_min', 55)),
                moisture_max: @js(old('custom_moisture_max', 75)),
                ec_min: @js(old('custom_ec_min', 1500)),
                ec_max: @js(old('custom_ec_max', 2500)),
                temp_min: @js(old('custom_temp_min', 22)),
                temp_max: @js(old('custom_temp_max', 30)),
                n_min: @js(old('custom_n_min', 100)),
                n_max: @js(old('custom_n_max', 180)),
                p_min: @js(old('custom_p_min', 40)),
                p_max: @js(old('custom_p_max', 80)),
                k_min: @js(old('custom_k_min', 120)),
                k_max: @js(old('custom_k_max', 220))
            },
            savedMedias: @js($assignableMedias ?? []),
            quickCatalog: @js($assignCropCatalogItems),
            quickCategoryPresets: @js($assignCategoryPresets),

            resetAssignForm(target) {
                this.assignMode = 'quick_create';
                this.selectedMediaId = '';
                this.mediaSearch = '';
                this.quickName = '';
                this.quickSoilId = '';
                this.quickPlantedAt = @js(now()->format('Y-m-d'));
                this.quickPlantingMode = 'crop';
                this.quickCropSelectionMode = 'catalog';
                this.quickSelectedCategory = '';
                this.quickCropId = '';
                this.quickPlant = '';
                this.quickCropSelectValue = '';
                this.quickShowNpk = false;
                this.quickCustomCrop.name = '';
            },
            applyQuickCategoryDefaults(catName) {
                const preset = this.quickCategoryPresets.find((c) => c.category === catName);
                if (!preset) return;
                this.quickCustomCrop.growing_days = preset.growing_days ?? 60;
                this.quickCustomCrop.ph_min = preset.optimal_ph_min ?? 6.0;
                this.quickCustomCrop.ph_max = preset.optimal_ph_max ?? 6.8;
                this.quickCustomCrop.moisture_min = preset.optimal_moisture_min ?? 55;
                this.quickCustomCrop.moisture_max = preset.optimal_moisture_max ?? 75;
                this.quickCustomCrop.ec_min = preset.optimal_ec_min ?? 1500;
                this.quickCustomCrop.ec_max = preset.optimal_ec_max ?? 2500;
                this.quickCustomCrop.temp_min = preset.optimal_temp_min ?? 22;
                this.quickCustomCrop.temp_max = preset.optimal_temp_max ?? 30;
                this.quickCustomCrop.n_min = preset.optimal_n_min ?? 100;
                this.quickCustomCrop.n_max = preset.optimal_n_max ?? 180;
                this.quickCustomCrop.p_min = preset.optimal_p_min ?? 40;
                this.quickCustomCrop.p_max = preset.optimal_p_max ?? 80;
                this.quickCustomCrop.k_min = preset.optimal_k_min ?? 120;
                this.quickCustomCrop.k_max = preset.optimal_k_max ?? 220;
            },
            onQuickCategoryChange() {
                this.quickCropId = '';
                this.quickPlant = '';
                this.quickCropSelectValue = '';
                this.quickCropSelectionMode = 'catalog';
                if (this.quickSelectedCategory) {
                    this.applyQuickCategoryDefaults(this.quickSelectedCategory);
                }
            },
            onQuickCropSelectChange() {
                if (this.quickCropSelectValue === '__custom_new__') {
                    this.quickCropSelectionMode = 'custom_new';
                    this.quickCropId = '';
                    this.quickPlant = '';
                    this.applyQuickCategoryDefaults(this.quickSelectedCategory);
                    return;
                }
                this.quickCropSelectionMode = 'catalog';
                this.quickCropId = this.quickCropSelectValue ? String(this.quickCropSelectValue) : '';
                const found = this.quickCatalog.find((c) => String(c.id) === String(this.quickCropId));
                this.quickPlant = found ? found.name : '';
            },
            get quickNationalCrops() {
                if (!this.quickSelectedCategory) return [];
                return this.quickCatalog.filter((c) => c.category === this.quickSelectedCategory && c.is_global);
            },
            get quickSchoolCrops() {
                if (!this.quickSelectedCategory) return [];
                return this.quickCatalog.filter((c) => c.category === this.quickSelectedCategory && !c.is_global);
            },
            get quickActiveSoilPreview() {
                if (!this.quickSoilId) return null;
                return this.quickSoilBoundsMap[String(this.quickSoilId)] || null;
            },
            get quickActiveCropPreview() {
                if (this.quickPlantingMode === 'substrate_only') return null;
                if (this.quickCropSelectionMode === 'custom_new' && (this.quickCustomCrop.name || '').trim() !== '') {
                    return {
                        name: this.quickCustomCrop.name.trim(),
                        ph_min: Number(this.quickCustomCrop.ph_min),
                        ph_max: Number(this.quickCustomCrop.ph_max),
                        moisture_min: Number(this.quickCustomCrop.moisture_min),
                        moisture_max: Number(this.quickCustomCrop.moisture_max),
                    };
                }
                const key = (this.quickPlant || '').trim().toLowerCase();
                if (!key) return null;
                return this.quickCropBoundsMap[key] || null;
            },
            get quickSubstrateCompatibility() {
                const soil = this.quickActiveSoilPreview;
                const crop = this.quickActiveCropPreview;
                if (!soil || !crop) return null;
                const notes = [];
                let issues = 0;
                if (crop.ph_min !== null && crop.ph_max !== null && soil.ph_min !== null && soil.ph_max !== null) {
                    if (soil.ph_max < crop.ph_min) {
                        issues++;
                        notes.push(`pH substrat (${soil.ph_min}–${soil.ph_max}) lebih asam dari target ${crop.name} (${crop.ph_min}–${crop.ph_max}).`);
                    } else if (soil.ph_min > crop.ph_max) {
                        issues++;
                        notes.push(`pH substrat (${soil.ph_min}–${soil.ph_max}) lebih basa dari target ${crop.name} (${crop.ph_min}–${crop.ph_max}).`);
                    } else {
                        notes.push(`pH substrat (${soil.ph_min}–${soil.ph_max}) selaras dengan target ${crop.name} (${crop.ph_min}–${crop.ph_max}).`);
                    }
                }
                if (crop.moisture_min !== null && crop.moisture_max !== null && soil.moisture_min !== null && soil.moisture_max !== null) {
                    if (soil.moisture_max < crop.moisture_min) {
                        issues++;
                        notes.push(`Daya ikat air substrat (${soil.moisture_min}–${soil.moisture_max}%) lebih kering dari kebutuhan ${crop.name} (${crop.moisture_min}–${crop.moisture_max}%).`);
                    } else if (soil.moisture_min > crop.moisture_max) {
                        issues++;
                        notes.push(`Substrat menahan air tinggi (${soil.moisture_min}–${soil.moisture_max}%) dibanding target ${crop.name} (${crop.moisture_min}–${crop.moisture_max}%).`);
                    }
                }
                return {
                    status: issues === 0 ? 'match' : (issues === 1 ? 'adjust' : 'mismatch'),
                    label: issues === 0 ? 'Substrat & Tanaman Cocok' : (issues === 1 ? 'Perlu Penyesuaian Rawat' : 'Kurang Sesuai (Eksperimen)'),
                    notes
                };
            },
            scopedSavedMediasForTarget(target) {
                const sid = target?.school_id ? Number(target.school_id) : null;
                return this.savedMedias.filter((item) => !sid || Number(item.school_id) === sid);
            },
            get filteredSavedMedias() {
                const q = (this.mediaSearch || '').trim().toLowerCase();
                return this.scopedSavedMediasForTarget(this.assignTarget).filter((item) => {
                    if (!q) return true;
                    const haystack = (item.name + ' ' + item.primary_plant + ' ' + item.soil_name).toLowerCase();
                    return haystack.includes(q);
                });
            },
            canSubmitAssign() {
                if (this.assignMode === 'quick_create') {
                    if ((this.quickName || '').trim() === '') return false;
                    if (this.quickPlantingMode === 'substrate_only') {
                        return Boolean(this.quickSoilId);
                    }
                    if (this.quickCropSelectionMode === 'custom_new') {
                        return Boolean(this.quickSelectedCategory) && (this.quickCustomCrop.name || '').trim() !== '';
                    }
                    return Boolean(this.quickSoilId) || Boolean(this.quickCropId) || (this.quickPlant || '').trim() !== '';
                }
                return String(this.selectedMediaId || '') !== '';
            }
        }"
    >
        <!-- Modal Header -->
        <div class="px-5 py-4 border-b border-slate-100 flex items-start justify-between gap-3 shrink-0 bg-slate-50/70">
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <h3 id="assign-media-modal-title" class="text-base font-bold text-slate-900">
                        <span x-text="assignTarget?.current_media_id ? 'Ganti Media Tanam di Laci' : 'Pasang Media Tanam ke Laci'">Pasang Media Tanam ke Laci</span>
                    </h3>
                    <template x-if="assignTarget">
                        <span class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider bg-sky-50 text-sky-800 border border-sky-200 font-mono">
                            <span x-text="assignTarget.device_code"></span> · <span x-text="assignTarget.slot_title"></span>
                        </span>
                    </template>
                </div>
                <p class="text-xs text-slate-500 mt-0.5" x-text="assignTarget?.device_name || 'Pilih media tanam yang sudah ada atau buat media baru untuk ditempatkan ke laci Trainer Kit.'"></p>
            </div>
            <button
                type="button"
                @click="closeAssignModal()"
                class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 transition-colors cursor-pointer"
                title="Tutup"
            >
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('media.slots.assign') }}" class="flex flex-col flex-1 overflow-hidden">
            @csrf
            <input type="hidden" name="device_id" :value="assignTarget?.device_id || ''">
            <input type="hidden" name="media_slot" :value="assignTarget?.media_slot || ''">
            <input type="hidden" name="assign_mode" :value="assignMode">
            @if($isSuperuser)
                <input type="hidden" name="school_id" :value="assignTarget?.school_id || ''">
            @endif

            <div class="p-5 sm:p-6 overflow-y-auto space-y-5 flex-1">
                <!-- Current Occupant Notice -->
                <template x-if="assignTarget?.current_media_name">
                    <div class="p-3 rounded-xl bg-amber-50 border border-amber-200/80 text-xs text-amber-900 flex items-start gap-2">
                        <i data-lucide="info" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
                        <span>
                            Laci ini sedang ditempati oleh <strong x-text="assignTarget.current_media_name"></strong>. Mendaftarkan media baru akan mengganti isi laci ini tanpa memengaruhi laci lainnya.
                        </span>
                    </div>
                </template>

                @if(!empty($isGuru))
                    <!-- Mode Switcher (Khusus Guru: Daftar Baru atau Pasang Media Tersimpan dengan HST Berjalan) -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 p-1.5 rounded-2xl bg-slate-100/90 border border-slate-200/80">
                        <button
                            type="button"
                            @click="assignMode = 'quick_create'"
                            :class="assignMode === 'quick_create'
                                ? 'bg-white text-slate-900 shadow-xs border-slate-200 ring-1 ring-slate-900/5'
                                : 'text-slate-600 hover:text-slate-900 hover:bg-white/50 border-transparent'"
                            class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl border text-left transition-all cursor-pointer"
                        >
                            <span
                                :class="assignMode === 'quick_create' ? 'bg-[#0c3c26] text-white' : 'bg-slate-200/80 text-slate-600'"
                                class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 transition-colors"
                            >
                                <i data-lucide="plus" class="w-4 h-4"></i>
                            </span>
                            <span class="min-w-0">
                                <span class="block text-xs font-bold leading-tight">Daftarkan Media Baru</span>
                                <span class="block text-[11px] text-slate-500 mt-0.5 truncate">Buat &amp; tanam siklus baru di laci ini</span>
                            </span>
                        </button>

                        <button
                            type="button"
                            @click="assignMode = 'existing'"
                            :class="assignMode === 'existing'
                                ? 'bg-white text-slate-900 shadow-xs border-slate-200 ring-1 ring-slate-900/5'
                                : 'text-slate-600 hover:text-slate-900 hover:bg-white/50 border-transparent'"
                            class="flex items-center justify-between gap-3 px-3.5 py-2.5 rounded-xl border text-left transition-all cursor-pointer"
                        >
                            <span class="flex items-center gap-3 min-w-0">
                                <span
                                    :class="assignMode === 'existing' ? 'bg-emerald-700 text-white' : 'bg-slate-200/80 text-slate-600'"
                                    class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 transition-colors"
                                >
                                    <i data-lucide="sprout" class="w-4 h-4"></i>
                                </span>
                                <span class="min-w-0">
                                    <span class="block text-xs font-bold leading-tight">Media Tersimpan</span>
                                    <span class="block text-[11px] text-slate-500 mt-0.5 truncate">Pasang ulang dengan HST terus berjalan</span>
                                </span>
                            </span>
                            <span
                                :class="assignMode === 'existing' ? 'bg-emerald-100 text-emerald-800 border-emerald-200' : 'bg-slate-200/80 text-slate-700 border-transparent'"
                                class="px-2 py-0.5 rounded-full border text-[11px] font-bold font-tabular shrink-0"
                                x-text="scopedSavedMediasForTarget(assignTarget).length"
                            ></span>
                        </button>
                    </div>

                    <!-- MODE 1 (Guru Only): Select Saved Unmounted Media (HST terus berjalan) -->
                    <div x-show="assignMode === 'existing'" x-cloak class="space-y-4">
                        <div class="flex items-start gap-3 p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200/80 text-xs text-emerald-950">
                            <span class="w-7 h-7 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0 mt-0.5">
                                <i data-lucide="clock" class="w-4 h-4"></i>
                            </span>
                            <div class="space-y-0.5">
                                <div class="font-semibold text-emerald-900">Umur Tanam (HST) Terus Berjalan</div>
                                <p class="text-[11px] text-emerald-800/90 leading-relaxed">
                                    Pilih salah satu media tanaman yang pernah Anda simpan dari laci sebelumnya. Tanggal tanam awalnya tetap terjaga dan tidak di-reset saat dipasang kembali.
                                </p>
                            </div>
                        </div>

                        <!-- Search & Counter Toolbar -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                            <div class="relative flex-1">
                                <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                                <input
                                    type="text"
                                    x-model="mediaSearch"
                                    placeholder="Cari nama media, jenis tanah, atau komoditas tanaman..."
                                    class="w-full pl-10 pr-9 py-2.5 rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white text-xs text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] transition-colors"
                                >
                                <button
                                    type="button"
                                    x-show="mediaSearch && mediaSearch.length > 0"
                                    x-cloak
                                    @click="mediaSearch = ''"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 p-1 rounded-full text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 transition-colors cursor-pointer"
                                    title="Bersihkan pencarian"
                                >
                                    <i data-lucide="x" class="w-3.5 h-3.5"></i>
                                </button>
                            </div>
                            <div class="text-[11px] text-slate-500 font-medium font-tabular shrink-0 px-1">
                                Menampilkan <span class="font-bold text-slate-800" x-text="filteredSavedMedias.length"></span> dari <span class="font-bold text-slate-800" x-text="scopedSavedMediasForTarget(assignTarget).length"></span> media
                            </div>
                        </div>

                        <!-- Empty States -->
                        <template x-if="scopedSavedMediasForTarget(assignTarget).length === 0">
                            <div class="py-10 px-6 rounded-2xl border border-dashed border-slate-300 bg-slate-50/50 text-center space-y-3">
                                <div class="w-11 h-11 rounded-2xl bg-white border border-slate-200 shadow-2xs text-slate-400 flex items-center justify-center mx-auto">
                                    <i data-lucide="sprout" class="w-5 h-5"></i>
                                </div>
                                <div class="space-y-1 max-w-sm mx-auto">
                                    <h4 class="text-xs font-bold text-slate-900">Belum ada media tersimpan</h4>
                                    <p class="text-[11px] text-slate-500 leading-relaxed">
                                        Saat Anda mengosongkan laci yang sedang aktif, data tanamannya otomatis tersimpan di sini dengan HST yang terus berjalan.
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    @click="assignMode = 'quick_create'"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold transition-colors cursor-pointer"
                                >
                                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                                    <span>Daftarkan Media Baru</span>
                                </button>
                            </div>
                        </template>

                        <template x-if="scopedSavedMediasForTarget(assignTarget).length > 0 && filteredSavedMedias.length === 0">
                            <div class="py-8 px-6 rounded-2xl border border-dashed border-slate-200 bg-slate-50/40 text-center space-y-2.5">
                                <p class="text-xs text-slate-600">
                                    Tidak ada media tersimpan yang cocok dengan kata kunci "<span class="font-semibold text-slate-900" x-text="mediaSearch"></span>".
                                </p>
                                <button
                                    type="button"
                                    @click="mediaSearch = ''"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors cursor-pointer"
                                >
                                    Reset Pencarian
                                </button>
                            </div>
                        </template>

                        <!-- Saved Media Card Grid -->
                        <div x-show="filteredSavedMedias.length > 0" class="grid grid-cols-1 md:grid-cols-2 gap-3 max-h-80 overflow-y-auto pr-1">
                            <template x-for="item in filteredSavedMedias" :key="item.id">
                                <label
                                    class="group relative flex flex-col justify-between gap-3 p-4 rounded-xl border transition-all cursor-pointer"
                                    :class="String(selectedMediaId) === String(item.id)
                                        ? 'border-[#0c3c26] bg-emerald-50/50 ring-2 ring-[#0c3c26]/15 shadow-2xs'
                                        : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/50'"
                                >
                                    <input
                                        type="radio"
                                        name="media_id"
                                        :value="item.id"
                                        x-model="selectedMediaId"
                                        :disabled="assignMode !== 'existing'"
                                        class="sr-only"
                                    >

                                    <div class="flex items-start justify-between gap-2.5">
                                        <div class="flex items-start gap-2.5 min-w-0">
                                            <span
                                                :class="String(selectedMediaId) === String(item.id)
                                                    ? 'border-[#0c3c26] bg-[#0c3c26] text-white'
                                                    : 'border-slate-300 bg-white text-transparent group-hover:border-slate-400'"
                                                class="w-4 h-4 mt-0.5 rounded-full border flex items-center justify-center shrink-0 transition-colors"
                                            >
                                                <i data-lucide="check" class="w-2.5 h-2.5"></i>
                                            </span>
                                            <div class="min-w-0">
                                                <div class="text-xs font-bold text-slate-900 leading-snug line-clamp-2" x-text="item.name"></div>
                                            </div>
                                        </div>

                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-100/80 text-emerald-800 border border-emerald-200 font-tabular shrink-0">
                                            <span x-text="'HST ' + (item.days_since_planted ?? 0) + ' hr'"></span>
                                        </span>
                                    </div>

                                    <div class="pt-2.5 border-t border-slate-100 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-[11px] text-slate-600">
                                        <span class="inline-flex items-center gap-1 font-semibold text-emerald-800">
                                            <i data-lucide="sprout" class="w-3 h-3 text-emerald-600 shrink-0"></i>
                                            <span x-text="item.primary_plant"></span>
                                        </span>
                                        <span class="inline-flex items-center gap-1 text-slate-600">
                                            <i data-lucide="layers" class="w-3 h-3 text-slate-400 shrink-0"></i>
                                            <span x-text="item.soil_name"></span>
                                        </span>
                                        <template x-if="item.planted_at_formatted">
                                            <span class="inline-flex items-center gap-1 text-slate-500 font-tabular">
                                                <i data-lucide="calendar" class="w-3 h-3 text-slate-400 shrink-0"></i>
                                                <span x-text="item.planted_at_formatted"></span>
                                            </span>
                                        </template>
                                    </div>
                                </label>
                            </template>
                        </div>

                        @error('media_id')
                            <p class="text-[11px] text-rose-600 font-medium">{{ $message }}</p>
                        @enderror
                    </div>
                @endif

                <!-- MODE 2: Quick Create & Mount (Disamakan 1:1 dengan Form Tambah Media Tanam) -->
                <div x-show="assignMode === 'quick_create'" x-cloak class="space-y-5">
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                        <!-- PANEL KIRI: Identitas Media & Substrat Tanah -->
                        <div class="lg:col-span-6 space-y-4 lg:pr-6 lg:border-r lg:border-slate-100">
                            <div class="flex items-center gap-2 pb-2 border-b border-slate-100">
                                <span class="w-6 h-6 rounded-lg bg-emerald-50 border border-emerald-200/80 text-emerald-700 flex items-center justify-center text-xs font-bold">1</span>
                                <div>
                                    <h4 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Identitas &amp; Substrat Media</h4>
                                    <p class="text-[11px] text-slate-500">Tentukan nama racikan media dan jenis tanah/substratnya.</p>
                                </div>
                            </div>

                            <!-- Nama Media Tanam -->
                            <div class="space-y-1.5">
                                <label for="assign_quick_name" class="block text-xs font-semibold text-slate-700">
                                    Nama Media Tanam <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    id="assign_quick_name"
                                    name="name"
                                    x-model="quickName"
                                    :disabled="assignMode !== 'quick_create'"
                                    placeholder="Contoh: Racikan Cocopeat + Sekam Cabai A1"
                                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] transition-colors @error('name') border-rose-300 bg-rose-50/50 @enderror"
                                >
                                @error('name')
                                    <p class="text-[11px] text-rose-600 font-medium">{{ $message }}</p>
                                @enderror
                            </div>

                            <!-- Jenis Tanah / Substrat Media -->
                            <div class="space-y-1.5">
                                <label for="assign_quick_soil" class="block text-xs font-semibold text-slate-700">
                                    Jenis Tanah / Substrat Media (Acuan Agronomi)
                                </label>
                                <select
                                    id="assign_quick_soil"
                                    name="soil_type_id"
                                    x-model="quickSoilId"
                                    :disabled="assignMode !== 'quick_create'"
                                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 bg-white focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] transition-colors cursor-pointer"
                                >
                                    <option value="">-- Pilih Jenis Tanah / Substrat (Opsional) --</option>
                                    @if($assignGlobalSoils->isNotEmpty())
                                        <optgroup label="Standar Baku Nasional ATPH 4.0">
                                            @foreach($assignGlobalSoils as $soil)
                                                <option value="{{ $soil->id }}">
                                                    {{ $soil->name }} (pH {{ number_format((float) $soil->ideal_ph_min, 1) }}–{{ number_format((float) $soil->ideal_ph_max, 1) }})
                                                </option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                    @if($assignSchoolSoils->isNotEmpty())
                                        <optgroup label="Racikan Khusus Sekolah">
                                            @foreach($assignSchoolSoils as $soil)
                                                <option value="{{ $soil->id }}">
                                                    {{ $soil->name }} (pH {{ number_format((float) $soil->ideal_ph_min, 1) }}–{{ number_format((float) $soil->ideal_ph_max, 1) }})
                                                </option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                </select>

                                <!-- Dynamic Soil Target Preview -->
                                <template x-if="quickActiveSoilPreview">
                                    <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/80 text-[11px] text-slate-600 flex flex-wrap items-center gap-x-3 gap-y-1 font-tabular">
                                        <span class="font-semibold text-slate-800" x-text="quickActiveSoilPreview.name + ':'"></span>
                                        <template x-if="quickActiveSoilPreview.ph">
                                            <span>pH <strong class="text-slate-800" x-text="quickActiveSoilPreview.ph"></strong></span>
                                        </template>
                                        <template x-if="quickActiveSoilPreview.moisture">
                                            <span>Lengas <strong class="text-slate-800" x-text="quickActiveSoilPreview.moisture"></strong></span>
                                        </template>
                                        <template x-if="quickActiveSoilPreview.ec">
                                            <span>EC <strong class="text-slate-800" x-text="quickActiveSoilPreview.ec"></strong></span>
                                        </template>
                                    </div>
                                </template>

                                @error('soil_type_id')
                                    <p class="text-[11px] text-rose-600 font-medium">{{ $message }}</p>
                                @enderror
                            </div>

                            <!-- Tanggal Mulai Tanam (untuk hitung HST) -->
                            <div class="space-y-1.5">
                                <label for="assign_quick_planted_at" class="block text-xs font-semibold text-slate-700">
                                    Tanggal Mulai Tanam (Opsional — untuk hitung HST)
                                </label>
                                <input
                                    type="text"
                                    data-datepicker
                                    id="assign_quick_planted_at"
                                    name="planted_at"
                                    x-model="quickPlantedAt"
                                    placeholder="DD/MM/YYYY"
                                    :disabled="assignMode !== 'quick_create'"
                                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 bg-white focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] transition-colors font-tabular"
                                >
                                <p class="text-[11px] text-slate-500">
                                    Jika diisi, sistem otomatis menghitung <strong>HST (Hari Setelah Tanam)</strong> dan progres menuju panen sesuai standar umur komoditas.
                                </p>
                            </div>
                        </div>

                        <!-- PANEL KANAN: Mode Penanaman & Pemilihan 1 Komoditas Bertahap -->
                        <div class="lg:col-span-6 space-y-4">
                            <div class="flex items-center gap-2 pb-2 border-b border-slate-100">
                                <span class="w-6 h-6 rounded-lg bg-emerald-50 border border-emerald-200/80 text-emerald-700 flex items-center justify-center text-xs font-bold">2</span>
                                <div>
                                    <h4 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Mode Penanaman &amp; Komoditas (1 / Laci)</h4>
                                    <p class="text-[11px] text-slate-500">Pilih kategori lalu tanaman, atau gunakan mode uji substrat tanpa tanaman.</p>
                                </div>
                            </div>

                            <input type="hidden" name="planting_mode" :value="quickPlantingMode" :disabled="assignMode !== 'quick_create'">
                            <input type="hidden" name="crop_selection_mode" :value="quickCropSelectionMode" :disabled="assignMode !== 'quick_create'">
                            <input type="hidden" name="crop_type_id" :value="quickCropSelectionMode === 'catalog' && quickPlantingMode === 'crop' ? quickCropId : ''" :disabled="assignMode !== 'quick_create'">
                            <input type="hidden" name="plant" :value="quickCropSelectionMode === 'catalog' && quickPlantingMode === 'crop' ? quickPlant : ''" :disabled="assignMode !== 'quick_create'">

                            <!-- Toggle Mode Penanaman -->
                            <div class="grid grid-cols-2 gap-2 p-1 rounded-xl bg-slate-100 border border-slate-200/80">
                                <button
                                    type="button"
                                    @click="quickPlantingMode = 'crop'"
                                    :class="quickPlantingMode === 'crop' ? 'bg-white text-emerald-900 shadow-2xs border-emerald-200' : 'text-slate-600 hover:text-slate-900 border-transparent'"
                                    class="px-3 py-2 rounded-lg border text-xs font-semibold transition-all cursor-pointer flex items-center justify-center gap-1.5"
                                >
                                    <i data-lucide="sprout" class="w-3.5 h-3.5"></i>
                                    <span>Tanam Komoditas</span>
                                </button>
                                <button
                                    type="button"
                                    @click="quickPlantingMode = 'substrate_only'"
                                    :class="quickPlantingMode === 'substrate_only' ? 'bg-white text-sky-900 shadow-2xs border-sky-200' : 'text-slate-600 hover:text-slate-900 border-transparent'"
                                    class="px-3 py-2 rounded-lg border text-xs font-semibold transition-all cursor-pointer flex items-center justify-center gap-1.5"
                                >
                                    <i data-lucide="layers" class="w-3.5 h-3.5"></i>
                                    <span>Uji Substrat Saja</span>
                                </button>
                            </div>

                            <!-- MODE A: Tanam Komoditas (Bertahap: Kategori -> Tanaman / Lainnya) -->
                            <div x-show="quickPlantingMode === 'crop'" class="space-y-3.5">
                                <!-- Langkah 1: Pilih Kategori -->
                                <div class="space-y-1.5">
                                    <label class="block text-xs font-semibold text-slate-700">
                                        1. Kategori Tanaman <span class="text-rose-500">*</span>
                                    </label>
                                    <select
                                        name="custom_crop_category"
                                        x-model="quickSelectedCategory"
                                        @change="onQuickCategoryChange()"
                                        :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop'"
                                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 bg-white focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] cursor-pointer"
                                    >
                                        <option value="">-- Pilih Kategori Tanaman Dulu --</option>
                                        <template x-for="cat in quickCategoryPresets" :key="cat.category">
                                            <option :value="cat.category" x-text="cat.category"></option>
                                        </template>
                                    </select>
                                    @error('custom_crop_category')
                                        <p class="text-[11px] text-rose-600 font-medium">{{ $message }}</p>
                                    @enderror
                                </div>

                                <!-- Langkah 2: Pilih Nama Tanaman -->
                                <div class="space-y-1.5">
                                    <label class="block text-xs font-semibold text-slate-700">
                                        2. Nama Tanaman / Varietas <span class="text-rose-500">*</span>
                                    </label>
                                    <select
                                        x-model="quickCropSelectValue"
                                        @change="onQuickCropSelectChange()"
                                        :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || !quickSelectedCategory"
                                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 bg-white disabled:bg-slate-100 disabled:text-slate-400 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] cursor-pointer"
                                    >
                                        <option value="" x-text="quickSelectedCategory ? '-- Pilih Tanaman di Kategori ' + quickSelectedCategory + ' --' : '-- Pilih Kategori Terlebih Dahulu --'"></option>

                                        <template x-if="quickNationalCrops.length > 0">
                                            <optgroup label="Standar Nasional Bitanic">
                                                <template x-for="crop in quickNationalCrops" :key="'q-nat-' + crop.id">
                                                    <option :value="String(crop.id)" x-text="crop.name + (crop.scientific_name ? ' (' + crop.scientific_name + ')' : '')"></option>
                                                </template>
                                            </optgroup>
                                        </template>

                                        <template x-if="quickSchoolCrops.length > 0">
                                            <optgroup label="Kustom Sekolah Anda">
                                                <template x-for="crop in quickSchoolCrops" :key="'q-sch-' + crop.id">
                                                    <option :value="String(crop.id)" x-text="crop.name"></option>
                                                </template>
                                            </optgroup>
                                        </template>

                                        <template x-if="quickSelectedCategory">
                                            <option value="__custom_new__">+ Lainnya (Tambah Tanaman Baru ke Kustom Sekolah)</option>
                                        </template>
                                    </select>
                                </div>

                                <!-- Panel "Lainnya" di Modal Pasang Laci -->
                                <div x-show="quickCropSelectionMode === 'custom_new' && quickSelectedCategory" x-cloak class="p-4 rounded-2xl bg-indigo-50/50 border border-indigo-200/80 space-y-3.5">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <h5 class="text-xs font-bold text-indigo-950">Tambah Tanaman Baru (<span x-text="quickSelectedCategory"></span>)</h5>
                                            <p class="text-[11px] text-indigo-700 mt-0.5">Angka sensor sudah diisi otomatis mengikuti standar kategori. Ubah seperlunya saja.</p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="applyQuickCategoryDefaults(quickSelectedCategory)"
                                            class="shrink-0 px-2.5 py-1 rounded-lg bg-white border border-indigo-200 text-[10px] font-semibold text-indigo-700 hover:bg-indigo-50 cursor-pointer"
                                        >
                                            Reset ke Standar Kategori
                                        </button>
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                        <div class="sm:col-span-2 space-y-1">
                                            <label class="text-[11px] font-semibold text-slate-700">Nama Tanaman <span class="text-rose-500">*</span></label>
                                            <input
                                                type="text"
                                                name="custom_crop_name"
                                                x-model="quickCustomCrop.name"
                                                :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'"
                                                placeholder="Mis. Melon Golden Alisha / Cabai Lokal"
                                                class="w-full px-3 py-2 rounded-xl bg-white border border-slate-200 text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                                            >
                                        </div>
                                        <div class="space-y-1">
                                            <label class="text-[11px] font-semibold text-slate-700">Umur Panen (Hari)</label>
                                            <input
                                                type="number"
                                                name="custom_growing_days"
                                                x-model="quickCustomCrop.growing_days"
                                                :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'"
                                                min="1"
                                                max="365"
                                                class="w-full px-3 py-2 rounded-xl bg-white border border-slate-200 text-xs text-slate-900 font-tabular"
                                            >
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                        <div class="p-2.5 rounded-xl bg-white border border-slate-200/80 space-y-1">
                                            <label class="block text-[11px] font-semibold text-slate-700">Keasaman Tanah (pH)</label>
                                            <div class="flex items-center gap-1.5">
                                                <input type="number" step="0.1" name="custom_ph_min" x-model="quickCustomCrop.ph_min" :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                                                <span class="text-[10px] text-slate-400">s/d</span>
                                                <input type="number" step="0.1" name="custom_ph_max" x-model="quickCustomCrop.ph_max" :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                                            </div>
                                            <p class="text-[10px] text-slate-400">Contoh umum: 6.0 s/d 6.8</p>
                                        </div>

                                        <div class="p-2.5 rounded-xl bg-white border border-slate-200/80 space-y-1">
                                            <label class="block text-[11px] font-semibold text-slate-700">Kelembapan / Kadar Air (%)</label>
                                            <div class="flex items-center gap-1.5">
                                                <input type="number" step="1" name="custom_moisture_min" x-model="quickCustomCrop.moisture_min" :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                                                <span class="text-[10px] text-slate-400">s/d</span>
                                                <input type="number" step="1" name="custom_moisture_max" x-model="quickCustomCrop.moisture_max" :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                                            </div>
                                            <p class="text-[10px] text-slate-400">Contoh umum: 55 s/d 75%</p>
                                        </div>

                                        <div class="p-2.5 rounded-xl bg-white border border-slate-200/80 space-y-1">
                                            <label class="block text-[11px] font-semibold text-slate-700">Kepekatan Nutrisi / EC (µS/cm)</label>
                                            <div class="flex items-center gap-1.5">
                                                <input type="number" step="50" name="custom_ec_min" x-model="quickCustomCrop.ec_min" :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                                                <span class="text-[10px] text-slate-400">s/d</span>
                                                <input type="number" step="50" name="custom_ec_max" x-model="quickCustomCrop.ec_max" :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                                            </div>
                                            <p class="text-[10px] text-slate-400">Contoh umum: 1500 s/d 2500</p>
                                        </div>

                                        <div class="p-2.5 rounded-xl bg-white border border-slate-200/80 space-y-1">
                                            <label class="block text-[11px] font-semibold text-slate-700">Suhu Tanah (°C)</label>
                                            <div class="flex items-center gap-1.5">
                                                <input type="number" step="1" name="custom_temp_min" x-model="quickCustomCrop.temp_min" :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                                                <span class="text-[10px] text-slate-400">s/d</span>
                                                <input type="number" step="1" name="custom_temp_max" x-model="quickCustomCrop.temp_max" :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                                            </div>
                                            <p class="text-[10px] text-slate-400">Contoh umum: 22 s/d 30°C</p>
                                        </div>
                                    </div>

                                    <div class="rounded-xl bg-white border border-slate-200/80 overflow-hidden">
                                        <button
                                            type="button"
                                            @click="quickShowNpk = !quickShowNpk"
                                            class="w-full px-3 py-2 flex items-center justify-between text-[11px] font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                                        >
                                            <span>Atur Target Pupuk NPK (Opsional — Sudah Terisi Otomatis)</span>
                                            <i data-lucide="chevron-down" class="w-3.5 h-3.5 transition-transform" :class="quickShowNpk ? 'rotate-180' : ''"></i>
                                        </button>
                                        <div x-show="quickShowNpk" x-cloak class="p-3 pt-1 border-t border-slate-100 grid grid-cols-3 gap-2">
                                            <div class="space-y-1">
                                                <label class="text-[10px] font-medium text-slate-600">Nitrogen (N)</label>
                                                <div class="flex items-center gap-1">
                                                    <input type="number" name="custom_n_min" x-model="quickCustomCrop.n_min" :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-[11px]">
                                                    <input type="number" name="custom_n_max" x-model="quickCustomCrop.n_max" :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-[11px]">
                                                </div>
                                            </div>
                                            <div class="space-y-1">
                                                <label class="text-[10px] font-medium text-slate-600">Fosfor (P)</label>
                                                <div class="flex items-center gap-1">
                                                    <input type="number" name="custom_p_min" x-model="quickCustomCrop.p_min" :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-[11px]">
                                                    <input type="number" name="custom_p_max" x-model="quickCustomCrop.p_max" :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-[11px]">
                                                </div>
                                            </div>
                                            <div class="space-y-1">
                                                <label class="text-[10px] font-medium text-slate-600">Kalium (K)</label>
                                                <div class="flex items-center gap-1">
                                                    <input type="number" name="custom_k_min" x-model="quickCustomCrop.k_min" :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-[11px]">
                                                    <input type="number" name="custom_k_max" x-model="quickCustomCrop.k_max" :disabled="assignMode !== 'quick_create' || quickPlantingMode !== 'crop' || quickCropSelectionMode !== 'custom_new'" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-[11px]">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Ringkasan Tanaman Terpilih (Mode Katalog) -->
                                <template x-if="quickCropSelectionMode === 'catalog' && quickPlant">
                                    <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200/80 flex items-center justify-between gap-2 text-xs">
                                        <div class="flex items-center gap-2">
                                            <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                                            <span class="text-slate-600">Komoditas aktif:</span>
                                            <strong class="text-emerald-950" x-text="quickPlant"></strong>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <!-- MODE B: Uji Substrat Saja -->
                            <div x-show="quickPlantingMode === 'substrate_only'" x-cloak class="p-4 rounded-2xl bg-sky-50/80 border border-sky-200/80 space-y-2 text-xs text-sky-950">
                                <div class="font-bold flex items-center gap-1.5">
                                    <i data-lucide="flask-conical" class="w-4 h-4 text-sky-700"></i>
                                    <span>Mode Uji Substrat / Jenis Tanah (Tanpa Tanaman)</span>
                                </div>
                                <p class="text-[11px] text-sky-800 leading-relaxed">
                                    Laci akan dievaluasi murni menggunakan parameter standar <strong>Jenis Tanah / Substrat</strong> yang Anda pilih di panel kiri. Cocok untuk praktikum kalibrasi tanah, uji pH media, atau persiapan lahan sebelum tanam.
                                </p>
                            </div>

                            @error('plant')
                                <p class="text-[11px] text-rose-600 font-medium">{{ $message }}</p>
                            @enderror
                            @error('custom_crop_name')
                                <p class="text-[11px] text-rose-600 font-medium">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <!-- Real-time Substrate & Crop Compatibility Panel -->
                    <template x-if="quickSubstrateCompatibility">
                        <div
                            class="p-3.5 rounded-xl border text-xs space-y-1.5"
                            :class="quickSubstrateCompatibility.status === 'match'
                                ? 'bg-emerald-50/70 border-emerald-200 text-emerald-900'
                                : (quickSubstrateCompatibility.status === 'adjust'
                                    ? 'bg-amber-50/80 border-amber-200 text-amber-900'
                                    : 'bg-rose-50/80 border-rose-200 text-rose-900')"
                        >
                            <div class="font-bold flex items-center gap-1.5">
                                <i data-lucide="sparkles" class="w-3.5 h-3.5 shrink-0"></i>
                                <span x-text="quickSubstrateCompatibility.label"></span>
                            </div>
                            <ul class="space-y-0.5 text-[11px] list-disc list-inside opacity-90">
                                <template x-for="(note, idx) in quickSubstrateCompatibility.notes" :key="idx">
                                    <li x-text="note"></li>
                                </template>
                            </ul>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50/70 flex items-center justify-end gap-2.5 shrink-0">
                <button
                    type="button"
                    @click="closeAssignModal()"
                    class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-medium text-slate-700 transition-colors cursor-pointer"
                >
                    Batal
                </button>
                <button
                    type="submit"
                    :disabled="!canSubmitAssign()"
                    class="px-5 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-semibold shadow-xs transition-colors flex items-center gap-1.5 cursor-pointer"
                >
                    <i data-lucide="check" class="w-4 h-4"></i>
                    <span x-text="assignMode === 'quick_create' ? 'Daftarkan & Pasang ke Laci' : 'Pasang Media Tersimpan'">Daftarkan &amp; Pasang ke Laci</span>
                </button>
            </div>
        </form>
    </div>
</div>
