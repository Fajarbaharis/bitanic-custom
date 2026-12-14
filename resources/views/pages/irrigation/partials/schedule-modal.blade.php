{{-- Modal Tambah & Edit Jadwal Penyiraman Otomatis --}}
<div
    x-show="scheduleModalOpen"
    x-cloak
    class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4 sm:p-6"
    role="dialog"
    aria-modal="true"
    aria-labelledby="schedule-modal-title"
    @keydown.escape.window="scheduleModalOpen = false"
    style="display: none;"
>
    <div
        class="relative bg-white rounded-2xl max-w-2xl w-full shadow-xl border border-slate-200 overflow-hidden"
    >
        <!-- Header Modal -->
        <div class="px-5 py-4 border-b border-slate-200/80 bg-slate-50/70 flex items-center justify-between gap-3">
            <div>
                <h3
                    id="schedule-modal-title"
                    class="text-sm font-bold text-slate-900"
                    x-text="scheduleForm.id ? 'Edit Jadwal Penyiraman' : 'Buat Jadwal Penyiraman Otomatis'"
                ></h3>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Unit {{ $activeDevice->code }} · Zona waktu eksekusi: Asia/Jakarta (WIB)
                </p>
            </div>
            <button
                type="button"
                @click="scheduleModalOpen = false"
                class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 cursor-pointer"
                aria-label="Tutup modal jadwal"
            >
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
            </button>
        </div>

        <!-- Body Form -->
        <form @submit.prevent="submitScheduleForm()" class="p-5 space-y-4">
            <!-- Error Validation Alert Inside Modal -->
            <template x-if="scheduleFormError">
                <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-800 font-medium" x-text="scheduleFormError"></div>
            </template>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="space-y-1">
                    <label class="block text-xs font-semibold text-slate-700">Nama Jadwal *</label>
                    <input
                        type="text"
                        x-model="scheduleForm.name"
                        required
                        maxlength="120"
                        placeholder="Contoh: Siram Pagi &amp; Sore Cabai"
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs text-slate-900 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                    >
                </div>

                <div class="space-y-1">
                    <label class="block text-xs font-semibold text-slate-700">Durasi Siram (Detik) *</label>
                    <div class="flex items-center gap-2">
                        <input
                            type="number"
                            x-model.number="scheduleForm.duration_seconds"
                            min="3"
                            max="3600"
                            required
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs text-slate-900 font-tabular focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                        >
                        <div class="flex items-center gap-1 shrink-0">
                            @foreach([15, 30, 60] as $preset)
                                <button
                                    type="button"
                                    @click="scheduleForm.duration_seconds = {{ $preset }}"
                                    class="px-2 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-[10px] font-bold font-tabular text-slate-700 cursor-pointer"
                                >
                                    {{ $preset }}s
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <!-- Target Laci: Multi-select saat Buat Baru, Single-select saat Edit -->
            <div class="space-y-1.5">
                <label class="block text-xs font-semibold text-slate-700">
                    Target Laci Trainer Kit *
                </label>
                <template x-if="!scheduleForm.id">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                        <template x-for="slotNum in [1, 2, 3]" :key="'modal-slot-' + slotNum">
                            <button
                                type="button"
                                @click="toggleScheduleFormSlot(slotNum)"
                                :class="scheduleForm.media_slots.includes(slotNum)
                                    ? 'bg-[#0c3c26] text-white border-[#0c3c26]'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                                class="px-3 py-2 rounded-xl border text-left text-xs transition-colors flex items-center justify-between gap-2 cursor-pointer"
                            >
                                <div class="min-w-0">
                                    <div class="font-bold">Media <span x-text="slotNum"></span></div>
                                    <div class="text-[10px] opacity-80 truncate" x-text="slotState(slotNum).media ? slotState(slotNum).media.name : slotState(slotNum).position_label"></div>
                                </div>
                                <span x-show="scheduleForm.media_slots.includes(slotNum)" class="text-[10px] font-bold">✓</span>
                            </button>
                        </template>
                    </div>
                </template>
                <template x-if="scheduleForm.id">
                    <select
                        x-model.number="scheduleForm.media_slot"
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs text-slate-900 cursor-pointer"
                    >
                        <template x-for="slotNum in [1, 2, 3]" :key="'edit-slot-' + slotNum">
                            <option :value="slotNum" x-text="'Media ' + slotNum + (slotState(slotNum).media ? ' — ' + slotState(slotNum).media.name : '')"></option>
                        </template>
                    </select>
                </template>
            </div>

            <!-- Pola Jadwal -->
            <div class="space-y-1.5">
                <label class="block text-xs font-semibold text-slate-700">Pola Penjadwalan *</label>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <button
                        type="button"
                        @click="scheduleForm.schedule_type = 'daily_fixed'"
                        :class="scheduleForm.schedule_type === 'daily_fixed' ? 'border-[#0c3c26] bg-emerald-50/70 text-[#0c3c26]' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'"
                        class="p-2.5 rounded-xl border text-left transition-colors cursor-pointer"
                    >
                        <div class="text-xs font-bold">Harian Paten</div>
                        <div class="text-[10px] opacity-80">Jam tetap setiap hari</div>
                    </button>
                    <button
                        type="button"
                        @click="scheduleForm.schedule_type = 'interval'"
                        :class="scheduleForm.schedule_type === 'interval' ? 'border-[#0c3c26] bg-emerald-50/70 text-[#0c3c26]' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'"
                        class="p-2.5 rounded-xl border text-left transition-colors cursor-pointer"
                    >
                        <div class="text-xs font-bold">Interval Berulang</div>
                        <div class="text-[10px] opacity-80">Setiap N jam sekali</div>
                    </button>
                    <button
                        type="button"
                        @click="scheduleForm.schedule_type = 'one_time'"
                        :class="scheduleForm.schedule_type === 'one_time' ? 'border-[#0c3c26] bg-emerald-50/70 text-[#0c3c26]' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'"
                        class="p-2.5 rounded-xl border text-left transition-colors cursor-pointer"
                    >
                        <div class="text-xs font-bold">Sekali Saja</div>
                        <div class="text-[10px] opacity-80">Tanggal &amp; jam khusus</div>
                    </button>
                </div>
            </div>

            <!-- Parameter Pola 1: One Time -->
            <div x-show="scheduleForm.schedule_type === 'one_time'" class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-1.5">
                <label class="block text-xs font-semibold text-slate-700">Tanggal &amp; Jam Eksekusi (WIB) *</label>
                <input
                    type="text"
                    data-datetimepicker
                    x-model="scheduleForm.run_at"
                    placeholder="DD/MM/YYYY JJ:MM"
                    :required="scheduleForm.schedule_type === 'one_time'"
                    class="w-full sm:w-72 px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs text-slate-900 font-tabular"
                >
            </div>

            <!-- Parameter Pola 2: Interval -->
            <div x-show="scheduleForm.schedule_type === 'interval'" class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="block text-xs font-semibold text-slate-700">Setiap Berapa Jam Sekali? *</label>
                    <input
                        type="number"
                        x-model.number="scheduleForm.interval_hours"
                        min="1"
                        max="168"
                        :required="scheduleForm.schedule_type === 'interval'"
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs text-slate-900 font-tabular"
                    >
                </div>
                <div class="space-y-1">
                    <label class="block text-xs font-semibold text-slate-700">Jam Patokan Awal (WIB)</label>
                    <input
                        type="text"
                        data-timepicker
                        x-model="scheduleForm.anchor_time"
                        placeholder="JJ:MM"
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white text-xs text-slate-900 font-tabular"
                    >
                </div>
            </div>

            <!-- Parameter Pola 3: Daily Fixed -->
            <div x-show="scheduleForm.schedule_type === 'daily_fixed'" class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-2.5">
                <label class="block text-xs font-semibold text-slate-700">Daftar Jam Tetap Harian (WIB, maks 8 jam):</label>
                <div class="flex flex-wrap items-center gap-2">
                    <template x-for="(t, idx) in scheduleForm.daily_times" :key="t + '-' + idx">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-bold font-tabular">
                            <span x-text="t"></span>
                            <button
                                type="button"
                                @click="removeFormDailyTime(idx)"
                                class="text-slate-400 hover:text-rose-600 cursor-pointer"
                                aria-label="Hapus jam"
                            >&times;</button>
                        </span>
                    </template>

                    <div class="flex items-center gap-1.5">
                        <input
                            type="text"
                            data-timepicker
                            x-model="newDailyTimeInput"
                            placeholder="JJ:MM"
                            class="w-24 px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-xs text-slate-800 font-tabular"
                        >
                        <button
                            type="button"
                            @click="addFormDailyTime()"
                            class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-[11px] font-semibold text-slate-700 cursor-pointer"
                        >
                            + Tambah Jam
                        </button>
                    </div>
                </div>
            </div>

            <!-- Live Ringkasan -->
            <div class="px-3.5 py-2.5 rounded-xl bg-emerald-50/60 border border-emerald-200/80 text-[11px] text-emerald-950">
                <span class="font-bold">Ringkasan:</span>
                <span x-text="schedulePreviewText()"></span>
            </div>

            <!-- Footer Buttons -->
            <div class="pt-2 flex items-center justify-end gap-2.5 border-t border-slate-100">
                <button
                    type="button"
                    @click="scheduleModalOpen = false"
                    class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer"
                >
                    Batal
                </button>
                <button
                    type="submit"
                    :disabled="submittingSchedule"
                    class="px-5 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] disabled:opacity-50 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer"
                >
                    <span x-text="submittingSchedule ? 'Menyimpan...' : (scheduleForm.id ? 'Simpan Perubahan' : 'Simpan Jadwal')"></span>
                </button>
            </div>
        </form>
    </div>
</div>
