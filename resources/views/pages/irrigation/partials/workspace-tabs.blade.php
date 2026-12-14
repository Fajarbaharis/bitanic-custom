{{-- Panel Workspace 3 Tab: Kendali Batch Manual | Jadwal Otomatis | Panel Simulasi Meja --}}
<div class="bg-white border border-slate-200/90 rounded-2xl shadow-2xs overflow-hidden">
    <!-- Header & Navigasi Tab -->
    <div class="px-4 sm:px-5 py-3.5 border-b border-slate-200/80 bg-slate-50/70 flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div>
            <h2 class="text-sm font-bold text-slate-900">Workspace Kendali &amp; Otomasi ({{ $activeDevice->code }})</h2>
            <p class="text-[11px] text-slate-500">
                Atur penyiraman massal dengan timer pengaman, kelola jadwal otomatis, atau uji interlock saklar meja.
            </p>
        </div>

        <div class="grid grid-cols-3 gap-1 p-1 rounded-xl bg-slate-100 border border-slate-200/80 w-full md:w-auto" role="tablist">
            <button
                type="button"
                role="tab"
                :aria-selected="controlMode === 'manual'"
                @click="switchMode('manual')"
                :class="controlMode === 'manual' ? 'bg-[#0c3c26] text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer whitespace-nowrap"
            >
                Manual Batch
            </button>
            <button
                type="button"
                role="tab"
                :aria-selected="controlMode === 'schedule'"
                @click="switchMode('schedule')"
                :class="controlMode === 'schedule' ? 'bg-[#0c3c26] text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer whitespace-nowrap inline-flex items-center justify-center gap-1.5"
            >
                <span>Jadwal</span>
                <span
                    class="px-1.5 py-0.2 rounded-full text-[10px] font-tabular"
                    :class="controlMode === 'schedule' ? 'bg-white/20 text-white' : 'bg-slate-200 text-slate-700'"
                    x-text="schedules.length"
                ></span>
            </button>
            <button
                type="button"
                role="tab"
                :aria-selected="controlMode === 'logs'"
                @click="switchMode('logs')"
                :class="controlMode === 'logs' ? 'bg-[#0c3c26] text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer whitespace-nowrap inline-flex items-center justify-center gap-1.5"
            >
                <span>Riwayat &amp; Audit</span>
                <span
                    class="px-1.5 py-0.2 rounded-full text-[10px] font-tabular"
                    :class="controlMode === 'logs' ? 'bg-white/20 text-white' : 'bg-slate-200 text-slate-700'"
                    x-text="displayLogs().length"
                ></span>
            </button>
        </div>
    </div>

    <!-- TAB 1: KONTROL MANUAL BATCH + SAFETY TIMER -->
    <div x-show="controlMode === 'manual'" x-cloak class="p-4 sm:p-6 space-y-5">
        @can('manage', \App\Models\IrrigationSchedule::class)
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                <!-- Pilih Target Laci -->
                <div class="lg:col-span-7 space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <label class="text-xs font-bold text-slate-800">
                            1. Pilih Target Laci (bisa lebih dari 1):
                        </label>
                        <button
                            type="button"
                            @click="selectAllAutoSlots()"
                            class="text-[11px] font-semibold text-[#0c3c26] hover:underline cursor-pointer"
                        >
                            Pilih Semua AUTO
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <template x-for="slotNum in [1, 2, 3]" :key="'batch-' + slotNum">
                            <button
                                type="button"
                                @click="toggleBatchSlot(slotNum)"
                                :disabled="slotState(slotNum).switch_mode !== 'auto'"
                                :class="batchSelectedSlots.includes(slotNum)
                                    ? 'bg-[#0c3c26] text-white border-[#0c3c26] shadow-xs'
                                    : (slotState(slotNum).switch_mode === 'auto'
                                        ? 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                                        : 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed opacity-70')"
                                class="px-4 py-3 rounded-xl border text-left transition-all cursor-pointer flex items-center justify-between gap-2"
                            >
                                <div>
                                    <div class="text-xs font-bold">Media <span x-text="slotNum"></span></div>
                                    <div class="text-[10px] opacity-85 mt-0.5">
                                        <span x-text="slotState(slotNum).switch_mode !== 'auto'
                                            ? ('Terkunci (' + slotState(slotNum).switch_mode.toUpperCase() + ')')
                                            : (slotState(slotNum).is_watering ? 'Sedang menyiram' : 'Siap (AUTO)')"></span>
                                    </div>
                                </div>
                                <span
                                    x-show="batchSelectedSlots.includes(slotNum)"
                                    class="w-5 h-5 rounded-full bg-white/20 flex items-center justify-center text-[10px] font-bold shrink-0"
                                >✓</span>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Safety Auto-Cutoff Timer & Eksekusi -->
                <div class="lg:col-span-5 p-4 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-3.5">
                    <div>
                        <label class="block text-xs font-bold text-slate-800">
                            2. Timer Pengaman Otomatis (Auto-Cutoff)
                        </label>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Mencegah selenoid menyala tanpa henti bila lupa dimatikan.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-1.5">
                        @foreach([15 => '15 dtk', 30 => '30 dtk', 60 => '1 mnt', 300 => '5 mnt', 1800 => '30 mnt (Max)'] as $sec => $label)
                            <button
                                type="button"
                                @click="batchDuration = {{ $sec }}"
                                :class="batchDuration === {{ $sec }}
                                    ? 'bg-[#0c3c26] text-white border-[#0c3c26]'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100'"
                                class="px-2.5 py-1.5 rounded-lg border text-[11px] font-semibold font-tabular transition-colors cursor-pointer"
                            >
                                {{ $label }}
                            </button>
                        @endforeach
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5 pt-1">
                        <button
                            type="button"
                            @click="submitBatchManual('start')"
                            :disabled="batchSelectedSlots.length === 0 || submittingManual"
                            class="flex-1 min-w-[140px] px-4 py-2.5 rounded-xl bg-[#0c3c26] hover:bg-[#082819] disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-bold tracking-wide shadow-xs transition-colors inline-flex items-center justify-center gap-2 cursor-pointer"
                        >
                            <span>HIDUPKAN TERPILIH</span>
                        </button>

                        <button
                            type="button"
                            @click="submitBatchManual('stop')"
                            :disabled="batchSelectedSlots.length === 0 || submittingManual"
                            class="flex-1 min-w-[140px] px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-bold tracking-wide shadow-xs transition-colors inline-flex items-center justify-center gap-2 cursor-pointer"
                        >
                            <span>MATIKAN TERPILIH</span>
                        </button>
                    </div>
                </div>
            </div>
        @else
            <div class="py-6 text-center text-xs text-slate-500">
                Akun Anda hanya memiliki akses lihat (read-only) untuk kontrol penyiraman.
            </div>
        @endcan
    </div>

    <!-- TAB 2: MANAJEMEN JADWAL OTOMATIS (TABLE + FILTER + MODAL CREATE/EDIT) -->
    <div x-show="controlMode === 'schedule'" x-cloak class="p-4 sm:p-6 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <!-- Filter Laci -->
            <div class="flex flex-wrap items-center gap-1.5">
                <button
                    type="button"
                    @click="scheduleSlotFilter = 'all'"
                    :class="scheduleSlotFilter === 'all' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                    class="px-3 py-1.5 rounded-lg border text-xs font-semibold transition-colors cursor-pointer"
                >
                    Semua Laci
                </button>
                <template x-for="slotNum in [1, 2, 3]" :key="'sched-filter-' + slotNum">
                    <button
                        type="button"
                        @click="scheduleSlotFilter = String(slotNum)"
                        :class="scheduleSlotFilter === String(slotNum) ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                        class="px-3 py-1.5 rounded-lg border text-xs font-semibold transition-colors cursor-pointer"
                    >
                        Media <span x-text="slotNum"></span>
                    </button>
                </template>
            </div>

            @can('manage', \App\Models\IrrigationSchedule::class)
                <button
                    type="button"
                    @click="openCreateScheduleModal()"
                    class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-bold shadow-xs transition-colors inline-flex items-center justify-center gap-1.5 cursor-pointer shrink-0"
                >
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="12" y1="5" x2="12" y2="19"></line>
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                    <span>Buat Jadwal Baru</span>
                </button>
            @endcan
        </div>

        <template x-if="filteredSchedules().length === 0">
            <div class="py-12 px-6 text-center border border-dashed border-slate-200 rounded-xl bg-slate-50/50 space-y-2">
                <div class="text-xs font-semibold text-slate-700">Belum ada jadwal penyiraman otomatis</div>
                <p class="text-[11px] text-slate-500">
                    Klik <strong>Buat Jadwal Baru</strong> untuk memprogram penyiraman Sekali Saja, Interval, atau Harian Paten.
                </p>
            </div>
        </template>

        <template x-if="filteredSchedules().length > 0">
            <div class="overflow-x-auto border border-slate-200/80 rounded-xl">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/90 border-b border-slate-200/80 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3">Laci &amp; Nama Jadwal</th>
                            <th class="px-4 py-3">Pola &amp; Waktu</th>
                            <th class="px-4 py-3">Durasi</th>
                            <th class="px-4 py-3">Eksekusi Berikutnya</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        <template x-for="sched in filteredSchedules()" :key="sched.id">
                            <tr class="hover:bg-slate-50/70">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="px-2 py-0.5 rounded bg-sky-50 text-sky-800 border border-sky-200 text-[10px] font-bold shrink-0">
                                            Media <span x-text="sched.media_slot"></span>
                                        </span>
                                        <span class="font-bold text-slate-900" x-text="sched.name"></span>
                                    </div>
                                    <template x-if="sched.is_active && sched.is_blocked_by_switch">
                                        <div class="mt-1 inline-flex items-center gap-1 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-2 py-0.5 rounded-md">
                                            <span>Meja <span x-text="sched.switch_mode.toUpperCase()"></span> — jadwal akan dilewati</span>
                                        </div>
                                    </template>
                                </td>
                                <td class="px-4 py-3 text-slate-600" x-text="sched.schedule_summary"></td>
                                <td class="px-4 py-3 font-tabular font-semibold text-slate-800 whitespace-nowrap">
                                    <span x-text="sched.duration_seconds"></span> detik
                                </td>
                                <td class="px-4 py-3 font-tabular text-slate-600 whitespace-nowrap" x-text="sched.next_run_label"></td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span
                                        class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border"
                                        :class="sched.is_active ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200'"
                                        x-text="sched.is_active ? 'Aktif' : 'Nonaktif / Selesai'"
                                    ></span>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    @can('manage', \App\Models\IrrigationSchedule::class)
                                        <div class="inline-flex items-center gap-1.5">
                                            <button
                                                type="button"
                                                @click="openEditScheduleModal(sched)"
                                                class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-[11px] font-semibold text-slate-700 cursor-pointer"
                                            >
                                                Edit
                                            </button>
                                            <button
                                                type="button"
                                                @click="toggleSchedule(sched.id)"
                                                class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-[11px] font-semibold text-slate-700 cursor-pointer"
                                                x-text="sched.is_active ? 'Jeda' : 'Aktifkan'"
                                            ></button>
                                            <button
                                                type="button"
                                                @click="confirmDeleteSchedule(sched)"
                                                class="px-2.5 py-1 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-[11px] font-semibold text-rose-700 cursor-pointer"
                                            >
                                                Hapus
                                            </button>
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </template>
    </div>

    <!-- TAB 3: RIWAYAT & AUDIT TRAIL -->
    <div x-show="controlMode === 'logs'" x-cloak class="p-4 sm:p-6 space-y-4">
        @include('pages.irrigation.partials.audit-log-table')
    </div>
</div>
