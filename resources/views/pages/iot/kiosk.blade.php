<!DOCTYPE html>
<html lang="id" class="h-full antialiased bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Layar Kiosk {{ $device->code }} — Bitanic</title>
    <link rel="icon" type="image/png" href="{{ asset('logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        .kiosk-flip-perspective {
            perspective: 1200px;
        }
        .kiosk-flip-inner {
            position: relative;
            transform-style: preserve-3d;
            transition: transform 0.55s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .kiosk-flip-inner.is-flipped {
            transform: rotateY(180deg);
        }
        .kiosk-flip-face {
            backface-visibility: hidden;
            -webkit-backface-visibility: hidden;
        }
        .kiosk-flip-back {
            position: absolute;
            inset: 0;
            transform: rotateY(180deg);
        }
        /* Fix Chromium nested preserve-3d / backface-visibility bug inside CSS3DRenderer iframe */
        .kiosk-embed-3d .kiosk-flip-perspective {
            perspective: none;
        }
        .kiosk-embed-3d .kiosk-flip-inner,
        .kiosk-embed-3d .kiosk-flip-inner.is-flipped {
            transform-style: flat;
            transform: none;
            transition: none;
        }
        .kiosk-embed-3d .kiosk-flip-face {
            backface-visibility: visible;
            -webkit-backface-visibility: visible;
        }
        .kiosk-embed-3d .kiosk-flip-back {
            position: relative;
            inset: auto;
            transform: none;
            display: none;
        }
        .kiosk-embed-3d .kiosk-flip-inner.is-flipped .kiosk-flip-front {
            display: none;
        }
        .kiosk-embed-3d .kiosk-flip-inner.is-flipped .kiosk-flip-back {
            display: flex;
        }
    </style>
    <script>
        if (window.self !== window.top) {
            document.documentElement.classList.add('kiosk-embed-3d');
        }
    </script>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 font-sans selection:bg-emerald-100 selection:text-emerald-900">
    @php
        $physicalCards = [
            [
                'key' => 'ph',
                'field' => 'ph',
                'title' => 'pH Tanah',
                'unit' => 'pH',
                'decimals' => 2,
                'accent' => '#059669',
                'cardClass' => 'bg-emerald-100 border-emerald-300',
                'trackColor' => 'rgba(5, 150, 105, 0.18)',
            ],
            [
                'key' => 'moisture',
                'field' => 'moisture',
                'title' => 'Kelembapan Tanah',
                'unit' => '%',
                'decimals' => 1,
                'accent' => '#0284c7',
                'cardClass' => 'bg-sky-100 border-sky-300',
                'trackColor' => 'rgba(2, 132, 199, 0.18)',
            ],
            [
                'key' => 'ec',
                'field' => 'ec',
                'title' => 'EC Tanah',
                'unit' => 'µS/cm',
                'decimals' => 0,
                'accent' => '#0d9488',
                'cardClass' => 'bg-teal-100 border-teal-300',
                'trackColor' => 'rgba(13, 148, 136, 0.18)',
            ],
            [
                'key' => 'temperature',
                'field' => 'temperature',
                'title' => 'Suhu Tanah',
                'unit' => '°C',
                'decimals' => 1,
                'accent' => '#ea580c',
                'cardClass' => 'bg-orange-100 border-orange-300',
                'trackColor' => 'rgba(234, 88, 12, 0.18)',
            ],
        ];

        $nutrientCards = [
            [
                'key' => 'nitrogen',
                'field' => 'n',
                'title' => 'Nitrogen (N)',
                'unit' => 'mg/kg',
                'decimals' => 0,
                'accent' => '#16a34a',
                'cardClass' => 'bg-green-100 border-green-300',
                'trackColor' => 'rgba(22, 163, 74, 0.18)',
            ],
            [
                'key' => 'phosphorus',
                'field' => 'p',
                'title' => 'Fosfor (P)',
                'unit' => 'mg/kg',
                'decimals' => 0,
                'accent' => '#ca8a04',
                'cardClass' => 'bg-amber-100 border-amber-300',
                'trackColor' => 'rgba(202, 138, 4, 0.18)',
            ],
            [
                'key' => 'potassium',
                'field' => 'k',
                'title' => 'Kalium (K)',
                'unit' => 'mg/kg',
                'decimals' => 0,
                'accent' => '#7c3aed',
                'cardClass' => 'bg-violet-100 border-violet-300',
                'trackColor' => 'rgba(124, 58, 237, 0.18)',
            ],
        ];

        $allChartsMeta = array_merge($physicalCards, $nutrientCards);
    @endphp

    <div
        class="max-w-[1600px] mx-auto px-4 sm:px-6 py-4 sm:py-5 space-y-6"
        x-data="kioskDisplay({
            telemetryUrl: @js(route('display.kiosk.telemetry', ['device' => $device->code, 'token' => $kioskToken])),
            baseIntervalMs: @js($intervalSeconds * 1000),
            initialPayload: @js($initialPayload),
            initialReadings: @js($initialReadings),
            chartsMeta: @js($allChartsMeta),
        })"
        x-init="init()"
    >
        {{-- ZONA 1: 7 KARTU GAUGE LINGKARAN SOLID (4 UTAMA + 3 NPK) --}}
        <section class="space-y-4" aria-label="Pembacaan Sensor Terkini">
            {{-- Grup 1: 4 Parameter Fisik & Kimia Utama --}}
            <div class="space-y-2.5">
                <div class="flex items-center justify-between gap-2 px-0.5">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500">Kondisi fisik &amp; kimia tanah</h2>
                    <span class="text-xs font-medium text-slate-600" x-text="thresholdSourceLabel()"></span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    @foreach($physicalCards as $card)
                        <div
                            @click="toggleCardFlip('{{ $card['key'] }}')"
                            role="button"
                            tabindex="0"
                            @keydown.enter.prevent="toggleCardFlip('{{ $card['key'] }}')"
                            @keydown.space.prevent="toggleCardFlip('{{ $card['key'] }}')"
                            :aria-pressed="Boolean(flippedCards['{{ $card['key'] }}']).toString()"
                            class="kiosk-flip-perspective cursor-pointer select-none"
                        >
                            <div
                                class="kiosk-flip-inner h-full"
                                :class="{ 'is-flipped': flippedCards['{{ $card['key'] }}'] }"
                            >
                                {{-- SISI DEPAN: GAUGE RADIAL --}}
                                <div
                                    class="kiosk-flip-face kiosk-flip-front rounded-2xl border shadow-2xs p-4 sm:p-5 flex flex-col justify-between gap-2 h-full transition-shadow hover:shadow-sm {{ $card['cardClass'] }}"
                                    :class="flippedCards['{{ $card['key'] }}'] ? 'pointer-events-none' : ''"
                                >
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-sm font-bold text-slate-900 truncate">{{ $card['title'] }}</span>
                                        <span
                                            class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white border border-slate-200/90 text-[11px] font-semibold shrink-0"
                                            :class="statusTextClass('{{ $card['key'] }}', '{{ $card['field'] }}')"
                                        >
                                            <span class="w-1.5 h-1.5 rounded-full" :class="statusDotClass('{{ $card['key'] }}', '{{ $card['field'] }}')"></span>
                                            <span x-text="statusLabel('{{ $card['key'] }}', '{{ $card['field'] }}')"></span>
                                        </span>
                                    </div>

                                    {{-- Radial 240° Precision Dial --}}
                                    <div class="relative mx-auto w-full max-w-[210px] my-1">
                                        <svg viewBox="0 0 160 126" class="w-full h-auto block overflow-visible" aria-hidden="true">
                                            {{-- Base Track (-210° to +30°) --}}
                                            <path
                                                :d="arcPath(80, 80, 58, -210, 30)"
                                                fill="none"
                                                stroke="{{ $card['trackColor'] }}"
                                                stroke-width="11"
                                                stroke-linecap="round"
                                            />
                                            {{-- Ideal Safe Band --}}
                                            <path
                                                :d="idealArcPath('{{ $card['key'] }}', 80, 80, 58)"
                                                fill="none"
                                                stroke="rgba(16, 185, 129, 0.34)"
                                                stroke-width="11"
                                                stroke-linecap="round"
                                            />
                                            {{-- Active Value Arc --}}
                                            <path
                                                x-show="hasVal('{{ $card['field'] }}')"
                                                :d="valueArcPath('{{ $card['key'] }}', '{{ $card['field'] }}', 80, 80, 58)"
                                                fill="none"
                                                :stroke="gaugeStrokeColor('{{ $card['key'] }}', '{{ $card['field'] }}')"
                                                stroke-width="11"
                                                stroke-linecap="round"
                                            />
                                            {{-- Knob Marker --}}
                                            <circle
                                                x-show="hasVal('{{ $card['field'] }}')"
                                                :cx="knobPoint('{{ $card['key'] }}', '{{ $card['field'] }}', 80, 80, 58).x"
                                                :cy="knobPoint('{{ $card['key'] }}', '{{ $card['field'] }}', 80, 80, 58).y"
                                                r="5.5"
                                                fill="#ffffff"
                                                :stroke="gaugeStrokeColor('{{ $card['key'] }}', '{{ $card['field'] }}')"
                                                stroke-width="3"
                                            />
                                        </svg>

                                        <div class="absolute inset-0 flex flex-col items-center justify-center pt-5 text-center pointer-events-none">
                                            <span
                                                class="text-2xl sm:text-[28px] font-bold tracking-tight font-tabular leading-none"
                                                :class="valueColorClass('{{ $card['key'] }}', '{{ $card['field'] }}')"
                                                x-text="fmt(latest?.{{ $card['field'] }}, {{ $card['decimals'] }})"
                                            >—</span>
                                            <span class="text-xs font-semibold text-slate-600 mt-1">{{ $card['unit'] }}</span>
                                            <span
                                                x-show="trendInfo('{{ $card['field'] }}').hasTrend"
                                                x-text="trendInfo('{{ $card['field'] }}').text"
                                                :class="trendInfo('{{ $card['field'] }}').colorClass"
                                                class="mt-1 text-[10px] font-semibold font-tabular leading-none"
                                                title="Perubahan dibanding pembacaan sebelumnya"
                                            ></span>
                                        </div>
                                    </div>

                                    <div class="space-y-1">
                                        <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-900/10 text-[11px] text-slate-700 font-tabular">
                                            <span x-text="scaleEndpoint('{{ $card['key'] }}', 'min')"></span>
                                            <span class="font-semibold text-slate-800 truncate" x-text="idealText('{{ $card['key'] }}', '{{ $card['unit'] }}')"></span>
                                            <span x-text="scaleEndpoint('{{ $card['key'] }}', 'max')"></span>
                                        </div>
                                        <div class="text-center text-[10px] font-medium text-slate-500">
                                            Ketuk kartu untuk grafik 15 titik
                                        </div>
                                    </div>
                                </div>

                                {{-- SISI BELAKANG: GRAFIK TELEMETRI 15 TITIK REAL-TIME --}}
                                <div
                                    class="kiosk-flip-face kiosk-flip-back rounded-2xl border shadow-2xs p-4 sm:p-5 flex flex-col justify-between gap-2 {{ $card['cardClass'] }}"
                                    :class="flippedCards['{{ $card['key'] }}'] ? '' : 'pointer-events-none'"
                                >
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <span class="text-sm font-bold text-slate-900 truncate block">{{ $card['title'] }}</span>
                                            <span class="text-[10px] font-tabular text-slate-600 truncate block" x-text="cardStatsText('{{ $card['field'] }}', {{ $card['decimals'] }}, '{{ $card['unit'] }}')"></span>
                                        </div>
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-white border border-slate-200 text-[10px] font-semibold text-slate-700 shrink-0">
                                            Kembali
                                        </span>
                                    </div>

                                    <div class="rounded-xl bg-white/95 border border-slate-200/90 p-2">
                                        <div x-show="recentReadingsFor('{{ $card['field'] }}').length === 0" class="h-[175px] flex items-center justify-center text-[11px] text-slate-400">
                                            Belum ada data telemetri.
                                        </div>
                                        <div x-show="recentReadingsFor('{{ $card['field'] }}').length > 0" x-ref="flipChart_{{ $card['key'] }}" class="w-full h-[175px]"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Grup 2: 3 Unsur Hara Makro (N-P-K) --}}
            <div class="space-y-2.5">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 px-0.5">Unsur hara makro (N-P-K)</h2>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    @foreach($nutrientCards as $card)
                        <div
                            @click="toggleCardFlip('{{ $card['key'] }}')"
                            role="button"
                            tabindex="0"
                            @keydown.enter.prevent="toggleCardFlip('{{ $card['key'] }}')"
                            @keydown.space.prevent="toggleCardFlip('{{ $card['key'] }}')"
                            :aria-pressed="Boolean(flippedCards['{{ $card['key'] }}']).toString()"
                            class="kiosk-flip-perspective cursor-pointer select-none"
                        >
                            <div
                                class="kiosk-flip-inner h-full"
                                :class="{ 'is-flipped': flippedCards['{{ $card['key'] }}'] }"
                            >
                                {{-- SISI DEPAN: GAUGE RADIAL --}}
                                <div
                                    class="kiosk-flip-face kiosk-flip-front rounded-2xl border shadow-2xs p-4 sm:p-5 flex flex-col justify-between gap-2 h-full transition-shadow hover:shadow-sm {{ $card['cardClass'] }}"
                                    :class="flippedCards['{{ $card['key'] }}'] ? 'pointer-events-none' : ''"
                                >
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-sm font-bold text-slate-900 truncate">{{ $card['title'] }}</span>
                                        <span
                                            class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white border border-slate-200/90 text-[11px] font-semibold shrink-0"
                                            :class="statusTextClass('{{ $card['key'] }}', '{{ $card['field'] }}')"
                                        >
                                            <span class="w-1.5 h-1.5 rounded-full" :class="statusDotClass('{{ $card['key'] }}', '{{ $card['field'] }}')"></span>
                                            <span x-text="statusLabel('{{ $card['key'] }}', '{{ $card['field'] }}')"></span>
                                        </span>
                                    </div>

                                    <div class="relative mx-auto w-full max-w-[190px] my-1">
                                        <svg viewBox="0 0 160 124" class="w-full h-auto block overflow-visible" aria-hidden="true">
                                            <path
                                                :d="arcPath(80, 78, 54, -210, 30)"
                                                fill="none"
                                                stroke="{{ $card['trackColor'] }}"
                                                stroke-width="10"
                                                stroke-linecap="round"
                                            />
                                            <path
                                                :d="idealArcPath('{{ $card['key'] }}', 80, 78, 54)"
                                                fill="none"
                                                stroke="rgba(16, 185, 129, 0.34)"
                                                stroke-width="10"
                                                stroke-linecap="round"
                                            />
                                            <path
                                                x-show="hasVal('{{ $card['field'] }}')"
                                                :d="valueArcPath('{{ $card['key'] }}', '{{ $card['field'] }}', 80, 78, 54)"
                                                fill="none"
                                                :stroke="gaugeStrokeColor('{{ $card['key'] }}', '{{ $card['field'] }}')"
                                                stroke-width="10"
                                                stroke-linecap="round"
                                            />
                                            <circle
                                                x-show="hasVal('{{ $card['field'] }}')"
                                                :cx="knobPoint('{{ $card['key'] }}', '{{ $card['field'] }}', 80, 78, 54).x"
                                                :cy="knobPoint('{{ $card['key'] }}', '{{ $card['field'] }}', 80, 78, 54).y"
                                                r="5"
                                                fill="#ffffff"
                                                :stroke="gaugeStrokeColor('{{ $card['key'] }}', '{{ $card['field'] }}')"
                                                stroke-width="3"
                                            />
                                        </svg>

                                        <div class="absolute inset-0 flex flex-col items-center justify-center pt-5 text-center pointer-events-none">
                                            <span
                                                class="text-2xl sm:text-[26px] font-bold tracking-tight font-tabular leading-none"
                                                :class="valueColorClass('{{ $card['key'] }}', '{{ $card['field'] }}')"
                                                x-text="fmt(latest?.{{ $card['field'] }}, {{ $card['decimals'] }})"
                                            >—</span>
                                            <span class="text-[11px] font-semibold text-slate-600 mt-1">{{ $card['unit'] }}</span>
                                            <span
                                                x-show="trendInfo('{{ $card['field'] }}').hasTrend"
                                                x-text="trendInfo('{{ $card['field'] }}').text"
                                                :class="trendInfo('{{ $card['field'] }}').colorClass"
                                                class="mt-1 text-[10px] font-semibold font-tabular leading-none"
                                                title="Perubahan dibanding pembacaan sebelumnya"
                                            ></span>
                                        </div>
                                    </div>

                                    <div class="space-y-1">
                                        <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-900/10 text-[11px] text-slate-700 font-tabular">
                                            <span x-text="scaleEndpoint('{{ $card['key'] }}', 'min')"></span>
                                            <span class="font-semibold text-slate-800 truncate" x-text="idealText('{{ $card['key'] }}', '{{ $card['unit'] }}')"></span>
                                            <span x-text="scaleEndpoint('{{ $card['key'] }}', 'max')"></span>
                                        </div>
                                        <div class="text-center text-[10px] font-medium text-slate-500">
                                            Ketuk kartu untuk grafik 15 titik
                                        </div>
                                    </div>
                                </div>

                                {{-- SISI BELAKANG: GRAFIK TELEMETRI 15 TITIK REAL-TIME --}}
                                <div
                                    class="kiosk-flip-face kiosk-flip-back rounded-2xl border shadow-2xs p-4 sm:p-5 flex flex-col justify-between gap-2 {{ $card['cardClass'] }}"
                                    :class="flippedCards['{{ $card['key'] }}'] ? '' : 'pointer-events-none'"
                                >
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <span class="text-sm font-bold text-slate-900 truncate block">{{ $card['title'] }}</span>
                                            <span class="text-[10px] font-tabular text-slate-600 truncate block" x-text="cardStatsText('{{ $card['field'] }}', {{ $card['decimals'] }}, '{{ $card['unit'] }}')"></span>
                                        </div>
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-white border border-slate-200 text-[10px] font-semibold text-slate-700 shrink-0">
                                            Kembali
                                        </span>
                                    </div>

                                    <div class="rounded-xl bg-white/95 border border-slate-200/90 p-2">
                                        <div x-show="recentReadingsFor('{{ $card['field'] }}').length === 0" class="h-[170px] flex items-center justify-center text-[11px] text-slate-400">
                                            Belum ada data telemetri.
                                        </div>
                                        <div x-show="recentReadingsFor('{{ $card['field'] }}').length > 0" x-ref="flipChart_{{ $card['key'] }}" class="w-full h-[170px]"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- ZONA 2: 7 GRAFIK TREN TERPISAH (24 JAM TERAKHIR, HINGGA 60 TITIK) --}}
        <section class="space-y-4" aria-label="Grafik Tren 24 Jam Terakhir">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-0.5">
                <div>
                    <h2 class="text-sm font-bold text-slate-900" x-text="sessionLabel ? ('Tren Sesi Aktif: ' + sessionLabel) : 'Tren 24 Jam Terakhir per Parameter'">Tren 24 Jam Terakhir per Parameter</h2>
                    <p class="text-xs text-slate-500" x-text="sessionLabel ? 'Menampilkan pembacaan khusus selama sesi jadwal praktikum berlangsung.' : 'Pita hijau menandai rentang ideal; menampilkan hingga 30 pembacaan terbaru untuk laci aktif.'"></p>
                </div>
                <span class="text-xs font-tabular text-slate-500" x-text="Math.min(30, readings.length) + (activeScheduleId ? ' titik data (sesi aktif)' : ' titik data (24 jam)')"></span>
            </div>

            {{-- 4 Grafik Kondisi Fisik & Kimia (2x2) --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                @foreach($physicalCards as $chart)
                    <div class="rounded-2xl bg-white border border-slate-200 shadow-2xs p-4 sm:p-5 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: {{ $chart['accent'] }}"></span>
                                <h3 class="text-sm font-bold text-slate-900 truncate">{{ $chart['title'] }}</h3>
                                <span class="text-[11px] text-slate-400 font-tabular shrink-0">({{ $chart['unit'] }})</span>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0 text-xs font-tabular">
                                <span class="text-[11px] font-sans font-medium text-slate-400">Terkini:</span>
                                <span class="font-bold" :class="valueColorClass('{{ $chart['key'] }}', '{{ $chart['field'] }}')" x-text="fmt(latest?.{{ $chart['field'] }}, {{ $chart['decimals'] }}, ' {{ $chart['unit'] }}')">—</span>
                            </div>
                        </div>
                        <div x-show="readings.length === 0" class="h-48 flex items-center justify-center rounded-xl bg-slate-50 border border-dashed border-slate-200 text-xs text-slate-500">
                            Belum ada data dalam 24 jam terakhir untuk laci ini.
                        </div>
                        <div x-show="readings.length > 0" x-ref="chart_{{ $chart['key'] }}" class="w-full h-48"></div>
                    </div>
                @endforeach
            </div>

            {{-- 3 Grafik Unsur Hara N-P-K (3 Kolom) --}}
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                @foreach($nutrientCards as $chart)
                    <div class="rounded-2xl bg-white border border-slate-200 shadow-2xs p-4 sm:p-5 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background-color: {{ $chart['accent'] }}"></span>
                                <h3 class="text-sm font-bold text-slate-900 truncate">{{ $chart['title'] }}</h3>
                                <span class="text-[11px] text-slate-400 font-tabular shrink-0">({{ $chart['unit'] }})</span>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0 text-xs font-tabular">
                                <span class="text-[11px] font-sans font-medium text-slate-400">Terkini:</span>
                                <span class="font-bold" :class="valueColorClass('{{ $chart['key'] }}', '{{ $chart['field'] }}')" x-text="fmt(latest?.{{ $chart['field'] }}, {{ $chart['decimals'] }}, ' {{ $chart['unit'] }}')">—</span>
                            </div>
                        </div>
                        <div x-show="readings.length === 0" class="h-48 flex items-center justify-center rounded-xl bg-slate-50 border border-dashed border-slate-200 text-xs text-slate-500">
                            Belum ada data dalam 24 jam terakhir untuk laci ini.
                        </div>
                        <div x-show="readings.length > 0" x-ref="chart_{{ $chart['key'] }}" class="w-full h-48"></div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Floating Bottom-Right Kiosk Settings Gear Trigger --}}
        <a
            href="{{ route('display.kiosk.drawers', ['device' => $device->code, 'token' => $kioskToken]) }}"
            class="fixed bottom-5 right-5 z-40 w-12 h-12 rounded-full bg-white hover:bg-emerald-50 text-emerald-700 border border-slate-200/90 shadow-lg flex items-center justify-center transition-all hover:scale-105 active:scale-95"
            aria-label="Buka pengaturan dan kelola laci kiosk"
            title="Pengaturan &amp; Kelola Laci Kiosk"
        >
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5" aria-hidden="true">
                <path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/>
                <circle cx="12" cy="12" r="3"/>
            </svg>
        </a>
    </div>

    <script>
        function kioskDisplay(config) {
            return {
                telemetryUrl: config.telemetryUrl,
                baseIntervalMs: config.baseIntervalMs || 10000,
                chartsMeta: Array.isArray(config.chartsMeta) ? config.chartsMeta : [],
                activeMediaSlot: config.initialPayload?.active_media_slot ?? null,
                activeScheduleId: config.initialPayload?.active_schedule_id ?? null,
                sessionLabel: config.initialPayload?.session_label ?? null,
                thresholds: config.initialPayload?.thresholds || {},
                evaluations: config.initialPayload?.evaluations || {},
                thresholdSource: config.initialPayload?.threshold_source || null,
                latest: config.initialPayload?.latest || null,
                readings: Array.isArray(config.initialReadings) ? config.initialReadings.slice(-60) : [],
                flippedCards: {},
                flipCharts: {},
                backoffStep: 0,
                charts: {},
                pollTimer: null,

                toggleCardFlip(key) {
                    const nextState = !this.flippedCards[key];
                    this.flippedCards[key] = nextState;
                    if (nextState) {
                        this.$nextTick(() => this.renderOrUpdateFlipChart(key));
                    }
                },

                formatLocalTime(isoString, fallback = '—') {
                    if (!isoString) return fallback || '—';
                    const parsed = new Date(isoString);
                    if (Number.isNaN(parsed.getTime())) return fallback || '—';
                    return parsed.toLocaleTimeString('id-ID', {
                        hour: '2-digit',
                        minute: '2-digit',
                        second: '2-digit',
                        hour12: false,
                    });
                },

                formatLocalTimeShort(isoString, fallback = '—') {
                    if (!isoString) return fallback || '—';
                    const parsed = new Date(isoString);
                    if (Number.isNaN(parsed.getTime())) return fallback || '—';
                    return parsed.toLocaleTimeString('id-ID', {
                        hour: '2-digit',
                        minute: '2-digit',
                        hour12: false,
                    });
                },

                recentReadingsFor(field) {
                    return this.readings
                        .filter((r) => r && r[field] !== null && r[field] !== undefined)
                        .slice(-15);
                },

                cardStatsText(field, decimals = 1, unit = '') {
                    const pts = this.recentReadingsFor(field);
                    if (pts.length === 0) return '0 titik data';
                    const vals = pts.map((r) => Number(r[field])).filter((v) => !Number.isNaN(v));
                    if (vals.length === 0) return '0 titik data';
                    const min = Math.min(...vals);
                    const max = Math.max(...vals);
                    const avg = vals.reduce((a, b) => a + b, 0) / vals.length;
                    const fmtVal = (v) => decimals === 0 ? Math.round(v) : Number(v).toFixed(decimals);
                    return `Min: ${fmtVal(min)} · Rata: ${fmtVal(avg)} · Maks: ${fmtVal(max)} ${unit}`.trim();
                },

                init() {
                    try {
                        const savedSec = Number(localStorage.getItem('bitanic_kiosk_interval_sec'));
                        if (savedSec >= 5 && savedSec <= 60) {
                            this.baseIntervalMs = savedSec * 1000;
                        }
                        if (localStorage.getItem('bitanic_kiosk_auto_flip') === 'true') {
                            setInterval(() => {
                                for (const meta of this.chartsMeta) {
                                    this.toggleCardFlip(meta.key);
                                }
                            }, 15000);
                        }
                    } catch (e) {}

                    this.$nextTick(() => {
                        this.renderCharts();
                    });

                    this.scheduleNextPoll();
                    document.addEventListener('visibilitychange', () => {
                        if (!document.hidden) {
                            this.pollOnce();
                        }
                    });
                },

                thresholdSourceLabel() {
                    if (!this.thresholdSource) return 'Standar ATPH 4.0';
                    if (typeof this.thresholdSource === 'object') {
                        return this.thresholdSource.label || 'Standar ATPH 4.0';
                    }
                    return String(this.thresholdSource);
                },

                hasVal(field) {
                    const val = this.latest ? this.latest[field] : null;
                    return val !== null && val !== undefined && !Number.isNaN(Number(val));
                },

                fmt(val, decimals = 1, suffix = '') {
                    if (val === null || val === undefined || Number.isNaN(Number(val))) return '—';
                    return Number(val).toFixed(decimals) + suffix;
                },

                trendInfo(field) {
                    const specs = {
                        ph: { decimals: 2, threshold: 0.05, suffix: '' },
                        moisture: { decimals: 1, threshold: 0.1, suffix: '%' },
                        ec: { decimals: 0, threshold: 1.0, suffix: '' },
                        temperature: { decimals: 1, threshold: 0.1, suffix: '°C' },
                        n: { decimals: 0, threshold: 0.5, suffix: '' },
                        p: { decimals: 0, threshold: 0.5, suffix: '' },
                        k: { decimals: 0, threshold: 0.5, suffix: '' },
                    };
                    const spec = specs[field] || { decimals: 1, threshold: 0.1, suffix: '' };
                    const pts = this.readings.filter((r) => r && r[field] !== null && r[field] !== undefined && !Number.isNaN(Number(r[field])));
                    if (pts.length < 2) {
                        return { hasTrend: false, text: '', colorClass: 'text-slate-500' };
                    }
                    const prev = Number(pts[pts.length - 2][field]);
                    const curr = Number(pts[pts.length - 1][field]);
                    const delta = curr - prev;
                    if (Math.abs(delta) < spec.threshold) {
                        return { hasTrend: true, text: '• Stabil', colorClass: 'text-slate-500' };
                    }
                    if (delta > 0) {
                        return {
                            hasTrend: true,
                            text: `▲ +${delta.toFixed(spec.decimals)}${spec.suffix}`,
                            colorClass: 'text-emerald-700',
                        };
                    }
                    return {
                        hasTrend: true,
                        text: `▼ -${Math.abs(delta).toFixed(spec.decimals)}${spec.suffix}`,
                        colorClass: 'text-rose-600',
                    };
                },

                evalStatus(key) {
                    return this.evaluations?.[key]?.status || 'optimal';
                },

                statusLabel(key, field) {
                    if (!this.hasVal(field)) return 'Belum ada data';
                    return this.evaluations?.[key]?.label || 'Ideal';
                },

                statusTextClass(key, field) {
                    if (!this.hasVal(field)) return 'text-slate-500 font-medium';
                    const st = this.evalStatus(key);
                    if (st === 'critical') return 'text-rose-700';
                    if (st === 'warning') return 'text-amber-700';
                    return 'text-emerald-700';
                },

                statusDotClass(key, field) {
                    if (!this.hasVal(field)) return 'bg-slate-400';
                    const st = this.evalStatus(key);
                    if (st === 'critical') return 'bg-rose-600';
                    if (st === 'warning') return 'bg-amber-500';
                    return 'bg-emerald-600';
                },

                valueColorClass(key, field) {
                    if (!this.hasVal(field)) return 'text-slate-400';
                    const st = this.evalStatus(key);
                    if (st === 'critical') return 'text-rose-600';
                    if (st === 'warning') return 'text-amber-700';
                    return 'text-slate-900';
                },

                gaugeStrokeColor(key, field) {
                    if (!this.hasVal(field)) return '#94a3b8';
                    const st = this.evalStatus(key);
                    if (st === 'critical') return '#dc2626';
                    if (st === 'warning') return '#d97706';
                    return '#059669';
                },

                scaleBounds(key) {
                    const th = this.thresholds?.[key];
                    if (!th) return { min: 0, max: 100 };
                    const min = Number(th.scale_min ?? th.critical_low ?? 0);
                    const max = Number(th.scale_max ?? th.critical_high ?? 100);
                    return { min, max: Math.max(min + 0.0001, max) };
                },

                scaleEndpoint(key, side) {
                    const { min, max } = this.scaleBounds(key);
                    return side === 'min' ? min : max;
                },

                idealText(key, unit) {
                    const th = this.thresholds?.[key];
                    if (!th) return 'Ideal: —';
                    return `Ideal: ${th.ideal_min}–${th.ideal_max} ${unit}`;
                },

                polarToCartesian(cx, cy, r, deg) {
                    const rad = (deg * Math.PI) / 180;
                    return {
                        x: +(cx + r * Math.cos(rad)).toFixed(2),
                        y: +(cy + r * Math.sin(rad)).toFixed(2),
                    };
                },

                arcPath(cx, cy, r, startDeg, endDeg) {
                    const safeEnd = Math.abs(endDeg - startDeg) < 1 ? startDeg + 1 : endDeg;
                    const start = this.polarToCartesian(cx, cy, r, startDeg);
                    const end = this.polarToCartesian(cx, cy, r, safeEnd);
                    const largeArc = Math.abs(safeEnd - startDeg) > 180 ? 1 : 0;
                    return `M ${start.x} ${start.y} A ${r} ${r} 0 ${largeArc} 1 ${end.x} ${end.y}`;
                },

                valueToDeg(key, val) {
                    const { min, max } = this.scaleBounds(key);
                    const ratio = Math.max(0, Math.min(1, (Number(val) - min) / (max - min)));
                    return -210 + ratio * 240;
                },

                idealArcPath(key, cx, cy, r) {
                    const th = this.thresholds?.[key];
                    if (!th) return this.arcPath(cx, cy, r, -150, -30);
                    const startDeg = this.valueToDeg(key, th.ideal_min);
                    const endDeg = this.valueToDeg(key, th.ideal_max);
                    return this.arcPath(cx, cy, r, startDeg, Math.max(startDeg + 4, endDeg));
                },

                valueArcPath(key, field, cx, cy, r) {
                    if (!this.hasVal(field)) return this.arcPath(cx, cy, r, -210, -209);
                    const endDeg = this.valueToDeg(key, this.latest[field]);
                    return this.arcPath(cx, cy, r, -210, endDeg);
                },

                knobPoint(key, field, cx, cy, r) {
                    if (!this.hasVal(field)) return this.polarToCartesian(cx, cy, r, -210);
                    const deg = this.valueToDeg(key, this.latest[field]);
                    return this.polarToCartesian(cx, cy, r, deg);
                },

                scheduleNextPoll() {
                    if (this.pollTimer) clearTimeout(this.pollTimer);
                    let delay = document.hidden ? Math.max(30000, this.baseIntervalMs) : this.baseIntervalMs;
                    if (this.backoffStep > 0) {
                        delay = Math.min(60000, 15000 * Math.pow(2, this.backoffStep - 1));
                    }
                    this.pollTimer = setTimeout(() => this.pollOnce(), delay);
                },

                async pollOnce() {
                    try {
                        const lastId = this.readings.length > 0 ? this.readings[this.readings.length - 1].id : 0;
                        const sep = this.telemetryUrl.includes('?') ? '&' : '?';
                        const slotParam = this.activeMediaSlot !== null ? `&client_slot=${this.activeMediaSlot}` : '';
                        const scheduleParam = `&client_schedule_id=${this.activeScheduleId ?? ''}`;
                        const res = await fetch(`${this.telemetryUrl}${sep}after_id=${lastId}${slotParam}${scheduleParam}`, {
                            headers: { 'Accept': 'application/json' },
                            cache: 'no-store',
                        });
                        if (!res.ok) throw new Error('HTTP ' + res.status);
                        const data = await res.json();

                        this.backoffStep = 0;
                        if ('active_schedule_id' in data) this.activeScheduleId = data.active_schedule_id ?? null;
                        if ('session_label' in data) this.sessionLabel = data.session_label ?? null;

                        if (data.has_new) {
                            this.activeMediaSlot = data.active_media_slot ?? null;
                            this.latest = data.latest || null;
                            if (data.thresholds) this.thresholds = data.thresholds;
                            if (data.evaluations) this.evaluations = data.evaluations;
                            if (data.threshold_source) this.thresholdSource = data.threshold_source;

                            if (data.slot_changed || data.schedule_changed) {
                                this.readings = Array.isArray(data.readings) ? data.readings.slice(-60) : [];
                                this.updateCharts();
                            } else if (Array.isArray(data.readings) && data.readings.length > 0) {
                                const existingIds = new Set(this.readings.map((r) => r.id));
                                for (const pt of data.readings) {
                                    if (!existingIds.has(pt.id)) {
                                        this.readings.push(pt);
                                    }
                                }
                                if (this.readings.length > 60) {
                                    this.readings = this.readings.slice(-60);
                                }
                                this.updateCharts();
                            }
                        }
                    } catch (err) {
                        this.backoffStep = Math.min(3, this.backoffStep + 1);
                    } finally {
                        this.scheduleNextPoll();
                    }
                },

                buildChartOptions(meta) {
                    const pts = this.readings.slice(-30);
                    const categories = pts.map((r) => this.formatLocalTimeShort(r.recorded_at, r.time_label));
                    const rawVals = pts.map((r) => r[meta.field]);
                    const numericVals = rawVals.filter((v) => v !== null && v !== undefined && !Number.isNaN(Number(v))).map(Number);
                    const th = this.thresholds?.[meta.key];
                    const idealMin = th ? Number(th.ideal_min) : null;
                    const idealMax = th ? Number(th.ideal_max) : null;

                    const combined = [...numericVals];
                    if (idealMin !== null) combined.push(idealMin);
                    if (idealMax !== null) combined.push(idealMax);

                    let yMin = combined.length ? Math.min(...combined) : 0;
                    let yMax = combined.length ? Math.max(...combined) : 100;
                    const span = Math.max(meta.key === 'ph' ? 1 : (meta.key === 'ec' ? 200 : 8), yMax - yMin);
                    yMin = Math.max(0, yMin - span * 0.18);
                    yMax = yMax + span * 0.18;

                    const annotations = (idealMin !== null && idealMax !== null)
                        ? {
                            yaxis: [{
                                y: idealMin,
                                y2: idealMax,
                                fillColor: '#10b981',
                                opacity: 0.12,
                                borderColor: '#10b981',
                                strokeDashArray: 4,
                            }],
                        }
                        : {};

                    return {
                        chart: {
                            type: 'area',
                            height: 192,
                            animations: { enabled: true, dynamicAnimation: { speed: 350 } },
                            toolbar: { show: false },
                            zoom: { enabled: false },
                        },
                        stroke: { curve: 'smooth', width: 3 },
                        markers: { size: 4, strokeWidth: 2, strokeColors: '#ffffff', hover: { size: 6 } },
                        fill: {
                            type: 'gradient',
                            gradient: { shadeIntensity: 0.2, opacityFrom: 0.22, opacityTo: 0.03, stops: [0, 95, 100] },
                        },
                        dataLabels: { enabled: false },
                        colors: [meta.accent],
                        series: [{ name: meta.title, data: rawVals }],
                        annotations,
                        xaxis: {
                            categories,
                            tickAmount: 5,
                            labels: { rotate: 0, hideOverlappingLabels: true, style: { fontSize: '10px', colors: '#475569' } },
                            axisBorder: { show: true, color: '#cbd5e1' },
                            axisTicks: { show: true, color: '#cbd5e1' },
                        },
                        yaxis: {
                            min: Number(yMin.toFixed(2)),
                            max: Number(yMax.toFixed(2)),
                            tickAmount: 4,
                            labels: {
                                style: { fontSize: '10px', colors: '#475569' },
                                formatter: (v) => meta.decimals === 0 ? Math.round(v) : Number(v).toFixed(meta.decimals === 2 ? 1 : meta.decimals),
                            },
                        },
                        grid: {
                            borderColor: '#cbd5e1',
                            strokeDashArray: 3,
                            xaxis: { lines: { show: true } },
                            yaxis: { lines: { show: true } },
                        },
                        tooltip: {
                            y: { formatter: (v) => v === null || v === undefined ? '—' : `${Number(v).toFixed(meta.decimals)} ${meta.unit}` },
                        },
                    };
                },

                renderCharts() {
                    if (!window.ApexCharts || this.readings.length === 0) return;
                    for (const meta of this.chartsMeta) {
                        const el = this.$refs[`chart_${meta.key}`];
                        if (!el || this.charts[meta.key]) continue;
                        const instance = new window.ApexCharts(el, this.buildChartOptions(meta));
                        instance.render();
                        this.charts[meta.key] = instance;
                    }
                },

                updateCharts() {
                    if (!window.ApexCharts) return;
                    if (Object.keys(this.charts).length === 0) {
                        this.$nextTick(() => this.renderCharts());
                    } else {
                        for (const meta of this.chartsMeta) {
                            const instance = this.charts[meta.key];
                            if (!instance) continue;
                            const opts = this.buildChartOptions(meta);
                            instance.updateOptions({
                                xaxis: opts.xaxis,
                                yaxis: opts.yaxis,
                                annotations: opts.annotations,
                            }, false, false);
                            instance.updateSeries(opts.series);
                        }
                    }
                    this.updateOpenFlipCharts();
                },

                buildFlipChartOptions(meta) {
                    const pts = this.recentReadingsFor(meta.field);
                    const categories = pts.map((r) => this.formatLocalTimeShort(r.recorded_at, r.time_label));
                    const rawVals = pts.map((r) => r[meta.field]);
                    const numericVals = rawVals.filter((v) => v !== null && v !== undefined && !Number.isNaN(Number(v))).map(Number);
                    const th = this.thresholds?.[meta.key];
                    const idealMin = th ? Number(th.ideal_min) : null;
                    const idealMax = th ? Number(th.ideal_max) : null;

                    const combined = [...numericVals];
                    if (idealMin !== null) combined.push(idealMin);
                    if (idealMax !== null) combined.push(idealMax);

                    let yMin = combined.length ? Math.min(...combined) : 0;
                    let yMax = combined.length ? Math.max(...combined) : 100;
                    const span = Math.max(meta.key === 'ph' ? 0.8 : (meta.key === 'ec' ? 150 : 6), yMax - yMin);
                    yMin = Math.max(0, yMin - span * 0.15);
                    yMax = yMax + span * 0.15;

                    const annotations = (idealMin !== null && idealMax !== null)
                        ? {
                            yaxis: [{
                                y: idealMin,
                                y2: idealMax,
                                fillColor: '#10b981',
                                opacity: 0.14,
                                borderColor: '#10b981',
                                strokeDashArray: 4,
                            }],
                        }
                        : {};

                    return {
                        chart: {
                            type: 'line',
                            height: 170,
                            animations: { enabled: true, dynamicAnimation: { speed: 300 } },
                            toolbar: { show: false },
                            zoom: { enabled: false },
                        },
                        stroke: { curve: 'smooth', width: 3 },
                        markers: { size: numericVals.length <= 1 ? 4 : 0, strokeWidth: 2, strokeColors: '#ffffff', hover: { size: 6 } },
                        dataLabels: { enabled: false },
                        colors: [meta.accent],
                        series: [{ name: meta.title, data: rawVals }],
                        annotations,
                        xaxis: {
                            categories,
                            tickAmount: 4,
                            labels: { rotate: 0, hideOverlappingLabels: true, style: { fontSize: '10px', colors: '#475569' } },
                            axisBorder: { show: true, color: '#cbd5e1' },
                            axisTicks: { show: true, color: '#cbd5e1' },
                        },
                        yaxis: {
                            min: Number(yMin.toFixed(2)),
                            max: Number(yMax.toFixed(2)),
                            tickAmount: 4,
                            labels: {
                                style: { fontSize: '10px', colors: '#475569' },
                                formatter: (v) => meta.decimals === 0 ? Math.round(v) : Number(v).toFixed(meta.decimals === 2 ? 1 : meta.decimals),
                            },
                        },
                        grid: {
                            borderColor: '#cbd5e1',
                            strokeDashArray: 3,
                            xaxis: { lines: { show: true } },
                            yaxis: { lines: { show: true } },
                        },
                        tooltip: {
                            y: { formatter: (v) => v === null || v === undefined ? '—' : `${Number(v).toFixed(meta.decimals)} ${meta.unit}` },
                        },
                    };
                },

                renderOrUpdateFlipChart(key) {
                    if (!window.ApexCharts) return;
                    const meta = this.chartsMeta.find((m) => m.key === key);
                    if (!meta || this.recentReadingsFor(meta.field).length === 0) return;
                    const el = this.$refs[`flipChart_${key}`];
                    if (!el) return;

                    const opts = this.buildFlipChartOptions(meta);
                    if (!this.flipCharts[key]) {
                        const instance = new window.ApexCharts(el, opts);
                        instance.render();
                        this.flipCharts[key] = instance;
                    } else {
                        this.flipCharts[key].updateOptions({
                            markers: opts.markers,
                            xaxis: opts.xaxis,
                            yaxis: opts.yaxis,
                            annotations: opts.annotations,
                        }, false, false);
                        this.flipCharts[key].updateSeries(opts.series);
                    }
                },

                updateOpenFlipCharts() {
                    for (const [key, isFlipped] of Object.entries(this.flippedCards)) {
                        if (isFlipped) {
                            this.$nextTick(() => this.renderOrUpdateFlipChart(key));
                        }
                    }
                },
            };
        }
    </script>
</body>
</html>
