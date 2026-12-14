{{--
    Bitanic Global Action Confirmation Modal
    Clean, elegant, anti-AI-slop design matching the Bitanic system standard.
    Triggered globally from any Blade view via:
    $dispatch('open-confirm-modal', {
        actionUrl: '...',
        method: 'DELETE' | 'POST' | 'PATCH' | 'PUT',
        theme: 'danger' | 'warning' | 'info',
        countdown: 5 | 0,
        title: '...',
        message: '...',
        confirmText: '...',
        cancelText: '...'
    })
--}}
<div
    x-data="{
        open: false,
        actionUrl: '',
        method: 'POST',
        theme: 'danger',
        countdown: 0,
        timer: null,
        title: 'Konfirmasi Tindakan',
        message: '',
        confirmText: 'Ya, Lanjutkan',
        cancelText: 'Batal',
        isSubmitting: false,

        openModal(detail) {
            this.actionUrl = detail.actionUrl || '';
            this.method = (detail.method || 'POST').toUpperCase();
            this.theme = detail.theme || 'danger';
            this.countdown = typeof detail.countdown !== 'undefined' ? detail.countdown : (this.theme === 'danger' ? 5 : 0);
            this.title = detail.title || 'Konfirmasi Tindakan';
            
            // Build intuitive, human message without slop
            if (detail.message) {
                this.message = detail.message;
            } else if (detail.itemName && detail.itemDetails) {
                this.message = 'Apakah Anda yakin ingin memproses ' + detail.itemName + '? ' + detail.itemDetails;
            } else if (detail.itemDetails) {
                this.message = detail.itemDetails;
            } else if (detail.itemName) {
                this.message = 'Apakah Anda yakin ingin memproses ' + detail.itemName + '? Tindakan ini akan disimpan ke sistem.';
            } else {
                this.message = 'Apakah Anda yakin ingin melanjutkan tindakan ini?';
            }

            this.confirmText = detail.confirmText || (this.theme === 'danger' ? 'Ya, Hapus' : 'Ya, Lanjutkan');
            this.cancelText = detail.cancelText || 'Batal';
            this.isSubmitting = false;
            this.open = true;

            if (this.timer) {
                clearInterval(this.timer);
                this.timer = null;
            }

            if (this.countdown > 0) {
                this.timer = setInterval(() => {
                    if (this.countdown > 0) {
                        this.countdown--;
                    } else {
                        clearInterval(this.timer);
                        this.timer = null;
                    }
                }, 1000);
            }
        },

        closeModal() {
            if (this.isSubmitting) return;
            this.open = false;
            if (this.timer) {
                clearInterval(this.timer);
                this.timer = null;
            }
        }
    }"
    @open-confirm-modal.window="openModal($event.detail)"
    @keydown.escape.window="closeModal()"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4 sm:p-6"
    role="dialog"
    aria-modal="true"
    aria-labelledby="confirm-modal-title"
    x-effect="if (open) { $nextTick(() => { $refs.cancelBtn?.focus(); if (window.createIcons && window.lucideIcons) window.createIcons({ icons: window.lucideIcons }); }); }"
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
            @click="closeModal()"
            :disabled="isSubmitting"
            class="absolute top-4 right-4 sm:top-5 sm:right-5 p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-slate-300 disabled:opacity-50"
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
            <!-- Ikon Tematik Bersih -->
            <div
                class="w-11 h-11 rounded-xl flex items-center justify-center shrink-0 border shadow-2xs"
                :class="{
                    'bg-rose-50 text-rose-600 border-rose-100/80': theme === 'danger',
                    'bg-amber-50 text-amber-600 border-amber-100/80': theme === 'warning',
                    'bg-emerald-50 text-emerald-700 border-emerald-100/80': theme === 'info'
                }"
            >
                <!-- Danger Icon -->
                <template x-if="theme === 'danger'">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 6h18"></path>
                        <path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"></path>
                        <path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"></path>
                        <line x1="10" y1="11" x2="10" y2="17"></line>
                        <line x1="14" y1="11" x2="14" y2="17"></line>
                    </svg>
                </template>
                <!-- Warning Icon -->
                <template x-if="theme === 'warning'">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                </template>
                <!-- Info Icon -->
                <template x-if="theme === 'info'">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="16" x2="12" y2="12"></line>
                        <line x1="12" y1="8" x2="12.01" y2="8"></line>
                    </svg>
                </template>
            </div>

            <!-- Teks Judul & Deskripsi -->
            <div class="min-w-0 flex-1">
                <h3 id="confirm-modal-title" class="font-bold text-slate-900 text-base leading-snug" x-text="title"></h3>
                <p class="text-xs sm:text-[13px] text-slate-500 mt-1.5 leading-relaxed" x-text="message"></p>
            </div>
        </div>

        <!-- Baris Tombol Aksi -->
        <div class="mt-6 flex items-center justify-end gap-3 sm:gap-3.5">
            <button
                type="button"
                x-ref="cancelBtn"
                @click="closeModal()"
                :disabled="isSubmitting"
                class="min-h-[42px] px-4.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 active:bg-slate-100 text-slate-700 text-xs sm:text-sm font-semibold transition-colors shadow-2xs focus:outline-none focus:ring-2 focus:ring-slate-300 cursor-pointer inline-flex items-center justify-center disabled:opacity-50"
                x-text="cancelText"
            >
                Batal
            </button>

            <form :action="actionUrl" method="POST" class="inline-flex m-0 p-0" @submit="isSubmitting = true">
                @csrf
                <input type="hidden" name="_method" :value="method">

                <button
                    type="submit"
                    :disabled="countdown > 0 || isSubmitting"
                    :class="{
                        'bg-slate-100 text-slate-400 border border-slate-200 cursor-not-allowed': countdown > 0 || isSubmitting,
                        'bg-rose-600 hover:bg-rose-700 active:bg-rose-800 text-white shadow-2xs focus:ring-rose-500/40 cursor-pointer': countdown === 0 && !isSubmitting && theme === 'danger',
                        'bg-amber-600 hover:bg-amber-700 active:bg-amber-800 text-white shadow-2xs focus:ring-amber-500/40 cursor-pointer': countdown === 0 && !isSubmitting && theme === 'warning',
                        'bg-[#0c3c26] hover:bg-[#082819] active:bg-[#051a10] text-white shadow-2xs focus:ring-emerald-500/40 cursor-pointer': countdown === 0 && !isSubmitting && theme === 'info'
                    }"
                    class="min-h-[42px] px-5 py-2.5 rounded-xl text-xs sm:text-sm font-semibold transition-colors focus:outline-none focus:ring-2 inline-flex items-center justify-center gap-2"
                >
                    <!-- Spinner saat submitting -->
                    <template x-if="isSubmitting">
                        <svg class="w-4 h-4 animate-spin text-current" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="12" y1="2" x2="12" y2="6"></line>
                            <line x1="12" y1="18" x2="12" y2="22"></line>
                            <line x1="4.93" y1="4.93" x2="7.76" y2="7.76"></line>
                            <line x1="16.24" y1="16.24" x2="19.07" y2="19.07"></line>
                            <line x1="2" y1="12" x2="6" y2="12"></line>
                            <line x1="18" y1="12" x2="22" y2="12"></line>
                            <line x1="4.93" y1="19.07" x2="7.76" y2="16.24"></line>
                            <line x1="16.24" y1="7.76" x2="19.07" y2="4.93"></line>
                        </svg>
                    </template>

                    <!-- Icon saat siap (countdown === 0 & !isSubmitting) -->
                    <template x-if="countdown === 0 && !isSubmitting">
                        <span class="inline-flex items-center">
                            <!-- Danger icon inside button -->
                            <template x-if="theme === 'danger'">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M3 6h18"></path>
                                    <path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"></path>
                                    <path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"></path>
                                    <line x1="10" y1="11" x2="10" y2="17"></line>
                                    <line x1="14" y1="11" x2="14" y2="17"></line>
                                </svg>
                            </template>
                            <!-- Warning/Info icon inside button -->
                            <template x-if="theme !== 'danger'">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="20 6 9 17 4 12"></polyline>
                                </svg>
                            </template>
                        </span>
                    </template>

                    <!-- Text Tombol dengan Countdown -->
                    <span x-text="isSubmitting ? 'Memproses...' : (countdown > 0 ? (confirmText + ' (' + countdown + 's)') : confirmText)"></span>
                </button>
            </form>
        </div>
    </div>
</div>
