{{--
    Bitanic Critical Action Deletion Modal with 5-Second Safety Countdown
    Used for high-impact entity deletions (Department, Classroom, Teacher, Student)
    Requires Alpine.js deleteModal state in parent or global scope.
--}}
<div
    x-show="deleteModal.open"
    x-cloak
    class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4 sm:p-6"
    role="dialog"
    aria-modal="true"
    aria-labelledby="delete-modal-title"
    @keydown.escape.window="deleteModal.close()"
    x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-transition:leave="transition ease-in duration-150"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0"
    style="display: none;"
>
    <div
        class="relative bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-200"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 scale-95"
        x-transition:enter-end="opacity-100 scale-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 scale-100"
        x-transition:leave-end="opacity-0 scale-95"
    >
        <!-- Tombol Tutup (X) -->
        <button
            type="button"
            @click="deleteModal.close()"
            class="absolute top-4 right-4 sm:top-5 sm:right-5 p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-slate-300"
            title="Tutup"
            aria-label="Tutup dialog konfirmasi"
        >
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <line x1="18" y1="6" x2="6" y2="18"></line>
                <line x1="6" y1="6" x2="18" y2="18"></line>
            </svg>
        </button>

        <!-- Header Konten: Ikon + Judul + Pesan Deskripsi -->
        <div class="flex items-start gap-4 pr-6 sm:pr-8">
            <div class="w-11 h-11 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0 border border-rose-100/80 shadow-2xs">
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 6h18"></path>
                    <path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"></path>
                    <path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"></path>
                    <line x1="10" y1="11" x2="10" y2="17"></line>
                    <line x1="14" y1="11" x2="14" y2="17"></line>
                </svg>
            </div>
            <div class="min-w-0 flex-1">
                <h3 id="delete-modal-title" class="font-bold text-slate-900 text-base leading-snug" x-text="deleteModal.title || 'Konfirmasi Penghapusan'"></h3>
                <p class="text-xs sm:text-[13px] text-slate-500 mt-1.5 leading-relaxed" x-text="deleteModal.itemDetails || ('Apakah Anda yakin ingin menghapus ' + (deleteModal.itemName || 'data ini') + '? Tindakan ini tidak dapat dibatalkan.')"></p>
            </div>
        </div>

        <!-- Baris Tombol Aksi -->
        <div class="mt-6 flex items-center justify-end gap-3 sm:gap-3.5">
            <button
                type="button"
                @click="deleteModal.close()"
                class="min-h-[42px] px-4.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 active:bg-slate-100 text-slate-700 text-xs sm:text-sm font-semibold transition-colors shadow-2xs focus:outline-none focus:ring-2 focus:ring-slate-300 cursor-pointer inline-flex items-center justify-center"
            >
                Batal
            </button>

            <form :action="deleteModal.actionUrl" method="POST" class="inline-flex m-0 p-0">
                @csrf
                @method('DELETE')

                <button
                    type="submit"
                    :disabled="deleteModal.countdown > 0"
                    :class="{
                        'bg-slate-100 text-slate-400 border border-slate-200 cursor-not-allowed': deleteModal.countdown > 0,
                        'bg-rose-600 hover:bg-rose-700 active:bg-rose-800 text-white shadow-2xs focus:ring-rose-500/40 cursor-pointer': deleteModal.countdown === 0
                    }"
                    class="min-h-[42px] px-5 py-2.5 rounded-xl text-xs sm:text-sm font-semibold transition-colors focus:outline-none focus:ring-2 inline-flex items-center justify-center gap-2"
                >
                    <!-- Danger icon inside button saat siap -->
                    <template x-if="deleteModal.countdown === 0">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M3 6h18"></path>
                            <path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"></path>
                            <path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"></path>
                            <line x1="10" y1="11" x2="10" y2="17"></line>
                            <line x1="14" y1="11" x2="14" y2="17"></line>
                        </svg>
                    </template>

                    <!-- Text Tombol dengan Countdown -->
                    <span x-text="deleteModal.countdown > 0 ? ('Hapus Data (' + deleteModal.countdown + 's)') : 'Ya, Hapus Data'"></span>
                </button>
            </form>
        </div>
    </div>
</div>
