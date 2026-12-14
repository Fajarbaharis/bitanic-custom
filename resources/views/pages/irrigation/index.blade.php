@extends('layouts.app')

@section('content')
@php
    $currentPage = method_exists($logs, 'currentPage') ? (int) $logs->currentPage() : 1;
    $paginatedLogsPayload = [];
    if ($currentPage > 1 && $logs instanceof \Illuminate\Contracts\Pagination\Paginator) {
        $paginatedLogsPayload = collect($logs->items())->map(function ($log): array {
            $jakartaStart = $log->started_at?->copy()->timezone('Asia/Jakarta');
            $isRunning = $log->action === 'start'
                && $log->ended_at === null
                && ($log->planned_end_at === null || $log->planned_end_at->isFuture());

            return [
                'id' => $log->id,
                'started_at_label' => $jakartaStart ? $jakartaStart->format('d/m/Y, H:i:s') : '—',
                'time_label' => $jakartaStart ? $jakartaStart->format('H:i:s').' WIB' : '—',
                'date_label' => $jakartaStart ? $jakartaStart->format('d/m/Y') : '',
                'media_slot' => $log->media_slot,
                'trigger_source' => $log->trigger_source,
                'action' => $log->action,
                'is_running' => $isRunning,
                'actor_label' => $log->triggeredBy
                    ? $log->triggeredBy->name
                    : ($log->schedule ? $log->schedule->name : null),
                'duration_seconds' => $log->duration_seconds,
                'status' => $log->status,
                'notes' => $log->notes ?? '—',
            ];
        })->values()->all();
    }
@endphp

@if(! $activeDevice || ! $initialPayload)
    <div class="space-y-6">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <x-breadcrumb :items="[
                    ['label' => \App\Support\BreadcrumbGroup::for('iot')],
                    ['label' => 'Penyiraman'],
                ]" />
                <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
                    Kontrol &amp; Jadwal Penyiraman
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">
                    Workstation kendali katup selenoid dan penjadwalan otomatis per laci Trainer Kit.
                </p>
            </div>

            @if($isSuperuser && $schools->isNotEmpty())
                <form method="GET" action="{{ route('irrigation.index') }}">
                    <select
                        name="school_id"
                        onchange="this.form.requestSubmit()"
                        class="px-3 py-2 rounded-xl bg-white border border-slate-200 text-xs font-medium text-slate-700 focus:ring-2 focus:ring-emerald-500/20 cursor-pointer"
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
        </div>

        <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xs py-16 px-6 text-center space-y-2">
            <div class="w-12 h-12 rounded-2xl bg-slate-100 border border-slate-200 flex items-center justify-center mx-auto text-slate-500">
                <i data-lucide="droplets" class="w-6 h-6"></i>
            </div>
            <h3 class="text-sm font-bold text-slate-800">Belum ada unit Trainer Kit aktif</h3>
            <p class="text-xs text-slate-500 max-w-md mx-auto">
                Daftarkan atau aktifkan unit Trainer Kit terlebih dahulu untuk mengatur penyiraman Media 1–3.
            </p>
        </div>
    </div>
