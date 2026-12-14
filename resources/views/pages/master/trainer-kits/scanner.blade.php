<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0c3c26">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Bitanic QR">
    <link rel="manifest" href="/manifest-scanner.webmanifest">
    <link rel="apple-touch-icon" href="/images/icons/scanner-192.png">
    <title>Bitanic Scanner (PWA) — Pemindai QR Unit</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-slate-950 text-slate-900 font-sans antialiased">
    <div
        x-data="bitanicQrScanner({
            lookupUrl: @js(route('master.trainer-kits.scanner.lookup')),
            registerUrl: @js(route('master.trainer-kits.scanner.register')),
            csrfToken: @js(csrf_token()),
        })"
        x-init="init()"
        class="min-h-screen flex flex-col max-w-xl mx-auto bg-slate-950 relative"
    >
        {{-- Standard Floating Toast Notification --}}
        <div
            x-show="feedback.message"
            x-cloak
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 -translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 -translate-y-2"
            class="fixed top-4 left-4 right-4 sm:left-auto sm:right-6 sm:w-96 z-50 pointer-events-auto"
        >
            <div
                :class="{
                    'bg-emerald-950/95 border-emerald-500/40 text-emerald-50': feedback.type === 'success',
                    'bg-rose-950/95 border-rose-500/40 text-rose-50': feedback.type === 'error',
                    'bg-amber-950/95 border-amber-500/40 text-amber-50': feedback.type === 'warning',
                    'bg-slate-900/95 border-slate-700 text-slate-50': feedback.type === 'info'
                }"
                class="px-4 py-3 rounded-2xl border shadow-xl backdrop-blur-md flex items-start justify-between gap-3 text-xs"
            >
                <div class="flex items-start gap-2.5 min-w-0">
                    <span
                        :class="{
                            'bg-emerald-500/20 text-emerald-300': feedback.type === 'success',
                            'bg-rose-500/20 text-rose-300': feedback.type === 'error',
                            'bg-amber-500/20 text-amber-300': feedback.type === 'warning',
                            'bg-slate-700 text-slate-200': feedback.type === 'info'
                        }"
                        class="w-6 h-6 rounded-lg flex items-center justify-center shrink-0 mt-0.5"
                    >
                        <i data-lucide="bell" class="w-3.5 h-3.5"></i>
                    </span>
                    <div class="min-w-0">
                        <div class="font-bold leading-snug" x-text="feedback.title"></div>
                        <p class="mt-0.5 text-[11px] opacity-90 leading-relaxed" x-text="feedback.message"></p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="clearFeedback()"
                    class="p-1 rounded-lg opacity-70 hover:opacity-100 hover:bg-white/10 transition-colors cursor-pointer shrink-0"
                    aria-label="Tutup notifikasi"
                >
                    <i data-lucide="x" class="w-3.5 h-3.5"></i>
                </button>
            </div>
        </div>

        {{-- Clean Top Bar --}}
        <header class="sticky top-0 z-30 bg-[#0c3c26] text-white px-4 py-3 border-b border-white/10">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <a
                        href="{{ route('master.trainer-kits.index', ['tab' => 'pending_registration']) }}"
                        class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 text-white transition-colors shrink-0"
                        title="Kembali ke Inventaris Trainer Kit"
                    >
                        <i data-lucide="arrow-left" class="w-4 h-4"></i>
                    </a>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <h1 class="text-sm font-bold tracking-tight truncate">Bitanic Scanner</h1>
                            <span class="px-1.5 py-0.5 rounded bg-white/15 text-[10px] font-mono font-semibold uppercase tracking-wider">PWA</span>
                        </div>
                        <p class="text-[11px] text-emerald-100/75 truncate">
                            Scan QR Registrasi · {{ auth()->user()?->name ?? 'Superuser' }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button
                        type="button"
                        x-show="canInstall"
                        x-cloak
                        @click="installPwa()"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white text-[#0c3c26] hover:bg-emerald-50 text-xs font-bold shadow-xs transition-colors cursor-pointer"
                    >
                        <i data-lucide="download" class="w-3.5 h-3.5"></i>
                        <span>Install</span>
                    </button>
                    <span
                        x-show="isStandalone"
                        x-cloak
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-500/20 border border-emerald-300/30 text-[11px] font-semibold text-emerald-100"
                    >
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-300"></span>
                        App
                    </span>
                </div>
            </div>
        </header>

        {{-- Full-Height Clean Camera Viewport --}}
        <main class="flex-1 flex flex-col relative overflow-hidden bg-slate-950">
            <video
                x-ref="video"
                x-show="cameraActive"
                playsinline
                muted
                autoplay
                class="w-full h-full flex-1 object-cover"
            ></video>
            <canvas x-ref="canvas" class="hidden"></canvas>

            {{-- Subtle Viewfinder Frame when Camera Active --}}
            <div x-show="cameraActive" x-cloak class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center p-6">
                <div class="w-56 h-56 sm:w-64 sm:h-64 rounded-3xl relative shadow-[0_0_0_9999px_rgba(2,6,23,0.48)]">
                    <span class="absolute top-0 left-0 w-7 h-7 border-t-4 border-l-4 border-emerald-400 rounded-tl-2xl"></span>
                    <span class="absolute top-0 right-0 w-7 h-7 border-t-4 border-r-4 border-emerald-400 rounded-tr-2xl"></span>
                    <span class="absolute bottom-0 left-0 w-7 h-7 border-b-4 border-l-4 border-emerald-400 rounded-bl-2xl"></span>
                    <span class="absolute bottom-0 right-0 w-7 h-7 border-b-4 border-r-4 border-emerald-400 rounded-br-2xl"></span>
                </div>
                <span class="mt-5 px-3.5 py-1.5 rounded-full bg-slate-900/80 border border-white/10 backdrop-blur-sm text-[11px] font-medium text-emerald-100">
                    <span x-show="!loading">Arahkan kamera ke stiker QR Trainer Kit</span>
                    <span x-show="loading" x-cloak>Memeriksa kode QR...</span>
                </span>
            </div>

            {{-- Floating Bottom Controls over Camera --}}
            <div x-show="supportsLiveCamera" class="absolute bottom-5 inset-x-4 z-20 flex items-center justify-center gap-2.5">
                <label class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-slate-900/80 hover:bg-slate-900 border border-white/15 backdrop-blur-md text-xs font-semibold text-white cursor-pointer transition-colors shadow-lg">
                    <i data-lucide="image" class="w-3.5 h-3.5 text-emerald-300"></i>
                    <span>Dari Foto</span>
                    <input type="file" accept="image/*" capture="environment" class="sr-only" @change="scanImageFile($event)">
                </label>

                <button
                    type="button"
                    @click="cameraActive ? stopCamera() : startCamera()"
                    :class="cameraActive ? 'bg-slate-900/80 hover:bg-slate-900 border-white/15 text-slate-200' : 'bg-emerald-600 hover:bg-emerald-500 border-emerald-400/30 text-white'"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full border backdrop-blur-md text-xs font-semibold transition-colors cursor-pointer shadow-lg"
                >
                    <i :data-lucide="cameraActive ? 'camera-off' : 'camera'" class="w-3.5 h-3.5"></i>
                    <span x-text="cameraActive ? 'Jeda Kamera' : 'Aktifkan Kamera'"></span>
                </button>
            </div>

            {{-- Fallback / Permission / Non-HTTPS Wi-Fi State --}}
            <div x-show="!cameraActive" x-cloak class="absolute inset-0 z-10 flex items-center justify-center p-6 bg-slate-950">
                <div class="w-full max-w-sm rounded-2xl bg-slate-900/90 border border-slate-800 p-6 text-center space-y-4">
                    <div class="w-12 h-12 mx-auto rounded-2xl bg-slate-800 border border-slate-700 text-emerald-400 flex items-center justify-center">
                        <i data-lucide="qr-code" class="w-6 h-6"></i>
                    </div>

                    <template x-if="supportsLiveCamera">
                        <div class="space-y-3">
                            <div class="space-y-1">
                                <p class="text-sm font-semibold text-white" x-text="cameraError ? 'Kamera Belum Aktif' : 'Menyiapkan Kamera...'"></p>
                                <p class="text-xs text-slate-400 leading-relaxed" x-text="cameraError || 'Izinkan akses kamera pada browser Anda untuk langsung memindai QR Code.'"></p>
                            </div>
                            <button
                                type="button"
                                @click="startCamera()"
                                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition-colors cursor-pointer"
                            >
                                <i data-lucide="camera" class="w-4 h-4"></i>
                                <span>Coba Aktifkan Kamera</span>
                            </button>
                        </div>
                    </template>

                    <template x-if="!supportsLiveCamera">
                        <div class="space-y-3">
                            <div class="space-y-1">
                                <p class="text-sm font-semibold text-white">Mode Wi-Fi Lokal (HTTP)</p>
                                <p class="text-xs text-slate-400 leading-relaxed">
                                    Browser memblokir live camera di alamat HTTP non-localhost. Gunakan kamera HP di bawah untuk memotret stiker QR.
                                </p>
                            </div>
                            <label class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold transition-colors cursor-pointer">
                                <i data-lucide="camera" class="w-4 h-4"></i>
                                <span>Buka Kamera HP (Foto QR)</span>
                                <input type="file" accept="image/*" capture="environment" class="sr-only" @change="scanImageFile($event)">
                            </label>
                        </div>
                    </template>
                </div>
            </div>
        </main>

        {{-- Overlay Confirmation Popup Over Camera --}}
        <div
            x-show="scannedUnit"
            x-cloak
            x-transition.opacity.duration.150ms
            class="fixed inset-0 z-40 flex items-end sm:items-center justify-center p-4 bg-slate-950/65 backdrop-blur-xs"
            @keydown.escape.window="resetScan()"
        >
            <div
                @click.stop
                class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden"
            >
                <div class="px-5 py-4 border-b border-slate-100 flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-[11px] font-medium text-slate-500">Konfirmasi Unit Terpindai</div>
                        <h3 class="font-mono text-base font-bold text-slate-900 mt-0.5 truncate" x-text="scannedUnit?.serial_number"></h3>
                        <p class="text-xs text-slate-600 mt-0.5">
                            <span x-text="scannedUnit?.model_name"></span> · <span class="font-mono" x-text="scannedUnit?.hardware_revision || 'rev1.0'"></span>
                        </p>
                    </div>
                    <span
                        class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold border shrink-0"
                        :class="scannedUnit?.can_register ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-emerald-50 text-emerald-800 border-emerald-200'"
                        x-text="scannedUnit?.status_label"
                    ></span>
                </div>

                <div class="p-5 space-y-4">
                    <dl class="grid grid-cols-2 gap-3 text-xs bg-slate-50 border border-slate-100 rounded-xl p-3">
                        <div>
                            <dt class="text-[11px] text-slate-400">Batch Produksi</dt>
                            <dd class="font-mono font-semibold text-slate-800 mt-0.5" x-text="scannedUnit?.batch_number || '—'"></dd>
                        </div>
                        <div>
                            <dt class="text-[11px] text-slate-400">Status Kepemilikan</dt>
                            <dd class="font-medium text-slate-800 mt-0.5" x-text="scannedUnit?.school_name || 'Gudang Pabrik Pusat'"></dd>
                        </div>
                    </dl>

                    <template x-if="scannedUnit?.can_register">
                        <div class="space-y-3">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-700 mb-1">Catatan Verifikasi QC (Opsional)</label>
                                <input
                                    type="text"
                                    x-model="qcNotes"
                                    placeholder="Contoh: Stiker QR terpasang, unit lolos uji pabrik"
                                    class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                                >
                            </div>

                            <div class="flex items-center gap-2 pt-1">
                                <button
                                    type="button"
                                    @click="resetScan()"
                                    class="px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors cursor-pointer"
                                >
                                    Batal
                                </button>
                                <button
                                    type="button"
                                    @click="confirmRegister()"
                                    :disabled="loading"
                                    class="flex-1 inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-[#0c3c26] hover:bg-[#092d1c] disabled:opacity-50 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer"
                                >
                                    <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                                    <span x-text="loading ? 'Memproses...' : 'Konfirmasi & Registrasikan'"></span>
                                </button>
                            </div>
                        </div>
                    </template>

                    <template x-if="scannedUnit && !scannedUnit.can_register">
                        <div class="space-y-3">
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Unit ini sudah terdaftar di sistem (<strong x-text="scannedUnit.status_label"></strong>).
                            </p>
                            <div class="flex flex-wrap items-center gap-2">
                                <a
                                    :href="scannedUnit.spec_url"
                                    target="_blank"
                                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-[#0c3c26] text-white text-xs font-semibold hover:bg-[#092d1c] transition-colors"
                                >
                                    <span>Kartu Spec</span>
                                    <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                                </a>
                                <a
                                    :href="scannedUnit.show_url"
                                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-slate-200 bg-white text-slate-700 text-xs font-semibold hover:bg-slate-50 transition-colors"
                                >
                                    <span>Detail Unit</span>
                                </a>
                                <button
                                    type="button"
                                    @click="resetScan()"
                                    class="ml-auto px-3 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:text-slate-800 cursor-pointer"
                                >
                                    Scan Lagi
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    <script>
        if ('serviceWorker' in navigator && window.isSecureContext) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/sw-scanner.js', { scope: '/master/trainer-kits/' }).catch(() => {});
            });
        }

        function bitanicQrScanner(config) {
            return {
                lookupUrl: config.lookupUrl,
                registerUrl: config.registerUrl,
                csrfToken: config.csrfToken,

                qcNotes: '',
                scannedUnit: null,
                loading: false,
                cameraActive: false,
                cameraError: '',
                supportsLiveCamera: Boolean(window.isSecureContext && navigator.mediaDevices && navigator.mediaDevices.getUserMedia),
                stream: null,
                scanRafId: null,
                lastDecodedText: '',
                lastDecodedAt: 0,
                detector: null,

                deferredInstallPrompt: null,
                canInstall: false,
                isStandalone: window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true,

                feedback: { type: 'info', title: '', message: '' },
                feedbackTimer: null,

                init() {
                    window.addEventListener('beforeinstallprompt', (e) => {
                        e.preventDefault();
                        this.deferredInstallPrompt = e;
                        this.canInstall = true;
                    });

                    window.addEventListener('appinstalled', () => {
                        this.deferredInstallPrompt = null;
                        this.canInstall = false;
                        this.isStandalone = true;
                    });

                    if ('BarcodeDetector' in window) {
                        try {
                            this.detector = new window.BarcodeDetector({ formats: ['qr_code'] });
                        } catch {
                            this.detector = null;
                        }
                    }

                    window.addEventListener('beforeunload', () => this.stopCamera());

                    if (this.supportsLiveCamera) {
                        this.$nextTick(() => this.startCamera());
                    }
                },

                notify(type, title, message) {
                    if (this.feedbackTimer) {
                        clearTimeout(this.feedbackTimer);
                    }
                    this.feedback = { type, title, message };
                    this.feedbackTimer = setTimeout(() => {
                        this.feedback.message = '';
                    }, 4500);
                },

                clearFeedback() {
                    if (this.feedbackTimer) {
                        clearTimeout(this.feedbackTimer);
                    }
                    this.feedback.message = '';
                },

                async installPwa() {
                    if (!this.deferredInstallPrompt) return;
                    this.deferredInstallPrompt.prompt();
                    await this.deferredInstallPrompt.userChoice;
                    this.deferredInstallPrompt = null;
                    this.canInstall = false;
                },

                async startCamera() {
                    this.cameraError = '';
                    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                        this.supportsLiveCamera = false;
                        return;
                    }

                    try {
                        this.stream = await navigator.mediaDevices.getUserMedia({
                            video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
                            audio: false,
                        });
                        const video = this.$refs.video;
                        video.srcObject = this.stream;
                        await video.play();
                        this.cameraActive = true;
                        this.scheduleFrameScan();
                    } catch {
                        this.cameraError = 'Izin kamera ditolak atau kamera tidak tersedia. Gunakan tombol Dari Foto di bawah.';
                        this.stopCamera();
                        this.notify('error', 'Kamera Tidak Dapat Dibuka', 'Pastikan izin kamera diberikan pada browser Anda.');
                    }
                },

                stopCamera() {
                    if (this.scanRafId) {
                        cancelAnimationFrame(this.scanRafId);
                        this.scanRafId = null;
                    }
                    if (this.stream) {
                        this.stream.getTracks().forEach((t) => t.stop());
                        this.stream = null;
                    }
                    if (this.$refs.video) {
                        this.$refs.video.srcObject = null;
                    }
                    this.cameraActive = false;
                },

                scheduleFrameScan() {
                    if (!this.cameraActive) return;

                    const tick = async () => {
                        if (!this.cameraActive) return;
                        const video = this.$refs.video;
                        if (video && video.readyState >= 2 && !this.loading && !this.scannedUnit) {
                            const payload = await this.decodeVideoFrame(video);
                            if (payload) {
                                const now = Date.now();
                                if (payload !== this.lastDecodedText || now - this.lastDecodedAt > 3000) {
                                    this.lastDecodedText = payload;
                                    this.lastDecodedAt = now;
                                    await this.lookupPayload(payload);
                                }
                            }
                        }
                        if (this.cameraActive) {
                            this.scanRafId = requestAnimationFrame(() => setTimeout(tick, 180));
                        }
                    };

                    this.scanRafId = requestAnimationFrame(tick);
                },

                async decodeVideoFrame(video) {
                    if (this.detector) {
                        try {
                            const codes = await this.detector.detect(video);
                            if (codes && codes.length > 0 && codes[0].rawValue) {
                                return codes[0].rawValue;
                            }
                        } catch {
                            // Fallback to jsQR below
                        }
                    }

                    if (window.jsQR && video.videoWidth > 0 && video.videoHeight > 0) {
                        const canvas = this.$refs.canvas;
                        const ctx = canvas.getContext('2d', { willReadFrequently: true });
                        canvas.width = video.videoWidth;
                        canvas.height = video.videoHeight;
                        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                        const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
                        const decoded = window.jsQR(imageData.data, imageData.width, imageData.height, {
                            inversionAttempts: 'dontInvert',
                        });
                        if (decoded && decoded.data) {
                            return decoded.data;
                        }
                    }

                    return null;
                },

                async scanImageFile(event) {
                    const file = event.target?.files?.[0];
                    if (!file) return;

                    const img = new Image();
                    img.onload = async () => {
                        let found = null;
                        if (this.detector) {
                            try {
                                const codes = await this.detector.detect(img);
                                if (codes?.[0]?.rawValue) found = codes[0].rawValue;
                            } catch {}
                        }
                        if (!found && window.jsQR) {
                            const canvas = this.$refs.canvas;
                            const ctx = canvas.getContext('2d', { willReadFrequently: true });
                            canvas.width = img.width;
                            canvas.height = img.height;
                            ctx.drawImage(img, 0, 0);
                            const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
                            const decoded = window.jsQR(imageData.data, imageData.width, imageData.height);
                            if (decoded?.data) found = decoded.data;
                        }
                        URL.revokeObjectURL(img.src);
                        event.target.value = '';

                        if (found) {
                            await this.lookupPayload(found);
                        } else {
                            this.notify('warning', 'QR Tidak Terbaca', 'Pastikan stiker QR terlihat jelas, fokus, dan pencahayaan cukup.');
                        }
                    };
                    img.src = URL.createObjectURL(file);
                },

                async lookupPayload(payload) {
                    const value = String(payload || '').trim();
                    if (!value) return;

                    this.loading = true;
                    this.clearFeedback();

                    try {
                        const res = await fetch(this.lookupUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken,
                            },
                            body: JSON.stringify({ qr_payload: value }),
                        });
                        const data = await res.json();

                        if (!res.ok || !data.found) {
                            this.scannedUnit = null;
                            this.notify('error', 'Unit Tidak Ditemukan', data.message || 'Kode QR tidak cocok dengan nomor seri di inventaris pabrik.');
                            return;
                        }

                        this.scannedUnit = data.unit;
                        this.qcNotes = '';
                    } catch {
                        this.notify('error', 'Koneksi Gagal', 'Tidak dapat menghubungi server Bitanic. Periksa koneksi Wi-Fi / internet Anda.');
                    } finally {
                        this.loading = false;
                    }
                },

                async confirmRegister() {
                    if (!this.scannedUnit || !this.scannedUnit.can_register) return;

                    this.loading = true;

                    try {
                        const res = await fetch(this.registerUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken,
                            },
                            body: JSON.stringify({
                                qr_payload: this.scannedUnit.serial_number,
                                notes: this.qcNotes || null,
                            }),
                        });
                        const data = await res.json();

                        if (!res.ok || !data.ok) {
                            const errMsg = data?.errors?.qr_payload?.[0] || data?.message || 'Registrasi gagal diproses.';
                            this.notify('error', 'Registrasi Ditolak', errMsg);
                            return;
                        }

                        this.notify('success', 'Registrasi QR Berhasil', data.message);
                        this.resetScan();
                    } catch {
                        this.notify('error', 'Koneksi Gagal', 'Gagal mengirim konfirmasi registrasi ke server.');
                    } finally {
                        this.loading = false;
                    }
                },

                resetScan() {
                    this.scannedUnit = null;
                    this.qcNotes = '';
                    this.lastDecodedText = '';
                },
            };
        }
    </script>
</body>
</html>
