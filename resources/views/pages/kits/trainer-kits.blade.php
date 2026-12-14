@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="{ createWorkstationOpen: false, showInventoryDrawer: false }">
    {{-- Page Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('kits')],
                ['label' => 'Armada Trainer Kit'],
            ]" />
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
                Trainer Kit
            </h1>
            <p class="text-sm text-slate-500 mt-1">
                Pengelolaan Unit Trainer Kit portabel, lokasi penempatan saat ini, dan diagnostik perangkat IoT
            </p>
            <span class="sr-only">Manajemen Armada Trainer Kit IoT</span>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap">
            @if(!empty($isSuperuser) && $schools->isNotEmpty())
                <form method="GET" action="{{ route('kits.index') }}" class="flex items-center gap-2">
                    <label for="school_id" class="text-xs font-medium text-slate-600">Sekolah:</label>
                    <select
                        id="school_id"
                        name="school_id"
                        onchange="this.form.requestSubmit()"
                        class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-medium text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] shadow-2xs cursor-pointer"
                    >
                        <option value="">Semua Sekolah</option>
                        @foreach($schools as $school)
                            <option value="{{ $school->id }}" {{ (string) $selectedSchoolId === (string) $school->id ? 'selected' : '' }}>
                                {{ $school->name }}
                            </option>
                        @endforeach
                    </select>
                </form>
            @endif


            @if(!empty($isSuperuser))
                <button
                    type="button"
                    @click="createWorkstationOpen = true"
                    class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                >
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    <span>Daftarkan Unit Manual</span>
                </button>
            @endif
        </div>
    </div>

    {{-- One-time API Key Reveal (kept inline so user can copy it) --}}
    @if(session('new_api_key'))
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-300 text-slate-800 space-y-2">
            <div class="flex items-center gap-2 text-xs font-semibold text-slate-900">
                <i data-lucide="key" class="w-4 h-4 text-slate-700 shrink-0"></i>
                <span>Kunci API Perangkat Baru Diterbitkan</span>
            </div>
            <p class="text-xs text-slate-600 leading-relaxed">
                Segera catat dan perbarui kunci API berikut pada firmware ESP32 perangkat. Nilai token rahasia ini hanya ditampilkan sekali dan tidak dapat dilihat kembali.
            </p>
            <div class="p-2.5 rounded-lg bg-white border border-slate-300 font-mono text-xs font-semibold text-slate-900 select-all break-all">
                {{ session('new_api_key') }}
            </div>
        </div>
    @endif

    @if(session('new_kiosk_url'))
        <div class="p-4 rounded-xl bg-emerald-50/70 border border-emerald-200 text-emerald-950 space-y-2" x-data="{ copied: false }">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2 text-xs font-semibold">
                    <i data-lucide="monitor" class="w-4 h-4 text-emerald-700 shrink-0"></i>
                    <span>Link Layar Kiosk Mini PC Siap Digunakan</span>
                </div>
                <a
                    href="{{ session('new_kiosk_url') }}"
                    target="_blank"
                    rel="noopener"
                    class="px-2.5 py-1 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-[11px] font-semibold inline-flex items-center gap-1"
                >
                    <i data-lucide="external-link" class="w-3 h-3"></i>
                    <span>Buka Layar Kiosk</span>
                </a>
            </div>
            <p class="text-xs text-emerald-800 leading-relaxed">
                Pasang URL berikut sebagai <em>homepage / auto-start</em> browser Mini PC di meja praktikum (mode <em>read-only</em>, tanpa login, bebas lisensi LMS).
            </p>
            <div class="flex items-center gap-2">
                <div class="flex-1 p-2.5 rounded-lg bg-white border border-emerald-200 font-mono text-xs font-semibold text-slate-900 select-all break-all">
                    {{ session('new_kiosk_url') }}
                </div>
                <button
                    type="button"
                    @click="navigator.clipboard?.writeText(@js(session('new_kiosk_url'))); copied = true; setTimeout(() => copied = false, 2000)"
                    class="px-3 py-2.5 rounded-lg bg-white border border-emerald-200 hover:bg-emerald-100 text-xs font-semibold text-emerald-800 shrink-0 cursor-pointer"
                >
                    <span x-text="copied ? 'Tersalin ✓' : 'Salin URL'">Salin URL</span>
                </button>
            </div>
        </div>
    @endif

    {{-- Fleet Summary & Quick Filter Toolbar --}}
    <div
        class="bg-white border border-slate-200 rounded-xl p-3 space-y-3"
        x-data="{
            search: @js($search ?? ''),
            statusFilter: @js($statusFilter ?? 'all'),
            isTableLoading: false,
            setFilter(val) {
                this.statusFilter = val;
                this.$nextTick(() => this.$refs.filterForm.requestSubmit());
            },
            init() {
                const frame = document.getElementById('kits_cards_grid');
                if (frame) {
                    frame.addEventListener('turbo:frame-load', () => {
                        this.isTableLoading = false;
                        if (window.createIcons && window.lucideIcons) {
                            window.createIcons({ icons: window.lucideIcons });
                        }
                    });
                    frame.addEventListener('turbo:fetch-error', () => { this.isTableLoading = false; });
                }
            }
        }"
        @turbo:submit-start.window="if ($event.detail?.form?.id === 'kits-filter-form') isTableLoading = true"
        @turbo:submit-end.window="if ($event.detail?.form?.id === 'kits-filter-form') isTableLoading = false"
    >
        <form
            id="kits-filter-form"
            x-ref="filterForm"
            method="GET"
            action="{{ route('kits.index') }}"
            data-turbo-frame="kits_cards_grid"
            data-turbo-action="advance"
            class="space-y-3"
        >
            @if(!empty($isSuperuser) && !empty($selectedSchoolId))
                <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
            @endif
            <input type="hidden" name="status_filter" :value="statusFilter">

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                {{-- Quick Status Filter Pills --}}
                <div class="flex items-center gap-1.5 flex-wrap" role="group" aria-label="Filter status armada">
                    <button
                        type="button"
                        @click="setFilter('all')"
                        :class="statusFilter === 'all' ? 'bg-[#0c3c26] text-white border-[#0c3c26]' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs font-medium transition-colors cursor-pointer"
                    >
                        <span>Semua</span>
                        <span class="font-tabular text-[11px] opacity-80">{{ $stats['total'] ?? 0 }}</span>
                    </button>
                    <button
                        type="button"
                        @click="setFilter('online')"
                        :class="statusFilter === 'online' ? 'bg-emerald-700 text-white border-emerald-700' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-emerald-50 hover:text-emerald-800 hover:border-emerald-200'"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs font-medium transition-colors cursor-pointer"
                    >
                        <span class="w-1.5 h-1.5 rounded-full" :class="statusFilter === 'online' ? 'bg-white' : 'bg-emerald-600'"></span>
                        <span>Online</span>
                        <span class="font-tabular text-[11px] opacity-80">{{ $stats['online'] ?? 0 }}</span>
                    </button>
                    <button
                        type="button"
                        @click="setFilter('offline')"
                        :class="statusFilter === 'offline' ? 'bg-slate-800 text-white border-slate-800' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100'"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs font-medium transition-colors cursor-pointer"
                    >
                        <span class="w-1.5 h-1.5 rounded-full" :class="statusFilter === 'offline' ? 'bg-slate-300' : 'bg-slate-400'"></span>
                        <span>Offline</span>
                        <span class="font-tabular text-[11px] opacity-80">{{ $stats['offline'] ?? 0 }}</span>
                    </button>
                    <button
                        type="button"
                        @click="setFilter('inactive')"
                        :class="statusFilter === 'inactive' ? 'bg-rose-700 text-white border-rose-700' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-rose-50 hover:text-rose-800 hover:border-rose-200'"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs font-medium transition-colors cursor-pointer"
                    >
                        <span>Nonaktif</span>
                        <span class="font-tabular text-[11px] opacity-80">{{ $stats['inactive'] ?? 0 }}</span>
                    </button>
                    @if(!empty($canViewSensitiveMetadata))
                        <button
                            type="button"
                            @click="setFilter('unbound')"
                            :class="statusFilter === 'unbound' ? 'bg-amber-700 text-white border-amber-700' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-amber-50 hover:text-amber-800 hover:border-amber-200'"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-xs font-medium transition-colors cursor-pointer"
                        >
                            <span>Belum Pasang Boks</span>
                            <span class="font-tabular text-[11px] opacity-80">{{ $stats['unbound'] ?? 0 }}</span>
                        </button>
                    @endif
                </div>

                {{-- Search Input --}}
                <div class="relative sm:w-72">
                    <template x-if="!isTableLoading">
                        <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    </template>
                    <template x-if="isTableLoading">
                        <svg class="w-4 h-4 text-emerald-600 animate-spin absolute left-3 top-1/2 -translate-y-1/2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                    </template>
                    <input
                        type="text"
                        name="search"
                        x-model="search"
                        @input.debounce.450ms="$el.form.requestSubmit()"
                        value="{{ $search ?? '' }}"
                        placeholder="{{ !empty($canViewSensitiveMetadata) ? 'Cari kode, nama, lokasi, SN...' : 'Cari kode atau nama unit...' }}"
                        class="w-full pl-9 pr-8 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                    >
                    <button
                        type="button"
                        x-show="search && search.length > 0"
                        x-cloak
                        @click="search = ''; $nextTick(() => { $el.form.requestSubmit(); })"
                        class="absolute right-2.5 top-1/2 -translate-y-1/2 p-0.5 rounded-full text-slate-400 hover:text-slate-600 hover:bg-slate-200 transition-colors cursor-pointer"
                        title="Bersihkan pencarian"
                    >
                        <i data-lucide="x" class="w-3.5 h-3.5"></i>
                    </button>
                </div>
            </div>
        </form>
    </div>

    {{-- Fleet Device Grid --}}
    <turbo-frame id="kits_cards_grid" target="_top" class="block">
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        @forelse($kits as $kit)
            @php
                $isOnline = $kit->status === 'online';
                $isMaintenance = $kit->status === 'maintenance';
                $offsets = $kit->calibration_offsets ?? [];
                $relays = $kit->relays_state ?? [];
                $activeDrawers = $kit->activeMedia->keyBy('media_slot');
                $filledDrawerCount = $activeDrawers->count();
                $canManageKiosk = Auth::check()
                    && in_array(Auth::user()->role, ['superuser', 'admin', 'admin_sekolah', 'super_admin_sekolah', 'guru'], true)
                    && (Auth::user()->isSuperuser() || (int) Auth::user()->effectiveSchoolId() === (int) $kit->school_id);
                $hasOverflowMenu = !auth()->user()?->isSiswa()
                    || !empty($canViewSensitiveMetadata)
                    || !empty($canManageKits)
                    || !empty($canRotateApiKey)
                    || !empty($canReboot)
                    || $canManageKiosk;
            @endphp
            <div
                x-data="{ showConfig: false, showCalib: false, showBindKit: false, showEditWorkstation: false, showMoreMenu: false }"
                class="bg-white rounded-xl border border-slate-200/80 hover:border-slate-300 shadow-2xs transition-colors flex flex-col justify-between p-5 space-y-4"
            >
                {{-- Card Header: Identification & Availability --}}
                <div class="space-y-2">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="font-mono text-sm font-bold text-slate-900">{{ $kit->code }}</span>
                                @if(! $kit->is_active)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                                        Nonaktif
                                    </span>
                                @elseif($isOnline)
                                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[11px] font-medium bg-leaf-50 text-leaf-900 border border-leaf-200/80">
                                        <span class="w-1.5 h-1.5 rounded-full bg-[#0c3c26]"></span>
                                        Online
                                    </span>
                                @elseif($isMaintenance)
                                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[11px] font-medium bg-amber-50 text-amber-800 border border-amber-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                        Maintenance
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[11px] font-medium bg-slate-100 text-slate-600 border border-slate-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                        Offline
                                    </span>
                                @endif
                            </div>
                            <p class="text-xs font-medium text-slate-700 mt-1 line-clamp-1">
                                {{ $kit->name }}@if($kit->bench_location) <span class="text-slate-400 font-normal">&bull; {{ $kit->bench_location }}</span>@endif
                            </p>
                            @if(!empty($isSuperuser) && $kit->school)
                                <p class="text-[11px] text-slate-400 truncate mt-0.5">
                                    {{ $kit->school->name }}
                                </p>
                            @endif
                        </div>

                        {{-- Battery & RSSI --}}
                        <div class="text-right text-[11px] text-slate-500 shrink-0 space-y-0.5">
                            <div class="flex items-center justify-end gap-1 font-tabular">
                                <i data-lucide="battery-charging" class="w-3.5 h-3.5 text-slate-400"></i>
                                <span class="font-medium text-slate-700">{{ $kit->battery_percent !== null ? $kit->battery_percent . '%' : '—' }}</span>
                            </div>
                            <div class="flex items-center justify-end gap-1 text-[10px] text-slate-400 font-tabular">
                                <i data-lucide="wifi" class="w-3 h-3 text-slate-400"></i>
                                <span class="text-slate-500">{{ $kit->rssi_signal !== null ? $kit->rssi_signal . ' dBm' : '—' }}</span>
                            </div>
                        </div>
                    </div>

                    {{-- Compact Hardware SN & Warranty / Unbound Prompt --}}
                    @if(!empty($canViewSensitiveMetadata))
                        @if($kit->trainerKitInventory)
                            <div class="flex items-center justify-between gap-2 text-[11px] bg-slate-50/80 border border-slate-200/60 rounded-lg px-2.5 py-1.5">
                                <span class="font-mono text-slate-600 truncate">
                                    <span class="text-slate-400">SN:</span> {{ $kit->trainerKitInventory->serial_number }}
                                </span>
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium border shrink-0 {{ $kit->trainerKitInventory->warranty_status_badge_class }}">
                                    {{ $kit->trainerKitInventory->warranty_status_label }}
                                </span>
                            </div>
                        @else
                            <div class="flex items-center justify-between gap-2 text-[11px] bg-amber-50/50 border border-amber-200/60 rounded-lg px-2.5 py-1.5">
                                <span class="inline-flex items-center gap-1.5 text-amber-800">
                                    <i data-lucide="package-open" class="w-3.5 h-3.5 text-amber-600 shrink-0"></i>
                                    <span>Belum ada boks hardware</span>
                                </span>
                                @if(!empty($canManageKits))
                                    <button
                                        type="button"
                                        @click="showBindKit = true"
                                        class="text-[11px] font-semibold text-emerald-800 hover:text-emerald-950 hover:underline shrink-0 cursor-pointer"
                                    >
                                        + Pasang Boks
                                    </button>
                                @endif
                            </div>
                        @endif
                    @endif

                    {{-- Heartbeat timestamp --}}
                    <div class="text-[11px] text-slate-400 flex items-center gap-1">
                        <i data-lucide="radio" class="w-3 h-3 text-slate-400"></i>
                        <span>Komunikasi terakhir:</span>
                        <span class="font-medium text-slate-600 font-tabular">
                            @if($kit->last_seen_at)
                                {{ $kit->last_seen_at->timezone('Asia/Jakarta')->format('d/m/Y, H:i') }} WIB
                            @else
                                —
                            @endif
                        </span>
                    </div>
                </div>

                {{-- 3-Drawer Media Occupancy (L1, L2, L3) --}}
                <div class="space-y-1.5 pt-2 border-t border-slate-100">
                    <div class="flex items-center justify-between text-[11px]">
                        <span class="font-medium text-slate-700 flex items-center gap-1.5">
                            <i data-lucide="sprout" class="w-3.5 h-3.5 text-emerald-600"></i>
                            <span>Laci Media Tanam</span>
                        </span>
                        <span class="text-[10px] font-semibold font-tabular {{ $filledDrawerCount > 0 ? 'text-emerald-700' : 'text-slate-400' }}">
                            {{ $filledDrawerCount }}/3 Terisi
                        </span>
                    </div>
                    <div class="grid grid-cols-3 gap-1.5 text-[10px]">
                        @foreach([1, 2, 3] as $slot)
                            @php
                                $slotMedia = $activeDrawers->get($slot);
                                $slotTitle = $slotMedia
                                    ? ($slotMedia->primary_plant_name ?? $slotMedia->recipe?->name ?? $slotMedia->name)
                                    : null;
                            @endphp
                            <div
                                class="px-2 py-1 rounded-md border truncate {{ $slotMedia ? 'bg-emerald-50/70 border-emerald-200/80 text-emerald-900 font-medium' : 'bg-slate-50 border-slate-200/50 text-slate-400' }}"
                                title="{{ $slotMedia ? 'Laci ' . $slot . ': ' . $slotTitle : 'Laci ' . $slot . ': Kosong' }}"
                            >
                                <span class="font-mono font-semibold {{ $slotMedia ? 'text-emerald-700' : 'text-slate-400' }}">L{{ $slot }}</span>
                                <span class="ml-0.5">{{ $slotTitle ?? 'Kosong' }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Actuator Relays: Compact when offline, 4 channels when online --}}
                @if($isOnline)
                    <div class="space-y-1.5 pt-2 border-t border-slate-100">
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="font-medium text-slate-700">Relai Aktuator</span>
                            <span class="text-[10px] text-emerald-700 font-medium">Terkonfirmasi Live</span>
                        </div>
                        <div class="grid grid-cols-4 gap-1.5 text-center text-[10px]">
                            <div class="py-1 px-1 rounded-md border {{ !empty($relays['waterPump']) ? 'bg-leaf-50 text-leaf-900 border-leaf-200/80 font-medium' : 'bg-slate-50 text-slate-500 border-slate-200/40' }}" title="Pompa Utama">
                                P. Utama
                            </div>
                            <div class="py-1 px-1 rounded-md border {{ !empty($relays['fertigationValve']) ? 'bg-leaf-50 text-leaf-900 border-leaf-200/80 font-medium' : 'bg-slate-50 text-slate-500 border-slate-200/40' }}" title="Katup Fertigasi">
                                Fertigasi
                            </div>
                            <div class="py-1 px-1 rounded-md border {{ !empty($relays['irrigationPump']) ? 'bg-leaf-50 text-leaf-900 border-leaf-200/80 font-medium' : 'bg-slate-50 text-slate-500 border-slate-200/40' }}" title="Pompa Irigasi">
                                Irigasi
                            </div>
                            <div class="py-1 px-1 rounded-md border {{ !empty($relays['mistingFan']) ? 'bg-leaf-50 text-leaf-900 border-leaf-200/80 font-medium' : 'bg-slate-50 text-slate-500 border-slate-200/40' }}" title="Kipas Misting">
                                Misting
                            </div>
                        </div>
                    </div>
                @else
                    <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-[11px]">
                        <span class="font-medium text-slate-500">Relai Aktuator</span>
                        <span class="text-[10px] text-slate-400 italic">Offline — Tidak Terkonfirmasi</span>
                    </div>
                @endif

                {{-- Progressive Disclosure: Technical Specifications --}}
                <div class="border-t border-slate-100 pt-2 space-y-2">
                    <button
                        type="button"
                        @click="showConfig = !showConfig"
                        class="w-full flex items-center justify-between text-xs font-medium text-slate-600 hover:text-slate-900 transition-colors py-0.5 cursor-pointer"
                    >
                        <span>Parameter Teknis &amp; Jaringan</span>
                        <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-slate-400 transition-transform duration-150" :class="{ 'rotate-180': showConfig }"></i>
                    </button>

                    <div x-show="showConfig" x-cloak class="p-3 bg-slate-50/80 rounded-lg border border-slate-200/70 space-y-1.5 text-[11px]">
                        @if(!empty($canViewSensitiveMetadata))
                            <div class="flex justify-between items-center">
                                <span class="text-slate-500">IP Gateway:</span>
                                <span class="font-mono font-medium text-slate-800">{{ $kit->ip_address ?? '—' }}</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-slate-500">MAC Address:</span>
                                <span class="font-mono text-slate-600">{{ $kit->mac_address ?? '—' }}</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-slate-500">Firmware:</span>
                                <span class="font-mono font-medium text-slate-800">{{ $kit->firmware_version ?? '—' }}</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-slate-500">Protokol Sensor:</span>
                                <span class="font-mono text-slate-700">{{ $kit->protocol ?? 'Modbus RS485 RTU' }}</span>
                            </div>
                            @if($kit->trainerKitInventory)
                                <div class="flex justify-between items-center">
                                    <span class="text-slate-500">Model / BAST:</span>
                                    <span class="font-mono text-slate-700 truncate max-w-[180px]" title="{{ $kit->trainerKitInventory->model_name }} {{ $kit->trainerKitInventory->handover?->bast_number ? '· ' . $kit->trainerKitInventory->handover->bast_number : '' }}">
                                        {{ $kit->trainerKitInventory->handover?->bast_number ?? $kit->trainerKitInventory->model_name }}
                                    </span>
                                </div>
                                @if($kit->trainerKitInventory->warranty_expiration_date)
                                    <div class="flex justify-between items-center">
                                        <span class="text-slate-500">Garansi s.d.:</span>
                                        <span class="font-tabular text-slate-700">{{ $kit->trainerKitInventory->warranty_expiration_date->translatedFormat('d M Y') }}</span>
                                    </div>
                                @endif
                            @endif
                            <div class="flex justify-between items-center pt-1.5 border-t border-slate-200/60">
                                <span class="text-slate-500">Prefix Kunci API:</span>
                                <span class="font-mono font-medium text-slate-800">{{ $kit->activeApiKey?->key_prefix ? $kit->activeApiKey->key_prefix . '...' : 'Tidak aktif' }}</span>
                            </div>
                            @if($kit->activeApiKey?->last_used_at)
                                <div class="flex justify-between items-center text-[10px] text-slate-400">
                                    <span>Autentikasi Terakhir:</span>
                                    <span>{{ $kit->activeApiKey->last_used_at->diffForHumans() }}</span>
                                </div>
                            @endif
                        @else
                            <div class="flex justify-between items-center text-xs text-slate-500">
                                <span>Konfigurasi Jaringan:</span>
                                <span class="italic text-slate-600">Dikelola Guru / Teknisi Lab</span>
                            </div>
                        @endif

                        <div class="flex justify-between items-center pt-1.5 border-t border-slate-200/60">
                            <span class="text-slate-500">Offset Kalibrasi:</span>
                            <span class="font-mono text-[10px] text-slate-700">
                                @if(!empty($offsets))
                                    pH: {{ $offsets['ph'] ?? ($offsets['phOffset'] ?? '0.0') }} | M: {{ $offsets['humidity'] ?? ($offsets['moistureOffset'] ?? '0.0') }}% | EC: {{ $offsets['ec'] ?? ($offsets['ecOffset'] ?? '0') }}
                                @else
                                    —
                                @endif
                            </span>
                        </div>
                    </div>
                </div>

                {{-- 2-Layer Action Footer: Primary Actions + Overflow Dropdown --}}
                <div class="pt-3 border-t border-slate-100 flex items-center gap-2">
                    <a
                        href="{{ url('/iot-monitoring?device_id=' . $kit->id) }}"
                        class="flex-1 min-w-0 inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold shadow-2xs transition-colors"
                    >
                        <span>Buka Stasiun</span>
                        <i data-lucide="external-link" class="w-3 h-3 shrink-0"></i>
                    </a>

                    @if($canManageKiosk && ! empty($kit->kiosk_token))
                        <a
                            href="{{ route('display.kiosk', ['device' => $kit->code, 'token' => $kit->kiosk_token]) }}"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex items-center justify-center gap-1 px-2.5 py-2 rounded-lg border border-emerald-200 bg-emerald-50/70 hover:bg-emerald-100 text-emerald-800 text-xs font-semibold transition-colors shrink-0"
                            title="Buka Layar Kiosk Mini PC"
                        >
                            <i data-lucide="monitor" class="w-3.5 h-3.5"></i>
                            <span>Kiosk</span>
                        </a>
                    @endif

                    @can('manage', \App\Models\Media::class)
                        <a
                            href="{{ route('media.index', array_filter(['device_id' => $kit->id, 'school_id' => !empty($isSuperuser) ? $kit->school_id : null])) }}"
                            class="inline-flex items-center justify-center gap-1 px-2.5 py-2 rounded-lg bg-white hover:bg-slate-50 border border-slate-200 text-slate-700 text-xs font-medium transition-colors shrink-0"
                            title="Kelola 3 Laci Media Tanam di {{ $kit->code }}"
                        >
                            <i data-lucide="sprout" class="w-3.5 h-3.5 text-emerald-600"></i>
                            <span>Media</span>
                        </a>
                    @endcan

                    @if($hasOverflowMenu)
                        <div class="relative shrink-0" @click.outside="showMoreMenu = false">
                            <button
                                type="button"
                                @click="showMoreMenu = !showMoreMenu"
                                :aria-expanded="showMoreMenu ? 'true' : 'false'"
                                class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 hover:text-slate-900 transition-colors cursor-pointer"
                                title="Menu Pengaturan &amp; Diagnostik {{ $kit->code }}"
                                aria-label="Menu pengaturan {{ $kit->code }}"
                            >
                                <i data-lucide="more-horizontal" class="w-4 h-4"></i>
                            </button>

                            <div
                                x-show="showMoreMenu"
                                x-cloak
                                x-transition.origin.bottom.right
                                class="absolute right-0 bottom-10 z-30 w-52 bg-white rounded-xl border border-slate-200 shadow-lg py-1.5 text-xs text-slate-700"
                            >
                                @if(!auth()->user()?->isSiswa())
                                    <a
                                        href="{{ route('analytics.index', array_filter(['device_id' => $kit->id, 'school_id' => !empty($isSuperuser) ? $kit->school_id : null])) }}"
                                        class="flex items-center gap-2 px-3 py-2 hover:bg-slate-50 text-slate-700"
                                    >
                                        <i data-lucide="line-chart" class="w-3.5 h-3.5 text-slate-500"></i>
                                        <span>Analitik Agronomi</span>
                                    </a>
                                @endif

                                @if(!empty($canViewSensitiveMetadata))
                                    <button
                                        type="button"
                                        @click="showMoreMenu = false; showCalib = true"
                                        class="w-full flex items-center gap-2 px-3 py-2 hover:bg-slate-50 text-left text-slate-700 cursor-pointer"
                                    >
                                        <i data-lucide="sliders-horizontal" class="w-3.5 h-3.5 text-slate-500"></i>
                                        <span>Kalibrasi Sensor</span>
                                    </button>
                                @endif

                                @if(!empty($canManageKits))
                                    <button
                                        type="button"
                                        @click="showMoreMenu = false; showEditWorkstation = true"
                                        class="w-full flex items-center gap-2 px-3 py-2 hover:bg-slate-50 text-left text-slate-700 cursor-pointer"
                                    >
                                        <i data-lucide="edit-3" class="w-3.5 h-3.5 text-slate-500"></i>
                                        <span>Ubah Detail Unit</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="showMoreMenu = false; showBindKit = true"
                                        class="w-full flex items-center gap-2 px-3 py-2 hover:bg-slate-50 text-left text-slate-700 cursor-pointer"
                                    >
                                        <i data-lucide="package-plus" class="w-3.5 h-3.5 text-slate-500"></i>
                                        <span>{{ $kit->trainerKitInventory ? 'Ganti / Lepas Boks' : 'Pasang Boks Hardware' }}</span>
                                    </button>
                                @endif

                                @if($canManageKiosk)
                                    <form method="POST" action="{{ route('kits.kiosk-token.rotate', $kit->id) }}">
                                        @csrf
                                        <button
                                            type="submit"
                                            class="w-full flex items-center gap-2 px-3 py-2 hover:bg-slate-50 text-left text-slate-700 cursor-pointer"
                                        >
                                            <i data-lucide="link" class="w-3.5 h-3.5 text-slate-500"></i>
                                            <span>{{ ! empty($kit->kiosk_token) ? 'Reset Link Kiosk' : 'Buat Link Kiosk' }}</span>
                                        </button>
                                    </form>
                                @endif

                                @if(!empty($canRotateApiKey) || !empty($canReboot))
                                    <div class="my-1 border-t border-slate-100"></div>
                                @endif

                                @if(!empty($canRotateApiKey))
                                    <button
                                        type="button"
                                        @click="showMoreMenu = false; $dispatch('open-confirm-modal', {
                                            actionUrl: '{{ route('kits.api-key.rotate', $kit->id) }}',
                                            method: 'POST',
                                            theme: 'warning',
                                            countdown: 0,
                                            title: 'Rotasi Kunci API Trainer Kit',
                                            badge: 'Keamanan Perangkat',
                                            itemName: '{{ $kit->code }} ({{ $kit->name }})',
                                            itemDetails: 'Kunci API perangkat lama akan langsung direvokasi secara permanen. Anda perlu memasukkan kunci API baru ke firmware perangkat agar telemetri dapat terhubung kembali.',
                                            confirmText: 'Ya, Rotasi Kunci Sekarang'
                                        })"
                                        class="w-full flex items-center gap-2 px-3 py-2 hover:bg-amber-50 text-left text-amber-800 cursor-pointer"
                                    >
                                        <i data-lucide="key" class="w-3.5 h-3.5 text-amber-600"></i>
                                        <span>Rotasi API Key</span>
                                    </button>
                                @endif

                                @if(!empty($canReboot))
                                    <button
                                        type="button"
                                        @click="showMoreMenu = false; $dispatch('open-confirm-modal', {
                                            actionUrl: '{{ route('kits.reboot', $kit->id) }}',
                                            method: 'POST',
                                            theme: 'info',
                                            countdown: 0,
                                            title: 'Catat Simulasi Soft-Reboot',
                                            badge: 'Simulasi Telemetri',
                                            itemName: '{{ $kit->code }} ({{ $kit->name }})',
                                            itemDetails: 'Perintah ini akan mencatat log simulasi soft-reboot pada sistem. Karena transport fisik firmware belum terpasang, tidak ada sinyal fisik yang dikirimkan ke trainer kit.',
                                            confirmText: 'Ya, Catat Simulasi'
                                        })"
                                        class="w-full flex items-center gap-2 px-3 py-2 hover:bg-slate-50 text-left text-slate-600 cursor-pointer"
                                        title="Catat Simulasi Soft-Reboot (Transport Hardware Belum Tersedia)"
                                    >
                                        <i data-lucide="rotate-cw" class="w-3.5 h-3.5 text-slate-500"></i>
                                        <span>Catat Simulasi Reboot</span>
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Calibration Modal (Teacher / Superuser) --}}
                @if(!empty($canViewSensitiveMetadata))
                    <div
                        x-show="showCalib"
                        x-cloak
                        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs"
                    >
                        <div
                            class="bg-white rounded-xl border border-slate-200 shadow-xl max-w-md w-full p-6 space-y-4 text-left"
                        >
                            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                                <div>
                                    <h3 class="text-sm font-bold text-slate-900 font-sans">
                                        Kalibrasi Sensor — {{ $kit->code }}
                                    </h3>
                                    <p class="text-xs text-slate-500 mt-0.5">
                                        Penyetelan offset probe 7-in-1 Modbus Serial
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    @click="showCalib = false"
                                    class="text-slate-400 hover:text-slate-600"
                                >
                                    <i data-lucide="x" class="w-4 h-4"></i>
                                </button>
                            </div>

                            <form method="POST" action="{{ route('kits.calibration', $kit->id) }}" class="space-y-4">
                                @csrf
                                <div class="space-y-3">
                                    <div>
                                        <label for="phOffset_{{ $kit->id }}" class="block text-xs font-medium text-slate-700">
                                            Offset Derajat Keasaman (pH)
                                        </label>
                                        <div class="mt-1 flex items-center gap-2">
                                            <input
                                                type="number"
                                                id="phOffset_{{ $kit->id }}"
                                                name="phOffset"
                                                step="0.01"
                                                min="-5"
                                                max="5"
                                                value="{{ $offsets['ph'] ?? ($offsets['phOffset'] ?? '0.0') }}"
                                                required
                                                class="w-full px-3 py-1.5 rounded-lg border border-slate-300 text-xs font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26]"
                                            >
                                            <span class="text-xs text-slate-400 font-mono">pH</span>
                                        </div>
                                    </div>

                                    <div>
                                        <label for="moistureOffset_{{ $kit->id }}" class="block text-xs font-medium text-slate-700">
                                            Offset Kelembapan Tanah (Moisture)
                                        </label>
                                        <div class="mt-1 flex items-center gap-2">
                                            <input
                                                type="number"
                                                id="moistureOffset_{{ $kit->id }}"
                                                name="moistureOffset"
                                                step="0.1"
                                                min="-20"
                                                max="20"
                                                value="{{ $offsets['humidity'] ?? ($offsets['moistureOffset'] ?? '0.0') }}"
                                                required
                                                class="w-full px-3 py-1.5 rounded-lg border border-slate-300 text-xs font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26]"
                                            >
                                            <span class="text-xs text-slate-400 font-mono">%</span>
                                        </div>
                                    </div>

                                    <div>
                                        <label for="ecOffset_{{ $kit->id }}" class="block text-xs font-medium text-slate-700">
                                            Offset Konduktivitas Listrik (EC)
                                        </label>
                                        <div class="mt-1 flex items-center gap-2">
                                            <input
                                                type="number"
                                                id="ecOffset_{{ $kit->id }}"
                                                name="ecOffset"
                                                step="1"
                                                min="-500"
                                                max="500"
                                                value="{{ $offsets['ec'] ?? ($offsets['ecOffset'] ?? '0') }}"
                                                required
                                                class="w-full px-3 py-1.5 rounded-lg border border-slate-300 text-xs font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26]"
                                            >
                                            <span class="text-xs text-slate-400 font-mono">µS/cm</span>
                                        </div>
                                    </div>

                                    <div>
                                        <label for="reason_{{ $kit->id }}" class="block text-xs font-medium text-slate-700">
                                            Catatan / Alasan Kalibrasi
                                        </label>
                                        <input
                                            type="text"
                                            id="reason_{{ $kit->id }}"
                                            name="reason"
                                            placeholder="Misal: Kalibrasi berkala buffer pH 7.00 semester genap"
                                            class="mt-1 w-full px-3 py-1.5 rounded-lg border border-slate-300 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26]"
                                        >
                                    </div>
                                </div>

                                <div class="p-3 bg-slate-50 rounded-lg text-[11px] text-slate-600 leading-relaxed border border-slate-200/60 space-y-1">
                                    <p class="font-semibold text-slate-700">SOP Kalibrasi 7-in-1 Modbus Serial</p>
                                    <p>Gunakan larutan standar buffer pH 4.01, 7.00, 9.21 serta larutan kalibrasi EC 1413 µS/cm sebelum modul semester dimulai. Penyetelan offset dicatat atomik ke audit log sekolah.</p>
                                </div>

                                <div class="flex items-center justify-end gap-2 pt-2">
                                    <button
                                        type="button"
                                        @click="showCalib = false"
                                        class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-medium text-slate-600 hover:bg-slate-50"
                                    >
                                        Batal
                                    </button>
                                    <button
                                        type="submit"
                                        class="px-3.5 py-1.5 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold shadow-2xs transition-colors"
                                    >
                                        Simpan Kalibrasi
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                @endif

                @if(!empty($canManageKits))
                    {{-- Modal Pasang / Hubungkan Boks Hardware --}}
                    <div
                        x-show="showBindKit"
                        x-cloak
                        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs"
                    >
                        <div
                            class="bg-white rounded-2xl shadow-xl border border-slate-200/80 w-full max-w-md p-6 space-y-4"
                        >
                            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                                <div>
                                    <h3 class="font-bold text-slate-900 text-sm">Kaitkan / Lepas Boks Hardware</h3>
                                    <p class="text-xs text-slate-500">Unit Operasional: <span class="font-semibold text-slate-700">{{ $kit->name }} ({{ $kit->code }})</span></p>
                                </div>
                                <button
                                    type="button"
                                    @click="showBindKit = false"
                                    class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors"
                                >
                                    <i data-lucide="x" class="w-4 h-4"></i>
                                </button>
                            </div>

                            <form method="POST" action="{{ route('kits.bind-inventory', $kit->id) }}" class="space-y-4">
                                @csrf

                                <div class="bg-slate-50 border border-slate-200/80 rounded-lg p-3 text-xs text-slate-600 leading-relaxed">
                                    Pilih boks fisik Trainer Kit (dari inventaris aset sekolah Anda) yang terhubung ke unit operasional ini.
                                </div>

                                <div class="space-y-1.5">
                                    <label for="inventory_id_{{ $kit->id }}" class="block text-xs font-semibold text-slate-700">
                                        Pilih Unit Boks Fisik (Serial Number)
                                    </label>
                                    <select
                                        name="inventory_id"
                                        id="inventory_id_{{ $kit->id }}"
                                        class="w-full text-xs rounded-lg border-slate-300 focus:border-[#0c3c26] focus:ring-[#0c3c26]"
                                    >
                                        <option value="">-- Kosongkan (Lepas Boks dari Unit Ini) --</option>
                                        @foreach($availableInventories as $inv)
                                            <option
                                                value="{{ $inv->id }}"
                                                @selected($kit->trainerKitInventory?->id === $inv->id)
                                            >
                                                {{ $inv->serial_number }} ({{ $inv->model_name }})
                                                @if($inv->device_id && $inv->device_id !== $kit->id)
                                                    [Terhubung ke {{ $inv->device?->name ?? 'Unit Lain' }}]
                                                @elseif($inv->device_id === $kit->id)
                                                    [Terhubung ke Unit Ini]
                                                @else
                                                    [Tersedia / Belum Terhubung]
                                                @endif
                                            </option>
                                        @endforeach
                                    </select>
                                    <p class="text-[11px] text-slate-500">
                                        Memilih boks yang sedang terhubung ke unit lain akan otomatis memindahkannya ke unit ini.
                                    </p>
                                </div>

                                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                                    <button
                                        type="button"
                                        @click="showBindKit = false"
                                        class="px-3.5 py-1.5 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 text-xs font-medium transition-colors"
                                    >
                                        Batal
                                    </button>
                                    <button
                                        type="submit"
                                        class="px-3.5 py-1.5 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold shadow-2xs transition-colors"
                                    >
                                        Simpan Penempatan
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    {{-- Modal Edit Detail Unit Trainer Kit --}}
                    <div
                        x-show="showEditWorkstation"
                        x-cloak
                        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs"
                    >
                        <div
                            class="bg-white rounded-2xl shadow-xl border border-slate-200/80 w-full max-w-md p-6 space-y-4 text-left"
                        >
                            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                                <div>
                                    <h3 class="font-bold text-slate-900 text-sm">Ubah Detail Unit Trainer Kit</h3>
                                    <p class="text-xs text-slate-500 font-mono">{{ $kit->code }}</p>
                                </div>
                                <button
                                    type="button"
                                    @click="showEditWorkstation = false"
                                    class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors"
                                >
                                    <i data-lucide="x" class="w-4 h-4"></i>
                                </button>
                            </div>

                            <form method="POST" action="{{ route('kits.workstations.update', $kit->id) }}" class="space-y-3.5">
                                @csrf
                                @method('PUT')

                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama / Alias Unit Trainer Kit <span class="text-rose-500">*</span></label>
                                    <input
                                        type="text"
                                        name="name"
                                        required
                                        value="{{ $kit->name }}"
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-800 focus:bg-white focus:border-[#0c3c26]"
                                    >
                                </div>

                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">Lokasi Penempatan (Opsional)</label>
                                        <input
                                            type="text"
                                            name="bench_location"
                                            value="{{ $kit->bench_location }}"
                                            placeholder="Misal: Greenhouse A, Lab Agronomi"
                                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-800 focus:bg-white focus:border-[#0c3c26]"
                                        >
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-700 mb-1">Tipe Koneksi</label>
                                        <select
                                            name="connection_type"
                                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-800"
                                        >
                                            <option value="wifi" @selected(($kit->connection_type ?? 'wifi') === 'wifi')>Wi-Fi</option>
                                            <option value="gsm" @selected($kit->connection_type === 'gsm')>GSM / Seluler</option>
                                            <option value="lora" @selected($kit->connection_type === 'lora')>LoRaWAN</option>
                                        </select>
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan</label>
                                    <textarea
                                        name="note"
                                        rows="2"
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg p-2.5 text-slate-800"
                                    >{{ $kit->note }}</textarea>
                                </div>

                                <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer pt-1">
                                    <input type="hidden" name="is_active" value="0">
                                    <input
                                        type="checkbox"
                                        name="is_active"
                                        value="1"
                                        @checked($kit->is_active)
                                        class="rounded border-slate-300 text-[#0c3c26] focus:ring-[#0c3c26]"
                                    >
                                    <span>Aktif untuk Jadwal Praktikum &amp; Kelompok Siswa</span>
                                </label>

                                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                                    <button
                                        type="button"
                                        @click="showEditWorkstation = false"
                                        class="px-3.5 py-1.5 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 text-xs font-medium transition-colors"
                                    >
                                        Batal
                                    </button>
                                    <button
                                        type="submit"
                                        class="px-3.5 py-1.5 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold shadow-2xs transition-colors"
                                    >
                                        Simpan Perubahan
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                @endif
            </div>
        @empty
            <div class="col-span-full py-12 text-center text-slate-400 bg-white rounded-xl border border-dashed border-slate-200 p-8 space-y-3">
                <i data-lucide="cpu" class="w-8 h-8 mx-auto text-slate-300"></i>
                <div>
                    <p class="text-sm font-semibold text-slate-700">Belum Ada Unit Trainer Kit Terdaftar</p>
                    <p class="text-xs text-slate-500 max-w-md mx-auto mt-1">
                        Unit Trainer Kit yang telah diserahkan resmi melalui BAST Makerindo akan otomatis muncul di sini dan siap digunakan.
                    </p>
                </div>
                @if(!empty($isSuperuser))
                    <div>
                        <button
                            type="button"
                            @click="createWorkstationOpen = true"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                        >
                            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                            <span>Daftarkan Unit Manual</span>
                        </button>
                    </div>
                @endif
            </div>
        @endforelse
    </div>

    <x-table-pagination :paginator="$kits" class="rounded-xl border border-slate-200 mt-3" />
    </turbo-frame>

    @if(!empty($isSuperuser))
        {{-- Modal Tambah Unit Trainer Kit Manual --}}
        <div
            x-show="createWorkstationOpen"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/40 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
        >
            <div
                class="bg-white rounded-2xl shadow-xl border border-slate-200/80 w-full max-w-lg p-6 space-y-4 text-left"
            >
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="font-bold text-slate-900 text-sm">Daftarkan Unit Trainer Kit Manual</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Tambahkan unit operasional Trainer Kit ke sekolah target (untuk unit legacy atau non-BAST).</p>
                    </div>
                    <button
                        type="button"
                        @click="createWorkstationOpen = false"
                        class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors"
                    >
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>

                <form method="POST" action="{{ route('kits.workstations.store') }}" class="space-y-3.5">
                    @csrf

                    @if(!empty($isSuperuser) && $schools->isNotEmpty())
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                Sekolah Pemilik <span class="text-rose-500">*</span>
                            </label>
                            <select
                                name="school_id"
                                required
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-800 focus:bg-white focus:border-[#0c3c26]"
                            >
                                <option value="">-- Pilih Sekolah --</option>
                                @foreach($schools as $school)
                                    <option value="{{ $school->id }}" @selected((string) $selectedSchoolId === (string) $school->id)>
                                        {{ $school->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                Nama / Alias Unit <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                name="name"
                                required
                                placeholder="Misal: Bitanic Trainer Kit V2 - 001"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-800 focus:bg-white focus:border-[#0c3c26]"
                            >
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                Kode Unit (Opsional)
                            </label>
                            <input
                                type="text"
                                name="code"
                                placeholder="Otomatis jika dikosongkan"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-800 font-mono focus:bg-white focus:border-[#0c3c26]"
                            >
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Lokasi Penempatan (Opsional)</label>
                            <input
                                type="text"
                                name="bench_location"
                                placeholder="Misal: Lab Agronomi, Greenhouse A"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-800 focus:bg-white focus:border-[#0c3c26]"
                            >
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Tipe Koneksi</label>
                            <select
                                name="connection_type"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-800"
                            >
                                <option value="wifi">Wi-Fi</option>
                                <option value="gsm">GSM / Seluler</option>
                                <option value="lora">LoRaWAN</option>
                            </select>
                        </div>
                    </div>

                    @if($availableInventories->whereNull('device_id')->isNotEmpty())
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                Kaitkan Boks Fisik (Opsional)
                            </label>
                            <select
                                name="inventory_id"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-800"
                            >
                                <option value="">-- Belum Dikaitkan Boks Fisik --</option>
                                @foreach($availableInventories->whereNull('device_id') as $inv)
                                    <option value="{{ $inv->id }}">
                                        {{ $inv->serial_number }} ({{ $inv->model_name }}) [Tersedia]
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan</label>
                        <textarea
                            name="note"
                            rows="2"
                            placeholder="Catatan teknis penggunaan atau sensor..."
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg p-2.5 text-slate-800"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            @click="createWorkstationOpen = false"
                            class="px-3.5 py-1.5 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 text-xs font-medium transition-colors"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="px-4 py-1.5 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold shadow-2xs transition-colors"
                        >
                            Simpan Unit Trainer Kit
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection
