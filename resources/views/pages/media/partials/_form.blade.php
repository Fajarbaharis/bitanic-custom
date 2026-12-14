@php
    $isEdit = ($mode ?? 'create') === 'edit';
    $inModal = (bool) ($inModal ?? false);
    $initialMode = old('_form_mode', $isEdit ? 'edit' : 'create');
    $initialAction = old('_form_action', $action);
    $initialName = (string) old('name', $isEdit ? $media->name : '');

    $oldPlants = old('plants');
    if (is_array($oldPlants) && ! empty($oldPlants)) {
        $initialPlant = (string) reset($oldPlants);
    } elseif ($isEdit && ! empty($media->primary_plant_name)) {
        $initialPlant = (string) $media->primary_plant_name;
    } else {
        $initialPlant = '';
    }

    $initialCropId = (string) old('crop_type_id', $isEdit ? ($media->crop_type_id ?? '') : '');
    if ($initialCropId === '' && $initialPlant !== '' && ! empty($cropTypes)) {
        $matchedInitialCrop = $cropTypes->first(fn ($c) => mb_strtolower(trim((string) $c->name), 'UTF-8') === mb_strtolower(trim($initialPlant), 'UTF-8'));
        if ($matchedInitialCrop) {
            $initialCropId = (string) $matchedInitialCrop->id;
        }
    }

    $initialSoilId = (string) old('soil_type_id', $isEdit ? ($media->soil_type_id ?? '') : '');
    $initialPlantedAt = (string) old('planted_at', $isEdit ? ($media->planted_at?->format('Y-m-d') ?? '') : '');

    $initialPlantingMode = (string) old('planting_mode', ($isEdit && $initialCropId === '' && $initialPlant === '' && $initialSoilId !== '') ? 'substrate_only' : 'crop');
    $initialCropSelectionMode = (string) old('crop_selection_mode', 'catalog');
    $initialCategory = (string) old('custom_crop_category', '');
    if ($initialCategory === '' && $initialCropId !== '' && ! empty($cropTypes)) {
        $matchedCatCrop = $cropTypes->firstWhere('id', (int) $initialCropId);
        if ($matchedCatCrop) {
            $initialCategory = (string) ($matchedCatCrop->category ?: ($matchedCatCrop->parent?->category ?? ''));
        }
    }

    $soilBoundsMap = ($soilTypes ?? collect())->mapWithKeys(function ($soil) {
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

    $cropBoundsMap = ($cropTypes ?? collect())->mapWithKeys(function ($c) {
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

    $cropCatalogItems = ($cropTypes ?? collect())
        ->map(fn ($c) => [
            'id' => (int) $c->id,
            'name' => (string) $c->name,
            'scientific_name' => (string) ($c->scientific_name ?? ''),
            'category' => (string) ($c->category ?: ($c->parent?->category ?? 'Komoditas Lainnya')),
            'is_global' => (bool) $c->is_global,
        ])
        ->values()
        ->all();

    $categoryPresets = $cropCategories ?? [];
    if (empty($categoryPresets) && ! empty($cropCatalogItems)) {
        $categoryPresets = collect($cropCatalogItems)->pluck('category')->unique()->sort()->values()->map(fn ($cat) => [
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

    $globalSoils = ($soilTypes ?? collect())->where('is_global', true);
    $schoolSoils = ($soilTypes ?? collect())->where('is_global', false);
@endphp

<form
    action="{{ $initialAction }}"
    :action="formAction"
    method="POST"
    class="space-y-6"
    @media-form-reset.window="applyFormPayload($event.detail)"
    x-data="{
        formMode: @js($initialMode),
        formAction: @js($initialAction),
        plotName: @js($initialName),
        plantingMode: @js($initialPlantingMode),
        cropSelectionMode: @js($initialCropSelectionMode),
        selectedCategory: @js($initialCategory),
        selectedCropId: @js($initialCropId),
        selectedPlant: @js($initialPlant),
        cropSelectValue: @js($initialCropSelectionMode === 'custom_new' ? '__custom_new__' : $initialCropId),
        cropCatalog: @js($cropCatalogItems),
        categoryPresets: @js($categoryPresets),
        selectedSoilId: @js($initialSoilId),
        plantedAt: @js($initialPlantedAt),
        soilBoundsMap: @js($soilBoundsMap),
        cropBoundsMap: @js($cropBoundsMap),
        showCustomNpk: false,
        customCrop: {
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

        applyCategoryDefaults(catName) {
            const preset = this.categoryPresets.find((c) => c.category === catName);
            if (!preset) return;
            this.customCrop.growing_days = preset.growing_days ?? 60;
            this.customCrop.ph_min = preset.optimal_ph_min ?? 6.0;
            this.customCrop.ph_max = preset.optimal_ph_max ?? 6.8;
            this.customCrop.moisture_min = preset.optimal_moisture_min ?? 55;
            this.customCrop.moisture_max = preset.optimal_moisture_max ?? 75;
            this.customCrop.ec_min = preset.optimal_ec_min ?? 1500;
            this.customCrop.ec_max = preset.optimal_ec_max ?? 2500;
            this.customCrop.temp_min = preset.optimal_temp_min ?? 22;
            this.customCrop.temp_max = preset.optimal_temp_max ?? 30;
            this.customCrop.n_min = preset.optimal_n_min ?? 100;
            this.customCrop.n_max = preset.optimal_n_max ?? 180;
            this.customCrop.p_min = preset.optimal_p_min ?? 40;
            this.customCrop.p_max = preset.optimal_p_max ?? 80;
            this.customCrop.k_min = preset.optimal_k_min ?? 120;
            this.customCrop.k_max = preset.optimal_k_max ?? 220;
        },

        onCategoryChange() {
            this.selectedCropId = '';
            this.selectedPlant = '';
            this.cropSelectValue = '';
            this.cropSelectionMode = 'catalog';
            if (this.selectedCategory) {
                this.applyCategoryDefaults(this.selectedCategory);
            }
        },

        onCropSelectChange() {
            if (this.cropSelectValue === '__custom_new__') {
                this.cropSelectionMode = 'custom_new';
                this.selectedCropId = '';
                this.selectedPlant = '';
                this.applyCategoryDefaults(this.selectedCategory);
                return;
            }
            this.cropSelectionMode = 'catalog';
            this.selectedCropId = this.cropSelectValue ? String(this.cropSelectValue) : '';
            const found = this.cropCatalog.find((c) => String(c.id) === String(this.selectedCropId));
            this.selectedPlant = found ? found.name : '';
        },

        applyFormPayload(payload) {
            if (!payload) return;
            this.formMode = payload.mode || 'create';
            this.formAction = payload.action || @js($action);
            this.plotName = payload.name || '';
            this.selectedSoilId = payload.soil_type_id ? String(payload.soil_type_id) : '';
            this.plantedAt = payload.planted_at ? String(payload.planted_at) : '';
            this.selectedCropId = payload.crop_type_id ? String(payload.crop_type_id) : '';
            if (payload.plant) {
                this.selectedPlant = String(payload.plant);
            } else if (Array.isArray(payload.plants) && payload.plants.length > 0) {
                this.selectedPlant = String(payload.plants[0]);
            } else {
                this.selectedPlant = '';
            }
            if (!this.selectedCropId && this.selectedPlant) {
                const matched = this.cropBoundsMap[this.selectedPlant.trim().toLowerCase()];
                if (matched && matched.id) {
                    this.selectedCropId = String(matched.id);
                }
            }
            if (this.selectedCropId) {
                const found = this.cropCatalog.find((c) => String(c.id) === String(this.selectedCropId));
                this.selectedCategory = found ? found.category : '';
                this.cropSelectValue = String(this.selectedCropId);
                this.plantingMode = 'crop';
                this.cropSelectionMode = 'catalog';
            } else if (this.selectedPlant) {
                this.selectedCategory = '';
                this.cropSelectValue = '';
                this.plantingMode = 'crop';
                this.cropSelectionMode = 'catalog';
            } else if (this.formMode === 'edit' && this.selectedSoilId) {
                this.selectedCategory = '';
                this.cropSelectValue = '';
                this.plantingMode = 'substrate_only';
                this.cropSelectionMode = 'catalog';
            } else {
                this.selectedCategory = '';
                this.cropSelectValue = '';
                this.plantingMode = 'crop';
                this.cropSelectionMode = 'catalog';
            }
            this.showCustomNpk = false;
            this.customCrop.name = '';
        },

        get nationalCropsInCategory() {
            if (!this.selectedCategory) return [];
            return this.cropCatalog.filter((c) => c.category === this.selectedCategory && c.is_global);
        },
        get schoolCropsInCategory() {
            if (!this.selectedCategory) return [];
            return this.cropCatalog.filter((c) => c.category === this.selectedCategory && !c.is_global);
        },
        get activeSoilPreview() {
            if (!this.selectedSoilId) return null;
            return this.soilBoundsMap[String(this.selectedSoilId)] || null;
        },
        get activeCropPreview() {
            if (this.plantingMode === 'substrate_only') return null;
            if (this.cropSelectionMode === 'custom_new' && (this.customCrop.name || '').trim() !== '') {
                return {
                    name: this.customCrop.name.trim(),
                    ph_min: Number(this.customCrop.ph_min),
                    ph_max: Number(this.customCrop.ph_max),
                    moisture_min: Number(this.customCrop.moisture_min),
                    moisture_max: Number(this.customCrop.moisture_max),
                };
            }
            const key = (this.selectedPlant || '').trim().toLowerCase();
            if (!key) return null;
            return this.cropBoundsMap[key] || null;
        },
        get substrateCompatibility() {
            const soil = this.activeSoilPreview;
            const crop = this.activeCropPreview;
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
        get canSubmitForm() {
            if ((this.plotName || '').trim() === '') return false;
            if (this.plantingMode === 'substrate_only') {
                return Boolean(this.selectedSoilId);
            }
            if (this.cropSelectionMode === 'custom_new') {
                return Boolean(this.selectedCategory) && (this.customCrop.name || '').trim() !== '';
            }
            return Boolean(this.selectedCropId) || (this.selectedPlant || '').trim() !== '' || Boolean(this.selectedSoilId);
        }
    }"
>
    @csrf
    <input type="hidden" name="_form_mode" :value="formMode">
    <input type="hidden" name="_form_action" :value="formAction">
    <input type="hidden" name="_redirect_tab" value="catalog">
    <input type="hidden" name="preserve_placement" value="1">
    <template x-if="formMode === 'edit'">
        <input type="hidden" name="_method" value="PUT">
    </template>

    @if(! $isEdit && !empty($isSuperuser))
        <div x-show="formMode === 'create'" class="p-3.5 rounded-xl bg-indigo-50/70 border border-indigo-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="space-y-0.5">
                <label for="school_id" class="block text-xs font-bold text-indigo-900">
                    Sekolah Pemilik Media Tanam <span class="text-rose-500">*</span>
                </label>
                <p class="text-[11px] text-indigo-700">
                    Mengganti sekolah akan menyinkronkan katalog tanaman dan racikan tanah sekolah terkait.
                </p>
            </div>
            <div class="w-full sm:w-80 shrink-0">
                <select
                    name="school_id"
                    id="school_id"
                    :required="formMode === 'create'"
                    onchange="window.location.href = '{{ $inModal ? route('media.index', ['tab' => 'catalog', 'create' => 1]) . '&school_id=' : route('media.create') . '?school_id=' }}' + this.value"
                    class="w-full px-3.5 py-2 rounded-xl border border-indigo-200 text-xs text-slate-900 bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600 transition-colors cursor-pointer"
                >
                    <option value="">-- Pilih Sekolah --</option>
                    @foreach($schools as $sch)
                        <option value="{{ $sch->id }}" {{ (string) old('school_id', $targetSchoolId) === (string) $sch->id ? 'selected' : '' }}>
                            {{ $sch->name }} (NPSN: {{ $sch->npsn }})
                        </option>
                    @endforeach
                </select>
                @error('school_id')
                    <p class="text-[11px] text-rose-600 font-medium mt-1">{{ $message }}</p>
                @enderror
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- PANEL KIRI: Identitas Media & Substrat Tanah -->
        <div class="lg:col-span-6 space-y-4 lg:pr-6 lg:border-r lg:border-slate-100">
            <div class="flex items-center gap-2 pb-2 border-b border-slate-100">
                <span class="w-6 h-6 rounded-lg bg-emerald-50 border border-emerald-200/80 text-emerald-700 flex items-center justify-center text-xs font-bold">1</span>
                <div>
                    <h2 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Identitas &amp; Substrat Media</h2>
                    <p class="text-[11px] text-slate-500">Tentukan nama racikan media dan jenis tanah/substratnya.</p>
                </div>
            </div>

            <!-- Media Name -->
            <div class="space-y-1.5">
                <label for="name" class="block text-xs font-semibold text-slate-700">
                    Nama Media Tanam <span class="text-rose-500">*</span>
                </label>
                <input
                    type="text"
                    name="name"
                    id="name"
                    x-model="plotName"
                    required
                    placeholder="Contoh: Racikan Cocopeat + Sekam Cabai A1"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] transition-colors @error('name') border-rose-300 bg-rose-50/50 @enderror"
                >
                @error('name')
                    <p class="text-[11px] text-rose-600 font-medium">{{ $message }}</p>
                @enderror
            </div>

            <!-- Soil Type Selection -->
            <div class="space-y-1.5">
                <label for="soil_type_id" class="block text-xs font-semibold text-slate-700">
                    Jenis Tanah / Substrat Media (Acuan Agronomi)
                </label>
                <select
                    name="soil_type_id"
                    id="soil_type_id"
                    x-model="selectedSoilId"
                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 bg-white focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] transition-colors @error('soil_type_id') border-rose-300 bg-rose-50/50 @enderror cursor-pointer"
                >
                    <option value="">-- Pilih Jenis Tanah / Substrat (Opsional) --</option>
                    @if($globalSoils->isNotEmpty())
                        <optgroup label="Standar Baku Nasional ATPH 4.0">
                            @foreach($globalSoils as $soil)
                                <option value="{{ $soil->id }}" {{ $initialSoilId === (string) $soil->id ? 'selected' : '' }}>
                                    {{ $soil->name }} (pH {{ number_format((float) $soil->ideal_ph_min, 1) }}–{{ number_format((float) $soil->ideal_ph_max, 1) }})
                                </option>
                            @endforeach
                        </optgroup>
                    @endif
                    @if($schoolSoils->isNotEmpty())
                        <optgroup label="Racikan Khusus Sekolah">
                            @foreach($schoolSoils as $soil)
                                <option value="{{ $soil->id }}" {{ $initialSoilId === (string) $soil->id ? 'selected' : '' }}>
                                    {{ $soil->name }} (pH {{ number_format((float) $soil->ideal_ph_min, 1) }}–{{ number_format((float) $soil->ideal_ph_max, 1) }})
                                </option>
                            @endforeach
                        </optgroup>
                    @endif
                </select>

                <!-- Dynamic Soil Target Preview -->
                <template x-if="activeSoilPreview">
                    <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/80 text-[11px] text-slate-600 flex flex-wrap items-center gap-x-3 gap-y-1 font-tabular">
                        <span class="font-semibold text-slate-800" x-text="activeSoilPreview.name + ':'"></span>
                        <template x-if="activeSoilPreview.ph">
                            <span>pH <strong class="text-slate-800" x-text="activeSoilPreview.ph"></strong></span>
                        </template>
                        <template x-if="activeSoilPreview.moisture">
                            <span>Lengas <strong class="text-slate-800" x-text="activeSoilPreview.moisture"></strong></span>
                        </template>
                        <template x-if="activeSoilPreview.ec">
                            <span>EC <strong class="text-slate-800" x-text="activeSoilPreview.ec"></strong></span>
                        </template>
                    </div>
                </template>

                @error('soil_type_id')
                    <p class="text-[11px] text-rose-600 font-medium">{{ $message }}</p>
                @enderror
            </div>

            @if(empty($isRecipeForm))
                <!-- Planting Start Date (for HST tracking) -->
                <div class="space-y-1.5">
                    <label for="planted_at" class="block text-xs font-semibold text-slate-700">
                        Tanggal Mulai Tanam (Opsional — untuk hitung HST)
                    </label>
                    <input
                        type="text"
                        data-datepicker
                        name="planted_at"
                        id="planted_at"
                        x-model="plantedAt"
                        placeholder="DD/MM/YYYY"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 bg-white focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] transition-colors font-tabular"
                    >
                    <p class="text-[11px] text-slate-500">
                        Jika diisi, sistem otomatis menghitung <strong>HST (Hari Setelah Tanam)</strong> dan progres menuju panen sesuai standar umur komoditas.
                    </p>
                </div>
            @endif

            <div class="p-3 rounded-xl bg-emerald-50/60 border border-emerald-200/70 text-[11px] text-emerald-900 leading-relaxed">
                @if(! empty($isRecipeForm))
                    Racikan ini bersifat seperti <strong>kategori/template siap pasang</strong>. Satu racikan dapat dipakai di banyak laci sekaligus dan aman dihapus kapan saja tanpa memengaruhi laci yang sedang berjalan.
                @else
                    Media tanam yang dibuat di sini bisa langsung dipasangkan ke laci <strong>Media 1, 2, atau 3</strong> pada tab <strong>Penempatan Trainer Kit</strong>.
                @endif
            </div>
        </div>

        <!-- PANEL KANAN: Mode Penanaman & Pemilihan 1 Komoditas Bertahap -->
        <div class="lg:col-span-6 space-y-4">
            <div class="flex items-center gap-2 pb-2 border-b border-slate-100">
                <span class="w-6 h-6 rounded-lg bg-emerald-50 border border-emerald-200/80 text-emerald-700 flex items-center justify-center text-xs font-bold">2</span>
                <div>
                    <h2 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Mode Penanaman &amp; Komoditas (1 / Laci)</h2>
                    <p class="text-[11px] text-slate-500">Pilih kategori lalu tanaman, atau gunakan mode uji substrat tanpa tanaman.</p>
                </div>
            </div>

            <input type="hidden" name="planting_mode" :value="plantingMode">
            <input type="hidden" name="crop_selection_mode" :value="cropSelectionMode">
            <input type="hidden" name="crop_type_id" :value="cropSelectionMode === 'catalog' && plantingMode === 'crop' ? selectedCropId : ''">

            <!-- Toggle Mode Penanaman -->
            <div class="grid grid-cols-2 gap-2 p-1 rounded-xl bg-slate-100 border border-slate-200/80">
                <button
                    type="button"
                    @click="plantingMode = 'crop'"
                    :class="plantingMode === 'crop' ? 'bg-white text-emerald-900 shadow-2xs border-emerald-200' : 'text-slate-600 hover:text-slate-900 border-transparent'"
                    class="px-3 py-2 rounded-lg border text-xs font-semibold transition-all cursor-pointer flex items-center justify-center gap-1.5"
                >
                    <i data-lucide="sprout" class="w-3.5 h-3.5"></i>
                    <span>Tanam Komoditas</span>
                </button>
                <button
                    type="button"
                    @click="plantingMode = 'substrate_only'"
                    :class="plantingMode === 'substrate_only' ? 'bg-white text-sky-900 shadow-2xs border-sky-200' : 'text-slate-600 hover:text-slate-900 border-transparent'"
                    class="px-3 py-2 rounded-lg border text-xs font-semibold transition-all cursor-pointer flex items-center justify-center gap-1.5"
                >
                    <i data-lucide="layers" class="w-3.5 h-3.5"></i>
                    <span>Uji Substrat Saja</span>
                </button>
            </div>

            <!-- MODE A: Tanam Komoditas (Bertahap: Kategori -> Tanaman / Lainnya) -->
            <div x-show="plantingMode === 'crop'" class="space-y-3.5">
                <!-- Langkah 1: Pilih Kategori (Wajib) -->
                <div class="space-y-1.5">
                    <label class="block text-xs font-semibold text-slate-700">
                        1. Kategori Tanaman <span class="text-rose-500">*</span>
                    </label>
                    <select
                        name="custom_crop_category"
                        x-model="selectedCategory"
                        @change="onCategoryChange()"
                        :required="plantingMode === 'crop'"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 bg-white focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] cursor-pointer"
                    >
                        <option value="">-- Pilih Kategori Tanaman Dulu --</option>
                        <template x-for="cat in categoryPresets" :key="cat.category">
                            <option :value="cat.category" x-text="cat.category"></option>
                        </template>
                    </select>
                    @error('custom_crop_category')
                        <p class="text-[11px] text-rose-600 font-medium">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Langkah 2: Pilih Nama Tanaman dalam Kategori -->
                <div class="space-y-1.5">
                    <label class="block text-xs font-semibold text-slate-700">
                        2. Nama Tanaman / Varietas <span class="text-rose-500">*</span>
                    </label>
                    <select
                        x-model="cropSelectValue"
                        @change="onCropSelectChange()"
                        :disabled="!selectedCategory"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 bg-white disabled:bg-slate-100 disabled:text-slate-400 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] cursor-pointer"
                    >
                        <option value="" x-text="selectedCategory ? '-- Pilih Tanaman di Kategori ' + selectedCategory + ' --' : '-- Pilih Kategori Terlebih Dahulu --'"></option>

                        <template x-if="nationalCropsInCategory.length > 0">
                            <optgroup label="Standar Nasional Bitanic">
                                <template x-for="crop in nationalCropsInCategory" :key="'nat-' + crop.id">
                                    <option :value="String(crop.id)" x-text="crop.name + (crop.scientific_name ? ' (' + crop.scientific_name + ')' : '')"></option>
                                </template>
                            </optgroup>
                        </template>

                        <template x-if="schoolCropsInCategory.length > 0">
                            <optgroup label="Kustom Sekolah Anda">
                                <template x-for="crop in schoolCropsInCategory" :key="'sch-' + crop.id">
                                    <option :value="String(crop.id)" x-text="crop.name"></option>
                                </template>
                            </optgroup>
                        </template>

                        <template x-if="selectedCategory">
                            <option value="__custom_new__">+ Lainnya (Tambah Tanaman Baru ke Kustom Sekolah)</option>
                        </template>
                    </select>
                </div>

                <!-- Panel Ringkas jika memilih "Lainnya (Tambah Tanaman Baru)" -->
                <div x-show="cropSelectionMode === 'custom_new' && selectedCategory" x-cloak class="p-4 rounded-2xl bg-indigo-50/50 border border-indigo-200/80 space-y-3.5">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <h3 class="text-xs font-bold text-indigo-950">Tambah Tanaman Baru (<span x-text="selectedCategory"></span>)</h3>
                            <p class="text-[11px] text-indigo-700 mt-0.5">Angka sensor sudah diisi otomatis mengikuti standar kategori. Ubah seperlunya saja.</p>
                        </div>
                        <button
                            type="button"
                            @click="applyCategoryDefaults(selectedCategory)"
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
                                x-model="customCrop.name"
                                :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'"
                                :required="plantingMode === 'crop' && cropSelectionMode === 'custom_new'"
                                placeholder="Mis. Melon Golden Alisha / Cabai Lokal"
                                class="w-full px-3 py-2 rounded-xl bg-white border border-slate-200 text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                            >
                        </div>
                        <div class="space-y-1">
                            <label class="text-[11px] font-semibold text-slate-700">Umur Panen (Hari)</label>
                            <input
                                type="number"
                                name="custom_growing_days"
                                x-model="customCrop.growing_days"
                                :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'"
                                min="1"
                                max="365"
                                class="w-full px-3 py-2 rounded-xl bg-white border border-slate-200 text-xs text-slate-900 font-tabular"
                            >
                        </div>
                    </div>

                    <!-- 4 Parameter Sensor Utama (Grid 2x2) -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div class="p-2.5 rounded-xl bg-white border border-slate-200/80 space-y-1">
                            <label class="block text-[11px] font-semibold text-slate-700">Keasaman Tanah (pH)</label>
                            <div class="flex items-center gap-1.5">
                                <input type="number" step="0.1" name="custom_ph_min" x-model="customCrop.ph_min" :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                                <span class="text-[10px] text-slate-400">s/d</span>
                                <input type="number" step="0.1" name="custom_ph_max" x-model="customCrop.ph_max" :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                            </div>
                            <p class="text-[10px] text-slate-400">Contoh umum: 6.0 s/d 6.8</p>
                        </div>

                        <div class="p-2.5 rounded-xl bg-white border border-slate-200/80 space-y-1">
                            <label class="block text-[11px] font-semibold text-slate-700">Kelembapan / Kadar Air (%)</label>
                            <div class="flex items-center gap-1.5">
                                <input type="number" step="1" name="custom_moisture_min" x-model="customCrop.moisture_min" :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                                <span class="text-[10px] text-slate-400">s/d</span>
                                <input type="number" step="1" name="custom_moisture_max" x-model="customCrop.moisture_max" :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                            </div>
                            <p class="text-[10px] text-slate-400">Contoh umum: 55 s/d 75%</p>
                        </div>

                        <div class="p-2.5 rounded-xl bg-white border border-slate-200/80 space-y-1">
                            <label class="block text-[11px] font-semibold text-slate-700">Kepekatan Nutrisi / EC (µS/cm)</label>
                            <div class="flex items-center gap-1.5">
                                <input type="number" step="50" name="custom_ec_min" x-model="customCrop.ec_min" :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                                <span class="text-[10px] text-slate-400">s/d</span>
                                <input type="number" step="50" name="custom_ec_max" x-model="customCrop.ec_max" :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                            </div>
                            <p class="text-[10px] text-slate-400">Contoh umum: 1500 s/d 2500</p>
                        </div>

                        <div class="p-2.5 rounded-xl bg-white border border-slate-200/80 space-y-1">
                            <label class="block text-[11px] font-semibold text-slate-700">Suhu Tanah (°C)</label>
                            <div class="flex items-center gap-1.5">
                                <input type="number" step="1" name="custom_temp_min" x-model="customCrop.temp_min" :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                                <span class="text-[10px] text-slate-400">s/d</span>
                                <input type="number" step="1" name="custom_temp_max" x-model="customCrop.temp_max" :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'" class="w-full px-2 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-xs">
                            </div>
                            <p class="text-[10px] text-slate-400">Contoh umum: 22 s/d 30°C</p>
                        </div>
                    </div>

                    <!-- Opsional: Target Pupuk NPK (Terlipat) -->
                    <div class="rounded-xl bg-white border border-slate-200/80 overflow-hidden">
                        <button
                            type="button"
                            @click="showCustomNpk = !showCustomNpk"
                            class="w-full px-3 py-2 flex items-center justify-between text-[11px] font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer"
                        >
                            <span>Atur Target Pupuk NPK (Opsional — Sudah Terisi Otomatis)</span>
                            <i data-lucide="chevron-down" class="w-3.5 h-3.5 transition-transform" :class="showCustomNpk ? 'rotate-180' : ''"></i>
                        </button>
                        <div x-show="showCustomNpk" x-cloak class="p-3 pt-1 border-t border-slate-100 grid grid-cols-3 gap-2">
                            <div class="space-y-1">
                                <label class="text-[10px] font-medium text-slate-600">Nitrogen (N)</label>
                                <div class="flex items-center gap-1">
                                    <input type="number" name="custom_n_min" x-model="customCrop.n_min" :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-[11px]">
                                    <input type="number" name="custom_n_max" x-model="customCrop.n_max" :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-[11px]">
                                </div>
                            </div>
                            <div class="space-y-1">
                                <label class="text-[10px] font-medium text-slate-600">Fosfor (P)</label>
                                <div class="flex items-center gap-1">
                                    <input type="number" name="custom_p_min" x-model="customCrop.p_min" :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-[11px]">
                                    <input type="number" name="custom_p_max" x-model="customCrop.p_max" :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-[11px]">
                                </div>
                            </div>
                            <div class="space-y-1">
                                <label class="text-[10px] font-medium text-slate-600">Kalium (K)</label>
                                <div class="flex items-center gap-1">
                                    <input type="number" name="custom_k_min" x-model="customCrop.k_min" :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-[11px]">
                                    <input type="number" name="custom_k_max" x-model="customCrop.k_max" :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'custom_new'" class="w-full px-1.5 py-1 rounded-lg bg-slate-50 border border-slate-200 text-center font-tabular text-[11px]">
                                </div>
                            </div>
                        </div>
                    </div>

                    <p class="text-[11px] text-indigo-800 leading-relaxed">
                        Tanaman baru ini akan otomatis tersimpan ke daftar <strong>Kustom Sekolah</strong> di kategori <strong x-text="selectedCategory"></strong> agar dapat digunakan lagi pada praktikum berikutnya.
                    </p>
                </div>

                <!-- Ringkasan Tanaman Terpilih (Mode Katalog) -->
                <template x-if="cropSelectionMode === 'catalog' && selectedPlant">
                    <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200/80 flex items-center justify-between gap-2 text-xs">
                        <div class="flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-emerald-600"></span>
                            <span class="text-slate-600">Komoditas aktif:</span>
                            <strong class="text-emerald-950" x-text="selectedPlant"></strong>
                        </div>
                        <input type="hidden" name="plants[]" :value="selectedPlant" :disabled="plantingMode !== 'crop' || cropSelectionMode !== 'catalog'">
                    </div>
                </template>
            </div>

            <!-- MODE B: Tanpa Tanaman (Uji Substrat Saja) -->
            <div x-show="plantingMode === 'substrate_only'" x-cloak class="p-4 rounded-2xl bg-sky-50/80 border border-sky-200/80 space-y-2 text-xs text-sky-950">
                <div class="font-bold flex items-center gap-1.5">
                    <i data-lucide="flask-conical" class="w-4 h-4 text-sky-700"></i>
                    <span>Mode Uji Substrat / Jenis Tanah (Tanpa Tanaman)</span>
                </div>
                <p class="text-[11px] text-sky-800 leading-relaxed">
                    Laci akan dievaluasi murni menggunakan parameter standar <strong>Jenis Tanah / Substrat</strong> yang Anda pilih di panel kiri. Cocok untuk praktikum kalibrasi tanah, uji pH media, atau persiapan lahan sebelum tanam.
                </p>
            </div>

            @error('crop_type_id')
                <p class="text-[11px] text-rose-600 font-medium">{{ $message }}</p>
            @enderror
            @error('custom_crop_name')
                <p class="text-[11px] text-rose-600 font-medium">{{ $message }}</p>
            @enderror
            @error('plants')
                <p class="text-[11px] text-rose-600 font-medium">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <!-- Real-time Substrate & Crop Compatibility Panel -->
    <template x-if="substrateCompatibility">
        <div
            class="p-3.5 rounded-xl border text-xs space-y-1.5"
            :class="substrateCompatibility.status === 'match'
                ? 'bg-emerald-50/70 border-emerald-200 text-emerald-900'
                : (substrateCompatibility.status === 'adjust'
                    ? 'bg-amber-50/80 border-amber-200 text-amber-900'
                    : 'bg-rose-50/80 border-rose-200 text-rose-900')"
        >
            <div class="flex items-center justify-between gap-2">
                <span class="font-bold flex items-center gap-1.5">
                    <i data-lucide="flask-conical" class="w-3.5 h-3.5"></i>
                    <span x-text="substrateCompatibility.label"></span>
                </span>
                <span class="text-[10px] font-semibold opacity-75">Analisis Tanaman × Substrat</span>
            </div>
            <ul class="space-y-0.5 text-[11px] list-disc list-inside opacity-90">
                <template x-for="(note, idx) in substrateCompatibility.notes" :key="idx">
                    <li x-text="note"></li>
                </template>
            </ul>
        </div>
    </template>

    <!-- Action Buttons -->
    <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-2.5">
        @if($inModal)
            <button
                type="button"
                @click="closeCreateModal()"
                class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-medium text-slate-700 transition-colors cursor-pointer shadow-xs"
            >
                Batal
            </button>
        @else
            <a
                href="{{ route('media.index') }}"
                class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-medium text-slate-700 transition-colors cursor-pointer shadow-xs"
            >
                Batal
            </a>
        @endif
        <button
            type="submit"
            :disabled="!canSubmitForm"
            class="px-5 py-2.5 rounded-xl bg-[#0c3c26] hover:bg-[#082819] disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-semibold shadow-xs transition-colors flex items-center gap-2 cursor-pointer"
        >
            <i data-lucide="check" class="w-4 h-4"></i>
            @if($inModal)
                <span x-text="formMode === 'edit' ? 'Simpan Perubahan' : @js($submitLabel ?? 'Simpan Media Tanam')">{{ $submitLabel ?? 'Simpan Media Tanam' }}</span>
            @else
                <span>{{ $submitLabel ?? 'Simpan Media Tanam' }}</span>
            @endif
        </button>
    </div>
</form>
