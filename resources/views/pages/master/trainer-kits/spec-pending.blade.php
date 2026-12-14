<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Unit Belum Diregistrasi — Bitanic Trainer Kit</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-slate-100/80 text-slate-900 font-sans antialiased flex flex-col justify-center py-8 px-4 sm:px-6">
    @php
        $branding = app(\App\Services\System\PlatformBrandingService::class)->get();
    @endphp

    <main class="w-full max-w-md mx-auto">
        <article class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
            <header class="px-6 py-5 border-b border-slate-200 flex items-center justify-between gap-4 bg-white">
                <img
                    src="{{ $branding['logo_dark_url'] ?? asset('logo-dark.png') }}"
                    alt="Bitanic"
                    class="h-7 w-auto object-contain"
                >
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">
                    <i data-lucide="lock" class="w-3 h-3"></i>
                    <span>Akses Terkunci</span>
                </span>
            </header>

            <div class="px-6 py-8 text-center space-y-4">
                <div class="w-12 h-12 mx-auto rounded-2xl bg-amber-50 border border-amber-200 text-amber-700 flex items-center justify-center">
                    <i data-lucide="shield-alert" class="w-6 h-6"></i>
                </div>

                <div class="space-y-2">
                    <h1 class="text-lg font-bold text-slate-900 tracking-tight">
                        Unit Belum Diregistrasi di Pabrik
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                        QR Code ini belum diaktifkan melalui aplikasi <strong>Bitanic Scanner</strong> oleh petugas pabrik, sehingga lembar spesifikasi dan catatan hardware belum tersedia untuk browser atau pemindai umum.
                    </p>
                </div>

                <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5 text-left text-xs text-slate-600 space-y-1">
                    <div class="font-semibold text-slate-800">Langkah Aktivasi Label QR:</div>
                    <p class="leading-relaxed">
                        Petugas produksi wajib login sebagai Superuser dan memindai label QR fisik ini melalui aplikasi <strong>Bitanic Scanner (PWA)</strong> agar unit resmi masuk ke stok siap jual.
                    </p>
                </div>
            </div>

            <footer class="px-6 py-3.5 border-t border-slate-200 bg-slate-50/70 text-[11px] text-slate-500 flex items-center justify-between">
                <span>Bitanic Hardware Registry</span>
                <span class="font-mono font-medium text-slate-600">HTTP 403</span>
            </footer>
        </article>
    </main>
</body>
</html>
