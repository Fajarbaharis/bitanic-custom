@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="{
    registerModalOpen: false,
    settingsModalOpen: false,
    registerTab: 'single',
    batchQuantity: 5,
    batchSaleModalOpen: false,
    batchBastModalOpen: false,
    batchManualRegisterModalOpen: false,
    selectionMode: null,
    selectedUnits: [],
    selectedUnitsData: [],
    activeSchoolId: null,
    activeSchoolName: '',
    defaultModelName: '{{ addslashes($trainerKitConfig['model_name']) }}',
    defaultHardwareRevision: '{{ addslashes($trainerKitConfig['hardware_revision']) }}',
    serialPrefix: '{{ addslashes($trainerKitConfig['serial_prefix']) }}',
    serialDigits: {{ $trainerKitConfig['serial_digits'] }},
    serialNumber: '{{ old('serial_number', $suggestedSerialNumber) }}',
    modelName: '{{ old('model_name', $trainerKitConfig['model_name']) }}',
    hardwareRevision: '{{ old('hardware_revision', $trainerKitConfig['hardware_revision']) }}',
    notes: '',
    toggleUnit(unit) {
        const idx = this.selectedUnits.indexOf(unit.id);
        if (idx > -1) {
            this.selectedUnits.splice(idx, 1);
            this.selectedUnitsData = this.selectedUnitsData.filter(u => u.id !== unit.id);
            if (this.selectedUnits.length === 0) {
                this.selectionMode = null;
                this.activeSchoolId = null;
                this.activeSchoolName = '';
            }
        } else {
            if (unit.status === 'pending_registration') {
                if (this.selectionMode !== null && this.selectionMode !== 'register') {
                    window.notify('warning', 'Batalkan pilihan mode lain terlebih dahulu untuk memilih unit Belum Diregistrasi.');
                    return;
                }
                this.selectionMode = 'register';
                this.selectedUnits.push(unit.id);
                this.selectedUnitsData.push(unit);
            } else if (unit.status === 'registered') {
                if (this.selectionMode !== null && this.selectionMode !== 'sale') {
                    window.notify('warning', 'Anda sedang dalam mode pemilihan lain. Batalkan pilihan terlebih dahulu untuk memilih unit stok pabrik.');
                    return;
                }
                this.selectionMode = 'sale';
                this.selectedUnits.push(unit.id);
                this.selectedUnitsData.push(unit);
            } else if (unit.status === 'sold') {
                if (this.selectionMode !== null && this.selectionMode !== 'bast') {
                    window.notify('warning', 'Anda sedang dalam mode pemilihan lain. Batalkan pilihan terlebih dahulu untuk memilih unit BAST.');
                    return;
                }
                if (this.activeSchoolId !== null && this.activeSchoolId !== unit.school_id) {
                    window.notify('warning', 'BAST Kolektif hanya dapat dilakukan untuk unit dari sekolah yang sama (' + this.activeSchoolName + ').');
                    return;
                }
                this.selectionMode = 'bast';
                this.activeSchoolId = unit.school_id;
                this.activeSchoolName = unit.school_name;
                this.selectedUnits.push(unit.id);
                this.selectedUnitsData.push(unit);
            }
        }
    },
    clearSelection() {
        this.selectedUnits = [];
        this.selectedUnitsData = [];
        this.activeSchoolId = null;
        this.activeSchoolName = '';
        this.selectionMode = null;
    },
    existingSerials: @js($existingSerials ?? []),
    generateSerial() {
        const digits = this.serialDigits || 3;
        const max = Math.pow(10, digits) - 1;
        let candidate = '';
        let found = false;

        for (let i = 0; i < 50; i++) {
            const randNum = Math.floor(1 + Math.random() * max);
            const numStr = String(randNum).padStart(digits, '0');
            candidate = (this.serialPrefix || '') + numStr;

            if (!this.existingSerials.includes(candidate)) {
                found = true;
                break;
            }
        }

        if (found) {
            this.serialNumber = candidate;
        } else {
            // Fallback: jika nomor acak padat, pakai saran urutan sistem
            this.resetSerial();
        }
    },
    resetSerial() {
        this.serialNumber = '{{ $suggestedSerialNumber }}';
    },
    closeModal() {
        this.registerModalOpen = false;
        this.registerTab = 'single';
        this.batchQuantity = 5;
        this.resetSerial();
        this.modelName = this.defaultModelName;
        this.hardwareRevision = this.defaultHardwareRevision;
        this.notes = '';
    },
    qrModalOpen: false,
    qrSerial: '',
    qrModel: '',
    qrRevision: '',
    qrUrl: '',
    qrDataUrl: '',
    openQrModal(serial, model, url, revision = '') {
        this.qrSerial = serial;
        this.qrModel = model;
        this.qrRevision = revision || 'rev2.0';
        this.qrUrl = url;
        this.qrDataUrl = '';
        this.qrModalOpen = true;
        if (window.QRCode) {
            window.QRCode.toDataURL(url, {
                width: 240,
                margin: 1,
                color: { dark: '#0f172a', light: '#ffffff' }
            }).then(dataUrl => { this.qrDataUrl = dataUrl; });
        }
    },
    printQrSticker() {
        window.bitanicPrintQrSticker?.(this.qrSerial, this.qrModel, this.qrDataUrl, null, this.qrRevision);
    },
    downloadQrSticker() {
        window.bitanicDownloadQrStickerPng?.(this.qrSerial, this.qrModel, this.qrDataUrl, null, this.qrRevision);
    }
}">
    <!-- Breadcrumb & Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('kits')],
                ['label' => 'Armada Trainer Kit'],
            ]" />
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
                Inventaris Trainer Kit
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                Kelola serial fisik, kepemilikan sekolah, unit operasional, serah terima (BAST), dan garansi hardware.
            </p>
        </div>

        <!-- Action Buttons -->
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if(($tab ?? '') === 'pending_registration')
                <a
                    href="{{ route('master.trainer-kits.scanner') }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-xl bg-emerald-50 border border-emerald-200 text-[#0c3c26] hover:bg-emerald-100/70 shadow-xs transition-colors"
                    title="Buka aplikasi Web PWA Pemindai QR Registrasi Pabrik"
                >
                    <i data-lucide="scan-line" class="w-4 h-4 text-[#0c3c26]"></i>
                    <span>Bitanic Scanner (PWA)</span>
                </a>
            @endif

            <button
                type="button"
                @click="settingsModalOpen = true"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-xl bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 hover:border-slate-300 shadow-xs transition-colors cursor-pointer"
                title="Atur Format Nomor Seri, Nama Model, dan Revisi Hardware Bawaan"
            >
                <i data-lucide="sliders-horizontal" class="w-4 h-4 text-slate-500"></i>
                <span>Pengaturan Format</span>
            </button>
        </div>
    </div>

    <!-- Operational Filter Tabs -->
    <div class="flex items-center gap-1.5 border-b border-slate-200 overflow-x-auto pb-1">
        <a
            href="{{ route('master.trainer-kits.index', array_merge(request()->except('tab', 'page'), ['tab' => 'pending_registration'])) }}"
            title="Unit baru yang menunggu scan verifikasi stiker QR via Bitanic Scanner"
            class="px-4 py-2 text-xs font-semibold border-b-2 transition-colors whitespace-nowrap
                {{ ($tab ?? '') === 'pending_registration' ? 'border-[#0c3c26] text-[#0c3c26]' : 'border-transparent text-slate-500 hover:text-slate-800' }}"
        >
            Belum Diregistrasi ({{ $pendingRegistrationCount ?? 0 }})
        </a>
        <a
            href="{{ route('master.trainer-kits.index', array_merge(request()->except('tab', 'page'), ['tab' => 'factory_stock'])) }}"
            title="Unit di gudang pusat yang telah lolos scan QR dan siap dijual ke sekolah"
            class="px-4 py-2 text-xs font-semibold border-b-2 transition-colors whitespace-nowrap
                {{ in_array($tab ?? 'pending_registration', ['factory_stock', 'stock'], true) ? 'border-[#0c3c26] text-[#0c3c26]' : 'border-transparent text-slate-500 hover:text-slate-800' }}"
        >
            Stok Pabrik ({{ $registeredStockCount }})
        </a>
        <a
            href="{{ route('master.trainer-kits.index', array_merge(request()->except('tab', 'page'), ['tab' => 'school_owned'])) }}"
            title="Unit yang telah terjual atau dialokasikan ke sekolah mitra"
            class="px-4 py-2 text-xs font-semibold border-b-2 transition-colors whitespace-nowrap
                {{ ($tab ?? '') === 'school_owned' ? 'border-[#0c3c26] text-[#0c3c26]' : 'border-transparent text-slate-500 hover:text-slate-800' }}"
        >
            Milik Sekolah ({{ $schoolOwnedCount }})
        </a>
        <a
            href="{{ route('master.trainer-kits.index', array_merge(request()->except('tab', 'page'), ['tab' => 'maintenance'])) }}"
            title="Unit yang sedang ditarik untuk servis atau perbaikan sensor"
            class="px-4 py-2 text-xs font-semibold border-b-2 transition-colors whitespace-nowrap
                {{ ($tab ?? '') === 'maintenance' ? 'border-[#0c3c26] text-[#0c3c26]' : 'border-transparent text-slate-500 hover:text-slate-800' }}"
        >
            Dalam Perawatan ({{ $lifecycleDistribution['maintenance'] ?? 0 }})
        </a>
        <a
            href="{{ route('master.trainer-kits.index', array_merge(request()->except('tab', 'page'), ['tab' => 'decommissioned'])) }}"
            title="Unit purna-tugas atau rusak permanen yang telah diarsipkan"
            class="px-4 py-2 text-xs font-semibold border-b-2 transition-colors whitespace-nowrap
                {{ ($tab ?? '') === 'decommissioned' ? 'border-[#0c3c26] text-[#0c3c26]' : 'border-transparent text-slate-500 hover:text-slate-800' }}"
        >
            Dipensiunkan ({{ $lifecycleDistribution['decommissioned'] ?? 0 }})
        </a>
    </div>

    <!-- Filter and Search Toolbar -->
    <div class="bg-white border border-slate-200 rounded-xl p-3">
        <form
            id="master-trainer-kits-filter-form"
            method="GET"
            action="{{ route('master.trainer-kits.index') }}"
            data-turbo-frame="trainer_kits_table"
            data-turbo-action="advance"
            x-data="{
                search: '{{ addslashes($search ?? '') }}',
                isSearching: false
            }"
            @turbo:submit-start.window="if ($event.detail?.form?.id === 'master-trainer-kits-filter-form') isSearching = true"
            @turbo:submit-end.window="if ($event.detail?.form?.id === 'master-trainer-kits-filter-form') isSearching = false"
            class="flex flex-col sm:flex-row gap-3"
        >
            <input type="hidden" name="tab" value="{{ $tab }}">

            {{-- Kolom Pencarian Utama --}}
            <div class="relative flex-1">
                <i data-lucide="search" x-show="!isSearching" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <svg x-show="isSearching" x-cloak class="w-4 h-4 text-emerald-600 animate-spin absolute left-3 top-1/2 -translate-y-1/2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <input
                    type="text"
                    name="search"
                    x-model="search"
                    @input.debounce.450ms="$el.form.requestSubmit()"
                    value="{{ $search }}"
                    placeholder="Cari nomor serial, model, nama sekolah, nomor BAST..."
                    class="w-full pl-9 pr-8 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                >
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

            @php
                $isFactoryStock = in_array($tab ?? 'pending_registration', ['factory_stock', 'stock'], true);
                $isPendingTab = ($tab ?? '') === 'pending_registration';
                $isPreSaleTab = $isFactoryStock || $isPendingTab;
            @endphp

            @if($isPendingTab)
                <button
                    type="button"
                    @click="registerModalOpen = true"
                    class="inline-flex items-center justify-center gap-2 px-4 py-2 text-xs font-semibold rounded-lg bg-[#0c3c26] text-white hover:bg-[#092d1c] shadow-xs shadow-[#0c3c26]/20 transition-colors cursor-pointer shrink-0"
                >
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    <span>Daftarkan Unit</span>
                </button>
            @endif

            @unless($isPreSaleTab)
                {{-- Filter Sekolah Pemilik --}}
                <div class="sm:w-52">
                    <select
                        name="school_id"
                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26] cursor-pointer"
                        onchange="this.form.requestSubmit()"
                    >
                        <option value="">Semua Sekolah Pemilik</option>
                        @foreach($schools as $school)
                            <option value="{{ $school->id }}" {{ (string)$schoolId === (string)$school->id ? 'selected' : '' }}>
                                {{ $school->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Filter Status Garansi --}}
                <div class="sm:w-48">
                    <select
                        name="warranty_status"
                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26] cursor-pointer"
                        onchange="this.form.requestSubmit()"
                    >
                        <option value="">Semua Status Garansi</option>
                        <option value="active" {{ $warrantyStatus === 'active' ? 'selected' : '' }}>Garansi Aktif</option>
                        <option value="expired" {{ $warrantyStatus === 'expired' ? 'selected' : '' }}>Garansi Kedaluwarsa</option>
                        <option value="not_recorded" {{ $warrantyStatus === 'not_recorded' ? 'selected' : '' }}>Garansi Belum Dicatat</option>
                    </select>
                </div>
            @endunless
        </form>
    </div>

    <!-- Batch Action Floating Bar: Registrasi Kolektif, Penjualan Kolektif, ATAU BAST Kolektif -->
    <div
        x-show="selectedUnits.length > 0"
        x-cloak
        x-transition
        :class="selectionMode === 'register' ? 'bg-emerald-50 border-emerald-200 text-emerald-950' : (selectionMode === 'sale' ? 'bg-blue-50 border-blue-200 text-blue-900' : 'bg-amber-50 border-amber-200 text-amber-900')"
        class="p-3.5 rounded-2xl border flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-xs"
    >
        <div class="flex items-center gap-2.5">
            <div
                :class="selectionMode === 'register' ? 'bg-emerald-500/20 text-emerald-800' : (selectionMode === 'sale' ? 'bg-blue-500/20 text-blue-800' : 'bg-amber-500/20 text-amber-800')"
                class="w-8 h-8 rounded-xl flex items-center justify-center font-bold text-xs font-mono shrink-0"
            >
                <span x-text="selectedUnits.length"></span>
            </div>
            <div>
                <template x-if="selectionMode === 'register'">
                    <div>
                        <div class="font-bold text-xs text-slate-900">
                            <span x-text="selectedUnits.length"></span> Unit Belum Diregistrasi Terpilih
                        </div>
                        <div class="text-[11px] text-emerald-800">
                            Siap diregistrasikan secara manual ke Stok Pabrik (tanpa scan kamera)
                        </div>
                    </div>
                </template>
                <template x-if="selectionMode === 'sale'">
                    <div>
                        <div class="font-bold text-xs text-slate-900">
                            <span x-text="selectedUnits.length"></span> Unit Stok Pabrik Terpilih untuk Penjualan Kolektif
                        </div>
                        <div class="text-[11px] text-blue-800">
                            Siap dialokasikan ke sekolah pembeli dalam 1 nomor PO bersama
                        </div>
                    </div>
                </template>
                <template x-if="selectionMode === 'bast'">
                    <div>
                        <div class="font-bold text-xs text-slate-900">
                            <span x-text="selectedUnits.length"></span> Unit Terpilih untuk BAST Kolektif
                        </div>
                        <div class="text-[11px] text-amber-800">
                            Sekolah: <strong x-text="activeSchoolName"></strong>
                        </div>
                    </div>
                </template>
            </div>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <button
                type="button"
                @click="clearSelection()"
                :class="selectionMode === 'register' ? 'border-emerald-300 hover:bg-emerald-100/50' : (selectionMode === 'sale' ? 'border-blue-300 hover:bg-blue-100/50' : 'border-amber-300 hover:bg-amber-100/50')"
                class="px-3 py-1.5 text-xs font-semibold rounded-xl border bg-white text-slate-700 transition-colors cursor-pointer"
            >
                Batalkan Pilihan
            </button>
            <template x-if="selectionMode === 'register'">
                <button
                    type="button"
                    @click="batchManualRegisterModalOpen = true"
                    class="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold rounded-xl bg-[#0c3c26] text-white hover:bg-[#092d1c] shadow-xs transition-colors cursor-pointer"
                >
                    <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                    <span>Registrasikan Kolektif (<span x-text="selectedUnits.length"></span> Unit)</span>
                </button>
            </template>
            <template x-if="selectionMode === 'sale'">
                <button
                    type="button"
                    @click="batchSaleModalOpen = true"
                    class="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold rounded-xl bg-blue-600 text-white hover:bg-blue-700 shadow-xs transition-colors cursor-pointer"
                >
                    <i data-lucide="shopping-bag" class="w-4 h-4"></i>
                    <span>Catat Penjualan Kolektif (<span x-text="selectedUnits.length"></span> Unit)</span>
                </button>
            </template>
            <template x-if="selectionMode === 'bast'">
                <button
                    type="button"
                    @click="batchBastModalOpen = true"
                    class="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold rounded-xl bg-amber-600 text-white hover:bg-amber-700 shadow-xs transition-colors cursor-pointer"
                >
                    <i data-lucide="layers" class="w-4 h-4"></i>
                    <span>Catat BAST Kolektif (<span x-text="selectedUnits.length"></span> Unit)</span>
                </button>
            </template>
        </div>
    </div>

    <!-- Inventory Table -->
    <turbo-frame id="trainer_kits_table" target="_top">
    <div class="bg-white border border-slate-200/90 rounded-2xl overflow-hidden shadow-xs">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold uppercase tracking-wider text-[10px]">
                    <tr>
                        <th class="py-3 px-3 w-10 text-center"></th>
                        <th class="py-3 px-4">Nomor Seri</th>
                        @if($isPreSaleTab)
                            <th class="py-3 px-4">{{ $isPendingTab ? 'Revisi & Pembuatan' : 'Revisi & Pendaftaran' }}</th>
                        @else
                            <th class="py-3 px-4">Sekolah Pemilik</th>
                        @endif
                        <th class="py-3 px-4 text-center">Status Operasional</th>
                        @unless($isPreSaleTab)
                            <th class="py-3 px-4">Serah Terima / BAST</th>
                            <th class="py-3 px-4 text-center">Status Garansi</th>
                        @endunless
                        <th class="py-3 px-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($inventories as $item)
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <!-- Checkbox for Batch Sale OR Batch BAST selection -->
                            <td class="py-3 px-3 text-center whitespace-nowrap">
                                @if($item->status === 'pending_registration')
                                    <input
                                        type="checkbox"
                                        :checked="selectedUnits.includes({{ $item->id }})"
                                        @click.stop="toggleUnit({
                                            id: {{ $item->id }},
                                            serial: '{{ $item->serial_number }}',
                                            model: '{{ $item->model_name }}',
                                            status: 'pending_registration'
                                        })"
                                        :disabled="selectionMode !== null && selectionMode !== 'register'"
                                        class="rounded border-slate-300 text-[#0c3c26] focus:ring-[#0c3c26] cursor-pointer disabled:opacity-30 disabled:cursor-not-allowed"
                                        title="Pilih unit untuk Registrasi Manual Kolektif"
                                    >
                                @elseif($item->status === 'registered')
                                    <input
                                        type="checkbox"
                                        :checked="selectedUnits.includes({{ $item->id }})"
                                        @click.stop="toggleUnit({
                                            id: {{ $item->id }},
                                            serial: '{{ $item->serial_number }}',
                                            model: '{{ $item->model_name }}',
                                            status: 'registered'
                                        })"
                                        :disabled="selectionMode !== null && selectionMode !== 'sale'"
                                        class="rounded border-slate-300 text-blue-600 focus:ring-blue-500 cursor-pointer disabled:opacity-30 disabled:cursor-not-allowed"
                                        title="Pilih unit stok pabrik untuk Penjualan Kolektif"
                                    >
                                @elseif($item->status === 'sold' && !$item->handover_date && $item->school_id)
                                    <input
                                        type="checkbox"
                                        :checked="selectedUnits.includes({{ $item->id }})"
                                        @click.stop="toggleUnit({
                                            id: {{ $item->id }},
                                            serial: '{{ $item->serial_number }}',
                                            model: '{{ $item->model_name }}',
                                            status: 'sold',
                                            school_id: {{ $item->school_id }},
                                            school_name: '{{ addslashes($item->school->name ?? '') }}'
                                        })"
                                        :disabled="(selectionMode !== null && selectionMode !== 'bast') || (activeSchoolId !== null && activeSchoolId !== {{ $item->school_id }})"
                                        class="rounded border-slate-300 text-amber-600 focus:ring-amber-500 cursor-pointer disabled:opacity-30 disabled:cursor-not-allowed"
                                        title="{{ $item->school ? 'Pilih unit untuk BAST Kolektif ' . $item->school->name : '' }}"
                                    >
                                @else
                                    <span class="text-slate-300 text-[10px]">—</span>
                                @endif
                            </td>

                            <!-- Nomor Seri -->
                            <td class="py-3 px-4 whitespace-nowrap">
                                <a href="{{ route('master.trainer-kits.show', $item) }}" class="font-mono font-bold text-slate-900 hover:text-[#0c3c26] text-xs">
                                    {{ $item->serial_number }}
                                </a>
                                <div class="text-[11px] text-slate-500 font-medium mt-0.5">
                                    {{ $item->model_name }}
                                </div>
                            </td>

                            @if($isPreSaleTab)
                                <!-- Revisi & Pendaftaran (Stok Pabrik / Belum Diregistrasi) -->
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div class="font-mono text-xs font-semibold text-slate-800">{{ $item->hardware_revision ?? 'rev1.0' }}</div>
                                    <div class="text-[11px] {{ $item->status === 'pending_registration' ? 'text-amber-700 font-medium' : 'text-slate-400 font-tabular' }} mt-0.5">
                                        @if($item->status === 'pending_registration')
                                            Menunggu Scan QR · {{ $item->created_at?->format('d/m/Y') }}
                                        @else
                                            {{ $item->registered_at?->format('d/m/Y, H:i') ?? '—' }}
                                        @endif
                                    </div>
                                </td>
                            @else
                                <!-- Sekolah Pemilik -->
                                <td class="py-3 px-4 {{ ! $item->school ? 'text-center' : '' }}">
                                    @if($item->school)
                                        <div class="font-semibold text-slate-900 text-left">{{ $item->school->name }}</div>
                                        @if($item->latestSaleRecord)
                                            <div class="text-[11px] text-slate-400 text-left">
                                                PO: {{ $item->latestSaleRecord->sale_reference }}
                                            </div>
                                        @endif
                                    @else
                                        <span class="text-slate-400 font-mono text-xs inline-block text-center">—</span>
                                    @endif
                                </td>
                            @endif

                            <!-- Status Operasional (Lifecycle) -->
                            <td class="py-3 px-4 whitespace-nowrap text-center">
                                @php
                                    $statusClasses = [
                                        'pending_registration' => 'bg-amber-50 text-amber-800 border-amber-200',
                                        'registered' => 'bg-slate-100 text-slate-700 border-slate-200',
                                        'sold' => 'bg-blue-50 text-blue-700 border-blue-200',
                                        'assigned' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                        'activated' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                                        'maintenance' => 'bg-amber-50 text-amber-700 border-amber-200',
                                        'decommissioned' => 'bg-rose-50 text-rose-700 border-rose-200',
                                    ];
                                    $statusLabels = [
                                        'pending_registration' => 'Belum Diregistrasi',
                                        'registered' => 'Stok Pabrik',
                                        'sold' => 'Terjual',
                                        'assigned' => 'Terhubung Unit Aktif',
                                        'activated' => 'Aktif Operasional',
                                        'maintenance' => 'Perawatan',
                                        'decommissioned' => 'Dipensiunkan',
                                    ];
                                @endphp
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ $statusClasses[$item->status] ?? 'bg-slate-100 text-slate-700 border-slate-200' }}">
                                    @if($item->status === 'activated')
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    @endif
                                    {{ $statusLabels[$item->status] ?? ucfirst($item->status) }}
                                </span>
                            </td>

                            @unless($isPreSaleTab)
                                <!-- Serah Terima / BAST -->
                                <td class="py-3 px-4 whitespace-nowrap">
                                    @if($item->handover_date && $item->handover)
                                        <div class="font-mono font-medium text-slate-800 text-[11px]">
                                            {{ $item->handover->bast_number }}
                                        </div>
                                        <div class="text-[10px] text-slate-400 font-tabular">
                                            {{ $item->handover_date->format('d/m/Y') }}
                                        </div>
                                    @elseif($item->handover_date)
                                        <div class="text-[11px] text-slate-700 font-tabular">
                                            {{ $item->handover_date->format('d/m/Y') }}
                                        </div>
                                    @elseif($item->status === 'registered')
                                        <span class="text-slate-300 text-[11px]" title="Unit stok gudang, belum dilakukan transaksi penjualan">—</span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                            Menunggu BAST
                                        </span>
                                    @endif
                                </td>

                                <!-- Status Garansi Hardware -->
                                <td class="py-3 px-4 whitespace-nowrap text-center">
                                    @if($item->status === 'registered')
                                        <span class="text-slate-300 text-[11px]" title="Menunggu penjualan & serah terima fisik (BAST)">—</span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ $item->warranty_status_badge_class }}">
                                            {{ $item->warranty_status_label }}
                                        </span>
                                        @if($item->warranty_expiration_date)
                                            <div class="text-[10px] text-slate-400 font-tabular mt-0.5">
                                                Hingga {{ $item->warranty_expiration_date->format('d/m/Y') }}
                                            </div>
                                        @endif
                                    @endif
                                </td>
                            @endunless

                            <!-- Aksi -->
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click.stop="openQrModal(@js($item->serial_number), @js($item->model_name), @js(rtrim((string) config('app.url'), '/').route('kit.spec', ['serial' => $item->serial_number], false)), @js($item->hardware_revision ?? 'rev2.0'))"
                                        class="inline-flex items-center justify-center p-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 transition-colors cursor-pointer"
                                        title="Lihat & Cetak QR Code"
                                        aria-label="Lihat QR Code {{ $item->serial_number }}"
                                    >
                                        <i data-lucide="qr-code" class="w-4 h-4"></i>
                                    </button>
                                    <a
                                        href="{{ route('master.trainer-kits.show', $item) }}"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs transition-colors"
                                    >
                                        <span>Kelola Unit</span>
                                        <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-400">
                                <div class="flex flex-col items-center justify-center">
                                    <i data-lucide="cpu" class="w-8 h-8 text-slate-300 mb-2"></i>
                                    <p class="text-sm font-medium text-slate-700">Tidak ada unit trainer kit yang cocok</p>
                                    <p class="text-xs text-slate-400 mt-0.5">Coba ubah filter atau daftarkan nomor seri fisik baru.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-table-pagination :paginator="$inventories" />
    </div>
    </turbo-frame>

    <!-- Modal Registrasi Unit Fisik Baru -->
    <div
        x-show="registerModalOpen"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto"
        role="dialog"
        aria-modal="true"
    >
        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity"></div>

        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl border border-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <i data-lucide="cpu" class="w-5 h-5 text-[#0c3c26]"></i>
                        <h3 class="text-sm font-bold text-slate-900">Daftarkan Nomor Seri Unit Baru</h3>
                    </div>
                    <button type="button" @click="closeModal()" class="text-slate-400 hover:text-slate-600">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                <!-- Tab Selector: Satu Unit vs Batch -->
                <div class="flex items-center p-1 bg-slate-100 rounded-xl text-xs font-semibold">
                    <button
                        type="button"
                        @click="registerTab = 'single'"
                        :class="registerTab === 'single' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-700'"
                        class="flex-1 py-1.5 px-3 rounded-lg text-center transition-all cursor-pointer"
                    >
                        Satu Unit
                    </button>
                    <button
                        type="button"
                        @click="registerTab = 'batch'"
                        :class="registerTab === 'batch' ? 'bg-white text-[#0c3c26] shadow-xs' : 'text-slate-500 hover:text-slate-700'"
                        class="flex-1 py-1.5 px-3 rounded-lg text-center transition-all cursor-pointer flex items-center justify-center gap-1.5"
                    >
                        <i data-lucide="layers" class="w-3.5 h-3.5"></i>
                        <span>Banyak Unit (Batch)</span>
                    </button>
                </div>

                <!-- Form 1: Registrasi Satu Unit Fisik -->
                <form
                    x-show="registerTab === 'single'"
                    method="POST"
                    action="{{ route('master.trainer-kits.store') }}"
                    class="space-y-3.5"
                >
                    @csrf

                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-semibold text-slate-700">
                                Nomor Seri (Serial Number) <span class="text-rose-500">*</span>
                            </label>
                            <div class="flex items-center gap-2">
                                <span class="text-[10px] px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 font-medium border border-emerald-200">
                                    Otomatis
                                </span>
                                <button
                                    type="button"
                                    @click="generateSerial()"
                                    class="text-[11px] text-[#0c3c26] hover:text-[#092d1c] font-medium flex items-center gap-1 hover:underline cursor-pointer"
                                    title="Generate nomor acak baru"
                                >
                                    <i data-lucide="refresh-cw" class="w-3 h-3"></i>
                                    <span>Acak Nomor</span>
                                </button>
                                <button
                                    type="button"
                                    @click="resetSerial()"
                                    class="text-[11px] text-slate-500 hover:text-slate-700 font-medium flex items-center gap-1 hover:underline cursor-pointer"
                                    title="Kembalikan ke nomor urut sistem"
                                >
                                    <span>Reset Urutan</span>
                                </button>
                            </div>
                        </div>
                        <input
                            type="text"
                            name="serial_number"
                            x-model="serialNumber"
                            required
                            placeholder="Contoh: {{ $suggestedSerialNumber }}"
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                        >
                        <p class="text-[11px] text-slate-400 mt-1">Nomor seri unik per 1 unit fisik trainer kit. Terisi otomatis sesuai urutan sistem atau dapat diubah manual.</p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Model</label>
                            <input
                                type="text"
                                name="model_name"
                                x-model="modelName"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                            >
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Revisi Hardware</label>
                            <input
                                type="text"
                                name="hardware_revision"
                                x-model="hardwareRevision"
                                placeholder="rev1.0 / rev2.0"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                            >
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Tambahan (Opsional)</label>
                        <textarea
                            name="notes"
                            x-model="notes"
                            rows="2"
                            placeholder="Catatan inspeksi QC pabrik atau perakitan..."
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl p-3 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="closeModal()"
                            class="px-3.5 py-2 text-xs font-medium text-slate-600 hover:text-slate-800 rounded-xl border border-slate-200 hover:bg-slate-50 transition-colors"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="px-4 py-2 text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#092d1c] rounded-xl shadow-xs transition-colors cursor-pointer"
                        >
                            Simpan ke Inventaris
                        </button>
                    </div>
                </form>

                <!-- Form 2: Registrasi Massal (Batch) -->
                <form
                    x-show="registerTab === 'batch'"
                    method="POST"
                    action="{{ route('master.trainer-kits.batch-register') }}"
                    class="space-y-3.5"
                >
                    @csrf

                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-xs font-semibold text-slate-700">
                                Jumlah Unit Yang Didaftarkan <span class="text-rose-500">*</span>
                            </label>
                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 font-medium border border-emerald-200">
                                1 s/d 50 Unit
                            </span>
                        </div>
                        <input
                            type="number"
                            name="quantity"
                            x-model.number="batchQuantity"
                            min="1"
                            max="50"
                            required
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono font-bold focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                        >
                        <div class="mt-2 p-2.5 rounded-xl bg-emerald-50/80 border border-emerald-200 text-[11px] text-emerald-900 space-y-1">
                            <div class="flex items-center gap-1.5 font-bold text-emerald-950">
                                <i data-lucide="sparkles" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                                <span>Penomoran Seri Berurutan Otomatis</span>
                            </div>
                            <p class="leading-relaxed">
                                Sistem akan otomatis meng-generate <strong x-text="batchQuantity || 1"></strong> nomor seri urut berurutan dimulai dari <span class="font-mono font-bold">{{ $suggestedSerialNumber }}</span>.
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Model</label>
                            <input
                                type="text"
                                name="model_name"
                                x-model="modelName"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                            >
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Revisi Hardware</label>
                            <input
                                type="text"
                                name="hardware_revision"
                                x-model="hardwareRevision"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                            >
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Batch (Opsional)</label>
                        <textarea
                            name="notes"
                            x-model="notes"
                            rows="2"
                            placeholder="Catatan inspeksi QC perakitan massal..."
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl p-3 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="closeModal()"
                            class="px-3.5 py-2 text-xs font-medium text-slate-600 hover:text-slate-800 rounded-xl border border-slate-200 hover:bg-slate-50 transition-colors"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="px-4 py-2 text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#092d1c] rounded-xl shadow-xs transition-colors cursor-pointer flex items-center gap-1.5"
                        >
                            <i data-lucide="layers" class="w-3.5 h-3.5"></i>
                            <span>Daftarkan <span x-text="batchQuantity || 1"></span> Unit ke Stok Pabrik</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Pengaturan Format & Desain Stiker QR (2 Tab) -->
    <div
        x-show="settingsModalOpen"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto"
        role="dialog"
        aria-modal="true"
        x-data="{
            settingsTab: 'numbering',
            cfgModel: @js($trainerKitConfig['model_name']),
            cfgRevision: @js($trainerKitConfig['hardware_revision']),
            cfgPrefix: @js($trainerKitConfig['serial_prefix']),
            cfgDigits: {{ $trainerKitConfig['serial_digits'] }},
            stkLayout: @js($trainerKitConfig['sticker_layout']),
            stkColor: @js($trainerKitConfig['sticker_accent_color']),
            stkTitle: @js($trainerKitConfig['sticker_header_title']),
            stkBadge: @js($trainerKitConfig['sticker_header_badge']),
            stkShowSpecs: {{ $trainerKitConfig['sticker_show_specs'] ? 'true' : 'false' }},
            stkSensor: @js($trainerKitConfig['sticker_spec_sensor']),
            stkComm: @js($trainerKitConfig['sticker_spec_comm']),
            stkActuator: @js($trainerKitConfig['sticker_spec_actuator']),
            stkPower: @js($trainerKitConfig['sticker_spec_power']),
            stkFooter: @js($trainerKitConfig['sticker_footer_text']),
            stkSize: @js($trainerKitConfig['sticker_size']),
            sampleQrUrl: '',
            init() {
                const renderSample = () => {
                    if (window.QRCode) {
                        window.QRCode.toDataURL('https://bitanic.id/unit/DEMO', {
                            width: 180,
                            margin: 1,
                            color: { dark: '#0f172a', light: '#ffffff' }
                        }).then(u => { this.sampleQrUrl = u; });
                    } else {
                        setTimeout(renderSample, 100);
                    }
                };
                renderSample();
            },
            get sampleSerial() {
                const num = '1'.padStart(this.cfgDigits, '0');
                return (this.cfgPrefix || '') + num;
            },
            get stickerPreviewWidth() {
                if (this.stkLayout === 'compact') {
                    return { '70x45': '210px', '85x54': '235px', '100x60': '265px' }[this.stkSize] || '235px';
                }
                return { '70x45': '310px', '85x54': '345px', '100x60': '380px' }[this.stkSize] || '345px';
            }
        }"
    >
        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity"></div>

        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative bg-white rounded-2xl w-full p-6 shadow-xl border border-slate-200 space-y-4 transition-all" :class="settingsTab === 'sticker' ? 'max-w-4xl' : 'max-w-lg'">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <i data-lucide="sliders-horizontal" class="w-5 h-5 text-[#0c3c26]"></i>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Pengaturan Format &amp; Stiker QR</h3>
                            <p class="text-[11px] text-slate-500">Atur standar penomoran seri bawaan dan template stiker QR berwarna.</p>
                        </div>
                    </div>
                    <button type="button" @click="settingsModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                <!-- 2-Tab Switcher -->
                <div class="flex items-center p-1 bg-slate-100 rounded-xl text-xs font-semibold">
                    <button
                        type="button"
                        @click="settingsTab = 'numbering'"
                        :class="settingsTab === 'numbering' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-700'"
                        class="flex-1 py-2 px-3 rounded-lg text-center transition-all cursor-pointer flex items-center justify-center gap-1.5"
                    >
                        <i data-lucide="hash" class="w-3.5 h-3.5"></i>
                        <span>Format Penomoran &amp; Model</span>
                    </button>
                    <button
                        type="button"
                        @click="settingsTab = 'sticker'"
                        :class="settingsTab === 'sticker' ? 'bg-white text-[#0c3c26] shadow-xs' : 'text-slate-500 hover:text-slate-700'"
                        class="flex-1 py-2 px-3 rounded-lg text-center transition-all cursor-pointer flex items-center justify-center gap-1.5"
                    >
                        <i data-lucide="qr-code" class="w-3.5 h-3.5"></i>
                        <span>Desain Stiker QR</span>
                    </button>
                </div>

                <form method="POST" action="{{ route('master.trainer-kits.settings.update') }}" class="space-y-4">
                    <input type="hidden" name="return_tab" value="{{ $tab ?? '' }}">
                    @csrf

                    <!-- TAB 1: Format Penomoran & Model -->
                    <div x-show="settingsTab === 'numbering'" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                Nama Model Bawaan <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                name="model_name"
                                x-model="cfgModel"
                                required
                                placeholder="Contoh: Bitanic Trainer Kit V2"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                            >
                            <p class="text-[11px] text-slate-400 mt-1">Otomatis mengisi kolom 'Nama Model' saat mendaftarkan unit baru.</p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                Revisi Hardware Bawaan <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                name="hardware_revision"
                                x-model="cfgRevision"
                                required
                                placeholder="Contoh: rev2.0"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                            >
                            <p class="text-[11px] text-slate-400 mt-1">Otomatis mengisi kolom 'Revisi Hardware' saat pendaftaran.</p>
                        </div>

                        <div class="grid grid-cols-3 gap-3">
                            <div class="col-span-2">
                                <label class="block text-xs font-semibold text-slate-700 mb-1">
                                    Awalan (Prefix) Nomor Seri <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    name="serial_prefix"
                                    x-model="cfgPrefix"
                                    required
                                    placeholder="Contoh: Bitanic Trainer Kit V2 - "
                                    class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                                >
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">
                                    Digit Angka
                                </label>
                                <select
                                    name="serial_digits"
                                    x-model.number="cfgDigits"
                                    class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                                >
                                    <option value="2">2 (01)</option>
                                    <option value="3">3 (001)</option>
                                    <option value="4">4 (0001)</option>
                                    <option value="5">5 (00001)</option>
                                    <option value="6">6 (000001)</option>
                                </select>
                            </div>
                        </div>

                        <!-- Live Preview Box -->
                        <div class="p-3 bg-emerald-50/70 border border-emerald-200/80 rounded-xl text-xs space-y-1">
                            <div class="flex items-center gap-1.5 font-bold text-emerald-950">
                                <i data-lucide="eye" class="w-3.5 h-3.5 text-emerald-600"></i>
                                <span>Pratinjau Format Penomoran Baru:</span>
                            </div>
                            <div class="font-mono font-bold text-emerald-800 bg-white/80 px-2.5 py-1.5 rounded-lg border border-emerald-200 inline-block text-xs" x-text="sampleSerial"></div>
                        </div>
                    </div>

                    <!-- TAB 2: Desain Stiker QR Berwarna & Spesifikasi -->
                    <div x-show="settingsTab === 'sticker'" x-cloak class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                        <!-- Controls -->
                        <div class="lg:col-span-5 space-y-3">
                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">Layout Stiker</label>
                                    <select
                                        name="sticker_layout"
                                        x-model="stkLayout"
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-2 text-slate-800"
                                    >
                                        <option value="landscape">Landscape (2 Kolom + Spec)</option>
                                        <option value="compact">Compact Badge (Vertikal)</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">Ukuran Cetak</label>
                                    <select
                                        name="sticker_size"
                                        x-model="stkSize"
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-2 text-slate-800 font-mono"
                                    >
                                        <option value="70x45">70 × 45 mm</option>
                                        <option value="85x54">85 × 54 mm (ID)</option>
                                        <option value="100x60">100 × 60 mm</option>
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 mb-1">Warna Tema Stiker</label>
                                <div class="flex items-center gap-2">
                                    @foreach([
                                        ['#0c3c26', 'Leaf Green'],
                                        ['#047857', 'Emerald'],
                                        ['#0f172a', 'Slate Dark'],
                                        ['#b45309', 'Amber'],
                                    ] as [$hex, $label])
                                        <button
                                            type="button"
                                            @click="stkColor = '{{ $hex }}'"
                                            title="{{ $label }}"
                                            class="w-6 h-6 rounded-lg border-2 transition-transform cursor-pointer"
                                            :class="stkColor.toLowerCase() === '{{ $hex }}' ? 'border-slate-900 scale-110' : 'border-white shadow-xs'"
                                            style="background-color: {{ $hex }};"
                                        ></button>
                                    @endforeach
                                    <input
                                        type="color"
                                        name="sticker_accent_color"
                                        x-model="stkColor"
                                        class="h-7 w-10 rounded border border-slate-200 bg-white cursor-pointer p-0.5"
                                    >
                                    <span class="font-mono text-[11px] text-slate-500 uppercase" x-text="stkColor"></span>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">Judul Header</label>
                                    <input type="text" name="sticker_header_title" x-model="stkTitle" maxlength="60" class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 text-slate-800">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-700 mb-1">Badge Header</label>
                                    <input type="text" name="sticker_header_badge" x-model="stkBadge" maxlength="40" class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 text-slate-800">
                                </div>
                            </div>

                            <div class="pt-1">
                                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                                    <input type="hidden" name="sticker_show_specs" :value="stkShowSpecs ? '1' : '0'">
                                    <input type="checkbox" x-model="stkShowSpecs" class="rounded border-slate-300 text-[#0c3c26] focus:ring-[#0c3c26]">
                                    <span>Tampilkan Spesifikasi Teknis di Stiker</span>
                                </label>
                            </div>

                            <div x-show="stkShowSpecs" class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-[10px] font-medium text-slate-500 mb-0.5">Sensor</label>
                                    <input type="text" name="sticker_spec_sensor" x-model="stkSensor" maxlength="60" class="w-full text-[11px] bg-slate-50 border border-slate-200 rounded-lg px-2 py-1 text-slate-800">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-medium text-slate-500 mb-0.5">Komunikasi</label>
                                    <input type="text" name="sticker_spec_comm" x-model="stkComm" maxlength="60" class="w-full text-[11px] bg-slate-50 border border-slate-200 rounded-lg px-2 py-1 text-slate-800">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-medium text-slate-500 mb-0.5">Aktuator</label>
                                    <input type="text" name="sticker_spec_actuator" x-model="stkActuator" maxlength="60" class="w-full text-[11px] bg-slate-50 border border-slate-200 rounded-lg px-2 py-1 text-slate-800">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-medium text-slate-500 mb-0.5">Daya</label>
                                    <input type="text" name="sticker_spec_power" x-model="stkPower" maxlength="60" class="w-full text-[11px] bg-slate-50 border border-slate-200 rounded-lg px-2 py-1 text-slate-800">
                                </div>
                            </div>

                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 mb-1">Teks Footer</label>
                                <input type="text" name="sticker_footer_text" x-model="stkFooter" maxlength="80" class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 text-slate-800">
                            </div>
                        </div>

                        <!-- Live Interactive Sticker Preview -->
                        <div class="lg:col-span-7 bg-slate-100 border border-slate-200 rounded-2xl p-5 flex flex-col justify-between space-y-4">
                            <div class="flex items-center justify-between text-[11px] text-slate-500 font-semibold">
                                <span>Pratinjau Stiker Real-Time</span>
                                <span class="font-mono" x-text="stkSize + ' mm'"></span>
                            </div>

                            <div class="my-auto flex items-center justify-center py-2">
                                <!-- Landscape Preview -->
                                <template x-if="stkLayout === 'landscape'">
                                    <div
                                        class="w-full bg-white rounded-xl overflow-hidden shadow-sm border-2 transition-all duration-200"
                                        :style="{ borderColor: stkColor, maxWidth: stickerPreviewWidth }"
                                    >
                                        <div class="px-3 py-1.5 text-white flex items-center justify-between gap-2" :style="{ backgroundColor: stkColor }">
                                            <span class="text-[10px] font-extrabold tracking-wider uppercase truncate" x-text="stkTitle || 'BITANIC TRAINER KIT'"></span>
                                            <span x-show="stkBadge" class="text-[8.5px] font-bold px-1.5 py-0.5 rounded-full bg-white/20 whitespace-nowrap" x-text="stkBadge"></span>
                                        </div>
                                        <div class="p-3 flex items-center gap-3">
                                            <div class="p-1.5 bg-white border border-slate-200 rounded-lg shrink-0">
                                                <img
                                                    x-show="sampleQrUrl"
                                                    :src="sampleQrUrl"
                                                    alt="Sample QR"
                                                    class="object-contain transition-all duration-200"
                                                    :class="stkSize === '70x45' ? 'w-20 h-20' : (stkSize === '100x60' ? 'w-28 h-28' : 'w-24 h-24')"
                                                >
                                            </div>
                                            <div class="min-w-0 flex-1">
                                                <div class="font-mono text-[11px] font-extrabold text-slate-900 break-all leading-tight" x-text="sampleSerial"></div>
                                                <div class="text-[9.5px] font-semibold text-slate-500 mt-0.5 truncate">
                                                    <span x-text="cfgModel"></span> · <span class="font-mono" x-text="cfgRevision"></span>
                                                </div>
                                                <div x-show="stkShowSpecs" class="mt-1.5 pt-1.5 border-t border-slate-200 space-y-0.5 text-[9.5px]">
                                                    <div x-show="stkSensor" class="flex justify-between gap-2"><span class="text-slate-400 shrink-0">Sensor</span><span class="font-semibold text-slate-800 truncate text-right" x-text="stkSensor"></span></div>
                                                    <div x-show="stkComm" class="flex justify-between gap-2"><span class="text-slate-400 shrink-0">Komunikasi</span><span class="font-semibold text-slate-800 truncate text-right" x-text="stkComm"></span></div>
                                                    <div x-show="stkActuator" class="flex justify-between gap-2"><span class="text-slate-400 shrink-0">Aktuator</span><span class="font-semibold text-slate-800 truncate text-right" x-text="stkActuator"></span></div>
                                                    <div x-show="stkPower" class="flex justify-between gap-2"><span class="text-slate-400 shrink-0">Daya</span><span class="font-semibold text-slate-800 truncate text-right" x-text="stkPower"></span></div>
                                                </div>
                                            </div>
                                        </div>
                                        <div x-show="stkFooter" class="px-3 py-1 bg-slate-50 border-t border-slate-200 text-center text-[9px] font-bold truncate" :style="{ color: stkColor }" x-text="stkFooter"></div>
                                    </div>
                                </template>

                                <!-- Compact Preview -->
                                <template x-if="stkLayout === 'compact'">
                                    <div
                                        class="w-full bg-white rounded-xl overflow-hidden shadow-sm border-2 transition-all duration-200"
                                        :style="{ borderColor: stkColor, maxWidth: stickerPreviewWidth }"
                                    >
                                        <div class="px-3 py-1.5 text-white flex items-center justify-between gap-2" :style="{ backgroundColor: stkColor }">
                                            <span class="text-[9.5px] font-extrabold tracking-wider uppercase truncate" x-text="stkTitle || 'BITANIC TRAINER KIT'"></span>
                                            <span x-show="stkBadge" class="text-[8px] font-bold px-1.5 py-0.5 rounded-full bg-white/20 whitespace-nowrap" x-text="stkBadge"></span>
                                        </div>
                                        <div class="p-3.5 flex flex-col items-center text-center">
                                            <div class="p-1.5 bg-white border border-slate-200 rounded-lg mb-2">
                                                <img
                                                    x-show="sampleQrUrl"
                                                    :src="sampleQrUrl"
                                                    alt="Sample QR"
                                                    class="object-contain transition-all duration-200"
                                                    :class="stkSize === '70x45' ? 'w-20 h-20' : (stkSize === '100x60' ? 'w-28 h-28' : 'w-24 h-24')"
                                                >
                                            </div>
                                            <div class="font-mono text-[11px] font-extrabold text-slate-900 break-all leading-tight" x-text="sampleSerial"></div>
                                            <div class="text-[9.5px] font-semibold text-slate-500 mt-0.5">
                                                <span x-text="cfgModel"></span> · <span class="font-mono" x-text="cfgRevision"></span>
                                            </div>
                                            <div x-show="stkShowSpecs" class="w-full mt-2 pt-1.5 border-t border-slate-200 space-y-0.5 text-[9.5px] text-left">
                                                <div x-show="stkSensor" class="flex justify-between gap-2"><span class="text-slate-400 shrink-0">Sensor</span><span class="font-semibold text-slate-800 truncate text-right" x-text="stkSensor"></span></div>
                                                <div x-show="stkComm" class="flex justify-between gap-2"><span class="text-slate-400 shrink-0">Komunikasi</span><span class="font-semibold text-slate-800 truncate text-right" x-text="stkComm"></span></div>
                                                <div x-show="stkActuator" class="flex justify-between gap-2"><span class="text-slate-400 shrink-0">Aktuator</span><span class="font-semibold text-slate-800 truncate text-right" x-text="stkActuator"></span></div>
                                                <div x-show="stkPower" class="flex justify-between gap-2"><span class="text-slate-400 shrink-0">Daya</span><span class="font-semibold text-slate-800 truncate text-right" x-text="stkPower"></span></div>
                                            </div>
                                        </div>
                                        <div x-show="stkFooter" class="px-2.5 py-1 bg-slate-50 border-t border-slate-200 text-center text-[8.5px] font-bold truncate" :style="{ color: stkColor }" x-text="stkFooter"></div>
                                    </div>
                                </template>
                            </div>

                            <p class="text-[10px] text-slate-500 text-center leading-relaxed">
                                Area QR Code selalu dijaga berlatar putih bersih agar tetap cepat terbaca kamera HP.
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="
                                cfgModel = @js(\App\Services\Hardware\TrainerKitConfigService::DEFAULT_MODEL_NAME);
                                cfgRevision = @js(\App\Services\Hardware\TrainerKitConfigService::DEFAULT_HARDWARE_REVISION);
                                cfgPrefix = @js(\App\Services\Hardware\TrainerKitConfigService::DEFAULT_SERIAL_PREFIX);
                                cfgDigits = {{ \App\Services\Hardware\TrainerKitConfigService::DEFAULT_SERIAL_DIGITS }};
                                stkLayout = @js(\App\Services\Hardware\TrainerKitConfigService::DEFAULT_STICKER_LAYOUT);
                                stkColor = @js(\App\Services\Hardware\TrainerKitConfigService::DEFAULT_STICKER_ACCENT_COLOR);
                                stkTitle = @js(\App\Services\Hardware\TrainerKitConfigService::DEFAULT_STICKER_HEADER_TITLE);
                                stkBadge = @js(\App\Services\Hardware\TrainerKitConfigService::DEFAULT_STICKER_HEADER_BADGE);
                                stkShowSpecs = {{ \App\Services\Hardware\TrainerKitConfigService::DEFAULT_STICKER_SHOW_SPECS ? 'true' : 'false' }};
                                stkSensor = @js(\App\Services\Hardware\TrainerKitConfigService::DEFAULT_STICKER_SPEC_SENSOR);
                                stkComm = @js(\App\Services\Hardware\TrainerKitConfigService::DEFAULT_STICKER_SPEC_COMM);
                                stkActuator = @js(\App\Services\Hardware\TrainerKitConfigService::DEFAULT_STICKER_SPEC_ACTUATOR);
                                stkPower = @js(\App\Services\Hardware\TrainerKitConfigService::DEFAULT_STICKER_SPEC_POWER);
                                stkFooter = @js(\App\Services\Hardware\TrainerKitConfigService::DEFAULT_STICKER_FOOTER_TEXT);
                                stkSize = @js(\App\Services\Hardware\TrainerKitConfigService::DEFAULT_STICKER_SIZE);
                            "
                            class="text-xs text-slate-500 hover:text-slate-800 hover:underline cursor-pointer"
                        >
                            Reset ke Nilai Bawaan
                        </button>

                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="settingsModalOpen = false"
                                class="px-3.5 py-2 text-xs font-medium text-slate-600 hover:text-slate-800 rounded-xl border border-slate-200 hover:bg-slate-50 transition-colors cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                class="px-4 py-2 text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#092d1c] rounded-xl shadow-xs transition-colors cursor-pointer"
                            >
                                Simpan Pengaturan
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Batch Manual Register Modal -->
    <div x-show="batchManualRegisterModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity"></div>
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl border border-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <i data-lucide="check-circle-2" class="w-5 h-5 text-[#0c3c26]"></i>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Registrasi Manual Kolektif</h3>
                            <p class="text-[11px] text-slate-500">Registrasikan <strong class="text-slate-800" x-text="selectedUnits.length"></strong> unit ke Stok Pabrik tanpa scan kamera</p>
                        </div>
                    </div>
                    <button type="button" @click="batchManualRegisterModalOpen = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                <form method="POST" action="{{ route('master.trainer-kits.batch-manual-register') }}" class="space-y-4">
                    @csrf

                    <template x-for="id in selectedUnits" :key="id">
                        <input type="hidden" name="inventory_ids[]" :value="id">
                    </template>

                    <div class="bg-slate-50 border border-slate-200 rounded-xl p-3 space-y-1.5 max-h-40 overflow-y-auto">
                        <div class="text-[11px] font-semibold text-slate-600">Unit Terpilih:</div>
                        <div class="flex flex-wrap gap-1.5">
                            <template x-for="unit in selectedUnitsData" :key="unit.id">
                                <span class="px-2 py-0.5 rounded-lg bg-white border border-slate-200 font-mono text-[11px] font-semibold text-slate-800" x-text="unit.serial"></span>
                            </template>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Verifikasi (Opsional)</label>
                        <textarea
                            name="notes"
                            rows="2"
                            placeholder="Contoh: Unit lolos uji QC pabrik & siap dijual"
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl p-3 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="batchManualRegisterModalOpen = false"
                            class="px-3.5 py-2 text-xs font-medium text-slate-600 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="px-4 py-2 text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#092d1c] rounded-xl shadow-xs cursor-pointer"
                        >
                            Registrasikan Semua (<span x-text="selectedUnits.length"></span> Unit)
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Batch Sale Modal -->
    <div x-show="batchSaleModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity"></div>
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative bg-white rounded-2xl max-w-3xl w-full p-6 shadow-xl border border-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <i data-lucide="shopping-bag" class="w-5 h-5 text-blue-600"></i>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Catat Penjualan / Alokasi Kolektif</h3>
                            <p class="text-[11px] text-slate-500">Alokasikan <strong class="text-slate-800" x-text="selectedUnits.length"></strong> unit stok pabrik ke sekolah dalam 1 nomor pesanan (PO)</p>
                        </div>
                    </div>
                    <button type="button" @click="batchSaleModalOpen = false" class="text-slate-400 hover:text-slate-600">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                <form method="POST" action="{{ route('master.trainer-kits.batch-sale') }}" class="space-y-4">
                    @csrf
                    <template x-for="u in selectedUnitsData" :key="u.id">
                        <input type="hidden" name="inventory_ids[]" :value="u.id">
                    </template>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5 items-start">
                        <!-- Left Column: Data Institusi & Kontrak Penjualan -->
                        <div class="space-y-3">
                            <div class="flex items-center gap-1.5 pb-1 border-b border-slate-100">
                                <i data-lucide="building-2" class="w-3.5 h-3.5 text-slate-500"></i>
                                <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wide">Data Institusi &amp; Penjualan</span>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">
                                    Sekolah Penerima Alokasi <span class="text-rose-500">*</span>
                                </label>
                                <select
                                    name="school_id"
                                    required
                                    class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:bg-white focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
                                >
                                    <option value="">— Pilih Sekolah Pembeli —</option>
                                    @foreach($schools as $sch)
                                        <option value="{{ $sch->id }}">
                                            {{ $sch->name }} (NPSN: {{ $sch->npsn ?? '—' }})
                                        </option>
                                    @endforeach
                                </select>
                                <span class="text-[10px] text-slate-400 mt-0.5 block">Seluruh unit terpilih akan resmi ditetapkan kepemilikannya ke sekolah ini.</span>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">
                                    Nomor Referensi Penjualan / PO <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    name="sale_reference"
                                    required
                                    value="{{ old('sale_reference', $suggestedSaleReference) }}"
                                    placeholder="Contoh: PO-2026-0042 / KONTRAK-SMK"
                                    class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono focus:bg-white focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
                                >
                                <span class="text-[10px] text-slate-400 mt-0.5 block">Satu nomor pesanan atau kontrak pengadaan untuk seluruh unit terpilih.</span>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">
                                    Tanggal Transaksi Penjualan <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    data-datepicker
                                    name="sold_at"
                                    data-max-date="{{ date('Y-m-d') }}"
                                    value="{{ date('Y-m-d') }}"
                                    placeholder="DD/MM/YYYY"
                                    required
                                    class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono"
                                >
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Penjualan (Opsional)</label>
                                <textarea
                                    name="notes"
                                    rows="2"
                                    placeholder="Keterangan pengadaan, paket DAK/BOS, nomor kontrak..."
                                    class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl p-3 text-slate-800"
                                ></textarea>
                            </div>
                        </div>

                        <!-- Right Column: Daftar Unit Terpilih -->
                        <div class="space-y-3">
                            <div class="flex items-center justify-between pb-1 border-b border-slate-100">
                                <div class="flex items-center gap-1.5">
                                    <i data-lucide="cpu" class="w-3.5 h-3.5 text-slate-500"></i>
                                    <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wide">Daftar Unit Terpilih</span>
                                </div>
                                <span class="text-[10px] text-blue-700 font-mono font-bold"><span x-text="selectedUnits.length"></span> Unit</span>
                            </div>

                            <div class="space-y-1.5 max-h-56 overflow-y-auto pr-1">
                                <template x-for="u in selectedUnitsData" :key="u.id">
                                    <div class="flex items-center justify-between p-2.5 rounded-xl border border-slate-200 bg-slate-50/60">
                                        <div class="flex items-center gap-2">
                                            <i data-lucide="cpu" class="w-4 h-4 text-slate-400 shrink-0"></i>
                                            <div>
                                                <span class="font-mono font-bold text-xs text-slate-900 block" x-text="u.serial"></span>
                                                <span class="text-[10px] text-slate-500" x-text="u.model"></span>
                                            </div>
                                        </div>
                                        <span class="text-[10px] px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 font-semibold border border-blue-200">
                                            Stok Pabrik
                                        </span>
                                    </div>
                                </template>
                            </div>

                            <div class="p-3.5 rounded-xl border border-blue-200 bg-blue-50/60 space-y-1.5 text-xs text-blue-900">
                                <div class="flex items-center gap-1.5 font-bold text-blue-950">
                                    <i data-lucide="info" class="w-4 h-4 text-blue-700 shrink-0"></i>
                                    <span>Alur Selanjutnya</span>
                                </div>
                                <p class="text-[11px] text-blue-800 leading-relaxed">
                                    Setelah transaksi penjualan dicatat, status unit akan berubah menjadi <strong>Terjual (sold)</strong>. Saat fisik perangkat dikirim dan tiba di sekolah, Anda dapat mencatat Berita Acara Serah Terima (BAST) untuk mengaktifkan garansi hardware 1 tahun.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="batchSaleModalOpen = false"
                            class="px-3.5 py-2 text-xs font-medium text-slate-600 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="px-4 py-2 text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-xl transition-colors shadow-xs cursor-pointer flex items-center gap-1.5"
                        >
                            <i data-lucide="check" class="w-4 h-4"></i>
                            <span>Simpan Penjualan Kolektif (<span x-text="selectedUnits.length"></span> Unit)</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Batch Handover & BAST Modal -->
    <div x-show="batchBastModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity"></div>
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative bg-white rounded-2xl max-w-3xl w-full p-6 shadow-xl border border-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <i data-lucide="layers" class="w-5 h-5 text-amber-600"></i>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Catat Serah Terima (BAST) Kolektif</h3>
                            <p class="text-[11px] text-slate-500">Sekolah: <strong class="text-slate-800" x-text="activeSchoolName"></strong></p>
                        </div>
                    </div>
                    <button type="button" @click="batchBastModalOpen = false" class="text-slate-400 hover:text-slate-600">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                <form
                    method="POST"
                    action="{{ route('master.trainer-kits.batch-handover') }}"
                    class="space-y-4"
                >
                    @csrf

                    <!-- Hidden Inputs for selected inventory IDs -->
                    <template x-for="u in selectedUnitsData" :key="u.id">
                        <input type="hidden" name="inventory_ids[]" :value="u.id">
                    </template>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5 items-start">
                        <!-- Left Column: Data Dokumen BAST & Penerima -->
                        <div class="space-y-3">
                            <div class="flex items-center gap-1.5 pb-1 border-b border-slate-100">
                                <i data-lucide="file-text" class="w-3.5 h-3.5 text-slate-500"></i>
                                <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wide">Data Dokumen &amp; Penerima</span>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">
                                    Nomor Berita Acara Serah Terima (BAST) <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    name="bast_number"
                                    required
                                    value="{{ old('bast_number', $suggestedBastNumber) }}"
                                    placeholder="Contoh: BAST/2026/0001"
                                    class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono focus:bg-white focus:border-amber-500 focus:ring-1 focus:ring-amber-500"
                                >
                                <span class="text-[10px] text-slate-400 mt-0.5 block">Satu nomor BAST resmi menaungi seluruh unit terpilih.</span>
                            </div>

                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Tanggal BAST <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        data-datepicker
                                        name="handover_date"
                                        data-max-date="{{ date('Y-m-d') }}"
                                        value="{{ date('Y-m-d') }}"
                                        placeholder="DD/MM/YYYY"
                                        required
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono"
                                    >
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Nama Penerima Fisik <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        name="recipient_name"
                                        required
                                        placeholder="Nama Kepala Sekolah/Guru"
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800"
                                    >
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Jabatan Penerima</label>
                                    <input
                                        type="text"
                                        name="recipient_title"
                                        placeholder="Misal: Kepala Lab / Kaprog"
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800"
                                    >
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">No. Kontak Penerima</label>
                                    <input
                                        type="text"
                                        name="recipient_phone"
                                        placeholder="0812xxxxxxx"
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800"
                                    >
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Serah Terima Kolektif</label>
                                <textarea
                                    name="notes"
                                    rows="2"
                                    placeholder="Catatan kondisi serah terima fisik, kelengkapan aksesoris, dll..."
                                    class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl p-3 text-slate-800"
                                ></textarea>
                            </div>
                        </div>

                        <!-- Right Column: Daftar Unit Terpilih & Lisensi -->
                        <div class="space-y-3">
                            <div class="flex items-center justify-between pb-1 border-b border-slate-100">
                                <div class="flex items-center gap-1.5">
                                    <i data-lucide="cpu" class="w-3.5 h-3.5 text-slate-500"></i>
                                    <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wide">Daftar Unit Terpilih</span>
                                </div>
                                <span class="text-[10px] text-slate-500 font-mono font-bold" x-text="selectedUnits.length + ' Unit'"></span>
                            </div>

                            <div class="space-y-1.5 max-h-48 overflow-y-auto pr-1">
                                <template x-for="u in selectedUnitsData" :key="u.id">
                                    <div class="flex items-center justify-between p-2.5 rounded-xl border border-slate-200 bg-slate-50/60">
                                        <div>
                                            <span class="font-mono font-bold text-xs text-slate-900 block" x-text="u.serial"></span>
                                            <span class="text-[10px] text-slate-500" x-text="u.model"></span>
                                        </div>
                                        <span class="text-[10px] px-2 py-0.5 rounded-md bg-amber-100 text-amber-800 font-medium">
                                            Siap BAST
                                        </span>
                                    </div>
                                </template>
                            </div>

                            <!-- License & Warranty Notice -->
                            <div class="p-3.5 rounded-xl border border-emerald-200 bg-emerald-50/60 space-y-2">
                                <div class="flex items-center gap-2">
                                    <i data-lucide="shield-check" class="w-4 h-4 text-emerald-700 shrink-0"></i>
                                    <span class="text-xs font-bold text-emerald-950">Garansi &amp; Lisensi LMS Sekolah</span>
                                </div>
                                <p class="text-[11px] text-emerald-900 leading-relaxed">
                                    Pencatatan BAST kolektif ini secara resmi mengaktifkan <strong>Garansi Hardware 1 Tahun</strong> untuk setiap unit yang dipilih.
                                </p>
                                <label class="flex items-start gap-2 pt-1 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        name="auto_activate_license"
                                        value="1"
                                        checked
                                        class="mt-0.5 rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500"
                                    >
                                    <span class="text-xs font-semibold text-emerald-900">
                                        Aktifkan / Perbarui Lisensi LMS Sekolah (1 Tahun dari Tanggal BAST)
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="batchBastModalOpen = false"
                            class="px-3.5 py-2 text-xs font-medium text-slate-600 rounded-xl border border-slate-200 hover:bg-slate-50"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="px-4 py-2 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 rounded-xl transition-colors shadow-xs"
                        >
                            Catat BAST Kolektif &amp; Mulai Garansi
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: QR Code Preview & Print Sticker -->
    <div
        x-show="qrModalOpen"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
        @keydown.escape.window="qrModalOpen = false"
    >
        <div
            class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-md overflow-hidden"
        >
            <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i data-lucide="qr-code" class="w-4 h-4 text-[#0c3c26]"></i>
                    <h3 class="text-sm font-bold text-slate-900">Stiker QR Unit</h3>
                </div>
                <button type="button" @click="qrModalOpen = false" class="p-1 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <div class="p-5 bg-slate-100/80 flex flex-col items-center space-y-3">
                @php
                    $stkColor = $trainerKitConfig['sticker_accent_color'];
                    $stkLayout = $trainerKitConfig['sticker_layout'];
                @endphp

                <div
                    class="w-full bg-white rounded-xl overflow-hidden shadow-sm border-2 {{ $stkLayout === 'compact' ? 'max-w-[240px]' : 'max-w-[350px]' }}"
                    style="border-color: {{ $stkColor }};"
                >
                    <div class="px-3 py-1.5 text-white flex items-center justify-between gap-2" style="background-color: {{ $stkColor }};">
                        <span class="text-[10px] font-extrabold tracking-wider uppercase truncate">{{ $trainerKitConfig['sticker_header_title'] }}</span>
                        @if(!empty($trainerKitConfig['sticker_header_badge']))
                            <span class="text-[9px] font-bold px-1.5 py-0.5 rounded-full bg-white/20 whitespace-nowrap">{{ $trainerKitConfig['sticker_header_badge'] }}</span>
                        @endif
                    </div>

                    @if($stkLayout === 'compact')
                        <div class="p-3.5 flex flex-col items-center text-center">
                            <div class="p-1.5 rounded-lg border border-slate-200 bg-white mb-2">
                                <img x-show="qrDataUrl" x-cloak :src="qrDataUrl" alt="QR Code" class="w-28 h-28 object-contain">
                                <div x-show="!qrDataUrl" class="w-28 h-28 flex items-center justify-center text-xs text-slate-400">Memuat QR...</div>
                            </div>
                            <div class="font-mono text-xs font-extrabold text-slate-900 break-all" x-text="qrSerial"></div>
                            <div class="text-[10px] font-semibold text-slate-500 mt-0.5">
                                <span x-text="qrModel"></span> · <span class="font-mono" x-text="qrRevision"></span>
                            </div>
                            @if($trainerKitConfig['sticker_show_specs'])
                                <div class="w-full mt-2 pt-2 border-t border-slate-200 space-y-0.5 text-[10px] text-left">
                                    @if(!empty($trainerKitConfig['sticker_spec_sensor']))<div class="flex justify-between gap-2"><span class="text-slate-400">Sensor</span><span class="font-semibold text-slate-800 truncate">{{ $trainerKitConfig['sticker_spec_sensor'] }}</span></div>@endif
                                    @if(!empty($trainerKitConfig['sticker_spec_comm']))<div class="flex justify-between gap-2"><span class="text-slate-400">Komunikasi</span><span class="font-semibold text-slate-800 truncate">{{ $trainerKitConfig['sticker_spec_comm'] }}</span></div>@endif
                                    @if(!empty($trainerKitConfig['sticker_spec_actuator']))<div class="flex justify-between gap-2"><span class="text-slate-400">Aktuator</span><span class="font-semibold text-slate-800 truncate">{{ $trainerKitConfig['sticker_spec_actuator'] }}</span></div>@endif
                                    @if(!empty($trainerKitConfig['sticker_spec_power']))<div class="flex justify-between gap-2"><span class="text-slate-400">Daya</span><span class="font-semibold text-slate-800 truncate">{{ $trainerKitConfig['sticker_spec_power'] }}</span></div>@endif
                                </div>
                            @endif
                        </div>
                    @else
                        <div class="p-3.5 flex items-center gap-3">
                            <div class="p-1.5 rounded-lg border border-slate-200 bg-white shrink-0">
                                <img x-show="qrDataUrl" x-cloak :src="qrDataUrl" alt="QR Code" class="w-24 h-24 object-contain">
                                <div x-show="!qrDataUrl" class="w-24 h-24 flex items-center justify-center text-[11px] text-slate-400">Memuat...</div>
                            </div>
                            <div class="min-w-0 flex-1 text-left">
                                <div class="font-mono text-xs font-extrabold text-slate-900 break-all leading-tight" x-text="qrSerial"></div>
                                <div class="text-[10px] font-semibold text-slate-500 mt-0.5 truncate">
                                    <span x-text="qrModel"></span> · <span class="font-mono" x-text="qrRevision"></span>
                                </div>
                                @if($trainerKitConfig['sticker_show_specs'])
                                    <div class="mt-2 pt-1.5 border-t border-slate-200 space-y-0.5 text-[10px]">
                                        @if(!empty($trainerKitConfig['sticker_spec_sensor']))<div class="flex justify-between gap-2"><span class="text-slate-400">Sensor</span><span class="font-semibold text-slate-800 truncate">{{ $trainerKitConfig['sticker_spec_sensor'] }}</span></div>@endif
                                        @if(!empty($trainerKitConfig['sticker_spec_comm']))<div class="flex justify-between gap-2"><span class="text-slate-400">Komunikasi</span><span class="font-semibold text-slate-800 truncate">{{ $trainerKitConfig['sticker_spec_comm'] }}</span></div>@endif
                                        @if(!empty($trainerKitConfig['sticker_spec_actuator']))<div class="flex justify-between gap-2"><span class="text-slate-400">Aktuator</span><span class="font-semibold text-slate-800 truncate">{{ $trainerKitConfig['sticker_spec_actuator'] }}</span></div>@endif
                                        @if(!empty($trainerKitConfig['sticker_spec_power']))<div class="flex justify-between gap-2"><span class="text-slate-400">Daya</span><span class="font-semibold text-slate-800 truncate">{{ $trainerKitConfig['sticker_spec_power'] }}</span></div>@endif
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif

                    @if(!empty($trainerKitConfig['sticker_footer_text']))
                        <div class="px-3 py-1 bg-slate-50 border-t border-slate-200 text-center text-[9px] font-bold truncate" style="color: {{ $stkColor }};">
                            {{ $trainerKitConfig['sticker_footer_text'] }}
                        </div>
                    @endif
                </div>

                <a
                    :href="qrUrl"
                    target="_blank"
                    class="text-[11px] font-semibold text-emerald-700 hover:underline"
                >
                    Buka Halaman Spesifikasi Publik ↗
                </a>
            </div>

            <div class="px-5 py-3.5 bg-white border-t border-slate-100 grid grid-cols-2 gap-2">
                <button
                    type="button"
                    @click="downloadQrSticker()"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                >
                    <i data-lucide="download" class="w-3.5 h-3.5"></i>
                    <span>Unduh Stiker PNG</span>
                </button>
                <button
                    type="button"
                    @click="printQrSticker()"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-xl bg-[#0c3c26] text-white hover:bg-[#092d1c] transition-colors cursor-pointer"
                >
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                    <span>Cetak Stiker</span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@include('pages.master.trainer-kits.partials._sticker-print-script')
