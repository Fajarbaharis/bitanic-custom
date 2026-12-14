{{-- Digital Twin: 3 Laci Trainer Kit (Media 1..3) --}}
<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <template x-for="slotNum in [1, 2, 3]" :key="slotNum">
        <div
            class="bg-white rounded-2xl border shadow-2xs flex flex-col justify-between transition-colors"
            :class="slotState(slotNum).is_watering
                ? 'border-emerald-300 ring-1 ring-emerald-500/20'
                : (slotState(slotNum).switch_mode !== 'auto'
                    ? 'border-amber-300/90'
                    : 'border-slate-200/90')"
        >
            <!-- Header Kartu + Konteks Media & Sensor -->
            <div class="p-4 sm:p-5 space-y-4">
                <div class="flex items-center justify-between gap-2">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold uppercase tracking-wider bg-slate-100 text-slate-800 border border-slate-200">
                        <span
                            class="w-1.5 h-1.5 rounded-full"
                            :class="slotState(slotNum).is_watering
                                ? 'bg-emerald-500 animate-pulse'
                                : (slotState(slotNum).switch_mode === 'auto' ? 'bg-slate-400' : 'bg-amber-500')"
                        ></span>
                        <span>Media <span x-text="slotNum"></span></span>
                        <span class="text-slate-400">·</span>
                        <span class="font-semibold normal-case text-slate-600" x-text="slotState(slotNum).position_label"></span>
                    </span>

                    <!-- Badge Saklar Meja (Physical Interlock) -->
                    <span
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full border text-[10px] font-bold uppercase tracking-wide"
                        :class="{
                            'bg-emerald-50 text-emerald-800 border-emerald-200': slotState(slotNum).switch_mode === 'auto',
                            'bg-amber-50 text-amber-800 border-amber-200': slotState(slotNum).switch_mode === 'manual',
                            'bg-slate-100 text-slate-600 border-slate-200': slotState(slotNum).switch_mode === 'off',
                        }"
                    >
                        <span>Meja:</span>
                        <span x-text="slotState(slotNum).switch_mode.toUpperCase()"></span>
                    </span>
                </div>

                <!-- Identitas Tanaman & Kelembapan Tanah -->
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div
                            class="text-sm font-bold text-slate-900 truncate"
                            x-text="slotState(slotNum).media ? slotState(slotNum).media.name : 'Laci Belum Berisi Media'"
                        ></div>
                        <div class="text-xs text-slate-500 mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                            <template x-if="slotState(slotNum).media && slotState(slotNum).media.plant_name">
                                <span>
                                    Tanaman:
                                    <strong class="text-slate-700" x-text="slotState(slotNum).media.plant_name"></strong>
                                </span>
                            </template>
                            <template x-if="slotState(slotNum).media && slotState(slotNum).media.hst !== null">
                                <span class="font-tabular px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200/80 text-[10px] font-semibold">
                                    <span x-text="slotState(slotNum).media.hst"></span> HST
                                </span>
                            </template>
                            <template x-if="!slotState(slotNum).media">
                                <span>Katup selenoid siap dioperasikan</span>
                            </template>
                        </div>
                    </div>

                    <!-- Pembacaan Kelembapan Tanah (Hardware Only) -->
                    <div class="text-right shrink-0">
                        <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Lengas Tanah</div>
                        <template x-if="slotState(slotNum).telemetry && slotState(slotNum).telemetry.humidity !== null">
                            <div>
                                <div class="text-base font-bold text-slate-900 font-tabular leading-tight">
                                    <span x-text="Number(slotState(slotNum).telemetry.humidity).toFixed(1)"></span>%
                                </div>
                                <div class="text-[10px] font-medium"
                                     :class="slotState(slotNum).telemetry.is_fresh ? 'text-emerald-700' : 'text-amber-700'">
                                    <span x-text="slotState(slotNum).telemetry.is_fresh ? 'Hardware' : 'Data Lama'"></span>
                                </div>
                            </div>
                        </template>
                        <template x-if="!slotState(slotNum).telemetry || slotState(slotNum).telemetry.humidity === null">
                            <div class="text-sm font-bold text-slate-400 font-tabular">—</div>
                        </template>
                    </div>
                </div>

                <!-- Kotak Status Katup (Single Source of Truth) -->
                <div
                    class="rounded-xl border p-3.5 space-y-1.5"
                    :class="{
                        'bg-emerald-50/70 border-emerald-200': slotState(slotNum).is_watering,
                        'bg-amber-50/70 border-amber-200': slotState(slotNum).valve_state === 'locked_manual',
                        'bg-slate-100/80 border-slate-200': slotState(slotNum).valve_state === 'locked_off',
                        'bg-slate-50/80 border-slate-200/90': slotState(slotNum).valve_state === 'standby',
                    }"
                >
                    <template x-if="slotState(slotNum).is_watering">
                        <div class="flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5 text-xs font-bold text-emerald-900">
                                    <span class="w-2 h-2 rounded-full bg-emerald-600 animate-pulse shrink-0"></span>
                                    <span>MENYIRAM (Simulasi)</span>
                                </div>
                                <div class="text-[11px] text-emerald-800 truncate mt-0.5">
                                    <span x-text="slotState(slotNum).active_session?.source === 'schedule'
                                        ? ('Jadwal: ' + (slotState(slotNum).active_session?.schedule_name || 'Otomatis'))
                                        : 'Manual Web · Menunggu ACK Kit'"></span>
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="text-[10px] font-semibold uppercase tracking-wider text-emerald-700">Sisa Timer</div>
                                <div class="text-base font-bold text-emerald-950 font-tabular" x-text="formatCountdown(slotNum)"></div>
                            </div>
                        </div>
                    </template>

                    <template x-if="slotState(slotNum).valve_state === 'locked_manual'">
                        <div class="text-xs text-amber-950">
                            <div class="font-bold">Kendali Web Terkunci (Saklar MANUAL)</div>
                            <p class="text-[11px] text-amber-800 mt-0.5">
                                Laci sedang dioperasikan langsung dari panel meja fisik.
                            </p>
                        </div>
                    </template>

                    <template x-if="slotState(slotNum).valve_state === 'locked_off'">
                        <div class="text-xs text-slate-700">
                            <div class="font-bold">Katup Dinonaktifkan (Saklar OFF)</div>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                Saklar meja posisi OFF. Jadwal &amp; kontrol web diblokir.
                            </p>
                        </div>
                    </template>

                    <template x-if="slotState(slotNum).valve_state === 'standby'">
                        <div class="flex items-center justify-between gap-2">
                            <div class="text-xs">
                                <div class="font-bold text-slate-800">Katup Standby (AUTO)</div>
                                <div class="text-[11px] text-slate-500 mt-0.5">
                                    <template x-if="slotState(slotNum).next_schedule">
                                        <span>
                                            Berikutnya:
                                            <strong class="text-slate-700 font-tabular" x-text="slotState(slotNum).next_schedule.next_run_label"></strong>
                                        </span>
                                    </template>
                                    <template x-if="!slotState(slotNum).next_schedule">
                                        <span>Tidak ada jadwal aktif terdekat</span>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Quick Action Bar per Laci -->
            @can('manage', \App\Models\IrrigationSchedule::class)
                <div class="px-4 sm:px-5 py-3 border-t border-slate-100 bg-slate-50/50 rounded-b-2xl">
                    <template x-if="slotState(slotNum).switch_mode !== 'auto'">
                        <div class="text-[11px] text-slate-500 py-1">
                            Putar saklar meja fisik ke posisi <strong>AUTO</strong> untuk menyiram via web.
                        </div>
                    </template>

                    <template x-if="slotState(slotNum).switch_mode === 'auto' && !slotState(slotNum).is_watering">
                        <div class="flex items-center gap-2">
                            <select
                                x-model.number="quickDurations[slotNum]"
                                aria-label="Durasi siram cepat"
                                class="px-2.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 font-tabular focus:ring-2 focus:ring-emerald-500/20 cursor-pointer"
                            >
                                <option value="15">15 dtk</option>
                                <option value="30">30 dtk</option>
                                <option value="60">1 mnt</option>
                                <option value="300">5 mnt</option>
                            </select>

                            <button
                                type="button"
                                @click="triggerQuickManual(slotNum, 'start')"
                                :disabled="submittingManual"
                                class="flex-1 px-3.5 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] disabled:opacity-50 text-white text-xs font-bold tracking-wide shadow-2xs transition-colors inline-flex items-center justify-center gap-1.5 cursor-pointer"
                            >
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polygon points="6 3 20 12 6 21 6 3"></polygon>
                                </svg>
                                <span>Siram Sekarang</span>
                            </button>
                        </div>
                    </template>

                    <template x-if="slotState(slotNum).switch_mode === 'auto' && slotState(slotNum).is_watering">
                        <button
                            type="button"
                            @click="triggerQuickManual(slotNum, 'stop')"
                            :disabled="submittingManual"
                            class="w-full px-3.5 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 disabled:opacity-50 text-white text-xs font-bold tracking-wide shadow-2xs transition-colors inline-flex items-center justify-center gap-1.5 cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect width="14" height="14" x="5" y="5" rx="2"></rect>
                            </svg>
                            <span>Hentikan Penyiraman</span>
                        </button>
                    </template>
                </div>
            @endcan
        </div>
    </template>
</div>
