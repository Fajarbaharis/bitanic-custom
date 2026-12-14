@extends('layouts.app')

@section('content')
@php
    $hasCustomDateFilter = !empty($startDate) || !empty($endDate) || !empty($startTime) || !empty($endTime);
    $activeRange = $hasCustomDateFilter ? 'custom' : ($selectedRange ?? 'all');
    $baseFilterParams = array_filter([
        'school_id' => !empty($isSuperuser) && $selectedSchoolId ? $selectedSchoolId : null,
        'device_id' => $selectedDevice ?: null,
        'status' => ($selectedStatus ?? 'all') !== 'all' ? $selectedStatus : null,
        'provenance' => ($selectedProvenance ?? 'all') !== 'all' ? $selectedProvenance : null,
    ], fn ($v) => $v !== null && $v !== '');
@endphp

<div
    class="space-y-4"
    x-data="{
        showStats: false,
        showAlertDetails: false,
        showCustomDates: {{ $hasCustomDateFilter ? 'true' : 'false' }},
        drawerOpen: false,
        selectedRow: null,
        openDetail(row) {
            this.selectedRow = row;
            this.drawerOpen = true;
            this.$nextTick(() => {
                if (window.createIcons && window.lucideIcons) {
                    window.createIcons({ icons: window.lucideIcons });
                }
            });
        },
        closeDetail() {
            this.drawerOpen = false;
        }
    }"
    @keydown.escape.window="closeDetail()"
