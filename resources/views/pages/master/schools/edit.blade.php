@extends('layouts.app')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">
    <!-- Breadcrumb & Header -->
    <div class="flex items-center justify-between">
        <div>
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('partnership')],
                ['label' => 'Sekolah Mitra', 'url' => route('master.schools.index')],
                ['label' => $school->name, 'url' => route('master.schools.show', $school->id)],
                ['label' => 'Edit Profil'],
            ]" />
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
                Edit Profil: {{ $school->name }}
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                Perbarui identitas, sesuaikan titik lokasi pada peta GIS, dan konfirmasi wilayah administratif resmi.
            </p>
        </div>

        <a
            href="{{ route('master.schools.show', $school) }}"
            class="px-3.5 py-2 text-xs font-semibold rounded-xl bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 transition-colors"
        >
            Kembali ke Hub
        </a>
    </div>

    <x-validation-errors />

    <!-- Inlined constructor to ensure initSchoolFormWizard is globally defined before Alpine parses DOM -->
    <script>
    window.initSchoolFormWizard = function(config) {
        return {
            currentStep: config.initialStep || 1,
            schoolName: config.schoolName || '',
            selectedProvince: config.selectedProvince || '',
            selectedRegency: config.selectedRegency || '',
            selectedDistrict: config.selectedDistrict || '',
            address: config.address || '',
            latitude: config.latitude || '',
            longitude: config.longitude || '',
            regencies: config.regencies || [],
            districts: config.districts || [],
            searchQuery: '',
            locationSuggestions: [],
            showSuggestions: false,
            selectedSuggestionIndex: -1,
            noLocationFound: false,
            step1Error: '',
            loadingRegencies: false,
            loadingDistricts: false,
            loadingGeocode: false,
            searchingLocation: false,
            detectedRegionText: '',
            map: null,
            marker: null,

            isStep1Finished() {
                return Boolean(this.schoolName && this.schoolName.trim() !== '');
            },

            isStep2Finished() {
                return Boolean(this.latitude && this.longitude);
            },

            isStep3Finished() {
                return Boolean(this.selectedProvince && this.selectedRegency);
            },

            init() {
                if (this.selectedProvince && (!this.regencies || this.regencies.length === 0)) {
                    this.fetchRegencies(this.selectedProvince, this.selectedRegency);
                }
            },

            setStep(step) {
                if (step === 2 || step === 3) {
                    if (!this.schoolName || this.schoolName.trim() === '') {
                        this.step1Error = 'Nama Sekolah wajib diisi terlebih dahulu sebelum melanjutkan.';
                        this.currentStep = 1;
                        return;
                    }
                }
                this.step1Error = '';
                this.currentStep = step;

                if (step === 2) {
                    this.$nextTick(() => {
                        this.initMapIfNeeded();
                    });
                }
            },

            goToStep2() {
                if (!this.schoolName || this.schoolName.trim() === '') {
                    this.step1Error = 'Nama Sekolah wajib diisi terlebih dahulu.';
                    return;
                }
                this.step1Error = '';
                this.setStep(2);
            },

            goToStep3() {
                this.setStep(3);
            },

            initMapIfNeeded() {
                if (this.map) {
                    setTimeout(() => {
                        this.map.invalidateSize();
                        if (this.latitude && this.longitude) {
                            this.map.setView([parseFloat(this.latitude), parseFloat(this.longitude)], 15);
                        }
                    }, 200);
                    return;
                }

                if (typeof window.L === 'undefined') {
                    setTimeout(() => this.initMapIfNeeded(), 150);
                    return;
                }

                const mapEl = document.getElementById('school-wizard-map-canvas');
                if (!mapEl) return;

                let defaultLat = -6.9175;
                let defaultLng = 107.6191;
                let defaultZoom = 8;

                const hasCoords = this.latitude && this.longitude && !isNaN(parseFloat(this.latitude)) && !isNaN(parseFloat(this.longitude));
                if (hasCoords) {
                    defaultLat = parseFloat(this.latitude);
                    defaultLng = parseFloat(this.longitude);
                    defaultZoom = 15;
                }

                this.map = L.map('school-wizard-map-canvas', {
                    zoomControl: true,
                    attributionControl: false,
                    scrollWheelZoom: true,
                    smoothWheelZoom: true,
                    doubleClickZoom: true,
                    touchZoom: true,
                    dragging: true,
                }).setView([defaultLat, defaultLng], defaultZoom);

                L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                }).addTo(this.map);

                L.control.scale({ imperial: false, position: 'bottomleft' }).addTo(this.map);

                if (hasCoords) {
                    this.placeMarker(defaultLat, defaultLng, false);
                }

                // Klik titik pada peta -> otomatis tempatkan pin & jalankan reverse geocode untuk mengisi Step 3
                this.map.on('click', (e) => {
                    const lat = Number(e.latlng.lat).toFixed(7);
                    const lng = Number(e.latlng.lng).toFixed(7);
                    this.latitude = lat;
                    this.longitude = lng;
                    this.placeMarker(lat, lng, true);
                    this.detectRegionAndFill(lat, lng);
                });

                setTimeout(() => {
                    this.map.invalidateSize();
                    if (hasCoords) {
                        this.map.setView([defaultLat, defaultLng], 15);
                    }
                }, 300);
            },

            placeMarker(lat, lng, panTo = true) {
                const customIcon = L.divIcon({
                    className: 'custom-wizard-picker-pin',
                    html: `
                        <div style="background-color: #dc2626; width: 34px; height: 34px; border-radius: 9999px 9999px 0 9999px; transform: rotate(-45deg); border: 2.5px solid white; box-shadow: 0 4px 10px rgba(0, 0, 0, 0.35); display: flex; align-items: center; justify-content: center; cursor: grab;">
                            <div style="width: 10px; height: 10px; border-radius: 9999px; background-color: white;"></div>
                        </div>
                    `,
                    iconSize: [34, 34],
                    iconAnchor: [17, 34],
                    popupAnchor: [0, -34]
                });

                if (this.marker) {
                    this.marker.setLatLng([lat, lng]);
                } else {
                    this.marker = L.marker([lat, lng], {
                        icon: customIcon,
                        draggable: true,
                    }).addTo(this.map);

                    this.marker.on('dragend', (e) => {
                        const pos = e.target.getLatLng();
                        this.latitude = Number(pos.lat).toFixed(7);
                        this.longitude = Number(pos.lng).toFixed(7);
                        this.placeMarker(this.latitude, this.longitude, false);
                        this.detectRegionAndFill(this.latitude, this.longitude);
                    });
                }

                this.marker.bindPopup(`
                    <div style="font-family: Inter, sans-serif; font-size: 11px; text-align: center; padding: 2px;">
                        <strong style="color: #0c3c26;">Titik Lokasi Sekolah</strong><br/>
                        <span style="font-family: monospace; color: #64748b;">${lat}, ${lng}</span>
                    </div>
                `).openPopup();

                if (panTo && this.map) {
                    this.map.flyTo([lat, lng], Math.max(this.map.getZoom(), 15), { duration: 0.8 });
                }
            },

            onManualCoordinatesInput() {
                if (!this.latitude || !this.longitude) return;

                let latStr = String(this.latitude).trim();
                let lngStr = String(this.longitude).trim();

                // Smart Paste detection: if user pasted combined "lat, lng" into latitude or longitude
                if (latStr.includes(',') || (latStr.includes(' ') && !latStr.startsWith('- '))) {
                    const parts = latStr.split(/[\s,]+/).filter(Boolean);
                    if (parts.length >= 2) {
                        latStr = parts[0];
                        lngStr = parts[1];
                        this.latitude = latStr;
                        this.longitude = lngStr;
                    }
                } else if (lngStr.includes(',') || (lngStr.includes(' ') && !lngStr.startsWith('- '))) {
                    const parts = lngStr.split(/[\s,]+/).filter(Boolean);
                    if (parts.length >= 2) {
                        latStr = parts[0];
                        lngStr = parts[1];
                        this.latitude = latStr;
                        this.longitude = lngStr;
                    }
                }

                const lat = parseFloat(latStr);
                const lng = parseFloat(lngStr);

                if (!isNaN(lat) && !isNaN(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
                    this.placeMarker(lat, lng, true);
                    this.detectRegionAndFill(lat, lng);
                }
            },

            async fetchLocationSuggestions(query) {
                if (!query || query.trim().length < 2) {
                    this.locationSuggestions = [];
                    this.showSuggestions = false;
                    this.noLocationFound = false;
                    return;
                }

                this.searchingLocation = true;
                this.noLocationFound = false;

                try {
                    const res = await fetch(`/api/regions/search-locations?q=${encodeURIComponent(query)}`);
                    const json = await res.json();

                    // Discard if user cleared the input while request was in-flight
                    if (!this.searchQuery || this.searchQuery.trim().length < 2) {
                        this.locationSuggestions = [];
                        this.showSuggestions = false;
                        this.noLocationFound = false;
                        return;
                    }

                    if (json.success && Array.isArray(json.data)) {
                        this.locationSuggestions = json.data;
                        this.showSuggestions = this.locationSuggestions.length > 0;
                        this.noLocationFound = this.locationSuggestions.length === 0;
                        this.selectedSuggestionIndex = -1;
                    }
                } catch (e) {
                    console.error('Location search error:', e);
                } finally {
                    this.searchingLocation = false;
                }
            },

            selectLocation(item) {
                if (!item) return;
                this.searchQuery = item.name;
                this.showSuggestions = false;
                this.noLocationFound = false;
                this.locationSuggestions = [];

                const lat = Number(item.lat).toFixed(7);
                const lng = Number(item.lng).toFixed(7);
                this.latitude = lat;
                this.longitude = lng;

                // Auto-fill School Name and NPSN if selected item is a school and fields are empty
                if (item.category === 'school') {
                    if (item.npsn) {
                        const npsnInput = document.getElementById('npsn');
                        if (npsnInput && (!npsnInput.value || npsnInput.value.trim() === '')) {
                            npsnInput.value = item.npsn;
                            npsnInput.dispatchEvent(new Event('input'));
                        }
                    }
                    if (!this.schoolName || this.schoolName.trim() === '') {
                        this.schoolName = item.name;
                        this.onSchoolNameInput();
                    }
                }

                this.placeMarker(lat, lng, true);
                this.detectRegionAndFill(lat, lng);
            },

            clearLocationSearch() {
                this.searchQuery = '';
                this.locationSuggestions = [];
                this.showSuggestions = false;
                this.noLocationFound = false;
                this.selectedSuggestionIndex = -1;
            },

            onSearchKeyDown(e) {
                if (!this.showSuggestions || this.locationSuggestions.length === 0) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        this.fetchLocationSuggestions(this.searchQuery);
                    }
                    return;
                }

                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    this.selectedSuggestionIndex = (this.selectedSuggestionIndex + 1) % this.locationSuggestions.length;
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    this.selectedSuggestionIndex = (this.selectedSuggestionIndex - 1 + this.locationSuggestions.length) % this.locationSuggestions.length;
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    if (this.selectedSuggestionIndex >= 0 && this.selectedSuggestionIndex < this.locationSuggestions.length) {
                        this.selectLocation(this.locationSuggestions[this.selectedSuggestionIndex]);
                    } else if (this.locationSuggestions.length > 0) {
                        this.selectLocation(this.locationSuggestions[0]);
                    }
                } else if (e.key === 'Escape') {
                    this.showSuggestions = false;
                }
            },

            async detectRegionAndFill(lat, lng) {
                this.loadingGeocode = true;
                this.detectedRegionText = '';

                try {
                    const res = await fetch(`/api/regions/reverse-geocode?lat=${lat}&lng=${lng}`);
                    const json = await res.json();

                    if (json.success && json.data) {
                        const data = json.data;

                        // 1. Auto-fill Province
                        if (data.province_code) {
                            this.selectedProvince = data.province_code;
                            if (data.regencies && data.regencies.length > 0) {
                                this.regencies = data.regencies;
                            }
                        }

                        // 2. Auto-fill Regency
                        if (data.regency_code) {
                            this.selectedRegency = data.regency_code;
                            if (data.districts && data.districts.length > 0) {
                                this.districts = data.districts;
                            }
                        }

                        // 3. Auto-fill District with nextTick to ensure options are rendered in DOM
                        this.$nextTick(() => {
                            if (data.district_code) {
                                this.selectedDistrict = data.district_code;
                            }
                        });

                        // 4. Auto-fill Address recommendation from selected map point
                        if (data.address) {
                            this.address = data.address;
                        }

                        // 5. Update Status Banner
                        const parts = [];
                        if (data.province_name) parts.push(data.province_name);
                        if (data.regency_name) parts.push(data.regency_name);
                        if (data.district_name) parts.push('KEC. ' + data.district_name);
                        this.detectedRegionText = parts.join(' → ');
                    }
                } catch (err) {
                    console.error('Reverse geocoding error:', err);
                } finally {
                    this.loadingGeocode = false;
                }
            },

            async fetchRegencies(provCode, preselectedReg = '') {
                if (!provCode) {
                    this.regencies = [];
                    this.districts = [];
                    this.selectedRegency = '';
                    this.selectedDistrict = '';
                    return;
                }
                this.loadingRegencies = true;
                try {
                    const res = await fetch(`/api/regions/regencies?province_code=${provCode}`);
                    const json = await res.json();
                    if (json.success) {
                        this.regencies = json.data;
                        if (preselectedReg) {
                            this.selectedRegency = preselectedReg;
                            this.fetchDistricts(preselectedReg, this.selectedDistrict);
                        } else {
                            this.selectedRegency = '';
                            this.districts = [];
                            this.selectedDistrict = '';
                        }
                    }
                } catch (e) {
                    console.error(e);
                } finally {
                    this.loadingRegencies = false;
                }
            },

            async fetchDistricts(regCode, preselectedDist = '') {
                if (!regCode) {
                    this.districts = [];
                    this.selectedDistrict = '';
                    return;
                }
                this.loadingDistricts = true;
                try {
                    const res = await fetch(`/api/regions/districts?regency_code=${regCode}`);
                    const json = await res.json();
                    if (json.success) {
                        this.districts = json.data;
                        if (preselectedDist) {
                            this.selectedDistrict = preselectedDist;
                        } else {
                            this.selectedDistrict = '';
                        }
                    }
                } catch (e) {
                    console.error(e);
                } finally {
                    this.loadingDistricts = false;
                }
            },

            resetMapLocation() {
                this.latitude = '';
                this.longitude = '';
                this.detectedRegionText = '';
                if (this.marker && this.map) {
                    this.map.removeLayer(this.marker);
                    this.marker = null;
                }
            }
        };
    };
    </script>

    <!-- Main Stepper Container with Alpine.js -->
    @php
        $initialStep = 1;
        if ($errors->has('province_code') || $errors->has('regency_code') || $errors->has('district_code') || $errors->has('address')) {
            $initialStep = 3;
        } elseif ($errors->has('name') || $errors->has('status') || $errors->has('npsn')) {
            $initialStep = 1;
        }
    @endphp

    <div
        x-data="initSchoolFormWizard({
            initialStep: {{ $initialStep }},
            schoolName: '{{ addslashes(old('name', $school->name)) }}',
            selectedProvince: '{{ old('province_code', $school->province_code) }}',
            selectedRegency: '{{ old('regency_code', $school->regency_code) }}',
            selectedDistrict: '{{ old('district_code', $school->district_code) }}',
            address: '{{ addslashes(old('address', $school->address ?? '')) }}',
            latitude: '{{ old('latitude', $school->latitude) }}',
            longitude: '{{ old('longitude', $school->longitude) }}',
            regencies: @js($regencies),
            districts: @js($districts)
        })"
        class="space-y-6"
    >
        <!-- Step Progress Bar -->
        <nav aria-label="Tahapan Formulir" class="bg-white border border-slate-200/90 rounded-2xl p-4 sm:p-5 shadow-xs">
            <div class="flex items-center justify-between">
                <!-- Step 1 -->
                <button
                    type="button"
                    @click="setStep(1)"
                    class="flex items-center gap-3 text-left focus:outline-hidden group"
                >
                    <div
                        class="w-9 h-9 rounded-xl flex items-center justify-center font-bold text-xs transition-all"
                        :class="currentStep === 1
                            ? 'bg-[#0c3c26] text-white shadow-xs ring-2 ring-[#0c3c26]/20'
                            : (isStep1Finished() ? 'bg-emerald-600 text-white shadow-xs' : 'bg-slate-100 text-slate-500')"
                    >
                        <span x-show="currentStep !== 1 && isStep1Finished()" class="inline-flex items-center justify-center">
                            <svg class="w-4.5 h-4.5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12"></polyline>
                            </svg>
                        </span>
                        <span x-show="currentStep === 1 || !isStep1Finished()">1</span>
                    </div>
                    <div class="hidden sm:block">
                        <div class="text-xs font-bold" :class="currentStep === 1 ? 'text-slate-900' : (isStep1Finished() ? 'text-emerald-800' : 'text-slate-600')">Identitas Sekolah</div>
                        <div class="text-[10px]" :class="currentStep !== 1 && isStep1Finished() ? 'text-emerald-600 font-medium' : 'text-slate-400'">
                            <span x-text="currentStep === 1 ? 'Nama & profil dasar' : (isStep1Finished() ? 'Terisi lengkap' : 'Belum lengkap')"></span>
                        </div>
                    </div>
                </button>

                <!-- Divider 1 -->
                <div class="grow mx-3 sm:mx-6 h-0.5 transition-colors" :class="isStep1Finished() ? 'bg-emerald-600' : 'bg-slate-200'"></div>

                <!-- Step 2 -->
                <button
                    type="button"
                    @click="setStep(2)"
                    class="flex items-center gap-3 text-left focus:outline-hidden group"
                >
                    <div
                        class="w-9 h-9 rounded-xl flex items-center justify-center font-bold text-xs transition-all"
                        :class="currentStep === 2
                            ? 'bg-[#0c3c26] text-white shadow-xs ring-2 ring-[#0c3c26]/20'
                            : (isStep2Finished() ? 'bg-emerald-600 text-white shadow-xs' : 'bg-slate-100 text-slate-500')"
                    >
                        <span x-show="currentStep !== 2 && isStep2Finished()" class="inline-flex items-center justify-center">
                            <svg class="w-4.5 h-4.5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12"></polyline>
                            </svg>
                        </span>
                        <span x-show="currentStep === 2 || !isStep2Finished()">2</span>
                    </div>
                    <div class="hidden sm:block">
                        <div class="text-xs font-bold" :class="currentStep === 2 ? 'text-slate-900' : (isStep2Finished() ? 'text-emerald-800' : 'text-slate-600')">Titik Lokasi Peta</div>
                        <div class="text-[10px]" :class="currentStep !== 2 && isStep2Finished() ? 'text-emerald-600 font-medium' : 'text-slate-400'">
                            <span x-text="currentStep === 2 ? 'Cari & sesuaikan koordinat' : (isStep2Finished() ? 'Titik terpetakan' : 'Belum dipetakan')"></span>
                        </div>
                    </div>
                </button>

                <!-- Divider 2 -->
                <div class="grow mx-3 sm:mx-6 h-0.5 transition-colors" :class="isStep2Finished() ? 'bg-emerald-600' : 'bg-slate-200'"></div>

                <!-- Step 3 -->
                <button
                    type="button"
                    @click="setStep(3)"
                    class="flex items-center gap-3 text-left focus:outline-hidden group"
                >
                    <div
                        class="w-9 h-9 rounded-xl flex items-center justify-center font-bold text-xs transition-all"
                        :class="currentStep === 3
                            ? 'bg-[#0c3c26] text-white shadow-xs ring-2 ring-[#0c3c26]/20'
                            : (isStep3Finished() ? 'bg-emerald-600 text-white shadow-xs' : 'bg-slate-100 text-slate-500')"
                    >
                        <span x-show="currentStep !== 3 && isStep3Finished()" class="inline-flex items-center justify-center">
                            <svg class="w-4.5 h-4.5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12"></polyline>
                            </svg>
                        </span>
                        <span x-show="currentStep === 3 || !isStep3Finished()">3</span>
                    </div>
                    <div class="hidden sm:block">
                        <div class="text-xs font-bold" :class="currentStep === 3 ? 'text-slate-900' : (isStep3Finished() ? 'text-emerald-800' : 'text-slate-600')">Konfirmasi &amp; Simpan</div>
                        <div class="text-[10px]" :class="currentStep !== 3 && isStep3Finished() ? 'text-emerald-600 font-medium' : 'text-slate-400'">
                            <span x-text="currentStep === 3 ? 'Wilayah resmi & alamat' : (isStep3Finished() ? 'Wilayah tersimpan' : 'Belum lengkap')"></span>
                        </div>
                    </div>
                </button>
            </div>
        </nav>

        <!-- Form Card -->
        <div class="bg-white border border-slate-200/90 rounded-2xl p-6 shadow-xs">
            <form action="{{ route('master.schools.update', $school) }}" method="POST" class="space-y-6">
                @csrf
                @method('PUT')

                {{-- Hidden Inputs to preserve coordinates across steps --}}
                <input type="hidden" name="latitude" :value="latitude">
                <input type="hidden" name="longitude" :value="longitude">

                {{-- ======================================================== --}}
                {{-- STEP 1: IDENTITAS SEKOLAH --}}
                {{-- ======================================================== --}}
                <div x-show="currentStep === 1" x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0" class="space-y-6">
                    <div class="border-b border-slate-100 pb-4">
                        <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                            <i data-lucide="building-2" class="w-4 h-4 text-[#0c3c26]"></i>
                            <span>Langkah 1: Identitas Institusi Sekolah</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Perbarui nama, NPSN, status operasional, dan kontak sekolah.
                        </p>
                    </div>

                    <div x-show="step1Error" class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs flex items-center gap-2">
                        <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 shrink-0"></i>
                        <span x-text="step1Error"></span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="sm:col-span-2">
                            <label for="name" class="block text-xs font-semibold text-slate-700 mb-1">
                                Nama Sekolah <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                id="name"
                                name="name"
                                x-model="schoolName"
                                required
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 text-slate-900 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                            >
                        </div>

                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label for="npsn" class="block text-xs font-semibold text-slate-700">
                                    NPSN <span class="text-slate-400 font-normal">(Nomor Pokok Sekolah Nasional)</span>
                                </label>
                                <span class="text-[11px] text-slate-400">Tepat 8 digit angka</span>
                            </div>
                            <input
                                type="text"
                                id="npsn"
                                name="npsn"
                                inputmode="numeric"
                                maxlength="8"
                                pattern="[0-9]{8}"
                                @input="$el.value = $el.value.replace(/\D/g, '').slice(0, 8)"
                                value="{{ old('npsn', $school->npsn) }}"
                                placeholder="Contoh: 20202020"
                                class="w-full text-xs font-mono bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 text-slate-900 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                            >
                        </div>

                        <div>
                            <label for="status" class="block text-xs font-semibold text-slate-700 mb-1">
                                Status Operasional <span class="text-rose-500">*</span>
                            </label>
                            <select
                                id="status"
                                name="status"
                                required
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 text-slate-900 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                            >
                                <option value="active" {{ old('status', $school->status) === 'active' ? 'selected' : '' }}>Aktif</option>
                                <option value="inactive" {{ old('status', $school->status) === 'inactive' ? 'selected' : '' }}>Nonaktif (Arsip)</option>
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <div class="flex items-center justify-between mb-1">
                                <label for="phone" class="block text-xs font-semibold text-slate-700">
                                    Nomor Telepon Sekolah
                                </label>
                                <span class="text-[11px] text-slate-400">Format telepon / angka</span>
                            </div>
                            <input
                                type="tel"
                                id="phone"
                                name="phone"
                                inputmode="tel"
                                maxlength="20"
                                @input="$el.value = $el.value.replace(/[^0-9+\-\s()]/g, '')"
                                value="{{ old('phone', $school->phone) }}"
                                placeholder="Contoh: 0266-531234"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 text-slate-900 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                            >
                        </div>
                    </div>

                    <!-- Step 1 Actions -->
                    <div class="border-t border-slate-100 pt-5 flex items-center justify-between">
                        <a
                            href="{{ route('master.schools.show', $school) }}"
                            class="px-4 py-2 text-xs font-medium rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 transition-colors"
                        >
                            Batal
                        </a>
                        <button
                            type="button"
                            @click="goToStep2()"
                            class="inline-flex items-center gap-2 px-5 py-2 text-xs font-semibold rounded-xl bg-[#0c3c26] text-white hover:bg-[#092d1c] shadow-xs shadow-[#0c3c26]/20 transition-all"
                        >
                            <span>Lanjut: Tentukan Lokasi di Peta</span>
                            <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                        </button>
                    </div>
                </div>

                {{-- ======================================================== --}}
                {{-- STEP 2: TITIK LOKASI PETA & QUICK SEARCH --}}
                {{-- ======================================================== --}}
                <div x-show="currentStep === 2" x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0" class="space-y-4">
                    <div class="border-b border-slate-100 pb-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                                <i data-lucide="map-pin" class="w-4 h-4 text-emerald-700"></i>
                                <span>Langkah 2: Tentukan Titik Lokasi pada Peta</span>
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Cari daerah sekolah atau klik langsung pada peta. Titik koordinat akan otomatis aktif dan langsung tampil pada Peta Persebaran Mitra.
                            </p>
                        </div>

                        <button
                            type="button"
                            x-show="latitude && longitude"
                            @click="resetMapLocation()"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-medium transition-colors self-start sm:self-auto"
                            title="Reset pin peta"
                        >
                            <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                            <span>Reset Pin</span>
                        </button>
                    </div>

                    {{-- Smart Live Search on Map with Top 3 Suggestions --}}
                    <div class="relative">
                        <div class="relative flex items-center">
                            <i data-lucide="search" x-show="!searchingLocation" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                            <svg x-show="searchingLocation" x-cloak class="w-4 h-4 text-emerald-600 animate-spin absolute left-3 top-1/2 -translate-y-1/2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <input
                                type="text"
                                x-model="searchQuery"
                                @input.debounce.200ms="if (!searchQuery || searchQuery.trim().length < 2) { locationSuggestions = []; showSuggestions = false; noLocationFound = false; } else { fetchLocationSuggestions(searchQuery); }"
                                @focus="if (searchQuery && searchQuery.trim().length >= 2 && locationSuggestions.length > 0) showSuggestions = true"
                                @keydown="onSearchKeyDown($event)"
                                placeholder="Ketik nama sekolah, jalan, kecamatan, atau kota (contoh: SMKN 1 Cibadak, Sukabumi)..."
                                class="w-full text-xs pl-9 pr-9 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                            >
                            <button
                                type="button"
                                x-show="searchQuery && searchQuery.length > 0"
                                x-cloak
                                @click="clearLocationSearch()"
                                class="absolute right-3 top-1/2 -translate-y-1/2 p-0.5 rounded-full text-slate-400 hover:text-slate-600 hover:bg-slate-200 transition-colors cursor-pointer"
                                title="Bersihkan pencarian"
                            >
                                <i data-lucide="x" class="w-3.5 h-3.5"></i>
                            </button>
                        </div>

                        {{-- Floating Top 3 Suggestions Dropdown --}}
                        <div
                            x-show="showSuggestions && locationSuggestions.length > 0 && searchQuery && searchQuery.trim().length >= 2"
                            x-cloak
                            x-transition:enter="transition ease-out duration-100"
                            x-transition:enter-start="opacity-0 translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            class="absolute z-30 left-0 right-0 mt-1.5 bg-white border border-slate-200 rounded-2xl shadow-xl overflow-hidden divide-y divide-slate-100 text-xs"
                        >
                            <div class="px-3.5 py-1.5 bg-slate-50 border-b border-slate-100 text-[10px] font-semibold text-slate-400 uppercase tracking-wider flex items-center justify-between">
                                <span>Rekomendasi Teratas (Maks. 3)</span>
                                <span class="font-normal text-slate-400 lowercase">Pilih atau tekan Enter</span>
                            </div>

                            <template x-for="(item, index) in locationSuggestions" :key="item.place_id || index">
                                <button
                                    type="button"
                                    @click="selectLocation(item)"
                                    @mouseenter="selectedSuggestionIndex = index"
                                    class="w-full p-3 text-left transition-colors flex items-start justify-between gap-3 group cursor-pointer"
                                    :class="selectedSuggestionIndex === index ? 'bg-emerald-50/70 text-[#0c3c26]' : 'hover:bg-slate-50 text-slate-800'"
                                >
                                    <div class="flex items-start gap-2.5 min-w-0">
                                        <div
                                            class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0 mt-0.5"
                                            :class="item.category === 'school' ? 'bg-emerald-100 text-emerald-800' : (item.category === 'administrative' ? 'bg-blue-100 text-blue-800' : 'bg-slate-100 text-slate-600')"
                                        >
                                            <template x-if="item.category === 'school'">
                                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
                                            </template>
                                            <template x-if="item.category === 'administrative'">
                                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"/><line x1="8" y1="2" x2="8" y2="18"/><line x1="16" y1="6" x2="16" y2="22"/></svg>
                                            </template>
                                            <template x-if="item.category !== 'school' && item.category !== 'administrative'">
                                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s-8-4.5-8-11.8A8 8 0 0 1 12 2a8 8 0 0 1 8 7.2c0 7.3-8 11.8-8 11.8z"/><circle cx="12" cy="10" r="3"/></svg>
                                            </template>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-900 truncate" x-text="item.name"></div>
                                            <div class="text-[11px] text-slate-500 truncate mt-0.5 flex items-center gap-1.5">
                                                <span x-show="item.npsn" class="font-mono text-emerald-700 font-semibold" x-text="`NPSN: ${item.npsn}`"></span>
                                                <span x-show="item.npsn" class="text-slate-300">•</span>
                                                <span x-text="item.hierarchy"></span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="shrink-0 flex items-center gap-1.5 self-center">
                                        <span
                                            class="text-[10px] font-semibold px-2 py-0.5 rounded-full"
                                            :class="item.category === 'school' ? 'bg-emerald-100 text-emerald-800' : (item.category === 'administrative' ? 'bg-blue-50 text-blue-700 border border-blue-200' : 'bg-slate-100 text-slate-600')"
                                            x-text="item.category_label"
                                        ></span>
                                        <svg class="w-4 h-4 text-slate-400 group-hover:text-emerald-700 transition-colors" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                    </div>
                                </button>
                            </template>
                        </div>

                        {{-- No Location Found Hint --}}
                        <div
                            x-show="noLocationFound && !searchingLocation && searchQuery && searchQuery.length >= 2"
                            x-cloak
                            class="absolute z-30 left-0 right-0 mt-1.5 bg-white border border-slate-200 rounded-2xl shadow-lg p-3 text-center text-xs text-slate-500"
                        >
                            <p class="font-medium text-slate-700">Lokasi tidak ditemukan dalam pencarian otomatis</p>
                            <p class="text-[11px] text-slate-400 mt-0.5">Coba ketik nama yang lebih umum seperti nama kecamatan atau kota, atau klik langsung pada peta di bawah.</p>
                        </div>
                    </div>

                    {{-- Geocode Loading Indicator --}}
                    <div x-show="loadingGeocode" class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs flex items-center gap-2.5 animate-pulse">
                        <i data-lucide="loader" class="w-4 h-4 animate-spin text-amber-600 shrink-0"></i>
                        <span>Mendeteksi wilayah administratif (Provinsi, Kab/Kota, Kecamatan) dari koordinat titik terpilih...</span>
                    </div>

                    {{-- Detected Region Banner with Quick Advance Button --}}
                    <div x-show="detectedRegionText && !loadingGeocode" class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-2xs">
                        <div class="flex items-center gap-2.5">
                            <div class="w-7 h-7 rounded-lg bg-emerald-600 text-white flex items-center justify-center shrink-0">
                                <i data-lucide="check" class="w-4 h-4"></i>
                            </div>
                            <div>
                                <div class="text-[10px] text-emerald-700 font-semibold uppercase tracking-wider">Wilayah Terdeteksi Otomatis</div>
                                <div class="text-xs font-bold text-slate-900" x-text="detectedRegionText"></div>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="goToStep3()"
                            class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#0c3c26] text-white hover:bg-[#092d1c] font-semibold text-xs shadow-2xs transition-colors shrink-0"
                        >
                            <span>Lanjut ke Konfirmasi Wilayah</span>
                            <i data-lucide="arrow-right" class="w-3 h-3"></i>
                        </button>
                    </div>

                    {{-- Map Canvas Container --}}
                    <div class="relative w-full rounded-2xl overflow-hidden border border-slate-200/90 shadow-2xs">
                        <div id="school-wizard-map-canvas" class="h-96 sm:h-[420px] w-full z-0 bg-slate-100"></div>
                        <div class="absolute bottom-3 left-3 z-10 px-3 py-1.5 rounded-lg bg-white/95 backdrop-blur-xs text-[11px] text-slate-700 border border-slate-200 shadow-sm pointer-events-none flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-ping"></span>
                            <span class="font-medium text-slate-900">Petunjuk:</span> Klik di mana saja pada peta atau geser pin merah untuk menandai lokasi sekolah.
                        </div>
                    </div>

                    {{-- Manual Coordinate Inputs (Two-Way Sync with Map) --}}
                    <div class="p-3.5 bg-slate-50/90 border border-slate-200 rounded-2xl space-y-2.5">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1.5">
                            <div class="flex items-center gap-2">
                                <i data-lucide="crosshair" class="w-4 h-4 text-emerald-700 shrink-0"></i>
                                <span class="text-xs font-semibold text-slate-800">Koordinat Titik Lokasi (Latitude & Longitude)</span>
                            </div>
                            <span class="text-[11px] text-slate-500">
                                Otomatis terisi saat peta diklik, atau Anda bisa ketik / paste koordinat langsung di bawah
                            </span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label for="manual-latitude" class="block text-[11px] font-medium text-slate-600 mb-1">
                                    Latitude (Garis Lintang)
                                </label>
                                <input
                                    type="text"
                                    id="manual-latitude"
                                    x-model="latitude"
                                    @input.debounce.500ms="onManualCoordinatesInput()"
                                    @paste="setTimeout(() => onManualCoordinatesInput(), 50)"
                                    placeholder="Contoh: -6.917464"
                                    class="w-full text-xs font-mono font-tabular bg-white border border-slate-200 rounded-xl px-3 py-2 text-slate-900 placeholder-slate-400 focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                                >
                            </div>

                            <div>
                                <label for="manual-longitude" class="block text-[11px] font-medium text-slate-600 mb-1">
                                    Longitude (Garis Bujur)
                                </label>
                                <input
                                    type="text"
                                    id="manual-longitude"
                                    x-model="longitude"
                                    @input.debounce.500ms="onManualCoordinatesInput()"
                                    @paste="setTimeout(() => onManualCoordinatesInput(), 50)"
                                    placeholder="Contoh: 107.619123"
                                    class="w-full text-xs font-mono font-tabular bg-white border border-slate-200 rounded-xl px-3 py-2 text-slate-900 placeholder-slate-400 focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                                >
                            </div>
                        </div>
                    </div>

                    <!-- Step 2 Actions -->
                    <div class="border-t border-slate-100 pt-4 flex items-center justify-between">
                        <button
                            type="button"
                            @click="setStep(1)"
                            class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold rounded-xl border border-slate-200 text-slate-700 hover:bg-slate-50 transition-colors"
                        >
                            <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>
                            <span>Kembali ke Identitas</span>
                        </button>

                        <button
                            type="button"
                            @click="goToStep3()"
                            class="inline-flex items-center gap-2 px-5 py-2 text-xs font-semibold rounded-xl bg-[#0c3c26] text-white hover:bg-[#092d1c] shadow-xs shadow-[#0c3c26]/20 transition-all"
                        >
                            <span>Lanjut: Konfirmasi Wilayah</span>
                            <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                        </button>
                    </div>
                </div>

                {{-- ======================================================== --}}
                {{-- STEP 3: KONFIRMASI WILAYAH ADMINISTRATIF & ALAMAT --}}
                {{-- ======================================================== --}}
                <div x-show="currentStep === 3" x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 translate-y-2" x-transition:enter-end="opacity-100 translate-y-0" class="space-y-6">
                    <div class="border-b border-slate-100 pb-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                                <i data-lucide="globe-2" class="w-4 h-4 text-[#0c3c26]"></i>
                                <span>Langkah 3: Konfirmasi Wilayah Administratif &amp; Alamat</span>
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Bidang di bawah telah terisi otomatis dari titik peta. Anda dapat memeriksa dan menyempurnakan detail alamat.
                            </p>
                        </div>

                        <button
                            type="button"
                            @click="setStep(2)"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-semibold border border-emerald-200 transition-colors self-start sm:self-auto"
                        >
                            <i data-lucide="map" class="w-3.5 h-3.5 text-emerald-600"></i>
                            <span>Ubah Titik Peta</span>
                        </button>
                    </div>

                    {{-- Summary Card of Selected Location --}}
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                        <div class="space-y-1">
                            <div class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider">Sekolah Yang Diedit</div>
                            <div class="font-bold text-slate-900 text-sm" x-text="schoolName || '—'"></div>
                            <div class="text-slate-500 flex items-center gap-2 text-[11px]">
                                <span class="inline-flex items-center gap-1 text-emerald-700 font-medium">
                                    <i data-lucide="map-pin" class="w-3 h-3"></i>
                                    <span x-text="latitude && longitude ? `${latitude}, ${longitude}` : 'Belum memilih koordinat peta'"></span>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="province_code" class="block text-xs font-semibold text-slate-700 mb-1">
                                Provinsi <span class="text-rose-500">*</span>
                            </label>
                            <select
                                id="province_code"
                                name="province_code"
                                x-model="selectedProvince"
                                @change="fetchRegencies(selectedProvince)"
                                required
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 text-slate-900 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                            >
                                <option value="">Pilih Provinsi...</option>
                                @foreach($provinces as $prov)
                                    <option value="{{ $prov->code }}">{{ $prov->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="regency_code" class="block text-xs font-semibold text-slate-700 mb-1">
                                Kabupaten / Kota <span class="text-rose-500">*</span>
                                <span x-show="loadingRegencies" class="text-slate-400 italic text-[11px]">(Memuat...)</span>
                            </label>
                            <select
                                id="regency_code"
                                name="regency_code"
                                x-model="selectedRegency"
                                :disabled="!selectedProvince || loadingRegencies"
                                required
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 text-slate-900 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26] disabled:opacity-50"
                            >
                                <option value="">Pilih Kab/Kota...</option>
                                <template x-for="r in regencies" :key="r.code">
                                    <option :value="r.code" x-text="r.name" :selected="r.code === selectedRegency"></option>
                                </template>
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <div class="flex items-center justify-between mb-1">
                                <label for="address" class="block text-xs font-semibold text-slate-700">
                                    Alamat Lengkap
                                </label>
                                <span class="text-[11px] text-emerald-700 font-medium flex items-center gap-1" x-show="address" x-cloak>
                                    <svg class="w-3.5 h-3.5 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                    <span>Rekomendasi otomatis titik peta (dapat disunting manual)</span>
                                </span>
                            </div>
                            <textarea
                                id="address"
                                name="address"
                                rows="3"
                                x-model="address"
                                placeholder="Contoh: Jl. Arief Rahman Hakim No. 35, Kel. Cigadung, Kec. Subang, Kab. Subang, Jawa Barat 41213"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 text-slate-900 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                            ></textarea>
                            <p class="text-[11px] text-slate-400 mt-1">Detail alamat lengkap sekolah yang dicetak pada dokumen resmi. Anda dapat menambahkan detail RT/RW atau nomor gedung jika diperlukan.</p>
                        </div>
                    </div>

                    @php
                        $license = $school->license;
                        $hasActiveTerms = $license && $license->terms->isNotEmpty();
                    @endphp

                    @if(! $hasActiveTerms)
                        {{-- Status Lisensi LMS Belum Aktif --}}
                        <div class="p-3.5 rounded-xl border border-amber-200 bg-amber-50/70 flex items-center justify-between text-xs">
                            <div class="flex items-center gap-2.5">
                                <div class="w-8 h-8 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                                    <i data-lucide="clock" class="w-4 h-4"></i>
                                </div>
                                <div>
                                    <div class="text-[10px] text-amber-700 font-bold uppercase tracking-wider">Status Lisensi LMS: Menunggu BAST</div>
                                    <p class="text-[11px] text-slate-600 mt-0.5">
                                        Lisensi 1 tahun kalender (bundling) otomatis terbit dan aktif saat Berita Acara Serah Terima (BAST) fisik Trainer Kit dicatat.
                                    </p>
                                </div>
                            </div>
                            @if($license)
                                <a
                                    href="{{ route('master.licenses.show', $license) }}"
                                    class="text-[11px] font-semibold text-amber-800 hover:underline inline-flex items-center gap-1 shrink-0 ml-2"
                                >
                                    <span>Kelola Lisensi</span>
                                    <i data-lucide="arrow-right" class="w-3 h-3"></i>
                                </a>
                            @endif
                        </div>
                    @else
                        {{-- Status Lisensi Saat Ini Sudah Aktif --}}
                        <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50 flex items-center justify-between text-xs">
                            <div class="flex items-center gap-2.5">
                                <div class="w-7 h-7 rounded-lg bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0">
                                    <i data-lucide="shield-check" class="w-4 h-4"></i>
                                </div>
                                <div>
                                    <div class="text-[10px] text-slate-400 font-semibold uppercase tracking-wider">Status Lisensi LMS</div>
                                    <div class="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                        <span>Aktif (Nomor: {{ $license->license_number }})</span>
                                    </div>
                                </div>
                            </div>
                            <a
                                href="{{ route('master.licenses.show', $license) }}"
                                class="text-[11px] font-semibold text-[#0c3c26] hover:underline inline-flex items-center gap-1"
                            >
                                <span>Kelola Lisensi</span>
                                <i data-lucide="arrow-right" class="w-3 h-3"></i>
                            </a>
                        </div>
                    @endif

                    <!-- Step 3 Actions -->
                    <div class="border-t border-slate-100 pt-5 flex items-center justify-between">
                        <button
                            type="button"
                            @click="setStep(2)"
                            class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold rounded-xl border border-slate-200 text-slate-700 hover:bg-slate-50 transition-colors"
                        >
                            <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i>
                            <span>Kembali ke Peta</span>
                        </button>

                        <button
                            type="submit"
                            class="inline-flex items-center gap-2 px-6 py-2.5 text-xs font-bold rounded-xl bg-[#0c3c26] text-white hover:bg-[#092d1c] shadow-xs shadow-[#0c3c26]/20 transition-all"
                        >
                            <i data-lucide="check" class="w-4 h-4"></i>
                            <span>Simpan Perubahan</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