@else
    <div
        class="space-y-5"
        x-data="irrigationWorkstation({
            initialPayload: @js($initialPayload),
            initialMode: @js($controlMode ?? 'manual'),
            deviceId: @js($activeDevice->id),
            schoolId: @js($isSuperuser ? $activeDevice->school_id : null),
            filters: @js($filters),
            currentPage: @js($currentPage),
            paginatedLogs: @js($paginatedLogsPayload),
            routes: {
                status: @js(route('irrigation.status')),
                manual: @js(route('irrigation.manual')),
                scheduleStore: @js(route('irrigation.schedules.store')),
                scheduleBase: @js(url('/irrigation/schedules')),
            },
        })"
    >
        <!-- ZONA 1: OPERATIONAL COMMAND BAR -->
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
            <div class="space-y-1">
                <x-breadcrumb :items="[
                    ['label' => \App\Support\BreadcrumbGroup::for('iot')],
                    ['label' => 'Penyiraman'],
                ]" />
                <div class="flex items-center gap-2 flex-wrap">
                    <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
                        Kontrol &amp; Jadwal Penyiraman
                    </h1>

                    <!-- Status Koneksi Unit -->
                    <span
                        class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                        :class="{
                            'bg-emerald-50 text-emerald-800 border-emerald-200': state.device.computed_status === 'online',
                            'bg-amber-50 text-amber-800 border-amber-200': state.device.computed_status === 'maintenance',
                            'bg-slate-100 text-slate-700 border-slate-200': state.device.computed_status === 'offline',
                        }"
                    >
                        <span
                            class="w-1.5 h-1.5 rounded-full"
                            :class="{
                                'bg-emerald-500': state.device.computed_status === 'online',
                                'bg-amber-500': state.device.computed_status === 'maintenance',
                                'bg-slate-400': state.device.computed_status === 'offline',
                            }"
                        ></span>
                        <span x-text="state.device.computed_status === 'online' ? 'Unit Online' : (state.device.computed_status === 'maintenance' ? 'Maintenance' : 'Unit Offline')"></span>
                    </span>

                    <!-- Kejujuran Hardware ACK -->
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 text-indigo-800 border border-indigo-200">
                        Mode Simulasi · Menunggu ACK Kit
                    </span>
                </div>
                <p class="text-xs text-slate-500">
                    Unit aktif: <strong class="text-slate-700" x-text="state.device.code + ' — ' + state.device.name"></strong>
                    · Transmisi terakhir: <span class="font-tabular" x-text="state.device.last_seen_label"></span>
                </p>
            </div>

            <!-- Selector Sekolah, Unit Trainer Kit, & Sync -->
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if($isSuperuser && $schools->isNotEmpty())
                    <form method="GET" action="{{ route('irrigation.index') }}">
                        <input type="hidden" name="mode" :value="controlMode">
                        <select
                            name="school_id"
                            onchange="this.form.requestSubmit()"
                            aria-label="Pilih Sekolah"
                            class="px-3 py-2 rounded-xl bg-white border border-slate-200 text-xs font-medium text-slate-700 focus:ring-2 focus:ring-emerald-500/20 cursor-pointer"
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
                    <form method="GET" action="{{ route('irrigation.index') }}">
                        @if($isSuperuser && $selectedSchoolId)
                            <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
                        @endif
                        <input type="hidden" name="mode" :value="controlMode">
                        <select
                            name="device_id"
                            onchange="this.form.requestSubmit()"
                            aria-label="Pilih Unit Trainer Kit"
                            class="px-3 py-2 rounded-xl bg-white border border-slate-200 text-xs font-semibold text-slate-800 focus:ring-2 focus:ring-emerald-500/20 cursor-pointer"
                        >
                            @foreach($devices as $dev)
                                <option value="{{ $dev->id }}" {{ $activeDevice->id === $dev->id ? 'selected' : '' }}>
                                    {{ $dev->code }} — {{ $dev->name }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                @endif

                <button
                    type="button"
                    @click="refreshStatus()"
                    :disabled="syncing"
                    class="px-3 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-60"
                    title="Sinkronkan status terbaru"
                >
                    <svg class="w-3.5 h-3.5" :class="syncing ? 'animate-spin' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"></path>
                        <path d="M21 3v5h-5"></path>
                    </svg>
                    <span class="font-tabular" x-text="lastSyncLabel"></span>
                </button>

                <a
                    href="{{ route('irrigation.simulator', array_filter(['device_id' => $activeDevice->id, 'school_id' => $isSuperuser ? $selectedSchoolId : null])) }}"
                    class="px-3 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold inline-flex items-center gap-1.5 shadow-2xs"
                    title="Buka simulasi meja Trainer Kit 3D"
                >
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"></path>
                        <path d="m3.3 7 8.7 5 8.7-5"></path>
                        <path d="M12 22V12"></path>
                    </svg>
                    <span>Simulator 3D</span>
                </a>
            </div>
        </div>

        <!-- ZONA 2: INDIKATOR DEBIT ALIRAN IRIGASI & FERTIGASI -->
        <div
            class="bg-white rounded-2xl border shadow-2xs p-4 sm:p-5 flex flex-col md:flex-row md:items-center justify-between gap-4 transition-colors"
            :class="{
                'border-emerald-300 ring-1 ring-emerald-500/15': state.flow?.status === 'optimal',
                'border-amber-300 bg-amber-50/20': state.flow?.status === 'warning',
                'border-slate-200/90': !state.flow || state.flow.status === 'neutral',
            }"
        >
            <div class="flex items-start gap-3.5 min-w-0">
                <div
                    class="w-10 h-10 rounded-xl border flex items-center justify-center shrink-0"
                    :class="{
                        'bg-emerald-50 border-emerald-200 text-emerald-700': state.flow?.status === 'optimal',
                        'bg-amber-50 border-amber-200 text-amber-700': state.flow?.status === 'warning',
                        'bg-slate-100 border-slate-200 text-slate-600': !state.flow || state.flow.status === 'neutral',
                    }"
                >
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m12 14 4-4"></path>
                        <path d="M3.34 19a10 10 0 1 1 17.32 0"></path>
                    </svg>
                </div>

                <div class="min-w-0 space-y-1">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 class="text-sm font-bold text-slate-900">Debit Aliran Irigasi &amp; Fertigasi</h2>
                        <span
                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold border"
                            :class="{
                                'bg-emerald-50 text-emerald-800 border-emerald-200': state.flow?.status === 'optimal',
                                'bg-amber-50 text-amber-800 border-amber-200': state.flow?.status === 'warning',
                                'bg-slate-100 text-slate-700 border-slate-200': !state.flow || state.flow.status === 'neutral',
                            }"
                            x-text="state.flow?.label || 'Menunggu Sensor'"
                        ></span>
                        <template x-if="state.flow?.provenance">
                            <span
                                class="px-2 py-0.5 rounded text-[10px] font-semibold"
                                :class="{
                                    'bg-emerald-100 text-emerald-800': state.flow.provenance === 'hardware',
                                    'bg-indigo-100 text-indigo-800': state.flow.provenance === 'simulation',
                                    'bg-slate-200 text-slate-700': state.flow.provenance !== 'hardware' && state.flow.provenance !== 'simulation',
                                }"
                                x-text="state.flow.provenance === 'hardware' ? 'Hardware' : (state.flow.provenance === 'simulation' ? 'Simulasi' : 'Fixture')"
                            ></span>
                        </template>
                    </div>
                    <p class="text-xs text-slate-600" x-text="state.flow?.hint || 'Memantau laju aliran fluida penyiraman manual maupun jadwal otomatis.'"></p>
                    <p class="text-[11px] text-slate-500">
                        Target aliran saat katup aktif: <span class="font-semibold text-slate-700 font-tabular">1–15 L/min</span>
                        <template x-if="state.flow?.recorded_at_label">
                            <span> · Terakhir terbaca: <span class="font-tabular text-slate-600" x-text="state.flow.recorded_at_label"></span></span>
                        </template>
                    </p>
                </div>
            </div>

            <div class="flex items-baseline gap-1.5 md:text-right shrink-0 pl-13 md:pl-0">
                <span
                    class="text-2xl sm:text-3xl font-bold font-tabular tracking-tight"
                    :class="{
                        'text-emerald-700': state.flow?.status === 'optimal',
                        'text-amber-700': state.flow?.status === 'warning',
                        'text-slate-800': !state.flow || state.flow.status === 'neutral',
                    }"
                    x-text="state.flow && state.flow.value !== null ? Number(state.flow.value).toFixed(1) : '—'"
                ></span>
                <span class="text-xs font-semibold text-slate-500" x-text="state.flow?.unit || 'L/min'"></span>
            </div>
        </div>

        <!-- ZONA 3: DIGITAL TWIN 3 LACI -->
        @include('pages.irrigation.partials.drawer-cards')

        <!-- ZONA 4: WORKSPACE KENDALI & OTOMASI -->
        @include('pages.irrigation.partials.workspace-tabs')

        <!-- MODAL BUAT / EDIT JADWAL -->
        @can('manage', \App\Models\IrrigationSchedule::class)
            @include('pages.irrigation.partials.schedule-modal')
        @endcan
    </div>
@endif
@endsection

@push('scripts')
<script>
    window.irrigationWorkstation = function (config) {
        return {
            controlMode: config.initialMode || 'manual',
            state: config.initialPayload.state,
            schedules: config.initialPayload.schedules || [],
            logs: config.initialPayload.logs || [],
            paginatedLogs: config.paginatedLogs || [],
            currentPage: config.currentPage || 1,
            filters: config.filters || { slot: 'all', trigger: 'all', log_status: 'all' },
            deviceId: config.deviceId,
            schoolId: config.schoolId,
            routes: config.routes,

            quickDurations: { 1: 15, 2: 15, 3: 15 },
            batchSelectedSlots: [],
            batchDuration: 30,
            scheduleSlotFilter: 'all',

            submittingManual: false,
            submittingSchedule: false,
            syncing: false,

            scheduleModalOpen: false,
            scheduleFormError: '',
            newDailyTimeInput: '12:00',
            scheduleForm: {
                id: null,
                name: '',
                media_slot: 1,
                media_slots: [1],
                schedule_type: 'daily_fixed',
                duration_seconds: 15,
                run_at: '',
                interval_hours: 10,
                anchor_time: '07:00',
                daily_times: ['07:00', '17:00'],
            },

            nowMs: Date.now(),
            serverOffsetMs: 0,
            lastSyncLabel: 'Live',
            tickTimer: null,
            pollTimer: null,
            expiredRefreshedFor: {},

            init() {
                this.syncServerClock();
                this.ensureDefaultBatchSelection();

                this.tickTimer = setInterval(() => {
                    this.nowMs = Date.now();
                    this.checkExpiredTimers();
                }, 1000);

                this.scheduleNextPoll();

                this._beforeVisitHandler = () => this.destroy();
                document.addEventListener('turbo:before-visit', this._beforeVisitHandler, { once: true });
            },

            destroy() {
                if (this.tickTimer) {
                    clearInterval(this.tickTimer);
                    this.tickTimer = null;
                }
                if (this.pollTimer) {
                    clearTimeout(this.pollTimer);
                    this.pollTimer = null;
                }
            },

            syncServerClock() {
                if (this.state && this.state.server_now_iso) {
                    const serverMs = Date.parse(this.state.server_now_iso);
                    if (!Number.isNaN(serverMs)) {
                        this.serverOffsetMs = serverMs - Date.now();
                    }
                }
                const d = new Date();
                this.lastSyncLabel = d.toLocaleTimeString('id-ID', {
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                    hour12: false,
                });
            },

            scheduleNextPoll() {
                if (this.pollTimer) clearTimeout(this.pollTimer);
                const delay = this.isAnySlotWatering() ? 5000 : 15000;
                this.pollTimer = setTimeout(async () => {
                    if (!document.hidden) {
                        await this.refreshStatus(false);
                    }
                    this.scheduleNextPoll();
                }, delay);
            },

            checkExpiredTimers() {
                for (const s of [1, 2, 3]) {
                    const slot = this.slotState(s);
                    if (slot.is_watering && slot.active_session && slot.active_session.ends_at_iso) {
                        const rem = this.computeRemainingSeconds(slot.active_session.ends_at_iso);
                        const key = slot.active_session.log_id;
                        if (rem <= 0 && !this.expiredRefreshedFor[key]) {
                            this.expiredRefreshedFor[key] = true;
                            this.refreshStatus(false);
                            break;
                        }
                    }
                }
            },

            slotState(slotNum) {
                return (this.state && this.state.slots && this.state.slots[slotNum]) || {
                    slot: slotNum,
                    position_label: '',
                    switch_mode: 'auto',
                    valve_state: 'standby',
                    is_watering: false,
                    active_session: null,
                    media: null,
                    telemetry: null,
                    next_schedule: null,
                };
            },

            isAnySlotWatering() {
                return [1, 2, 3].some((s) => this.slotState(s).is_watering);
            },

            computeRemainingSeconds(endsAtIso) {
                if (!endsAtIso) return null;
                const endMs = Date.parse(endsAtIso);
                if (Number.isNaN(endMs)) return null;
                const currentServerMs = this.nowMs + this.serverOffsetMs;
                return Math.max(0, Math.ceil((endMs - currentServerMs) / 1000));
            },

            formatCountdown(slotNum) {
                const session = this.slotState(slotNum).active_session;
                if (!session) return '00:00';
                if (!session.ends_at_iso) return 'Aktif';
                const sec = this.computeRemainingSeconds(session.ends_at_iso);
                if (sec === null) return '—';
                const m = Math.floor(sec / 60);
                const s = sec % 60;
                return String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
            },

            formatHumanDuration(totalSeconds) {
                const sec = Number(totalSeconds || 0);
                if (sec < 60) return sec + ' dtk';
                const mins = Math.floor(sec / 60);
                const remSec = sec % 60;
                return remSec > 0 ? `${mins} mnt ${remSec} dtk` : `${mins} mnt`;
            },

            switchMode(mode) {
                this.controlMode = mode;
                try {
                    const url = new URL(window.location.href);
                    url.searchParams.set('mode', mode);
                    window.history.replaceState({}, '', url.toString());
                } catch (e) {
                    // Ignore history API errors
                }
            },

            ensureDefaultBatchSelection() {
                this.batchSelectedSlots = this.batchSelectedSlots.filter(
                    (s) => this.slotState(s).switch_mode === 'auto'
                );
                if (this.batchSelectedSlots.length === 0) {
                    for (const s of [1, 2, 3]) {
                        if (this.slotState(s).switch_mode === 'auto') {
                            this.batchSelectedSlots.push(s);
                            break;
                        }
                    }
                }
            },

            toggleBatchSlot(slotNum) {
                if (this.slotState(slotNum).switch_mode !== 'auto') return;
                const idx = this.batchSelectedSlots.indexOf(slotNum);
                if (idx > -1) {
                    this.batchSelectedSlots.splice(idx, 1);
                } else {
                    this.batchSelectedSlots.push(slotNum);
                    this.batchSelectedSlots.sort((a, b) => a - b);
                }
            },

            selectAllAutoSlots() {
                this.batchSelectedSlots = [1, 2, 3].filter(
                    (s) => this.slotState(s).switch_mode === 'auto'
                );
            },

            csrfToken() {
                return document.querySelector('meta[name="csrf-token"]')?.content || '';
            },

            applyLivePayload(live) {
                if (!live) return;
                if (live.state) this.state = live.state;
                if (Array.isArray(live.schedules)) this.schedules = live.schedules;
                if (Array.isArray(live.logs)) this.logs = live.logs;
                this.syncServerClock();
                this.ensureDefaultBatchSelection();
            },

            async apiRequest(url, method, body = null) {
                const headers = {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                };
                const options = { method, headers };
                if (body !== null) {
                    headers['Content-Type'] = 'application/json';
                    options.body = JSON.stringify(body);
                }
                const response = await fetch(url, options);
                const data = await response.json().catch(() => ({}));
                return { ok: response.ok, status: response.status, data };
            },

            buildFilterQuery() {
                const params = new URLSearchParams();
                params.set('device_id', String(this.deviceId));
                if (this.schoolId) params.set('school_id', String(this.schoolId));
                params.set('slot', this.filters.slot || 'all');
                params.set('trigger', this.filters.trigger || 'all');
                params.set('log_status', this.filters.log_status || 'all');
                return params.toString();
            },

            async refreshStatus() {
                if (this.syncing) return;
                this.syncing = true;
                try {
                    const { ok, data } = await this.apiRequest(`${this.routes.status}?${this.buildFilterQuery()}`, 'GET');
                    if (ok && data && data.state) {
                        this.applyLivePayload(data);
                    }
                } finally {
                    this.syncing = false;
                }
            },

            async triggerQuickManual(slotNum, action) {
                const duration = action === 'start' ? Number(this.quickDurations[slotNum] || 15) : null;
                await this.sendManualCommand([slotNum], action, duration);
            },

            async submitBatchManual(action) {
                if (this.batchSelectedSlots.length === 0) return;
                const duration = action === 'start' ? Number(this.batchDuration || 30) : null;
                await this.sendManualCommand(this.batchSelectedSlots, action, duration);
            },

            async sendManualCommand(slots, action, durationSeconds) {
                if (this.submittingManual) return;
                this.submittingManual = true;
                try {
                    const payload = {
                        device_id: this.deviceId,
                        media_slots: slots,
                        action,
                    };
                    if (this.schoolId) payload.school_id = this.schoolId;
                    if (durationSeconds) payload.duration_seconds = durationSeconds;

                    const { data } = await this.apiRequest(
                        `${this.routes.manual}?${this.buildFilterQuery()}`,
                        'POST',
                        payload
                    );

                    if (data.live) {
                        this.applyLivePayload(data.live);
                        this.scheduleNextPoll();
                    }
                } finally {
                    this.submittingManual = false;
                }
            },

            filteredSchedules() {
                if (this.scheduleSlotFilter === 'all') return this.schedules;
                return this.schedules.filter((s) => String(s.media_slot) === this.scheduleSlotFilter);
            },

            openCreateScheduleModal() {
                this.scheduleFormError = '';
                this.scheduleForm = {
                    id: null,
                    name: '',
                    media_slot: 1,
                    media_slots: this.scheduleSlotFilter !== 'all' ? [Number(this.scheduleSlotFilter)] : [1],
                    schedule_type: 'daily_fixed',
                    duration_seconds: 15,
                    run_at: '',
                    interval_hours: 10,
                    anchor_time: '07:00',
                    daily_times: ['07:00', '17:00'],
                };
                this.scheduleModalOpen = true;
            },

            openEditScheduleModal(sched) {
                this.scheduleFormError = '';
                this.scheduleForm = {
                    id: sched.id,
                    name: sched.name,
                    media_slot: Number(sched.media_slot),
                    media_slots: [Number(sched.media_slot)],
                    schedule_type: sched.schedule_type,
                    duration_seconds: Number(sched.duration_seconds),
                    run_at: sched.run_at_input || '',
                    interval_hours: Number(sched.interval_hours || 10),
                    anchor_time: sched.anchor_time || '07:00',
                    daily_times: Array.isArray(sched.daily_times) && sched.daily_times.length > 0
                        ? [...sched.daily_times]
                        : ['07:00', '17:00'],
                };
                this.scheduleModalOpen = true;
            },

            toggleScheduleFormSlot(slotNum) {
                const idx = this.scheduleForm.media_slots.indexOf(slotNum);
                if (idx > -1) {
                    if (this.scheduleForm.media_slots.length <= 1) return;
                    this.scheduleForm.media_slots.splice(idx, 1);
                } else {
                    this.scheduleForm.media_slots.push(slotNum);
                    this.scheduleForm.media_slots.sort((a, b) => a - b);
                }
            },

            addFormDailyTime() {
                const t = (this.newDailyTimeInput || '').trim();
                if (!t || this.scheduleForm.daily_times.includes(t) || this.scheduleForm.daily_times.length >= 8) return;
                this.scheduleForm.daily_times.push(t);
                this.scheduleForm.daily_times.sort();
            },

            removeFormDailyTime(idx) {
                if (this.scheduleForm.daily_times.length <= 1) return;
                this.scheduleForm.daily_times.splice(idx, 1);
            },

            schedulePreviewText() {
                const dur = this.scheduleForm.duration_seconds || 15;
                const targets = this.scheduleForm.id
                    ? `Media ${this.scheduleForm.media_slot}`
                    : `Media ${this.scheduleForm.media_slots.join(', ')}`;

                if (this.scheduleForm.schedule_type === 'one_time') {
                    return `Menyiram ${targets} selama ${dur} detik sekali saja pada ${this.scheduleForm.run_at || '(pilih tanggal & jam)'} WIB.`;
                }
                if (this.scheduleForm.schedule_type === 'interval') {
                    return `Menyiram ${targets} selama ${dur} detik setiap ${this.scheduleForm.interval_hours || 1} jam sekali (patokan ${this.scheduleForm.anchor_time || '07:00'} WIB).`;
                }
                return `Menyiram ${targets} selama ${dur} detik setiap hari pada pukul ${this.scheduleForm.daily_times.join(', ')} WIB.`;
            },

            async submitScheduleForm() {
                if (this.submittingSchedule) return;
                this.submittingSchedule = true;
                this.scheduleFormError = '';

                try {
                    const isEdit = Boolean(this.scheduleForm.id);
                    const url = isEdit
                        ? `${this.routes.scheduleBase}/${this.scheduleForm.id}?${this.buildFilterQuery()}`
                        : `${this.routes.scheduleStore}?${this.buildFilterQuery()}`;
                    const method = isEdit ? 'PUT' : 'POST';

                    const payload = {
                        device_id: this.deviceId,
                        name: this.scheduleForm.name,
                        schedule_type: this.scheduleForm.schedule_type,
                        duration_seconds: this.scheduleForm.duration_seconds,
                        run_at: this.scheduleForm.schedule_type === 'one_time' ? this.scheduleForm.run_at : null,
                        interval_hours: this.scheduleForm.schedule_type === 'interval' ? this.scheduleForm.interval_hours : null,
                        anchor_time: this.scheduleForm.schedule_type === 'interval' ? this.scheduleForm.anchor_time : null,
                        daily_times: this.scheduleForm.schedule_type === 'daily_fixed' ? this.scheduleForm.daily_times : null,
                    };

                    if (this.schoolId) payload.school_id = this.schoolId;
                    if (isEdit) {
                        payload.media_slot = this.scheduleForm.media_slot;
                    } else {
                        payload.media_slots = this.scheduleForm.media_slots;
                    }

                    const { ok, data } = await this.apiRequest(url, method, payload);

                    if (!ok) {
                        if (data && data.errors) {
                            const firstErr = Object.values(data.errors).flat()[0];
                            this.scheduleFormError = firstErr || data.message || 'Periksa kembali input jadwal Anda.';
                        } else {
                            this.scheduleFormError = data.message || 'Gagal menyimpan jadwal.';
                        }
                        return;
                    }

                    if (data.live) {
                        this.applyLivePayload(data.live);
                    }
                    this.scheduleModalOpen = false;
                } finally {
                    this.submittingSchedule = false;
                }
            },

            async toggleSchedule(scheduleId) {
                const { data } = await this.apiRequest(
                    `${this.routes.scheduleBase}/${scheduleId}/toggle?${this.buildFilterQuery()}`,
                    'POST'
                );
                if (data.live) this.applyLivePayload(data.live);
            },

            confirmDeleteSchedule(sched) {
                this.$dispatch('open-confirm-modal', {
                    actionUrl: `${this.routes.scheduleBase}/${sched.id}`,
                    method: 'DELETE',
                    theme: 'danger',
                    countdown: 0,
                    title: 'Hapus Jadwal Penyiraman',
                    message: `Apakah Anda yakin ingin menghapus jadwal "${sched.name}" untuk Media ${sched.media_slot}? Riwayat log sebelumnya tetap tersimpan.`,
                    confirmText: 'Ya, Hapus Jadwal',
                });
            },

            displayLogs() {
                if (this.currentPage > 1 && this.paginatedLogs.length > 0) {
                    return this.paginatedLogs;
                }
                return this.logs;
            },

            logActionLabel(action) {
                if (action === 'start') return 'HIDUPKAN';
                if (action === 'stop') return 'MATIKAN';
                if (action === 'blocked') return 'DIBLOKIR';
                return (action || '').toUpperCase();
            },

            logStatusLabel(status) {
                if (status === 'ack_confirmed') return 'ACK Terkonfirmasi';
                if (status === 'completed') return 'Selesai';
                if (status === 'blocked_manual') return 'Ditolak / Dilewati';
                return 'Simulasi / Menunggu ACK';
            },
        };
    };
</script>
@endpush
