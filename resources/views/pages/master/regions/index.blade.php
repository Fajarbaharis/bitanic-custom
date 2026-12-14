@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="schoolDistributionApp(@js($distribution['map_markers']))">
    <!-- Breadcrumb & Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('partnership')],
                ['label' => 'Sekolah Mitra', 'url' => route('master.schools.index')],
                ['label' => 'Peta & Sebaran'],
            ]" />
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
                Persebaran Sekolah Mitra BITANIC
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                Sebaran institusi pengguna dan pelanggan LMS berdasarkan provinsi, kabupaten/kota, dan kecamatan.
            </p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <a
                href="{{ route('master.schools.create', ['return_to' => url()->full()]) }}"
                class="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold rounded-xl bg-[#0c3c26] text-white hover:bg-[#092d1c] shadow-xs shadow-[#0c3c26]/20 transition-colors"
            >
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Tambah Sekolah</span>
            </a>
        </div>
    </div>

    <!-- Sub-Navigation Tabs -->
    <div class="flex items-center gap-1.5 border-b border-slate-200 overflow-x-auto pb-1">
        <a
            href="{{ route('master.schools.index') }}"
            class="px-4 py-2 text-xs font-semibold border-b-2 transition-colors whitespace-nowrap border-transparent text-slate-500 hover:text-slate-800"
        >
            Daftar Sekolah
        </a>
        <a
            href="{{ route('master.regions.index') }}"
            class="px-4 py-2 text-xs font-semibold border-b-2 transition-colors whitespace-nowrap border-[#0c3c26] text-[#0c3c26]"
        >
            Peta &amp; Sebaran
        </a>
    </div>

    <!-- Notification If Unmapped Schools Exist -->
    @if($distribution['summary']['unmapped_schools_count'] > 0)
        <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200/80 text-amber-900 text-xs flex items-center justify-between gap-3">
            <div class="flex items-center gap-2.5">
                <i data-lucide="map-pin-off" class="w-4 h-4 text-amber-600 shrink-0"></i>
                <div>
                    <span class="font-semibold">{{ $distribution['summary']['unmapped_schools_count'] }} sekolah mitra</span>
                    <span>belum memiliki koordinat geografis terverifikasi. Sekolah tetap terdata dalam direktori wilayah tetapi dikecualikan dari titik peta agar tidak menghasilkan data semu.</span>
                </div>
            </div>
            <a
                href="{{ route('master.schools.index') }}"
                class="shrink-0 px-3 py-1.5 rounded-lg bg-amber-100 hover:bg-amber-200 text-amber-900 font-semibold text-[11px] transition-colors inline-flex items-center gap-1.5"
            >
                <span>Lengkapi Koordinat</span>
            </a>
        </div>
    @endif

    <!-- Toolbar Filters -->
    <div class="bg-white border border-slate-200 rounded-xl p-3 flex flex-col md:flex-row items-stretch md:items-center justify-between gap-3">
        <!-- Search Bar (Left) -->
        <form
            method="GET"
            action="{{ route('master.regions.index') }}"
            data-turbo-frame="regions_distribution_table"
            data-turbo-action="advance"
            class="flex items-center gap-2 flex-1 md:max-w-md"
            x-data="{
                search: '{{ addslashes($distribution['filters']['search'] ?? '') }}',
                isSearching: false,
                init() {
                    const frame = document.getElementById('regions_distribution_table');
                    if (frame) {
                        frame.addEventListener('turbo:before-fetch-request', () => { this.isSearching = true; });
                        frame.addEventListener('turbo:frame-load', () => { this.isSearching = false; });
                    }
                }
            }"
        >
            <input type="hidden" name="status" value="{{ $distribution['filters']['status'] }}">
            @if(!empty($distribution['filters']['province_code']))
                <input type="hidden" name="province_code" value="{{ $distribution['filters']['province_code'] }}">
            @endif
            @if(!empty($distribution['filters']['regency_code']))
                <input type="hidden" name="regency_code" value="{{ $distribution['filters']['regency_code'] }}">
            @endif
            @if(!empty($distribution['filters']['district_code']))
                <input type="hidden" name="district_code" value="{{ $distribution['filters']['district_code'] }}">
            @endif
            @if(!empty($distribution['filters']['show_archived']))
                <input type="hidden" name="show_archived" value="1">
            @endif
            <div class="relative w-full">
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
                    value="{{ $distribution['filters']['search'] }}"
                    placeholder="Cari sekolah atau wilayah..."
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
        </form>

        <!-- Status Filter Dropdown & Archive Toggle (Right) -->
        <div class="flex items-center gap-2 flex-wrap sm:flex-nowrap">
            @php
                $currentStatus = $distribution['filters']['status'] ?? 'all';
            @endphp
            <form
                method="GET"
                action="{{ route('master.regions.index') }}"
                data-turbo-frame="regions_distribution_table"
                data-turbo-action="advance"
            >
                @if(!empty($distribution['filters']['search']))
                    <input type="hidden" name="search" value="{{ $distribution['filters']['search'] }}">
                @endif
                @if(!empty($distribution['filters']['province_code']))
                    <input type="hidden" name="province_code" value="{{ $distribution['filters']['province_code'] }}">
                @endif
                @if(!empty($distribution['filters']['regency_code']))
                    <input type="hidden" name="regency_code" value="{{ $distribution['filters']['regency_code'] }}">
                @endif
                @if(!empty($distribution['filters']['district_code']))
                    <input type="hidden" name="district_code" value="{{ $distribution['filters']['district_code'] }}">
                @endif
                @if(!empty($distribution['filters']['show_archived']))
                    <input type="hidden" name="show_archived" value="1">
                @endif
                <select
                    name="status"
                    aria-label="Filter status lisensi sekolah"
                    onchange="this.form.requestSubmit()"
                    class="px-3 py-2 rounded-lg text-xs font-semibold bg-slate-50 border border-slate-200 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26] font-tabular cursor-pointer"
                >
                    <option value="all" @selected($currentStatus === 'all')>
                        Semua Mitra ({{ $distribution['summary']['total_partner_schools'] }})
                    </option>
                    <option value="active" @selected($currentStatus === 'active')>
                        Lisensi Aktif ({{ $distribution['summary']['active_license_count'] }})
                    </option>
                    <option value="pending" @selected($currentStatus === 'pending')>
                        Menunggu Efektif ({{ $distribution['summary']['pending_license_count'] }})
                    </option>
                    <option value="expired" @selected($currentStatus === 'expired')>
                        Kedaluwarsa ({{ $distribution['summary']['expired_license_count'] }})
                    </option>
                    <option value="unlicensed" @selected($currentStatus === 'unlicensed')>
                        Belum Diaktivasi ({{ $distribution['summary']['unlicensed_license_count'] ?? 0 }})
                    </option>
                </select>
            </form>

            <!-- Archived Schools Toggle -->
            @if(!empty($distribution['filters']['show_archived']))
                <a
                    href="{{ route('master.regions.index', array_diff_key(request()->query(), ['show_archived' => ''])) }}"
                    class="px-2.5 py-2 rounded-lg text-xs font-semibold whitespace-nowrap transition-colors flex items-center gap-1.5 bg-amber-100 text-amber-900 hover:bg-amber-200"
                    title="Sekolah diarsipkan sedang ditampilkan. Klik untuk menyembunyikan."
                >
                    <i data-lucide="archive" class="w-3.5 h-3.5 text-amber-700"></i>
                    <span>Termasuk Arsip</span>
                    <i data-lucide="x" class="w-3 h-3 text-amber-600"></i>
                </a>
            @else
                <a
                    href="{{ route('master.regions.index', array_merge(request()->query(), ['show_archived' => '1'])) }}"
                    class="px-2.5 py-2 rounded-lg text-xs font-medium whitespace-nowrap transition-colors flex items-center gap-1.5 bg-slate-100 text-slate-600 hover:bg-slate-200 hover:text-slate-900"
                    title="Klik untuk menyertakan sekolah yang diarsipkan pada peta"
                >
                    <i data-lucide="archive" class="w-3.5 h-3.5 text-slate-500"></i>
                    <span>Tampilkan Arsip</span>
                </a>
            @endif
        </div>
    </div>

    @if($distribution['selected_region']['has_selection'] ?? false)
    <!-- Active Region Scope Reset -->
    <div class="bg-white border border-slate-200/90 rounded-2xl p-3 px-4 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
        <div class="flex items-center flex-wrap gap-2 text-slate-700">
            @foreach($distribution['breadcrumbs'] as $idx => $bc)
                @if($idx > 0)
                    <span class="text-slate-300">/</span>
                @endif
                @if($bc['active'] && $loop->last)
                    <span class="font-bold text-[#0c3c26] bg-emerald-50 border border-emerald-200 px-2 py-0.5 rounded-lg flex items-center gap-1">
                        <i data-lucide="map-pin" class="w-3 h-3 text-emerald-600"></i>
                        <span>{{ $bc['label'] }}</span>
                    </span>
                @else
                    <a
                        href="{{ route('master.regions.index', array_filter(['status' => $distribution['filters']['status'], 'search' => $distribution['filters']['search'], 'province_code' => $bc['province_code'], 'regency_code' => $bc['regency_code'], 'district_code' => $bc['district_code']])) }}"
                        class="text-slate-600 hover:text-[#0c3c26] font-medium hover:underline transition-colors"
                    >
                        {{ $bc['label'] }}
                    </a>
                @endif
            @endforeach
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <span class="text-[11px] text-slate-500 font-medium">Filter wilayah aktif</span>
            <a
                href="{{ route('master.regions.index', array_filter(['status' => $distribution['filters']['status'], 'search' => $distribution['filters']['search']])) }}"
                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-semibold transition-colors"
                title="Tampilkan seluruh sekolah mitra di semua provinsi"
            >
                <i data-lucide="x" class="w-3 h-3 text-slate-500"></i>
                <span>Tampilkan Seluruh Wilayah</span>
            </a>
        </div>
    </div>
    @endif

    <!-- SPLIT-SCREEN: INTERACTIVE MAP (LEFT) & COMPACT SCHOOL DIRECTORY (RIGHT) -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
        <!-- LEFT: INTERACTIVE INDONESIA MAP -->
        <div class="xl:col-span-7 xl:sticky xl:top-4 bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                    <i data-lucide="map-pin" class="w-4 h-4 text-emerald-600"></i>
                    <span>Peta Sebaran Sekolah Mitra</span>
                </h2>

                <!-- Center Map Button -->
                <div class="flex items-center gap-2 text-xs shrink-0">
                    <button
                        type="button"
                        @click="resetMapZoom()"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 transition-colors cursor-pointer"
                        title="Pusatkan kembali peta ke seluruh Indonesia"
                    >
                        <i data-lucide="scan" class="w-3.5 h-3.5"></i>
                        <span>Pusatkan</span>
                    </button>
                </div>
            </div>

            <!-- Leaflet Map Container -->
            <div class="relative w-full h-[420px] sm:h-[460px] xl:h-[580px] bg-slate-100">
                <div class="w-full h-full" id="school-distribution-map" x-ref="mapContainer">
                    <!-- Non-map fallback while loading / if offline -->
                    <div x-show="!mapLoaded" class="absolute inset-0 flex items-center justify-center bg-slate-50 text-slate-400">
                        <div class="flex flex-col items-center">
                            <i data-lucide="loader-2" class="w-8 h-8 animate-spin text-emerald-600 mb-2"></i>
                            <p class="text-xs font-medium text-slate-600">Memuat peta sebaran sekolah mitra...</p>
                        </div>
                    </div>
                </div>

                <!-- Pinned Collapsible Map Legend (Top-Right) -->
                <div x-data="{ legendOpen: true }" style="z-index: 1000;" class="absolute top-3 right-3 bg-white/95 backdrop-blur-xs border border-slate-200 rounded-lg shadow-sm text-[11px] text-slate-700 min-w-[155px] pointer-events-auto">
                    <button
                        type="button"
                        @click="legendOpen = !legendOpen"
                        class="w-full flex items-center justify-between gap-2 px-2.5 py-1.5 font-semibold text-slate-800 hover:bg-slate-50 rounded-lg transition-colors cursor-pointer"
                        :aria-expanded="legendOpen"
                    >
                        <span>Legenda Peta</span>
                        <svg
                            class="w-3.5 h-3.5 text-slate-500 transition-transform duration-150"
                            :class="legendOpen ? 'rotate-180' : ''"
                            viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                        >
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                    </button>

                    <div x-show="legendOpen" x-transition.opacity.duration.150ms class="px-2.5 pb-2 pt-1 border-t border-slate-100 space-y-1.5">
                        <div class="flex items-center gap-2">
                            <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="#15803d" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3" fill="white"></circle></svg>
                            <span>Aktif</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="#d97706" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3" fill="white"></circle></svg>
                            <span>Menunggu Efektif</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="#e11d48" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3" fill="white"></circle></svg>
                            <span>Kedaluwarsa</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="#64748b" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3" fill="white"></circle></svg>
                            <span>Belum Diaktivasi</span>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- RIGHT: COMPACT SCHOOL DIRECTORY -->
        <turbo-frame id="regions_distribution_table" target="_top" class="block xl:col-span-5 min-w-0">
            <div class="bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden">
                <div class="overflow-x-auto overflow-y-auto xl:max-h-[580px]">
                    <table class="w-full text-left border-collapse">
                        <thead class="sticky top-0 z-10 bg-slate-50/95 backdrop-blur-xs">
                            <tr class="border-b border-slate-200 text-[11px] font-semibold text-slate-500 uppercase tracking-wider">
                                <th class="py-2.5 px-3.5">Sekolah &amp; Wilayah</th>
                                <th class="py-2.5 px-3.5 text-right whitespace-nowrap">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs">
                            @forelse($schools as $s)
                                <tr
                                    id="school-row-{{ $s['id'] }}"
                                    @if($s['has_coordinates'])
                                        @click="focusSchoolOnMap({{ $s['id'] }})"
                                        title="Klik untuk memfokuskan sekolah pada peta"
                                    @endif
                                    :class="selectedSchoolId === {{ $s['id'] }} ? 'bg-emerald-50/70' : '{{ $s['has_coordinates'] ? 'hover:bg-slate-50/80' : '' }}'"
                                    class="transition-colors {{ $s['has_coordinates'] ? 'cursor-pointer' : '' }}"
                                >
                                    <td class="py-2.5 px-3.5 align-top">
                                        <div class="font-bold text-slate-900 leading-snug">{{ $s['name'] }}</div>
                                        <div class="text-[11px] text-slate-500 mt-0.5">
                                            {{ $s['regency_name'] }}, {{ $s['province_name'] }}
                                        </div>
                                        @if(($s['coordinate_status'] ?? '') === 'unverified')
                                            <div class="mt-1 text-[10px] font-medium text-amber-700">
                                                Koordinat belum diverifikasi
                                            </div>
                                        @elseif(($s['coordinate_status'] ?? '') !== 'verified')
                                            <div class="mt-1 text-[10px] text-slate-400">
                                                Tanpa koordinat peta
                                            </div>
                                        @endif
                                    </td>

                                    <td class="py-2.5 px-3.5 align-top text-right whitespace-nowrap">
                                        @if($s['license_status'] === 'active')
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                <span>Aktif</span>
                                            </span>
                                            <div class="text-[10px] text-slate-400 font-tabular mt-1">Sisa {{ $s['days_remaining'] }} hr</div>
                                        @elseif($s['license_status'] === 'pending')
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                                <span>Menunggu</span>
                                            </span>
                                            @if(!empty($s['start_date']))
                                                <div class="text-[10px] text-slate-400 font-tabular mt-1">{{ \Carbon\Carbon::parse($s['start_date'])->format('d M Y') }}</div>
                                            @endif
                                        @elseif($s['license_status'] === 'unlicensed')
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-slate-500"></span>
                                                <span>Belum Diaktivasi</span>
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 text-rose-800 border border-rose-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                                <span>Kedaluwarsa</span>
                                            </span>
                                            @if(!empty($s['expiration_date']))
                                                <div class="text-[10px] text-slate-400 font-tabular mt-1">{{ \Carbon\Carbon::parse($s['expiration_date'])->format('d M Y') }}</div>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="2" class="py-8 text-center text-slate-400">
                                        <div class="flex flex-col items-center justify-center">
                                            <i data-lucide="school" class="w-8 h-8 text-slate-300 mb-2"></i>
                                            <p class="text-sm font-medium text-slate-700">Tidak ada sekolah mitra yang cocok</p>
                                            <p class="text-xs text-slate-400 mt-0.5">Ubah filter status lisensi atau kata kunci pencarian.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <x-table-pagination :paginator="$schools" />
            </div>
        </turbo-frame>
    </div>
</div>

<script>
function schoolDistributionApp(markersData) {
    return {
        map: null,
        markersGroup: null,
        markerMap: {},
        mapLoaded: false,
        selectedSchoolId: null,
        markers: markersData,

        init() {
            this.$nextTick(() => {
                this.initMap();
            });
        },

        initMap() {
            if (typeof L === 'undefined') {
                console.warn('Leaflet library is not loaded');
                return;
            }

            const container = this.$refs.mapContainer;
            if (!container) return;

            // Center of Indonesia: [-2.5, 118.0], zoom: 5
            this.map = L.map(container, {
                zoomControl: true,
                scrollWheelZoom: true,
                attributionControl: false,
            }).setView([-2.5489, 118.0149], 5);

            // Official OpenStreetMap Tile Layer (100% Free, No API Key Required)
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19
            }).addTo(this.map);

            this.markersGroup = L.featureGroup().addTo(this.map);

            // Populate markers
            this.plotMarkers();

            this.mapLoaded = true;

            // Keep Leaflet sized properly across responsive split-screen resizes
            if (typeof ResizeObserver !== 'undefined') {
                const ro = new ResizeObserver(() => {
                    if (this.map) {
                        this.map.invalidateSize();
                    }
                });
                ro.observe(container);
            }

            // Fit bounds if markers exist
            if (this.markers && this.markers.length > 0) {
                setTimeout(() => {
                    this.map.invalidateSize();
                    try {
                        this.map.fitBounds(this.markersGroup.getBounds().pad(0.15));
                    } catch (e) {
                        // ignore single marker bounds issue
                    }
                }, 300);
            }
        },

        plotMarkers() {
            this.markersGroup.clearLayers();
            this.markerMap = {};

            this.markers.forEach(item => {
                if (!item.lat || !item.lng) return;

                const pinColor = (item.status === 'archived' || item.status === 'unlicensed') ? '#64748b' : (item.status === 'active' ? '#15803d' : (item.status === 'pending' ? '#d97706' : '#e11d48'));

                const customIcon = L.divIcon({
                    className: 'custom-school-marker',
                    html: `
                        <div style="background-color: ${pinColor}; width: 28px; height: 28px; border-radius: 50%; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.25); border: 2px solid #ffffff; cursor: pointer;">
                            <svg style="width: 14px; height: 14px; color: #ffffff;" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-8-4.5-8-11.8A8 8 0 0 1 12 2a8 8 0 0 1 8 7.2c0 7.3-8 11.8-8 11.8z"/>
                                <circle cx="12" cy="10" r="3"/>
                            </svg>
                        </div>
                    `,
                    iconSize: [28, 28],
                    iconAnchor: [14, 28],
                    popupAnchor: [0, -28]
                });

                const marker = L.marker([item.lat, item.lng], { icon: customIcon });

                // Construct popup safely using DOM methods to prevent any persistent XSS
                const popup = document.createElement('div');
                popup.style.fontFamily = 'Inter, sans-serif';
                popup.style.minWidth = '220px';
                popup.style.padding = '4px';

                const titleEl = document.createElement('div');
                titleEl.style.fontSize = '13px';
                titleEl.style.fontWeight = '700';
                titleEl.style.color = '#0f172a';
                titleEl.style.marginBottom = '2px';
                titleEl.textContent = item.name || '';
                popup.appendChild(titleEl);

                const metaEl = document.createElement('div');
                metaEl.style.fontSize = '11px';
                metaEl.style.color = '#64748b';
                metaEl.style.marginBottom = '6px';
                metaEl.textContent = `NPSN: ${item.npsn || '—'} • ${item.regency || ''}, ${item.province || ''}`;
                popup.appendChild(metaEl);

                const badgeRow = document.createElement('div');
                badgeRow.style.display = 'flex';
                badgeRow.style.alignItems = 'center';
                badgeRow.style.justifyContent = 'space-between';
                badgeRow.style.marginBottom = '8px';
                badgeRow.style.fontSize = '11px';

                const statusBadge = document.createElement('span');
                statusBadge.style.fontWeight = '600';
                statusBadge.style.padding = '2px 8px';
                statusBadge.style.borderRadius = '9999px';
                if (item.status === 'archived' || item.status === 'unlicensed') {
                    statusBadge.style.background = '#f1f5f9';
                    statusBadge.style.color = '#475569';
                    statusBadge.style.border = '1px solid #cbd5e1';
                } else if (item.status === 'active') {
                    statusBadge.style.background = '#dcfce7';
                    statusBadge.style.color = '#166534';
                } else if (item.status === 'pending') {
                    statusBadge.style.background = '#fef3c7';
                    statusBadge.style.color = '#92400e';
                } else {
                    statusBadge.style.background = '#ffe4e6';
                    statusBadge.style.color = '#9f1239';
                }
                statusBadge.textContent = item.status_label || '';
                badgeRow.appendChild(statusBadge);

                const kitCount = document.createElement('span');
                kitCount.style.color = '#475569';
                kitCount.style.fontWeight = '500';
                kitCount.textContent = `${item.kits_count || 0} Kit`;
                badgeRow.appendChild(kitCount);
                popup.appendChild(badgeRow);

                const licenseRow = document.createElement('div');
                licenseRow.style.fontSize = '11px';
                licenseRow.style.color = '#64748b';
                licenseRow.style.marginBottom = '8px';
                licenseRow.textContent = 'Lisensi: ';
                const strongLic = document.createElement('strong');
                strongLic.textContent = item.license_number || '—';
                licenseRow.appendChild(strongLic);
                popup.appendChild(licenseRow);

                const linkBtn = document.createElement('a');
                let targetUrl = '#';
                if (typeof item.detail_url === 'string' && (item.detail_url.startsWith('/') || item.detail_url.startsWith(window.location.origin))) {
                    targetUrl = item.detail_url;
                }
                linkBtn.setAttribute('href', targetUrl);
                linkBtn.style.display = 'block';
                linkBtn.style.textAlign = 'center';
                linkBtn.style.backgroundColor = '#0c3c26';
                linkBtn.style.color = '#ffffff';
                linkBtn.style.padding = '6px 12px';
                linkBtn.style.borderRadius = '6px';
                linkBtn.style.fontSize = '11px';
                linkBtn.style.fontWeight = '600';
                linkBtn.style.textDecoration = 'none';
                linkBtn.textContent = 'Lihat Detail Sekolah';
                popup.appendChild(linkBtn);

                marker.bindPopup(popup, {
                    autoPanPaddingTopLeft: [56, 20],
                    autoPanPaddingBottomRight: [20, 20]
                });
                marker.on('popupopen', () => {
                    this.selectedSchoolId = item.id;
                });
                this.markersGroup.addLayer(marker);
                this.markerMap[item.id] = marker;
            });
        },

        focusSchoolOnMap(schoolId) {
            const marker = this.markerMap[schoolId];
            if (marker && this.map) {
                this.selectedSchoolId = schoolId;
                const targetLatLng = marker.getLatLng();
                const targetZoom = 14;

                if (this._pendingFocusHandler) {
                    this.map.off('moveend', this._pendingFocusHandler);
                    this._pendingFocusHandler = null;
                }

                this.map.stop();
                this.map.closePopup();
                this.map.invalidateSize();

                const isAlreadyCentered =
                    this.map.getZoom() === targetZoom &&
                    this.map.getCenter().distanceTo(targetLatLng) < 5;

                if (isAlreadyCentered) {
                    marker.openPopup();
                } else {
                    this._pendingFocusHandler = () => {
                        this._pendingFocusHandler = null;
                        marker.openPopup();
                    };
                    this.map.once('moveend', this._pendingFocusHandler);
                    this.map.setView(targetLatLng, targetZoom, { animate: true });
                }

                const container = this.$refs.mapContainer;
                if (container && window.innerWidth < 1280) {
                    container.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            }
        },

        resetMapZoom() {
            this.selectedSchoolId = null;
            if (this.map && this.markersGroup) {
                this.map.closePopup();
                try {
                    this.map.fitBounds(this.markersGroup.getBounds().pad(0.15));
                } catch (e) {
                    this.map.setView([-2.5489, 118.0149], 5);
                }
            }
        }
    };
}
</script>
@endsection
