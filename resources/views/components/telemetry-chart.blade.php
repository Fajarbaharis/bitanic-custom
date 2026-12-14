@props([
    'initialData' => [],
    'chartId' => 'telemetryTrendChart',
    'thresholds' => [],
    'heading' => 'Tren telemetri lahan',
    'showAiButton' => true,
    'enableRangeNavigation' => false,
    'includeLiveRange' => false,
    'rangeApiUrl' => null,
    'activeRange' => '24h',
    'autoCycle' => false,
    'autoCycleSeconds' => 25,
    'evaluations' => [],
    'showScaleToggle' => true,
])

<div
    class="p-5 rounded-2xl bg-white border border-slate-200 shadow-2xs space-y-4"
    x-data="{
        initialData: @js($initialData),
        thresholds: @js($thresholds),
        evaluations: @js($evaluations),
        tabOrder: ['ph', 'moisture', 'ec', 'temperature', 'nitrogen', 'phosphorus', 'potassium'],
        activeTab: 'ph', // 'ph' | 'moisture' | 'ec' | 'temperature' | 'nitrogen' | 'phosphorus' | 'potassium'
        activeRange: '{{ $activeRange }}',
        enableRangeNavigation: {{ $enableRangeNavigation ? 'true' : 'false' }},
        includeLiveRange: {{ $includeLiveRange ? 'true' : 'false' }},
        rangeApiUrl: @js($rangeApiUrl),
        isLoadingRange: false,
        autoCycleEnabled: {{ $autoCycle ? 'true' : 'false' }},
        isAutoCycling: false,
        cycleSeconds: {{ max(5, (int) $autoCycleSeconds) }},
        cycleRemaining: {{ max(5, (int) $autoCycleSeconds) }},
        cycleTimer: null,
        scaleMode: 'focus', // 'focus' | 'full'
        isTransitioning: false,
        transitionTimeout: null,
        chartInstance: null,

        parametersMeta: {
            ph: {
                label: 'pH',
                unit: 'pH',
                min: 0,
                max: 14,
                minSpan: 0.8,
                decimals: 2,
                idealMin: {{ $thresholds['ph']['ideal_min'] ?? 6.0 }},
                idealMax: {{ $thresholds['ph']['ideal_max'] ?? 7.2 }},
                color: '#16a34a'
            },
            moisture: {
                label: 'Kelembapan Tanah',
                unit: '%',
                min: 0,
                max: 100,
                minSpan: 8,
                decimals: 1,
                idealMin: {{ $thresholds['moisture']['ideal_min'] ?? 45 }},
                idealMax: {{ $thresholds['moisture']['ideal_max'] ?? 65 }},
                color: '#0284c7'
            },
            ec: {
                label: 'EC',
                unit: 'µS/cm',
                min: 0,
                max: 4000,
                minSpan: 150,
                decimals: 0,
                idealMin: {{ $thresholds['ec']['ideal_min'] ?? 1000 }},
                idealMax: {{ $thresholds['ec']['ideal_max'] ?? 2200 }},
                color: '#d97706'
            },
            temperature: {
                label: 'Suhu',
                unit: '°C',
                min: 10,
                max: 45,
                minSpan: 3,
                decimals: 1,
                idealMin: {{ $thresholds['temperature']['ideal_min'] ?? 22 }},
                idealMax: {{ $thresholds['temperature']['ideal_max'] ?? 29 }},
                color: '#ea580c'
            },
            nitrogen: {
                label: 'Nitrogen (N)',
                unit: 'mg/kg',
                min: {{ $thresholds['nitrogen']['scale_min'] ?? 0 }},
                max: {{ $thresholds['nitrogen']['scale_max'] ?? 200 }},
                minSpan: 15,
                decimals: 1,
                idealMin: {{ $thresholds['nitrogen']['ideal_min'] ?? 40 }},
                idealMax: {{ $thresholds['nitrogen']['ideal_max'] ?? 120 }},
                color: '#059669'
            },
            phosphorus: {
                label: 'Fosfor (P)',
                unit: 'mg/kg',
                min: {{ $thresholds['phosphorus']['scale_min'] ?? 0 }},
                max: {{ $thresholds['phosphorus']['scale_max'] ?? 100 }},
                minSpan: 10,
                decimals: 1,
                idealMin: {{ $thresholds['phosphorus']['ideal_min'] ?? 25 }},
                idealMax: {{ $thresholds['phosphorus']['ideal_max'] ?? 60 }},
                color: '#ca8a04'
            },
            potassium: {
                label: 'Kalium (K)',
                unit: 'mg/kg',
                min: {{ $thresholds['potassium']['scale_min'] ?? 0 }},
                max: {{ $thresholds['potassium']['scale_max'] ?? 300 }},
                minSpan: 20,
                decimals: 1,
                idealMin: {{ $thresholds['potassium']['ideal_min'] ?? 100 }},
                idealMax: {{ $thresholds['potassium']['ideal_max'] ?? 200 }},
                color: '#7c3aed'
            },
        },

        getTabStatus(tabKey) {
            if (!this.evaluations || typeof this.evaluations !== 'object') return 'optimal';
            const evalObj = this.evaluations[tabKey] || (tabKey === 'moisture' ? this.evaluations['humidity'] : null);
            return evalObj && evalObj.status ? evalObj.status : 'optimal';
        },

        getStatusDotClass(tabKey) {
            const st = this.getTabStatus(tabKey);
            if (st === 'critical') return 'bg-rose-500';
            if (st === 'warning') return 'bg-amber-500';
            return '';
        },

        getParamData(key) {
            if (!this.initialData || typeof this.initialData !== 'object') return [];
            if (this.initialData[key] && Array.isArray(this.initialData[key].values)) {
                return this.initialData[key].values;
            }
            if (key === 'moisture' && this.initialData['humidity'] && Array.isArray(this.initialData['humidity'].values)) {
                return this.initialData['humidity'].values;
            }
            if (key === 'humidity' && this.initialData['moisture'] && Array.isArray(this.initialData['moisture'].values)) {
                return this.initialData['moisture'].values;
            }
            return [];
        },

        getNumericValues(key) {
            return this.getParamData(key)
                .map(pt => pt && pt.y !== null && pt.y !== undefined ? Number(pt.y) : NaN)
                .filter(v => !isNaN(v));
        },

        getStats() {
            if (this.activeTab === 'npk') return null;
            const meta = this.parametersMeta[this.activeTab];
            if (!meta) return null;
            const nums = this.getNumericValues(this.activeTab);
            if (nums.length === 0) return null;

            const min = Math.min(...nums);
            const max = Math.max(...nums);
            const avg = nums.reduce((acc, v) => acc + v, 0) / nums.length;
            const dec = meta.decimals ?? 1;

            return {
                min: min.toFixed(dec),
                avg: avg.toFixed(dec),
                max: max.toFixed(dec),
                unit: meta.unit,
                count: nums.length
            };
        },

        computeFocusBounds(nums, meta) {
            if (!nums || nums.length === 0) {
                return { min: meta.min, max: meta.max };
            }
            const dataMin = Math.min(...nums);
            const dataMax = Math.max(...nums);
            const spread = dataMax - dataMin;
            const minSpan = meta.minSpan || 5;

            let yMin;
            let yMax;
            if (spread < minSpan) {
                const center = (dataMin + dataMax) / 2;
                yMin = Math.max(meta.min, center - minSpan / 2);
                yMax = Math.min(meta.max, center + minSpan / 2);
            } else {
                const pad = spread * 0.25;
                yMin = Math.max(meta.min, dataMin - pad);
                yMax = Math.min(meta.max, dataMax + pad);
            }

            if (this.activeTab === 'ph') {
                yMin = Math.floor(yMin * 10) / 10;
                yMax = Math.ceil(yMax * 10) / 10;
            } else if (this.activeTab === 'ec') {
                yMin = Math.floor(yMin / 10) * 10;
                yMax = Math.ceil(yMax / 10) * 10;
            } else {
                yMin = Math.floor(yMin);
                yMax = Math.ceil(yMax);
            }

            if (yMax <= yMin) {
                return { min: meta.min, max: meta.max };
            }
            return { min: yMin, max: yMax };
        },

        toggleScaleMode(mode) {
            if (this.scaleMode === mode) return;
            this.scaleMode = mode;
            this.updateChart();
        },

        hasData() {
            if (this.activeTab === 'npk') {
                const n = this.getParamData('nitrogen');
                const p = this.getParamData('phosphorus');
                const k = this.getParamData('potassium');
                return [...n, ...p, ...k].some(pt => pt && pt.y !== null);
            }
            const data = this.getParamData(this.activeTab);
            return data.length > 0 && data.some(pt => pt && pt.y !== null);
        },

        formatTimestamp(ts, withSeconds = false) {
            if (!ts) return '';
            try {
                const d = new Date(ts);
                if (isNaN(d.getTime())) return ts;
                const hh = String(d.getHours()).padStart(2, '0');
                const mm = String(d.getMinutes()).padStart(2, '0');
                if (withSeconds) {
                    const ss = String(d.getSeconds()).padStart(2, '0');
                    return `${hh}:${mm}:${ss}`;
                }
                return `${hh}:${mm}`;
            } catch (e) {
                return ts;
            }
        },

        initChart() {
            const el = document.getElementById('{{ $chartId }}');
            if (el && typeof ApexCharts !== 'undefined') {
                if (!this.hasData()) {
                    if (this.chartInstance) {
                        this.chartInstance.destroy();
                        this.chartInstance = null;
                    }
                } else {
                    const options = this.getChartOptions();
                    this.chartInstance = new ApexCharts(el, options);
                    this.chartInstance.render();
                }
            }

            if (this.autoCycleEnabled && this.isAutoCycling) {
                this.startAutoCycle();
            }

            document.addEventListener('turbo:before-cache', () => {
                this.stopAutoCycle();
            }, { once: true });
        },

        startAutoCycle() {
            this.stopAutoCycle();
            if (!this.autoCycleEnabled) return;
            this.cycleRemaining = this.cycleSeconds;
            this.cycleTimer = setInterval(() => {
                if (this.cycleRemaining > 1) {
                    this.cycleRemaining -= 1;
                } else {
                    this.nextTab();
                    this.cycleRemaining = this.cycleSeconds;
                }
            }, 1000);
        },

        stopAutoCycle() {
            if (this.cycleTimer) {
                clearInterval(this.cycleTimer);
                this.cycleTimer = null;
            }
        },

        toggleAutoCycle() {
            this.isAutoCycling = !this.isAutoCycling;
            if (this.isAutoCycling) {
                this.startAutoCycle();
            } else {
                this.stopAutoCycle();
            }
        },

        nextTab() {
            const idx = this.tabOrder.indexOf(this.activeTab);
            const nextKey = this.tabOrder[(idx + 1) % this.tabOrder.length];
            this.switchTab(nextKey, false);
        },

        switchTab(tabKey, isManual = true) {
            if (isManual && this.autoCycleEnabled && this.isAutoCycling) {
                this.startAutoCycle();
            }

            if (this.activeTab === tabKey) return;

            if (this.transitionTimeout) {
                clearTimeout(this.transitionTimeout);
            }

            this.isTransitioning = true;
            this.transitionTimeout = setTimeout(() => {
                this.activeTab = tabKey;
                this.updateChart();
                this.isTransitioning = false;
            }, 140);
        },

        async switchRange(rangeKey) {
            if (this.activeRange === rangeKey && this.rangeApiUrl) return;
            if (this.enableRangeNavigation && this.rangeApiUrl) {
                this.isLoadingRange = true;
                try {
                    const apiUrl = new URL(this.rangeApiUrl, window.location.origin);
                    apiUrl.searchParams.set('range', rangeKey);
                    const res = await fetch(apiUrl.toString(), {
                        headers: { 'Accept': 'application/json' },
                        cache: 'no-store',
                    });
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    const payload = await res.json();
                    if (payload && payload.chart_data) {
                        this.initialData = payload.chart_data;
                        this.activeRange = payload.range || rangeKey;
                        const pageUrl = new URL(window.location.href);
                        pageUrl.searchParams.set('range', this.activeRange);
                        window.history.replaceState({}, '', pageUrl.toString());
                        this.updateChart();
                    }
                } catch (err) {
                    // Fallback silently without jumping scroll
                } finally {
                    this.isLoadingRange = false;
                }
                return;
            }
            this.activeRange = rangeKey;
            if (this.enableRangeNavigation) {
                const url = new URL(window.location.href);
                url.searchParams.set('range', rangeKey);
                if (window.Turbo) {
                    window.Turbo.visit(url.toString());
                } else {
                    window.location.href = url.toString();
                }
                return;
            }
            this.updateChart();
        },

        getChartOptions() {
            let series = [];
            let categories = [];
            let yaxis = {};
            let annotations = { yaxis: [] };

            if (this.activeTab === 'npk') {
                const nPoints = this.getParamData('nitrogen');
                const pPoints = this.getParamData('phosphorus');
                const kPoints = this.getParamData('potassium');

                const refPoints = nPoints.length > 0 ? nPoints : (pPoints.length > 0 ? pPoints : kPoints);
                categories = refPoints.map(pt => this.formatTimestamp(pt.x));

                series = [
                    { name: 'Nitrogen (N)', data: nPoints.map(pt => pt.y) },
                    { name: 'Fosfor (P)', data: pPoints.map(pt => pt.y) },
                    { name: 'Kalium (K)', data: kPoints.map(pt => pt.y) }
                ];

                yaxis = {
                    title: { text: 'mg/kg', style: { fontSize: '11px', fontFamily: 'JetBrains Mono' } },
                    labels: { style: { fontFamily: 'JetBrains Mono', fontSize: '11px' } }
                };
            } else {
                const meta = this.parametersMeta[this.activeTab] || { label: this.activeTab, unit: '', min: 0, max: 100, idealMin: 0, idealMax: 100, color: '#16a34a' };
                const points = this.getParamData(this.activeTab);
                const nums = this.getNumericValues(this.activeTab);
                const bounds = this.scaleMode === 'focus'
                    ? this.computeFocusBounds(nums, meta)
                    : { min: meta.min, max: meta.max };

                categories = points.map(pt => this.formatTimestamp(pt.x));
                series = [{
                    name: meta.label,
                    data: points.map(pt => pt.y)
                }];

                yaxis = {
                    title: { text: meta.unit, style: { fontSize: '11px', fontFamily: 'JetBrains Mono' } },
                    labels: {
                        style: { fontFamily: 'JetBrains Mono', fontSize: '11px' },
                        formatter: (v) => {
                            if (v === null || v === undefined || isNaN(v)) return v;
                            return this.activeTab === 'ph' ? Number(v).toFixed(1) : Math.round(Number(v));
                        }
                    },
                    min: bounds.min,
                    max: bounds.max
                };

                if (meta.idealMin !== undefined && meta.idealMax !== undefined) {
                    const bandLow = Math.max(bounds.min, meta.idealMin);
                    const bandHigh = Math.min(bounds.max, meta.idealMax);
                    if (bandHigh > bandLow) {
                        annotations = {
                            yaxis: [{
                                y: bandLow,
                                y2: bandHigh,
                                fillColor: '#22c55e',
                                opacity: 0.12,
                                label: {
                                    text: 'Zona Ideal: ' + meta.idealMin + '-' + meta.idealMax + ' ' + meta.unit,
                                    style: { color: '#15803d', background: '#dcfce7', fontSize: '10px', fontWeight: 600 }
                                }
                            }]
                        };
                    } else if (this.scaleMode === 'focus' && bounds.min >= meta.idealMax) {
                        const span = Math.max(meta.minSpan || 10, bounds.max - meta.idealMax);
                        if ((bounds.min - meta.idealMax) <= span * 1.5) {
                            yaxis.min = Math.max(meta.min, Math.floor(meta.idealMax - span * 0.15));
                        }
                        annotations = {
                            yaxis: [{
                                y: meta.idealMax,
                                borderColor: '#d97706',
                                strokeDashArray: 4,
                                label: {
                                    text: 'Batas Atas Ideal: ' + meta.idealMax + ' ' + meta.unit,
                                    style: { color: '#92400e', background: '#fef3c7', fontSize: '10px', fontWeight: 600 }
                                }
                            }]
                        };
                    } else if (this.scaleMode === 'focus' && bounds.max <= meta.idealMin) {
                        const span = Math.max(meta.minSpan || 10, meta.idealMin - bounds.min);
                        if ((meta.idealMin - bounds.max) <= span * 1.5) {
                            yaxis.max = Math.min(meta.max, Math.ceil(meta.idealMin + span * 0.15));
                        }
                        annotations = {
                            yaxis: [{
                                y: meta.idealMin,
                                borderColor: '#d97706',
                                strokeDashArray: 4,
                                label: {
                                    text: 'Batas Bawah Ideal: ' + meta.idealMin + ' ' + meta.unit,
                                    style: { color: '#92400e', background: '#fef3c7', fontSize: '10px', fontWeight: 600 }
                                }
                            }]
                        };
                    }
                }
            }

            return {
                chart: {
                    type: 'area',
                    height: 260,
                    toolbar: { show: false },
                    fontFamily: 'Inter, sans-serif',
                    zoom: { enabled: false },
                    animations: {
                        enabled: true,
                        easing: 'easeinout',
                        speed: 350,
                        dynamicAnimation: { enabled: true, speed: 350 }
                    }
                },
                series: series,
                xaxis: {
                    categories: categories,
                    tickAmount: 5,
                    labels: {
                        rotate: 0,
                        trim: false,
                        hideOverlappingLabels: true,
                        minHeight: 28,
                        style: { fontFamily: 'JetBrains Mono', fontSize: '11px', colors: '#64748b' }
                    },
                    axisBorder: { show: false },
                    axisTicks: { show: false }
                },
                yaxis: yaxis,
                annotations: annotations,
                stroke: { curve: 'smooth', width: 2.2 },
                markers: {
                    size: 3,
                    strokeWidth: 1.5,
                    strokeColors: '#ffffff',
                    hover: { size: 5 }
                },
                fill: {
                    type: 'gradient',
                    gradient: { shadeIntensity: 1, opacityFrom: 0.25, opacityTo: 0.02, stops: [0, 95, 100] }
                },
                colors: this.activeTab === 'npk'
                    ? ['#059669', '#ca8a04', '#7c3aed']
                    : [this.parametersMeta[this.activeTab]?.color || '#16a34a'],
                dataLabels: { enabled: false },
                grid: {
                    borderColor: '#f1f5f9',
                    strokeDashArray: 3,
                    padding: { left: 10, right: 10, top: 0, bottom: 0 }
                },
                tooltip: {
                    theme: 'light',
                    x: { show: true },
                    style: { fontSize: '11px', fontFamily: 'JetBrains Mono' }
                }
            };
        },

        appendTelemetryPoint(detail) {
            if (!detail || !detail.recorded_at_iso || !detail.telemetry) return;
            if (this.enableRangeNavigation && this.includeLiveRange && this.activeRange !== 'live') return;
            const ts = detail.recorded_at_iso;
            const t = detail.telemetry;
            const mapping = {
                ph: t.ph,
                moisture: t.humidity,
                humidity: t.humidity,
                ec: t.ec,
                temperature: t.temperature,
                nitrogen: t.nitrogen,
                phosphorus: t.phosphorus,
                potassium: t.potassium,
                flow_rate: t.flow_rate
            };

            if (!this.initialData || typeof this.initialData !== 'object') {
                this.initialData = {};
            }

            Object.entries(mapping).forEach(([key, val]) => {
                if (!this.initialData[key] || !Array.isArray(this.initialData[key].values)) {
                    this.initialData[key] = { values: [] };
                }
                const arr = this.initialData[key].values;
                const last = arr[arr.length - 1];
                if (!last || last.x !== ts) {
                    arr.push({ x: ts, y: val !== undefined ? val : null });
                    if (arr.length > 30) {
                        arr.shift();
                    }
                }
            });

            if (!this.hasData()) return;

            if (detail.evaluations) {
                this.evaluations = {
                    ...this.evaluations,
                    ...detail.evaluations,
                    moisture: detail.evaluations.humidity ?? detail.evaluations.moisture ?? this.evaluations?.moisture
                };
            }

            if (!this.chartInstance) {
                this.updateChart();
                return;
            }

            const options = this.getChartOptions();
            this.chartInstance.updateOptions({
                xaxis: options.xaxis,
                yaxis: options.yaxis,
                annotations: options.annotations
            }, false, false);
            this.chartInstance.updateSeries(options.series, true);
        },

        updateChart() {
            const el = document.getElementById('{{ $chartId }}');
            if (!el || typeof ApexCharts === 'undefined') return;

            if (!this.hasData()) {
                if (this.chartInstance) {
                    this.chartInstance.destroy();
                    this.chartInstance = null;
                }
                return;
            }

            const options = this.getChartOptions();
            if (this.chartInstance) {
                this.chartInstance.updateOptions(options, true, true);
            } else {
                this.chartInstance = new ApexCharts(el, options);
                this.chartInstance.render();
            }
        }
    }"
    x-init="initChart()"
    @telemetry-updated.window="appendTelemetryPoint($event.detail)"
    @bitanic-select-chart-tab.window="if ($event.detail?.tab) switchTab($event.detail.tab, true)"
