@php
    $initialToasts = [];

    $flashMap = [
        'success' => 'success',
        'status'  => 'success',
        'info'    => 'info',
        'warning' => 'warning',
        'error'   => 'error',
    ];

    foreach ($flashMap as $sessionKey => $toastType) {
        $flashMessage = session($sessionKey);
        if (is_string($flashMessage) && trim($flashMessage) !== '') {
            $initialToasts[] = [
                'type'    => $toastType,
                'message' => $flashMessage,
            ];
        }
    }
@endphp

<div
    x-data="bitanicToastManager(@js($initialToasts))"
    @notify.window="add($event.detail)"
    class="fixed top-5 left-1/2 -translate-x-1/2 z-50 pointer-events-none w-full max-w-md px-4 flex flex-col items-center gap-2.5"
    aria-live="polite"
    aria-atomic="true"
>
    <template x-for="toast in toasts" :key="toast.id">
        <div
            x-show="toast.visible"
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="opacity-0 -translate-y-4 scale-95"
            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="opacity-100 translate-y-0 scale-100"
            x-transition:leave-end="opacity-0 -translate-y-2 scale-95"
            @mouseenter="toast.paused = true"
            @mouseleave="toast.paused = false"
            :class="styles[toast.type]?.card ?? styles.info.card"
            class="pointer-events-auto w-full bg-white border rounded-2xl shadow-xl p-3.5 flex items-center justify-between gap-3 text-xs text-slate-800 ring-1 ring-black/5"
            role="alert"
        >
            <div class="flex items-center gap-2.5 min-w-0">
                <div
                    :class="styles[toast.type]?.badge ?? styles.info.badge"
                    class="w-7 h-7 rounded-xl flex items-center justify-center shrink-0"
                >
                    <template x-if="toast.type === 'success'">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"></circle>
                            <path d="m9 12 2 2 4-4"></path>
                        </svg>
                    </template>
                    <template x-if="toast.type === 'warning'">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"></path>
                            <path d="M12 9v4"></path>
                            <path d="M12 17h.01"></path>
                        </svg>
                    </template>
                    <template x-if="toast.type === 'error'">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polygon points="7.86 2 16.14 2 22 7.86 22 16.14 16.14 22 7.86 22 2 16.14 2 7.86 7.86 2"></polygon>
                            <line x1="12" x2="12" y1="8" y2="12"></line>
                            <line x1="12" x2="12.01" y1="16" y2="16"></line>
                        </svg>
                    </template>
                    <template x-if="toast.type === 'info'">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"></circle>
                            <path d="M12 16v-4"></path>
                            <path d="M12 8h.01"></path>
                        </svg>
                    </template>
                </div>
                <span class="font-semibold text-slate-800 leading-snug break-words" x-text="toast.message"></span>
            </div>

            <button
                type="button"
                @click="dismiss(toast.id)"
                class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors shrink-0 cursor-pointer"
                aria-label="Tutup notifikasi"
            >
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M18 6 6 18"></path>
                    <path d="m6 6 12 12"></path>
                </svg>
            </button>
        </div>
    </template>
</div>

<script>
    window.notify = function (type, message, duration = null) {
        window.dispatchEvent(new CustomEvent('notify', {
            detail: { type, message, duration }
        }));
    };

    window.notifyAfterReload = function (type, message) {
        try {
            sessionStorage.setItem('bitanic_pending_toast', JSON.stringify({ type, message }));
        } catch (e) {}
    };

    document.addEventListener('alpine:init', () => {
        Alpine.data('bitanicToastManager', (initialToasts = []) => ({
            toasts: [],
            nextId: 1,
            ticker: null,
            styles: {
                success: {
                    card: 'border-emerald-200',
                    badge: 'bg-emerald-50 text-emerald-600',
                },
                info: {
                    card: 'border-sky-200',
                    badge: 'bg-sky-50 text-sky-600',
                },
                warning: {
                    card: 'border-amber-200',
                    badge: 'bg-amber-50 text-amber-600',
                },
                error: {
                    card: 'border-rose-200',
                    badge: 'bg-rose-50 text-rose-600',
                },
            },

            init() {
                if (Array.isArray(initialToasts)) {
                    initialToasts.forEach((item) => this.add(item));
                }

                try {
                    const pending = sessionStorage.getItem('bitanic_pending_toast');
                    if (pending) {
                        sessionStorage.removeItem('bitanic_pending_toast');
                        const parsed = JSON.parse(pending);
                        if (parsed && parsed.message) {
                            this.add(parsed);
                        }
                    }
                } catch (e) {}

                this.ticker = setInterval(() => {
                    this.toasts.forEach((toast) => {
                        if (!toast.visible || toast.paused) return;
                        toast.remaining -= 100;
                        if (toast.remaining <= 0) {
                            this.dismiss(toast.id);
                        }
                    });
                }, 100);
            },

            add(detail) {
                if (!detail || !detail.message) return;

                const allowedTypes = ['success', 'info', 'warning', 'error'];
                const type = allowedTypes.includes(detail.type) ? detail.type : 'info';
                const defaultDuration = (type === 'warning' || type === 'error') ? 6000 : 4500;
                const duration = Number(detail.duration) > 0 ? Number(detail.duration) : defaultDuration;

                const id = this.nextId++;
                this.toasts.push({
                    id,
                    type,
                    message: String(detail.message),
                    remaining: duration,
                    paused: false,
                    visible: true,
                });

                if (this.toasts.length > 5) {
                    const oldest = this.toasts.find((t) => t.visible);
                    if (oldest) this.dismiss(oldest.id);
                }
            },

            dismiss(id) {
                const target = this.toasts.find((t) => t.id === id);
                if (!target) return;
                target.visible = false;
                setTimeout(() => {
                    this.toasts = this.toasts.filter((t) => t.id !== id);
                }, 250);
            },
        }));
    });
</script>
