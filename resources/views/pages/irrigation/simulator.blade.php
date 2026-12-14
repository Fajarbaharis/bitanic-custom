@extends('layouts.app')

@section('content')
@if(! $activeDevice || ! $initialPayload)
    <div class="space-y-6">
        <div>
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('iot')],
                ['label' => 'Penyiraman', 'url' => route('irrigation.index')],
                ['label' => 'Simulator 3D'],
            ]" />
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
                Simulator 3D Trainer Kit V1.0
            </h1>
        </div>

        <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xs py-16 px-6 text-center space-y-2">
            <h3 class="text-sm font-bold text-slate-800">Belum ada unit Trainer Kit aktif</h3>
            <p class="text-xs text-slate-500 max-w-md mx-auto">
                Aktifkan minimal satu unit Trainer Kit terlebih dahulu untuk menjalankan simulator 3D.
            </p>
        </div>
    </div>
@else
    <div
        class="space-y-4"
        x-data="kitSimulatorPage({
            initialPayload: @js($initialPayload),
            deviceId: @js($activeDevice->id),
            schoolId: @js($isSuperuser ? $activeDevice->school_id : null),
            kioskUrl: @js($kioskUrl ?? null),
            routes: {
                status: @js(route('irrigation.status')),
                switchMode: @js(route('irrigation.switch-mode')),
            },
        })"
    >
        <!-- Header Simulator -->
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
            <div class="space-y-1">
                <x-breadcrumb :items="[
                    ['label' => \App\Support\BreadcrumbGroup::for('iot')],
                    ['label' => 'Penyiraman', 'url' => route('irrigation.index', ['device_id' => $activeDevice->id])],
                    ['label' => 'Simulator 3D'],
                ]" />
                <div class="flex items-center gap-2 flex-wrap">
                    <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
                        Simulator 3D Trainer Kit V1.0
                    </h1>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-800 border border-indigo-200">
                        Digital Twin Interaktif (Mode Simulasi)
                    </span>
                </div>
                <p class="text-xs text-slate-500">
                    Putar kamera 360°, klik saklar <strong>Media 1–3</strong> di panel 3D untuk mengubah mode meja (<code>AUTO / OFF / MANUAL</code>), atau buka laci bawah. Perubahan otomatis tersinkron ke halaman <strong>Penyiraman</strong>.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if($isSuperuser && $schools->isNotEmpty())
                    <form method="GET" action="{{ route('irrigation.simulator') }}">
                        <select
                            name="school_id"
                            onchange="this.form.requestSubmit()"
                            class="px-3 py-2 rounded-xl bg-white border border-slate-200 text-xs font-medium text-slate-700 cursor-pointer"
                        >
                            <option value="">Semua Sekolah</option>
                            @foreach($schools as $sch)
                                <option value="{{ $sch->id }}" {{ (string) $selectedSchoolId === (string) $sch->id ? 'selected' : '' }}>
                                    {{ $sch->name }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                @endif

                @if($devices->isNotEmpty())
                    <form method="GET" action="{{ route('irrigation.simulator') }}">
                        @if($isSuperuser && $selectedSchoolId)
                            <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
                        @endif
                        <select
                            name="device_id"
                            onchange="this.form.requestSubmit()"
                            class="px-3 py-2 rounded-xl bg-white border border-slate-200 text-xs font-semibold text-slate-800 cursor-pointer"
                        >
                            @foreach($devices as $dev)
                                <option value="{{ $dev->id }}" {{ $activeDevice->id === $dev->id ? 'selected' : '' }}>
                                    {{ $dev->code }} — {{ $dev->name }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                @endif

                <a
                    href="{{ route('irrigation.index', array_filter(['device_id' => $activeDevice->id, 'school_id' => $isSuperuser ? $selectedSchoolId : null])) }}"
                    class="px-3.5 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-bold inline-flex items-center gap-1.5 shadow-2xs"
                >
                    <span>Kembali ke Kontrol Penyiraman</span>
                </a>
            </div>
        </div>

        <!-- Grid Utama: Canvas 3D + Panel Kontrol Samping -->
        <div class="grid grid-cols-1 xl:grid-cols-12 gap-4 items-stretch">
            <!-- Kanvas WebGL Three.js -->
            <div class="xl:col-span-8 bg-white border border-slate-200/90 rounded-2xl shadow-2xs overflow-hidden flex flex-col">
                <div class="px-4 py-2.5 border-b border-slate-200/80 bg-slate-50/70 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-[11px] font-bold text-slate-500 mr-1">Sudut Kamera:</span>
                        <button type="button" @click="closeKioskFocus('overview')" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-[11px] font-semibold text-slate-700 cursor-pointer">Tampak Penuh</button>
                        <button type="button" @click="closeKioskFocus('panel')" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-[11px] font-semibold text-slate-700 cursor-pointer">Panel Saklar</button>
                        <button type="button" @click="closeKioskFocus('drawers')" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-[11px] font-semibold text-slate-700 cursor-pointer">Laci Media</button>
                        <button
                            type="button"
                            @click="kioskOverlayOpen ? closeKioskFocus('overview') : openKioskFocus()"
                            :class="kioskOverlayOpen ? 'bg-slate-800 text-white border-slate-800' : 'bg-[#0c3c26] hover:bg-[#082819] text-white border-[#0c3c26]'"
                            class="px-2.5 py-1 rounded-lg border text-[11px] font-bold cursor-pointer transition-colors"
                            x-text="kioskOverlayOpen ? 'Kembali ke 3D' : 'Fokus Kiosk'"
                        ></button>
                    </div>

                    <div class="text-[11px] font-medium text-slate-500 min-h-[18px]" x-text="hoverTooltip || 'Seret untuk putar · Scroll untuk zoom · Klik saklar / layar monitor / laci'"></div>
                </div>

                <div class="relative w-full h-[460px] sm:h-[560px] bg-slate-100" @keydown.escape.window="if (kioskOverlayOpen) closeKioskFocus('overview')">
                    <div id="kit-3d-canvas-host" class="w-full h-full"></div>

                    <!-- Badge Emergency Stop Overlay jika aktif -->
                    <template x-if="emergencyStopped && !kioskOverlayOpen">
                        <div class="absolute top-3 left-3 px-3 py-1.5 rounded-xl bg-rose-600 text-white text-xs font-bold shadow-md flex items-center gap-2 pointer-events-none">
                            <span class="w-2 h-2 rounded-full bg-white animate-pulse"></span>
                            <span>EMERGENCY STOP AKTIF — KLIK TOMBOL MERAH UNTUK RESET</span>
                        </div>
                    </template>

                    <!-- Badge tipis saat fokus ke layar monitor 3D -->
                    <template x-if="kioskOverlayOpen && kioskUrl">
                        <div class="absolute top-3 right-3 z-20 flex items-center gap-1.5">
                            <button
                                type="button"
                                @click="closeKioskFocus('overview')"
                                class="px-3 py-1.5 rounded-xl bg-slate-900/90 hover:bg-slate-800 text-white text-xs font-bold shadow-md cursor-pointer transition-colors"
                            >
                                Kembali ke 3D
                            </button>
                        </div>
                    </template>
                    <template x-if="kioskOverlayOpen && !kioskUrl">
                        <div class="absolute bottom-3 left-3 right-3 z-20 px-3 py-2 rounded-xl bg-slate-900/90 text-white text-xs font-medium shadow-md flex items-center justify-between gap-2">
                            <span>Token Mode Kiosk belum diaktifkan pada perangkat ini.</span>
                            <button type="button" @click="closeKioskFocus('overview')" class="px-2.5 py-1 rounded-lg bg-white text-slate-900 text-[11px] font-bold cursor-pointer shrink-0">Tutup</button>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Panel Status & Interaksi Cepat -->
            <div class="xl:col-span-4 space-y-4 flex flex-col">
                <!-- Posisi Saklar Meja Saat Ini -->
                <div class="bg-white border border-slate-200/90 rounded-2xl p-4 shadow-2xs space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-bold text-slate-900">Posisi Saklar Meja (Sinkron DB)</h2>
                            <p class="text-[11px] text-slate-500">Bisa diklik langsung di 3D atau lewat tombol di bawah.</p>
                        </div>
                    </div>

                    <template x-if="emergencyStopped">
                        <div class="px-3 py-2 rounded-xl bg-rose-50 border border-rose-200 text-[11px] font-semibold text-rose-700">
                            Emergency Stop aktif — kontrol penyiraman (AUTO / OFF / MANUAL) dikunci sampai tombol Reset E-Stop ditekan.
                        </div>
                    </template>

                    <div class="space-y-2.5">
                        <template x-for="slotNum in [1, 2, 3]" :key="'sim-panel-' + slotNum">
                            <div class="p-3 rounded-xl border border-slate-200/80 bg-slate-50/70 space-y-2" :class="emergencyStopped ? 'opacity-70' : ''">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="text-xs font-bold text-slate-800">
                                        Media <span x-text="slotNum"></span>
                                        <span class="font-normal text-slate-500" x-text="slotState(slotNum).media ? '· ' + slotState(slotNum).media.name : ''"></span>
                                    </div>
                                    <span
                                        class="px-2 py-0.5 rounded-full border text-[10px] font-bold uppercase"
                                        :class="{
                                            'bg-emerald-50 text-emerald-800 border-emerald-200': slotState(slotNum).switch_mode === 'auto' && !emergencyStopped,
                                            'bg-amber-50 text-amber-800 border-amber-200': slotState(slotNum).switch_mode === 'manual' && !emergencyStopped,
                                            'bg-slate-100 text-slate-600 border-slate-200': slotState(slotNum).switch_mode === 'off' || emergencyStopped,
                                        }"
                                        x-text="emergencyStopped ? 'LOCKED' : slotState(slotNum).switch_mode.toUpperCase()"
                                    ></span>
                                </div>

                                <div class="grid grid-cols-3 gap-1 bg-white p-1 rounded-lg border border-slate-200/80">
                                    @foreach(['auto' => 'AUTO (A)', 'off' => 'OFF', 'manual' => 'MANUAL (M)'] as $mKey => $mLabel)
                                        <button
                                            type="button"
                                            @click="setSwitchMode(slotNum, '{{ $mKey }}')"
                                            :disabled="updatingSwitch || emergencyStopped"
                                            :class="slotState(slotNum).switch_mode === '{{ $mKey }}'
                                                ? 'bg-[#0c3c26] text-white'
                                                : 'text-slate-600 hover:bg-slate-100'"
                                            class="py-1.5 rounded-md text-[10px] font-bold transition-colors cursor-pointer disabled:opacity-45 disabled:cursor-not-allowed"
                                        >
                                            {{ $mLabel }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Utilitas Tangki Reservoir & Emergency Stop -->
                <div class="bg-white border border-slate-200/90 rounded-2xl p-4 shadow-2xs space-y-3">
                    <h2 class="text-sm font-bold text-slate-900">Utilitas Simulator Meja</h2>

                    <div class="flex items-center justify-between text-xs p-3 rounded-xl bg-slate-50 border border-slate-200/80">
                        <div>
                            <div class="font-semibold text-slate-700">Tangki Reservoir Virtual</div>
                            <div class="text-[11px] text-slate-500">Berkurang otomatis saat katup menyiram</div>
                        </div>
                        <button
                            type="button"
                            @click="refillReservoir()"
                            class="px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-[11px] font-bold cursor-pointer shrink-0"
                        >
                            Isi Ulang 2000 ml
                        </button>
                    </div>

                    <div class="flex items-center justify-between text-xs p-3 rounded-xl bg-slate-50 border border-slate-200/80">
                        <div>
                            <div class="font-semibold text-slate-700">Emergency Stop</div>
                            <div class="text-[11px] text-slate-500">Putus daya pompa virtual di model 3D</div>
                        </div>
                        <button
                            type="button"
                            @click="toggleEmergencyStop()"
                            :class="emergencyStopped ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-rose-600 hover:bg-rose-700'"
                            class="px-3 py-1.5 rounded-lg text-white text-[11px] font-bold cursor-pointer shrink-0"
                            x-text="emergencyStopped ? 'Reset E-Stop' : 'Tekan E-Stop'"
                        ></button>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endif
@endsection

@push('scripts')
@vite(['resources/js/kit-simulator-3d.js'])
<script>
    window.kitSimulatorPage = function (config) {
        return {
            state: config.initialPayload.state,
            deviceId: config.deviceId,
            schoolId: config.schoolId,
            kioskUrl: config.kioskUrl || null,
            routes: config.routes,
            hoverTooltip: '',
            emergencyStopped: false,
            updatingSwitch: false,
            kioskOverlayOpen: false,
            kioskZoomTimer: null,
            simInstance: null,
            pollTimer: null,

            init() {
                const start3D = () => this.boot3D();
                if (window.mountKitSimulator3D) {
                    start3D();
                } else {
                    window.addEventListener('kit-simulator-3d:ready', start3D, { once: true });
                }

                this.pollTimer = setInterval(() => {
                    if (!document.hidden) {
                        this.pollStatus();
                    }
                }, 3000);

                document.addEventListener('turbo:before-visit', () => this.destroy(), { once: true });
            },

            boot3D() {
                const host = document.getElementById('kit-3d-canvas-host');
                if (!host || this.simInstance) return;

                this.simInstance = window.mountKitSimulator3D(host, {
                    deviceCode: this.state?.device?.code || 'BITANIC-TK-01',
                    kioskUrl: this.kioskUrl,
                    onSwitchToggle: (slot) => this.cycleSwitchMode(slot),
                    onEmergencyToggle: () => this.toggleEmergencyStop(),
                    onMonitorClick: () => this.openKioskFocus(),
                    onHoverChange: (text) => {
                        this.hoverTooltip = text;
                    },
                });

                this.simInstance.updateFromBackend(this.state);
            },

            destroy() {
                if (this.kioskZoomTimer) {
                    clearTimeout(this.kioskZoomTimer);
                    this.kioskZoomTimer = null;
                }
                if (this.pollTimer) {
                    clearInterval(this.pollTimer);
                    this.pollTimer = null;
                }
                if (this.simInstance) {
                    this.simInstance.destroy();
                    this.simInstance = null;
                }
            },

            slotState(slotNum) {
                return (this.state && this.state.slots && this.state.slots[slotNum]) || {
                    slot: slotNum,
                    switch_mode: 'auto',
                    is_watering: false,
                    media: null,
                };
            },

            setCamera(preset) {
                if (this.simInstance) this.simInstance.setCameraPreset(preset);
            },

            openKioskFocus() {
                if (this.kioskZoomTimer) {
                    clearTimeout(this.kioskZoomTimer);
                    this.kioskZoomTimer = null;
                }
                this.setCamera('monitor');
                this.kioskOverlayOpen = true;
                if (this.simInstance) {
                    this.simInstance.setKioskInteractive(true);
                }
            },

            closeKioskFocus(preset = 'overview') {
                if (this.kioskZoomTimer) {
                    clearTimeout(this.kioskZoomTimer);
                    this.kioskZoomTimer = null;
                }
                this.kioskOverlayOpen = false;
                if (this.simInstance) {
                    this.simInstance.setKioskInteractive(false);
                }
                this.setCamera(preset);
            },

            refillReservoir() {
                if (this.simInstance) this.simInstance.refillReservoir();
            },

            toggleEmergencyStop() {
                this.emergencyStopped = !this.emergencyStopped;
                if (this.simInstance) {
                    this.simInstance.setEmergencyStopped(this.emergencyStopped);
                }
            },

            cycleSwitchMode(slotNum) {
                if (this.emergencyStopped) {
                    this.hoverTooltip = 'Emergency Stop aktif — tekan Reset E-Stop untuk mengaktifkan kontrol penyiraman.';
                    return;
                }
                const order = ['auto', 'off', 'manual'];
                const current = this.slotState(slotNum).switch_mode || 'auto';
                const next = order[(order.indexOf(current) + 1) % order.length];
                this.setSwitchMode(slotNum, next);
            },

            async setSwitchMode(slotNum, mode) {
                if (this.updatingSwitch) return;
                if (this.emergencyStopped) {
                    this.hoverTooltip = 'Emergency Stop aktif — tekan Reset E-Stop untuk mengaktifkan kontrol penyiraman.';
                    return;
                }
                this.updatingSwitch = true;

                try {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
                    const payload = {
                        device_id: this.deviceId,
                        media_slot: slotNum,
                        mode,
                    };
                    if (this.schoolId) payload.school_id = this.schoolId;

                    const res = await fetch(this.routes.switchMode, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify(payload),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (res.ok && data?.live?.state) {
                        this.state = data.live.state;
                        if (this.simInstance) {
                            this.simInstance.updateFromBackend(this.state);
                        }
                    }
                } finally {
                    this.updatingSwitch = false;
                }
            },

            async pollStatus() {
                const params = new URLSearchParams({ device_id: String(this.deviceId) });
                if (this.schoolId) params.set('school_id', String(this.schoolId));

                const res = await fetch(`${this.routes.status}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await res.json().catch(() => ({}));
                if (res.ok && data?.state) {
                    this.state = data.state;
                    if (this.simInstance) {
                        this.simInstance.updateFromBackend(this.state);
                    }
                }
            },
        };
    };
</script>
@endpush