>
    <!-- Header: Title, Controls (Fokus/Penuh, Putar), AI Action & Time Range -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-3">
        <div class="flex items-center gap-2">
            <i data-lucide="line-chart" class="w-4 h-4 text-emerald-600"></i>
            <h3 class="text-sm font-semibold text-slate-800">{{ $heading }}</h3>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            @if($showScaleToggle)
                <div
                    x-show="hasData()"
                    class="inline-flex items-center p-0.5 rounded-lg bg-slate-100 border border-slate-200 text-[11px]"
                    title="Ubah skala sumbu Y: Fokus (zoom pada rentang data) atau Penuh (skala penuh sensor)"
                >
                    <button
                        type="button"
                        @click="toggleScaleMode('focus')"
                        :class="scaleMode === 'focus' ? 'bg-white text-slate-900 font-semibold shadow-2xs' : 'text-slate-500 hover:text-slate-800'"
                        class="px-2 py-0.5 rounded-md transition-colors cursor-pointer"
                    >Fokus</button>
                    <button
                        type="button"
                        @click="toggleScaleMode('full')"
                        :class="scaleMode === 'full' ? 'bg-white text-slate-900 font-semibold shadow-2xs' : 'text-slate-500 hover:text-slate-800'"
                        class="px-2 py-0.5 rounded-md transition-colors cursor-pointer"
                    >Penuh</button>
                </div>
            @endif

            <template x-if="autoCycleEnabled">
                <button
                    type="button"
                    @click="toggleAutoCycle()"
                    :aria-pressed="isAutoCycling"
                    :title="isAutoCycling ? 'Hentikan perpindahan tab otomatis' : 'Putar perpindahan tab otomatis setiap ' + cycleSeconds + ' detik'"
                    :class="isAutoCycling
                        ? 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border-emerald-200/80'
                        : 'bg-slate-100 hover:bg-slate-200 text-slate-700 border-slate-200'"
                    class="px-2.5 py-1 rounded-lg border text-xs font-medium flex items-center gap-1.5 transition-colors shrink-0 cursor-pointer"
                >
                    <svg x-show="isAutoCycling" class="w-3.5 h-3.5 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="6" y="4" width="4" height="16" rx="1"></rect>
                        <rect x="14" y="4" width="4" height="16" rx="1"></rect>
                    </svg>
                    <svg x-show="!isAutoCycling" x-cloak class="w-3.5 h-3.5 text-slate-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polygon points="6 4 20 12 6 20 6 4"></polygon>
                    </svg>
                    <span x-text="isAutoCycling ? 'Jeda (' + cycleRemaining + 'd)' : 'Putar'"></span>
                </button>
            </template>

            @if($showAiButton)
            <!-- Repositioned Analisis AI Secondary Button -->
            <button
                type="button"
                @click="$dispatch('open-ai-drawer')"
                class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 border border-emerald-200/80 text-emerald-800 text-xs font-semibold flex items-center gap-1.5 shadow-2xs transition-colors"
                title="Buka panel konsultasi agronomi kecerdasan buatan"
            >
                <i data-lucide="sparkles" class="w-3.5 h-3.5 text-emerald-600"></i>
                <span>Analisis AI</span>
            </button>
            @endif

            @if($enableRangeNavigation)
            <!-- Time Range Selector -->
            <div class="flex items-center p-0.5 rounded-lg bg-slate-100 border border-slate-200 text-xs font-mono">
                @if($includeLiveRange)
                <button
                    type="button"
                    @click="switchRange('live')"
                    :class="activeRange === 'live' ? 'bg-[#0c3c26] text-white font-bold shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                    class="px-2.5 py-0.5 rounded-md text-[11px] font-sans transition-colors cursor-pointer"
                >Terbaru</button>
                @endif
                <button
                    type="button"
                    @click="switchRange('1h')"
                    :class="activeRange === '1h' ? 'bg-[#0c3c26] text-white font-bold shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                    class="px-2.5 py-0.5 rounded-md text-[11px] transition-colors cursor-pointer"
                >1J</button>
                <button
                    type="button"
                    @click="switchRange('6h')"
                    :class="activeRange === '6h' ? 'bg-[#0c3c26] text-white font-bold shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                    class="px-2.5 py-0.5 rounded-md text-[11px] transition-colors cursor-pointer"
                >6J</button>
                <button
                    type="button"
                    @click="switchRange('24h')"
                    :class="activeRange === '24h' ? 'bg-[#0c3c26] text-white font-bold shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                    class="px-2.5 py-0.5 rounded-md text-[11px] transition-colors cursor-pointer"
                >24J</button>
                @if(! $includeLiveRange)
                <button
                    type="button"
                    @click="switchRange('7d')"
                    :class="activeRange === '7d' ? 'bg-[#0c3c26] text-white font-bold shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                    class="px-2.5 py-0.5 rounded-md text-[11px] transition-colors cursor-pointer"
                >7H</button>
                @endif
            </div>
            @endif
        </div>
    </div>

    <!-- Parameter Tabs -->
    <div class="flex items-center gap-1.5 flex-wrap">
        <button
            type="button"
            @click="switchTab('ph')"
            :class="activeTab === 'ph' ? 'bg-[#0c3c26] text-white font-bold shadow-2xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium'"
            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs transition-colors cursor-pointer"
        >
            <span x-show="getStatusDotClass('ph') !== ''" :class="getStatusDotClass('ph')" class="w-1.5 h-1.5 rounded-full shrink-0"></span>
            <span>pH</span>
        </button>
        <button
            type="button"
            @click="switchTab('moisture')"
            :class="activeTab === 'moisture' ? 'bg-[#0c3c26] text-white font-bold shadow-2xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium'"
            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs transition-colors cursor-pointer"
        >
            <span x-show="getStatusDotClass('moisture') !== ''" :class="getStatusDotClass('moisture')" class="w-1.5 h-1.5 rounded-full shrink-0"></span>
            <span>Kelembapan</span>
        </button>
        <button
            type="button"
            @click="switchTab('ec')"
            :class="activeTab === 'ec' ? 'bg-[#0c3c26] text-white font-bold shadow-2xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium'"
            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs transition-colors cursor-pointer"
        >
            <span x-show="getStatusDotClass('ec') !== ''" :class="getStatusDotClass('ec')" class="w-1.5 h-1.5 rounded-full shrink-0"></span>
            <span>EC</span>
        </button>
        <button
            type="button"
            @click="switchTab('temperature')"
            :class="activeTab === 'temperature' ? 'bg-[#0c3c26] text-white font-bold shadow-2xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium'"
            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs transition-colors cursor-pointer"
        >
            <span x-show="getStatusDotClass('temperature') !== ''" :class="getStatusDotClass('temperature')" class="w-1.5 h-1.5 rounded-full shrink-0"></span>
            <span>Suhu</span>
        </button>
        <button
            type="button"
            @click="switchTab('nitrogen')"
            :class="activeTab === 'nitrogen' ? 'bg-[#0c3c26] text-white font-bold shadow-2xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium'"
            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs transition-colors cursor-pointer"
        >
            <span x-show="getStatusDotClass('nitrogen') !== ''" :class="getStatusDotClass('nitrogen')" class="w-1.5 h-1.5 rounded-full shrink-0"></span>
            <span>Nitrogen (N)</span>
        </button>
        <button
            type="button"
            @click="switchTab('phosphorus')"
            :class="activeTab === 'phosphorus' ? 'bg-[#0c3c26] text-white font-bold shadow-2xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium'"
            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs transition-colors cursor-pointer"
        >
            <span x-show="getStatusDotClass('phosphorus') !== ''" :class="getStatusDotClass('phosphorus')" class="w-1.5 h-1.5 rounded-full shrink-0"></span>
            <span>Fosfor (P)</span>
        </button>
        <button
            type="button"
            @click="switchTab('potassium')"
            :class="activeTab === 'potassium' ? 'bg-[#0c3c26] text-white font-bold shadow-2xs' : 'bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium'"
            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs transition-colors cursor-pointer"
        >
            <span x-show="getStatusDotClass('potassium') !== ''" :class="getStatusDotClass('potassium')" class="w-1.5 h-1.5 rounded-full shrink-0"></span>
            <span>Kalium (K)</span>
        </button>
    </div>

    <!-- Ringkasan Min / Rata-rata / Maks -->
    <template x-if="getStats()">
        <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-1.5 rounded-lg bg-slate-50/80 border border-slate-100 text-[11px] text-slate-600">
            <div class="flex items-center gap-3 sm:gap-4 flex-wrap font-tabular">
                <span>Min: <strong class="text-slate-900" x-text="getStats().min + ' ' + getStats().unit"></strong></span>
                <span>Rata-rata: <strong class="text-slate-900" x-text="getStats().avg + ' ' + getStats().unit"></strong></span>
                <span>Maks: <strong class="text-slate-900" x-text="getStats().max + ' ' + getStats().unit"></strong></span>
            </div>
            <span class="text-[10px] text-slate-400 font-tabular" x-text="getStats().count + ' titik data'"></span>
        </div>
    </template>

    <!-- Chart Canvas or Honest Empty State -->
    <div
        class="transition-opacity duration-200"
        :class="isTransitioning ? 'opacity-40' : 'opacity-100'"
    >
        <div x-show="!hasData()" x-cloak class="flex flex-col items-center justify-center h-[260px] bg-slate-50/50 rounded-xl border border-dashed border-slate-200 text-center p-6 space-y-1.5">
            <div class="p-3 text-center bg-white rounded-lg border border-slate-200/90 shadow-2xs space-y-0.5">
                <p class="text-xs font-bold text-slate-800">Belum ada rekaman telemetri</p>
                <p class="text-[11px] text-slate-400">Garis tren muncul setelah kit mengirim data.</p>
            </div>
        </div>

        <div x-show="hasData()" id="{{ $chartId }}" class="w-full h-[260px]"></div>
    </div>
</div>
