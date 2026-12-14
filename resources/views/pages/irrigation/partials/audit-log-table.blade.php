{{-- Audit Trail / Log Eksekusi Penyiraman (Di dalam Tab Workspace) --}}
<div class="space-y-4">
    <!-- Filter Bar & Indikator Auto-Sync -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <form method="GET" action="{{ route('irrigation.index') }}" class="flex flex-wrap items-center gap-2">
            @if($isSuperuser && $selectedSchoolId)
                <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
            @endif
            <input type="hidden" name="device_id" value="{{ $activeDevice->id }}">
            <input type="hidden" name="mode" value="logs">

            <select
                name="slot"
                onchange="this.form.requestSubmit()"
                aria-label="Filter laci"
                class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-medium text-slate-700 cursor-pointer"
            >
                <option value="all" {{ ($filters['slot'] ?? 'all') === 'all' ? 'selected' : '' }}>Semua Laci</option>
                <option value="1" {{ ($filters['slot'] ?? 'all') === '1' ? 'selected' : '' }}>Media 1</option>
                <option value="2" {{ ($filters['slot'] ?? 'all') === '2' ? 'selected' : '' }}>Media 2</option>
                <option value="3" {{ ($filters['slot'] ?? 'all') === '3' ? 'selected' : '' }}>Media 3</option>
            </select>

            <select
                name="trigger"
                onchange="this.form.requestSubmit()"
                aria-label="Filter pemicu"
                class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-medium text-slate-700 cursor-pointer"
            >
                <option value="all" {{ ($filters['trigger'] ?? 'all') === 'all' ? 'selected' : '' }}>Semua Pemicu</option>
                <option value="manual_web" {{ ($filters['trigger'] ?? 'all') === 'manual_web' ? 'selected' : '' }}>Manual Web</option>
                <option value="schedule" {{ ($filters['trigger'] ?? 'all') === 'schedule' ? 'selected' : '' }}>Jadwal Otomatis</option>
            </select>

            <select
                name="log_status"
                onchange="this.form.requestSubmit()"
                aria-label="Filter status log"
                class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-medium text-slate-700 cursor-pointer"
            >
                <option value="all" {{ ($filters['log_status'] ?? 'all') === 'all' ? 'selected' : '' }}>Semua Status</option>
                <option value="simulated" {{ ($filters['log_status'] ?? 'all') === 'simulated' ? 'selected' : '' }}>Simulasi</option>
                <option value="blocked_manual" {{ ($filters['log_status'] ?? 'all') === 'blocked_manual' ? 'selected' : '' }}>Ditolak / Dilewati</option>
                <option value="ack_confirmed" {{ ($filters['log_status'] ?? 'all') === 'ack_confirmed' ? 'selected' : '' }}>ACK Terkonfirmasi</option>
            </select>

            @if(($filters['slot'] ?? 'all') !== 'all' || ($filters['trigger'] ?? 'all') !== 'all' || ($filters['log_status'] ?? 'all') !== 'all')
                <a
                    href="{{ route('irrigation.index', array_filter(['device_id' => $activeDevice->id, 'school_id' => $isSuperuser ? $selectedSchoolId : null, 'mode' => 'logs'])) }}"
                    class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-[11px] font-semibold text-slate-600"
                >
                    Reset Filter
                </a>
            @endif
        </form>

        <div class="flex items-center gap-2 text-[11px] text-slate-500">
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 border border-slate-200 font-semibold text-slate-600 font-tabular">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                <span>Auto-sync <span x-text="isAnySlotWatering() ? '5s' : '15s'"></span></span>
            </span>
        </div>
    </div>

    <!-- Empty State -->
    <template x-if="displayLogs().length === 0">
        <div class="py-12 px-6 text-center border border-dashed border-slate-200 rounded-xl bg-slate-50/50 space-y-1.5">
            <div class="text-xs font-semibold text-slate-700">Belum ada riwayat penyiraman tercatat</div>
            <p class="text-[11px] text-slate-500">
                Aktivitas manual web, auto-cutoff, jadwal otomatis, maupun pemblokiran saklar meja akan muncul di sini.
            </p>
        </div>
    </template>

    <!-- Tabel Audit Trail -->
    <template x-if="displayLogs().length > 0">
        <div class="overflow-x-auto border border-slate-200/80 rounded-xl">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/90 border-b border-slate-200/80 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                        <th class="px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">Laci</th>
                        <th class="px-4 py-3">Aktivitas &amp; Sumber</th>
                        <th class="px-4 py-3">Durasi</th>
                        <th class="px-4 py-3">Status Hardware</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    <template x-for="log in displayLogs()" :key="log.id">
                        <tr class="hover:bg-slate-50/70 align-top">
                            <!-- Waktu Terpisah (Jam bold + Tanggal muted) -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="font-bold text-slate-800 font-tabular" x-text="log.time_label || log.started_at_label"></div>
                                <div class="text-[10px] text-slate-400 font-tabular" x-text="log.date_label"></div>
                            </td>

                            <!-- Laci -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded bg-sky-50 text-sky-800 border border-sky-200 text-[10px] font-bold">
                                    Media <span x-text="log.media_slot"></span>
                                </span>
                            </td>

                            <!-- Aktivitas & Sumber -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="flex items-center gap-1.5">
                                    <span
                                        class="px-2 py-0.5 rounded text-[10px] font-bold uppercase border"
                                        :class="{
                                            'bg-emerald-50 text-emerald-800 border-emerald-200': log.action === 'start',
                                            'bg-slate-100 text-slate-700 border-slate-200': log.action === 'stop',
                                            'bg-rose-50 text-rose-800 border-rose-200': log.action === 'blocked',
                                        }"
                                        x-text="logActionLabel(log.action)"
                                    ></span>
                                    <span class="font-semibold text-slate-800" x-text="log.trigger_source === 'schedule' ? 'Jadwal' : 'Manual Web'"></span>
                                </div>
                                <template x-if="log.actor_label">
                                    <div class="text-[10px] text-slate-500 mt-1" x-text="(log.trigger_source === 'schedule' ? 'Jadwal: ' : 'Oleh: ') + log.actor_label"></div>
                                </template>
                            </td>

                            <!-- Durasi / Berjalan -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <template x-if="log.is_running">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-bold">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                        <span>Berjalan</span>
                                    </span>
                                </template>
                                <template x-if="!log.is_running">
                                    <span class="font-tabular font-semibold text-slate-700" x-text="log.duration_seconds ? (log.duration_seconds + ' detik') : '—'"></span>
                                </template>
                            </td>

                            <!-- Status Hardware -->
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span
                                    class="px-2.5 py-0.5 rounded-full border text-[10px] font-semibold"
                                    :class="{
                                        'bg-emerald-50 text-emerald-800 border-emerald-200': log.status === 'ack_confirmed' || log.status === 'completed',
                                        'bg-rose-50 text-rose-800 border-rose-200': log.status === 'blocked_manual',
                                        'bg-indigo-50 text-indigo-800 border-indigo-200': log.status !== 'ack_confirmed' && log.status !== 'completed' && log.status !== 'blocked_manual',
                                    }"
                                    x-text="logStatusLabel(log.status)"
                                ></span>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </template>

    @if(method_exists($logs, 'hasPages') && $logs->hasPages())
        <div class="pt-2 border-t border-slate-100">
            {{ $logs->links() }}
        </div>
    @endif
</div>