>
    <!-- Header & Action Bar -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="space-y-1">
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('iot')],
                ['label' => 'Riwayat Telemetri'],
            ]" />
            <h1 class="text-2xl font-bold text-slate-900 tracking-tight font-sans">
                Riwayat Telemetri
            </h1>
            <p class="text-xs text-slate-500">
                Arsip pengukuran sensor dan penelusuran deviasi Unit Trainer Kit
            </p>
        </div>

        <div class="flex items-center gap-2.5 shrink-0 flex-wrap">
            @if(!empty($isSuperuser) && $schools->isNotEmpty())
                <form method="GET" action="{{ route('telemetry.history') }}" class="flex items-center gap-2">
                    <label for="school_id" class="text-xs font-semibold text-slate-600">Sekolah:</label>
                    <select
                        id="school_id"
                        name="school_id"
                        onchange="this.form.requestSubmit()"
                        class="px-3 py-1.5 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500 shadow-2xs cursor-pointer"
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

            @if(!empty($simulationEnabled))
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-indigo-50 border border-indigo-200 text-indigo-700 text-xs font-semibold">
                    <span class="w-1.5 h-1.5 rounded-full bg-indigo-600"></span>
                    Mode Simulasi Aktif
                </span>
            @elseif(!empty($isSuperuser) && empty($simulationEnabled))
                <a
                    href="{{ route('settings.index') }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-600 text-xs font-semibold transition-colors"
                >
                    <i data-lucide="sliders-horizontal" class="w-3.5 h-3.5 text-slate-500"></i>
                    <span>Kelola Mode Simulasi</span>
                </a>
            @endif
        </div>
    </div>

    <!-- Compact Summary Strip (Replaces 8 stacked cards) -->
    <div class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 shadow-2xs flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-xs">
            <div class="flex items-center gap-2">
                <span class="text-slate-500">Rekaman Terfilter:</span>
                <span class="font-bold text-slate-900 font-tabular">{{ number_format($totalLogsCount, 0, ',', '.') }}</span>
            </div>
            <span class="hidden sm:inline text-slate-200">|</span>
            <div class="flex items-center gap-2">
                <span class="text-slate-500">Stasiun Aktif:</span>
                <span class="font-bold font-tabular {{ $onlineDevicesCount > 0 ? 'text-emerald-700' : 'text-slate-600' }}">
                    {{ $onlineDevicesCount }}/{{ $totalDevicesCount }}
                </span>
                <span class="text-[11px] text-slate-400">Kit</span>
            </div>
            <span class="hidden sm:inline text-slate-200">|</span>
            <div class="flex items-center gap-1.5">
                <i data-lucide="clock" class="w-3.5 h-3.5 text-slate-400"></i>
                <span class="font-semibold text-slate-700 truncate max-w-[260px]" title="{{ $periodLabel }}">{{ $periodLabel }}</span>
            </div>
        </div>

        @if(!empty($filteredStats))
            <button
                type="button"
                @click="showStats = !showStats"
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-[11px] font-semibold text-slate-700 transition-colors cursor-pointer"
            >
                <i data-lucide="bar-chart-2" class="w-3.5 h-3.5 text-emerald-700"></i>
                <span x-text="showStats ? 'Tutup Statistik Agregat' : 'Lihat Statistik Agregat'">Lihat Statistik Agregat</span>
            </button>
        @endif
    </div>

    @if(!empty($filteredStats))
        <!-- Collapsible Filtered Aggregate Statistics (Avg & Min-Max) -->
        <div x-show="showStats" x-cloak class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="px-3.5 py-2.5 rounded-xl bg-white border border-slate-200 flex items-center justify-between gap-2 shadow-2xs">
                <div>
                    <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Rata-rata pH</div>
                    <div class="text-sm font-bold text-slate-900 font-tabular mt-0.5">
                        {{ $filteredStats['ph']['avg'] !== null ? number_format((float) $filteredStats['ph']['avg'], 2, ',', '.') : '—' }}
                    </div>
                </div>
                <div class="text-right text-[10px] text-slate-500 font-tabular">
                    <span>Min {{ $filteredStats['ph']['min'] !== null ? number_format((float) $filteredStats['ph']['min'], 1, ',', '.') : '—' }}</span>
                    <span class="block">Maks {{ $filteredStats['ph']['max'] !== null ? number_format((float) $filteredStats['ph']['max'], 1, ',', '.') : '—' }}</span>
                </div>
            </div>

            <div class="px-3.5 py-2.5 rounded-xl bg-white border border-slate-200 flex items-center justify-between gap-2 shadow-2xs">
                <div>
                    <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Rata-rata EC</div>
                    <div class="text-sm font-bold text-slate-900 font-tabular mt-0.5">
                        {{ $filteredStats['ec']['avg'] !== null ? number_format((float) $filteredStats['ec']['avg'], 0, ',', '.') : '—' }}
                        <span class="text-[10px] font-normal text-slate-500">µS/cm</span>
                    </div>
                </div>
                <div class="text-right text-[10px] text-slate-500 font-tabular">
                    <span>Min {{ $filteredStats['ec']['min'] !== null ? number_format((float) $filteredStats['ec']['min'], 0, ',', '.') : '—' }}</span>
                    <span class="block">Maks {{ $filteredStats['ec']['max'] !== null ? number_format((float) $filteredStats['ec']['max'], 0, ',', '.') : '—' }}</span>
                </div>
            </div>

            <div class="px-3.5 py-2.5 rounded-xl bg-white border border-slate-200 flex items-center justify-between gap-2 shadow-2xs">
                <div>
                    <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Rata-rata Kelembapan</div>
                    <div class="text-sm font-bold text-slate-900 font-tabular mt-0.5">
                        {{ $filteredStats['humidity']['avg'] !== null ? number_format((float) $filteredStats['humidity']['avg'], 1, ',', '.') . '%' : '—' }}
                    </div>
                </div>
                <div class="text-right text-[10px] text-slate-500 font-tabular">
                    <span>Min {{ $filteredStats['humidity']['min'] !== null ? number_format((float) $filteredStats['humidity']['min'], 1, ',', '.') . '%' : '—' }}</span>
                    <span class="block">Maks {{ $filteredStats['humidity']['max'] !== null ? number_format((float) $filteredStats['humidity']['max'], 1, ',', '.') . '%' : '—' }}</span>
                </div>
            </div>

            <div class="px-3.5 py-2.5 rounded-xl bg-white border border-slate-200 flex items-center justify-between gap-2 shadow-2xs">
                <div>
                    <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Rata-rata Suhu</div>
                    <div class="text-sm font-bold text-slate-900 font-tabular mt-0.5">
                        {{ $filteredStats['temperature']['avg'] !== null ? number_format((float) $filteredStats['temperature']['avg'], 1, ',', '.') . '°C' : '—' }}
                    </div>
                </div>
                <div class="text-right text-[10px] text-slate-500 font-tabular">
                    <span>Min {{ $filteredStats['temperature']['min'] !== null ? number_format((float) $filteredStats['temperature']['min'], 1, ',', '.') . '°C' : '—' }}</span>
                    <span class="block">Maks {{ $filteredStats['temperature']['max'] !== null ? number_format((float) $filteredStats['temperature']['max'], 1, ',', '.') . '°C' : '—' }}</span>
                </div>
            </div>
        </div>
    @endif

    <!-- Compact Active Actionable Alert Hub (1-line banner + collapsible details) -->
    @if(!empty($isFreshAlert) && $activeAlerts->isNotEmpty())
        <div class="rounded-xl bg-amber-50/80 border border-amber-200 shadow-2xs overflow-hidden">
            <div class="px-4 py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="w-2 h-2 rounded-full bg-amber-600 animate-pulse shrink-0"></span>
                    <div class="text-xs text-amber-950 truncate">
                        <strong class="font-bold">Peringatan Deviasi Aktif</strong>
                        <span class="text-amber-800">
                            · {{ $alertDevice?->code }} ({{ $alertDevice?->name }}): {{ $activeAlerts->count() }} parameter di luar batas acuan ideal
                        </span>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button
                        type="button"
                        @click="showAlertDetails = !showAlertDetails"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-amber-300 text-amber-900 hover:bg-amber-100/60 text-[11px] font-semibold transition-colors cursor-pointer"
                    >
                        <span x-text="showAlertDetails ? 'Tutup Panduan' : 'Lihat Panduan'">Lihat Panduan</span>
                    </button>
                    <a
                        href="{{ route('iot-monitoring.index', !empty($isSuperuser) && $selectedSchoolId ? ['school_id' => $selectedSchoolId] : []) }}"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-700 hover:bg-amber-800 text-white text-[11px] font-semibold transition-colors"
                    >
                        <span>Monitoring IoT</span>
                        <i data-lucide="arrow-up-right" class="w-3 h-3"></i>
                    </a>
                </div>
            </div>

            <div x-show="showAlertDetails" x-cloak class="px-4 pb-4 pt-2 border-t border-amber-200/70 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach($activeAlerts as $alert)
                    <div class="p-3 rounded-xl bg-white border {{ $alert['severity'] === 'danger' ? 'border-rose-200' : 'border-amber-200' }} space-y-2">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <span class="text-[11px] font-bold uppercase tracking-wider {{ $alert['severity'] === 'danger' ? 'text-rose-600' : 'text-amber-700' }}">
                                    {{ $alert['parameter'] }}
                                </span>
                                <h3 class="text-xs font-bold text-slate-900 mt-0.5">{{ $alert['title'] }}</h3>
                            </div>
                            <span class="px-2 py-0.5 rounded text-[10px] font-medium uppercase {{ $alert['severity'] === 'danger' ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-amber-50 text-amber-700 border border-amber-200' }}">
                                {{ $alert['severity'] === 'danger' ? 'Kritis' : 'Peringatan' }}
                            </span>
                        </div>

                        <p class="text-xs text-slate-600 leading-relaxed">
                            <strong class="text-slate-700 font-medium">Implikasi:</strong> {{ $alert['impact'] }}
                        </p>

                        <div class="p-2 rounded-lg bg-slate-50 border border-slate-100 text-xs text-slate-700 leading-relaxed space-y-0.5">
                            <span class="font-semibold text-emerald-800 flex items-center gap-1">
                                <i data-lucide="clipboard-check" class="w-3.5 h-3.5 text-emerald-600"></i>
                                <span>Panduan Pemeriksaan:</span>
                            </span>
                            <p class="text-[11px] text-slate-600">{{ $alert['action'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Validation Error Alert Banner -->
    @if(!empty($validationError))
        <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 flex items-start gap-3 text-xs text-amber-900">
            <i data-lucide="alert-circle" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
            <div>
                <strong class="font-semibold">Kriteria filter tidak valid:</strong> {{ $validationError }}
                <p class="text-[11px] text-amber-700 mt-0.5">Silakan periksa kembali rentang tanggal atau parameter yang dimasukkan.</p>
            </div>
        </div>
    @endif

    <!-- Filter Toolbar (Quick Presets + Primary Filters + Collapsible Custom Date/Time) -->
    <div class="bg-white border border-slate-200 rounded-xl p-3.5 shadow-2xs space-y-3">
        <!-- Quick Time Presets -->
        <div class="flex flex-wrap items-center justify-between gap-2 pb-2.5 border-b border-slate-100">
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="text-[11px] font-semibold text-slate-500 mr-1">Rentang Cepat:</span>
                @foreach(['24h' => '24 Jam', '7d' => '7 Hari', '30d' => '30 Hari', 'all' => 'Semua Waktu'] as $rangeKey => $rangeLabel)
                    @php
                        $presetUrl = route('telemetry.history', array_merge($baseFilterParams, $rangeKey !== 'all' ? ['range' => $rangeKey] : []));
                        $isActivePreset = $activeRange === $rangeKey;
                    @endphp
                    <a
                        href="{{ $presetUrl }}"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition-colors {{ $isActivePreset ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                    >
                        {{ $rangeLabel }}
                    </a>
                @endforeach
            </div>

            <button
                type="button"
                @click="showCustomDates = !showCustomDates"
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-[11px] font-semibold transition-colors cursor-pointer {{ $hasCustomDateFilter ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700' }}"
            >
                <i data-lucide="calendar-range" class="w-3.5 h-3.5"></i>
                <span x-text="showCustomDates ? 'Sembunyikan Tanggal Kustom' : 'Tanggal & Jam Kustom'">Tanggal & Jam Kustom</span>
            </button>
        </div>

        <form method="GET" action="{{ route('telemetry.history') }}" class="space-y-3">
            @if(!empty($isSuperuser) && $selectedSchoolId)
                <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
            @endif
            @if(!$hasCustomDateFilter && ($selectedRange ?? 'all') !== 'all')
                <input type="hidden" name="range" value="{{ $selectedRange }}">
            @endif

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                <!-- Stasiun Device Selector -->
                <div>
                    <label for="filter_device_id" class="block text-xs font-semibold text-slate-700 mb-1">
                        Stasiun Trainer Kit
                    </label>
                    <select
                        id="filter_device_id"
                        name="device_id"
                        onchange="this.form.requestSubmit()"
                        class="w-full text-xs px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-emerald-600 transition-colors cursor-pointer"
                    >
                        <option value="">Semua Trainer Kit ({{ $devices->count() }})</option>
                        @foreach($devices as $dev)
                            <option value="{{ $dev->id }}" {{ (string) $selectedDevice === (string) $dev->id || (string) $selectedDevice === $dev->code ? 'selected' : '' }}>
                                {{ $dev->code }} — {{ $dev->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <!-- Condition Status Filter -->
                <div>
                    <label for="filter_status" class="block text-xs font-semibold text-slate-700 mb-1">
                        Status Kondisi
                    </label>
                    <select
                        id="filter_status"
                        name="status"
                        onchange="this.form.requestSubmit()"
                        class="w-full text-xs px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-emerald-600 transition-colors cursor-pointer"
                    >
                        <option value="all" {{ $selectedStatus === 'all' ? 'selected' : '' }}>Semua Status</option>
                        <option value="anomaly" {{ $selectedStatus === 'anomaly' ? 'selected' : '' }}>Hanya Anomali / Deviasi</option>
                        <option value="normal" {{ $selectedStatus === 'normal' ? 'selected' : '' }}>Hanya Normal (Ideal)</option>
                    </select>
                </div>

                <!-- Data Provenance Filter (Consistent styling) -->
                <div>
                    <label for="filter_provenance" class="block text-xs font-semibold text-slate-700 mb-1">
                        Asal Data
                    </label>
                    <select
                        id="filter_provenance"
                        name="provenance"
                        onchange="this.form.requestSubmit()"
                        class="w-full text-xs px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-emerald-600 transition-colors cursor-pointer"
                    >
                        <option value="all" {{ $selectedProvenance === 'all' ? 'selected' : '' }}>Semua Asal Data</option>
                        <option value="hardware" {{ $selectedProvenance === 'hardware' ? 'selected' : '' }}>Hardware (Perangkat Fisik)</option>
                        <option value="simulation" {{ $selectedProvenance === 'simulation' ? 'selected' : '' }}>Simulasi (Engine IoT)</option>
                        <option value="fixture" {{ $selectedProvenance === 'fixture' ? 'selected' : '' }}>Fixture (Data Pengujian)</option>
                    </select>
                </div>
            </div>

            <!-- Collapsible Custom Date & Time Filters -->
            <div x-show="showCustomDates" x-cloak class="pt-3 border-t border-slate-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <div>
                    <label for="filter_start_date" class="block text-xs font-semibold text-slate-700 mb-1">
                        Dari Tanggal (WIB)
                    </label>
                    <input
                        type="text"
                        data-datepicker
                        id="filter_start_date"
                        name="start_date"
                        value="{{ $startDate }}"
                        placeholder="DD/MM/YYYY"
                        onchange="this.form.requestSubmit()"
                        class="w-full text-xs px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-emerald-600 transition-colors font-tabular"
                    />
                </div>

                <div>
                    <label for="filter_start_time" class="block text-xs font-semibold text-slate-700 mb-1">
                        Dari Jam (WIB, Opsional)
                    </label>
                    <input
                        type="text"
                        data-timepicker
                        id="filter_start_time"
                        name="start_time"
                        value="{{ $startTime ?? '' }}"
                        placeholder="JJ:MM"
                        onchange="const d = this.form.querySelector('#filter_start_date'); if (this.value && d && !d.value) { const today = '{{ now()->setTimezone('Asia/Jakarta')->format('Y-m-d') }}'; d.value = today; d._flatpickr?.setDate(today, false); } this.form.requestSubmit();"
                        class="w-full text-xs px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-emerald-600 transition-colors font-tabular"
                    />
                </div>

                <div>
                    <label for="filter_end_date" class="block text-xs font-semibold text-slate-700 mb-1">
                        Sampai Tanggal (WIB)
                    </label>
                    <input
                        type="text"
                        data-datepicker
                        id="filter_end_date"
                        name="end_date"
                        value="{{ $endDate }}"
                        placeholder="DD/MM/YYYY"
                        onchange="this.form.requestSubmit()"
                        class="w-full text-xs px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-emerald-600 transition-colors font-tabular"
                    />
                </div>

                <div>
                    <label for="filter_end_time" class="block text-xs font-semibold text-slate-700 mb-1">
                        Sampai Jam (WIB, Opsional)
                    </label>
                    <input
                        type="text"
                        data-timepicker
                        id="filter_end_time"
                        name="end_time"
                        value="{{ $endTime ?? '' }}"
                        placeholder="JJ:MM"
                        onchange="const d = this.form.querySelector('#filter_end_date'); if (this.value && d && !d.value) { const today = '{{ now()->setTimezone('Asia/Jakarta')->format('Y-m-d') }}'; d.value = today; d._flatpickr?.setDate(today, false); } this.form.requestSubmit();"
                        class="w-full text-xs px-3 py-2 rounded-lg border border-slate-200 bg-slate-50 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-emerald-600 transition-colors font-tabular"
                    />
                </div>
            </div>
        </form>
    </div>

    <!-- Data Table -->
    <turbo-frame id="telemetry_history_table" target="_top" class="block">
    <div class="rounded-2xl bg-white border border-slate-200 shadow-2xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-slate-900">
                    Tabel Rekaman Telemetri Sensor 7-in-1
                </h2>
                <p class="text-[11px] text-slate-500">
                    Klik baris atau tombol Detail untuk melihat deviasi parameter dan metadata kalibrasi
                </p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 bg-slate-50/80 text-slate-600 font-semibold text-xs">
                        <th class="py-2.5 px-3 whitespace-nowrap">Waktu (WIB)</th>
                        <th class="py-2.5 px-3 whitespace-nowrap">Trainer Kit</th>
                        <th class="py-2.5 px-3 text-right whitespace-nowrap">pH</th>
                        <th class="py-2.5 px-3 text-right whitespace-nowrap">EC (<span class="normal-case">µS/cm</span>)</th>
                        <th class="py-2.5 px-3 text-right whitespace-nowrap">Kelembapan (%)</th>
                        <th class="py-2.5 px-3 text-right whitespace-nowrap">Suhu (°C)</th>
                        <th class="py-2.5 px-3 text-right whitespace-nowrap">N / P / K (<span class="normal-case">mg/kg</span>)</th>
                        <th class="py-2.5 px-3 text-center whitespace-nowrap">Asal Data</th>
                        <th class="py-2.5 px-3 text-center whitespace-nowrap">Status</th>
                        <th class="py-2.5 px-3 text-right whitespace-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-sans text-xs">
                    @php
                        $thresholdCache = [];
                    @endphp
                    @forelse($readings as $row)
                        @php
                            $rowSchoolId = $row->device?->school_id ?? $selectedSchoolId;
                            if ($rowSchoolId && ! isset($thresholdCache[$rowSchoolId])) {
                                $thresholdCache[$rowSchoolId] = $thresholdResolver->resolveForSchool((int) $rowSchoolId);
                            }
                            $rowThresholds = $rowSchoolId ? $thresholdCache[$rowSchoolId] : ($thresholds ?? []);
                            $classification = $alertEvaluator->classify($row, $rowSchoolId);
                            $isAnomaly = $classification['code'] === 'anomaly';
                            $ph = $row->ph !== null ? (float) $row->ph : null;
                            $ec = $row->ec !== null ? (float) $row->ec : null;
                            $hum = $row->humidity !== null ? (float) $row->humidity : null;
                            $temp = $row->temperature !== null ? (float) $row->temperature : null;
                            $n = $row->nitrogen !== null ? (float) $row->nitrogen : null;
                            $p = $row->phosphorus !== null ? (float) $row->phosphorus : null;
                            $k = $row->potassium !== null ? (float) $row->potassium : null;
                            $flow = $row->flow_rate !== null ? (float) $row->flow_rate : null;

                            $phMin = (float) ($rowThresholds['ph']['ideal_min'] ?? 6.0);
                            $phMax = (float) ($rowThresholds['ph']['ideal_max'] ?? 7.2);
                            $ecMin = (float) ($rowThresholds['ec']['ideal_min'] ?? 1000);
                            $ecMax = (float) ($rowThresholds['ec']['ideal_max'] ?? 2200);
                            $humMin = (float) ($rowThresholds['moisture']['ideal_min'] ?? 45);
                            $humMax = (float) ($rowThresholds['moisture']['ideal_max'] ?? 65);
                            $tempMin = (float) ($rowThresholds['temperature']['ideal_min'] ?? 22);
                            $tempMax = (float) ($rowThresholds['temperature']['ideal_max'] ?? 29);
                            $nMin = (float) ($rowThresholds['nitrogen']['ideal_min'] ?? 40);
                            $nMax = (float) ($rowThresholds['nitrogen']['ideal_max'] ?? 120);
                            $pMin = (float) ($rowThresholds['phosphorus']['ideal_min'] ?? 25);
                            $pMax = (float) ($rowThresholds['phosphorus']['ideal_max'] ?? 60);
                            $kMin = (float) ($rowThresholds['potassium']['ideal_min'] ?? 100);
                            $kMax = (float) ($rowThresholds['potassium']['ideal_max'] ?? 200);

                            $phOut = $ph !== null && ($ph < $phMin || $ph > $phMax);
                            $ecOut = $ec !== null && ($ec < $ecMin || $ec > $ecMax);
                            $humOut = $hum !== null && ($hum < $humMin || $hum > $humMax);
                            $tempOut = $temp !== null && ($temp < $tempMin || $temp > $tempMax);
                            $nOut = $n !== null && ($n < $nMin || $n > $nMax);
                            $pOut = $p !== null && ($p < $pMin || $p > $pMax);
                            $kOut = $k !== null && ($k < $kMin || $k > $kMax);

                            $timestampWib = $row->recorded_at
                                ? $row->recorded_at->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s')
                                : '—';

                            $drawerPayload = [
                                'id' => $row->id,
                                'timestamp' => $timestampWib,
                                'device_name' => $row->device->name ?? 'Unit Trainer Kit',
                                'device_code' => $row->device->code ?? 'DEV-'.$row->device_id,
                                'provenance' => $row->provenance ?? 'fixture',
                                'status_label' => $classification['label'],
                                'is_anomaly' => $isAnomaly,
                                'deviations' => $classification['deviations'],
                                'media_slot' => $row->media_slot,
                                'calibration_version' => $row->calibration_version,
                                'applied_offsets' => !empty($row->applied_offsets) ? $row->applied_offsets : null,
                                'raw_payload' => !empty($canInspectRaw) && !empty($row->raw_payload) ? $row->raw_payload : null,
                                'metrics' => [
                                    ['label' => 'pH Tanah', 'value' => $ph !== null ? number_format($ph, 2, ',', '.') : '—', 'ideal' => number_format($phMin, 1, ',', '.').' – '.number_format($phMax, 1, ',', '.'), 'out' => $phOut],
                                    ['label' => 'EC Nutrisi', 'value' => $ec !== null ? number_format($ec, 0, ',', '.').' µS/cm' : '—', 'ideal' => number_format($ecMin, 0, ',', '.').' – '.number_format($ecMax, 0, ',', '.').' µS/cm', 'out' => $ecOut],
                                    ['label' => 'Kelembapan Tanah', 'value' => $hum !== null ? number_format($hum, 1, ',', '.').'%' : '—', 'ideal' => number_format($humMin, 0, ',', '.').' – '.number_format($humMax, 0, ',', '.').'%', 'out' => $humOut],
                                    ['label' => 'Suhu Tanah', 'value' => $temp !== null ? number_format($temp, 1, ',', '.').'°C' : '—', 'ideal' => number_format($tempMin, 0, ',', '.').' – '.number_format($tempMax, 0, ',', '.').'°C', 'out' => $tempOut],
                                    ['label' => 'Nitrogen (N)', 'value' => $n !== null ? number_format($n, 1, ',', '.').' mg/kg' : '—', 'ideal' => number_format($nMin, 0, ',', '.').' – '.number_format($nMax, 0, ',', '.').' mg/kg', 'out' => $nOut],
                                    ['label' => 'Fosfor (P)', 'value' => $p !== null ? number_format($p, 1, ',', '.').' mg/kg' : '—', 'ideal' => number_format($pMin, 0, ',', '.').' – '.number_format($pMax, 0, ',', '.').' mg/kg', 'out' => $pOut],
                                    ['label' => 'Kalium (K)', 'value' => $k !== null ? number_format($k, 1, ',', '.').' mg/kg' : '—', 'ideal' => number_format($kMin, 0, ',', '.').' – '.number_format($kMax, 0, ',', '.').' mg/kg', 'out' => $kOut],
                                ],
                            ];
                        @endphp
                        <tr
                            class="hover:bg-slate-50/80 transition-colors cursor-pointer {{ $isAnomaly ? 'bg-amber-50/25' : '' }}"
                            @click="openDetail(@js($drawerPayload))"
                        >
                            <!-- Waktu (WIB) -->
                            <td class="py-3 px-3 whitespace-nowrap">
                                <span class="font-tabular font-semibold text-slate-800">
                                    {{ $timestampWib }}
                                </span>
                            </td>

                            <!-- Perangkat -->
                            <td class="py-3 px-3 whitespace-nowrap">
                                <div class="font-bold text-slate-900">{{ $row->device->name ?? 'Unit Trainer Kit' }}</div>
                                <div class="text-[11px] text-slate-500 font-normal">{{ $row->device->code ?? 'DEV-'.$row->device_id }}</div>
                            </td>

                            <!-- pH -->
                            <td class="py-3 px-3 text-right whitespace-nowrap">
                                @if($ph !== null)
                                    <span class="font-tabular font-bold {{ $phOut ? 'text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded border border-amber-200/60' : 'text-slate-800' }}">
                                        {{ number_format($ph, 1, ',', '.') }}
                                    </span>
                                @else
                                    <span class="font-tabular text-slate-400">—</span>
                                @endif
                            </td>

                            <!-- EC -->
                            <td class="py-3 px-3 text-right whitespace-nowrap">
                                @if($ec !== null)
                                    <span class="font-tabular font-bold {{ $ecOut ? 'text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded border border-amber-200/60' : 'text-slate-800' }}">
                                        {{ number_format($ec, 0, ',', '.') }}
                                    </span>
                                @else
                                    <span class="font-tabular text-slate-400">—</span>
                                @endif
                            </td>

                            <!-- Kelembapan Tanah -->
                            <td class="py-3 px-3 text-right whitespace-nowrap">
                                @if($hum !== null)
                                    <span class="font-tabular font-bold {{ $humOut ? 'text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded border border-amber-200/60' : 'text-slate-800' }}">
                                        {{ number_format($hum, 1, ',', '.') }}%
                                    </span>
                                @else
                                    <span class="font-tabular text-slate-400">—</span>
                                @endif
                            </td>

                            <!-- Suhu -->
                            <td class="py-3 px-3 text-right whitespace-nowrap">
                                @if($temp !== null)
                                    <span class="font-tabular font-bold {{ $tempOut ? 'text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded border border-amber-200/60' : 'text-slate-800' }}">
                                        {{ number_format($temp, 1, ',', '.') }}°C
                                    </span>
                                @else
                                    <span class="font-tabular text-slate-400">—</span>
                                @endif
                            </td>

                            <!-- NPK with individual out-of-range highlights -->
                            <td class="py-3 px-3 text-right font-tabular text-xs whitespace-nowrap">
                                <span class="{{ $nOut ? 'text-amber-700 bg-amber-50 px-1 py-0.5 rounded border border-amber-200/60 font-bold' : 'text-slate-900 font-semibold' }}">
                                    {{ $n !== null ? number_format($n, 0, ',', '.') : '—' }}
                                </span>
                                <span class="text-slate-300">/</span>
                                <span class="{{ $pOut ? 'text-amber-700 bg-amber-50 px-1 py-0.5 rounded border border-amber-200/60 font-bold' : 'text-slate-900 font-semibold' }}">
                                    {{ $p !== null ? number_format($p, 0, ',', '.') : '—' }}
                                </span>
                                <span class="text-slate-300">/</span>
                                <span class="{{ $kOut ? 'text-amber-700 bg-amber-50 px-1 py-0.5 rounded border border-amber-200/60 font-bold' : 'text-slate-900 font-semibold' }}">
                                    {{ $k !== null ? number_format($k, 0, ',', '.') : '—' }}
                                </span>
                            </td>

                            <!-- Provenance Badge -->
                            <td class="py-3 px-3 text-center whitespace-nowrap">
                                @if($row->provenance === 'hardware')
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                        Hardware
                                    </span>
                                @elseif($row->provenance === 'simulation')
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-indigo-50 text-indigo-800 border border-indigo-200">
                                        Simulasi
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                        Fixture
                                    </span>
                                @endif
                            </td>

                            <!-- Status Badge -->
                            <td class="py-3 px-3 text-center whitespace-nowrap">
                                <span class="px-2.5 py-0.5 rounded-md text-[10px] font-semibold border {{ $classification['badge_class'] }}" title="{{ implode('; ', $classification['deviations']) }}">
                                    {{ $classification['label'] }}
                                </span>
                            </td>

                            <!-- Detail Trigger -->
                            <td class="py-3 px-3 text-right whitespace-nowrap">
                                <button
                                    type="button"
                                    @click.stop="openDetail(@js($drawerPayload))"
                                    class="inline-flex items-center gap-1 px-2 py-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-[11px] font-semibold text-slate-700 transition-colors cursor-pointer"
                                >
                                    <span>Detail</span>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="py-12 text-center text-slate-400">
                                <i data-lucide="database" class="w-8 h-8 mx-auto mb-2 text-slate-300"></i>
                                @if($schoolTotalReadings === 0)
                                    <p class="text-xs font-semibold text-slate-700">Belum ada rekaman data telemetri.</p>
                                    <p class="text-[11px] text-slate-500 mt-0.5">Data telemetri akan tercatat secara otomatis saat stasiun Trainer Kit mengirimkan pembacaan sensor.</p>
                                @else
                                    <p class="text-xs font-semibold text-slate-700">Tidak ada log telemetri yang sesuai kriteria filter.</p>
                                    <p class="text-[11px] text-slate-500 mt-0.5">Coba ubah rentang tanggal, stasiun, atau filter status kondisi untuk menemukan rekaman data.</p>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-table-pagination :paginator="$readings" class="border-t border-slate-100" />
    </div>
    </turbo-frame>

    <!-- Slide-over Row Detail Drawer -->
    <div
        x-show="drawerOpen"
        x-cloak
        class="fixed inset-0 z-50 flex justify-end"
        role="dialog"
        aria-modal="true"
        aria-label="Detail Rekaman Telemetri"
    >
        <div
            class="fixed inset-0 bg-slate-900/40 backdrop-blur-[1px]"
        ></div>

        <div class="relative z-10 w-full max-w-md bg-white h-full shadow-xl border-l border-slate-200 flex flex-col">
            <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between gap-3">
                <div>
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        Inspeksi Log Telemetri
                    </div>
                    <h3 class="text-sm font-bold text-slate-900 mt-0.5" x-text="selectedRow ? `${selectedRow.device_code} — ${selectedRow.device_name}` : ''"></h3>
                    <p class="text-xs text-slate-500 font-tabular mt-0.5" x-text="selectedRow ? `${selectedRow.timestamp} (WIB)` : ''"></p>
                </div>
                <button
                    type="button"
                    @click="closeDetail()"
                    class="p-1.5 rounded-lg border border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-800 cursor-pointer"
                    aria-label="Tutup panel detail"
                >
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <div class="flex-1 overflow-y-auto p-5 space-y-5" x-show="selectedRow">
                <!-- Status & Provenance -->
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="px-2.5 py-1 rounded-md text-xs font-semibold border"
                        :class="selectedRow?.is_anomaly ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-emerald-50 text-emerald-800 border-emerald-200'"
                        x-text="selectedRow?.status_label"
                    ></span>
                    <span
                        class="px-2.5 py-1 rounded-md text-xs font-semibold border"
                        :class="{
                            'bg-emerald-50 text-emerald-800 border-emerald-200': selectedRow?.provenance === 'hardware',
                            'bg-indigo-50 text-indigo-800 border-indigo-200': selectedRow?.provenance === 'simulation',
                            'bg-slate-100 text-slate-700 border-slate-200': selectedRow?.provenance !== 'hardware' && selectedRow?.provenance !== 'simulation'
                        }"
                        x-text="selectedRow?.provenance === 'hardware' ? 'Asal: Hardware' : (selectedRow?.provenance === 'simulation' ? 'Asal: Simulasi' : 'Asal: Fixture')"
                    ></span>
                    <template x-if="selectedRow?.media_slot">
                        <span class="px-2.5 py-1 rounded-md text-xs font-semibold bg-slate-100 text-slate-700 border border-slate-200 font-tabular" x-text="`Slot Media #${selectedRow.media_slot}`"></span>
                    </template>
                </div>

                <!-- Deviations List -->
                <template x-if="selectedRow?.deviations && selectedRow.deviations.length > 0">
                    <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 space-y-1.5">
                        <div class="text-xs font-bold text-amber-900">Parameter di Luar Batas Ideal:</div>
                        <ul class="list-disc list-inside text-xs text-amber-800 space-y-1">
                            <template x-for="(dev, idx) in selectedRow.deviations" :key="idx">
                                <li x-text="dev"></li>
                            </template>
                        </ul>
                    </div>
                </template>

                <!-- Sensor Parameter Breakdown -->
                <div class="space-y-2">
                    <div class="text-xs font-bold text-slate-900">Rincian Pengukuran &amp; Acuan Ideal</div>
                    <div class="divide-y divide-slate-100 border border-slate-200 rounded-xl overflow-hidden">
                        <template x-for="(metric, idx) in (selectedRow?.metrics || [])" :key="idx">
                            <div class="px-3.5 py-2.5 flex items-center justify-between gap-3" :class="metric.out ? 'bg-amber-50/40' : 'bg-white'">
                                <div>
                                    <div class="text-xs font-semibold text-slate-800" x-text="metric.label"></div>
                                    <div class="text-[11px] text-slate-500 font-tabular" x-text="`Acuan: ${metric.ideal}`"></div>
                                </div>
                                <div class="text-right">
                                    <span
                                        class="text-xs font-bold font-tabular"
                                        :class="metric.out ? 'text-amber-700' : 'text-slate-900'"
                                        x-text="metric.value"
                                    ></span>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                @if($canInspectRaw)
                    <!-- Calibration & Raw Payload (Audit Metadata) -->
                    <template x-if="selectedRow?.calibration_version || selectedRow?.applied_offsets || selectedRow?.raw_payload">
                        <div class="space-y-2">
                            <div class="text-xs font-bold text-slate-900">Metadata Kalibrasi &amp; Payload</div>
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-2">
                                <template x-if="selectedRow?.calibration_version">
                                    <div class="flex justify-between">
                                        <span class="text-slate-500">Versi Kalibrasi</span>
                                        <span class="font-tabular font-semibold text-slate-800" x-text="`v${selectedRow.calibration_version}`"></span>
                                    </div>
                                </template>
                                <template x-if="selectedRow?.applied_offsets">
                                    <div>
                                        <div class="text-slate-500 mb-1">Offset Kalibrasi:</div>
                                        <pre class="text-[11px] font-mono bg-white p-2 rounded-lg border border-slate-200 overflow-x-auto text-slate-700" x-text="JSON.stringify(selectedRow.applied_offsets, null, 2)"></pre>
                                    </div>
                                </template>
                                <template x-if="selectedRow?.raw_payload">
                                    <div>
                                        <div class="text-slate-500 mb-1">Raw Payload:</div>
                                        <pre class="text-[11px] font-mono bg-white p-2 rounded-lg border border-slate-200 overflow-x-auto text-slate-700" x-text="JSON.stringify(selectedRow.raw_payload, null, 2)"></pre>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
