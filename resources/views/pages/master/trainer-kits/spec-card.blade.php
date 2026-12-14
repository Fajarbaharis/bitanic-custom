<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $inventory->serial_number }} — Lembar Spesifikasi Hardware Bitanic</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-slate-100/80 text-slate-900 font-sans antialiased flex flex-col justify-between py-6 px-4 sm:py-10 sm:px-6">
    @php
        $statusLabels = [
            'registered' => 'Stok Pabrik',
            'sold' => 'Terjual ke Sekolah',
            'assigned' => 'Terpasang di Sekolah',
            'activated' => 'Aktif Operasional',
            'maintenance' => 'Dalam Perawatan',
            'decommissioned' => 'Dipensiunkan',
        ];
        $statusDot = match ($inventory->status) {
            'activated' => 'bg-emerald-600',
            'maintenance' => 'bg-amber-500',
            'decommissioned' => 'bg-rose-600',
            default => 'bg-slate-400',
        };
        $branding = app(\App\Services\System\PlatformBrandingService::class)->get();
    @endphp

    <main class="w-full max-w-xl mx-auto my-auto">
        <article class="bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden">
            {{-- Masthead --}}
            <header class="px-6 py-5 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white">
                <img
                    src="{{ $branding['logo_dark_url'] ?? asset('logo-dark.png') }}"
                    alt="Bitanic"
                    class="h-8 w-auto object-contain self-start"
                >
                <div class="sm:text-right">
                    <div class="text-[11px] font-medium text-slate-500">Lembar Spesifikasi Hardware</div>
                    <div class="font-mono text-xs font-semibold text-slate-900 mt-0.5">{{ $inventory->serial_number }}</div>
                </div>
            </header>

            {{-- Primary Identity --}}
            <div class="px-6 py-5 border-b border-slate-200 bg-slate-50/60 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
                <div>
                    <h1 class="text-xl font-bold tracking-tight text-slate-900">
                        {{ $inventory->model_name }}
                    </h1>
                    <p class="text-xs text-slate-600 mt-1">
                        Revisi perangkat keras <span class="font-mono font-medium text-slate-800">{{ $inventory->hardware_revision ?? 'rev1.0' }}</span>
                        @if($inventory->school)
                            · Terdaftar atas nama <strong class="font-semibold text-slate-900">{{ $inventory->school->name }}</strong>
                        @endif
                    </p>
                </div>

                <div class="inline-flex items-center gap-2 text-xs font-semibold text-slate-800 shrink-0">
                    <span class="w-2 h-2 rounded-full {{ $statusDot }}" aria-hidden="true"></span>
                    <span>{{ $statusLabels[$inventory->status] ?? ucfirst($inventory->status) }}</span>
                </div>
            </div>

            {{-- Section 1: Identitas & Garansi --}}
            <div class="px-6 py-5 border-b border-slate-200">
                <h2 class="text-xs font-bold text-slate-900 mb-3">Status Registrasi &amp; Garansi</h2>
                <dl class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
                    <div>
                        <dt class="text-[11px] text-slate-500">Tanggal Registrasi</dt>
                        <dd class="font-tabular font-semibold text-slate-900 mt-1">
                            {{ $inventory->registered_at?->translatedFormat('d M Y') ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[11px] text-slate-500">Tanggal BAST</dt>
                        <dd class="font-tabular font-semibold text-slate-900 mt-1">
                            {{ $inventory->handover_date?->translatedFormat('d M Y') ?? '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[11px] text-slate-500">Garansi</dt>
                        <dd class="font-semibold text-slate-900 mt-1">
                            {{ $inventory->warranty_status_label }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-[11px] text-slate-500">Berlaku Hingga</dt>
                        <dd class="font-tabular font-semibold text-slate-900 mt-1">
                            {{ $inventory->warranty_expiration_date?->translatedFormat('d M Y') ?? '—' }}
                        </dd>
                    </div>
                </dl>
            </div>

            {{-- Section 2: Technical Datasheet Table --}}
            <div class="px-6 py-5 border-b border-slate-200">
                <h2 class="text-xs font-bold text-slate-900 mb-3">Spesifikasi Teknis Perangkat</h2>
                <div class="border border-slate-200 rounded-lg overflow-hidden">
                    <table class="w-full text-xs">
                        <tbody class="divide-y divide-slate-200">
                            <tr class="bg-white">
                                <th scope="row" class="py-2.5 px-3.5 text-left font-medium text-slate-500 w-2/5 bg-slate-50/70">Sensor Tanah</th>
                                <td class="py-2.5 px-3.5 text-slate-900 font-medium">7-in-1 (N, P, K, pH, EC, Suhu, Kelembapan)</td>
                            </tr>
                            <tr class="bg-white">
                                <th scope="row" class="py-2.5 px-3.5 text-left font-medium text-slate-500 bg-slate-50/70">Antarmuka Komunikasi</th>
                                <td class="py-2.5 px-3.5 text-slate-900 font-mono">Serial Modbus RS485</td>
                            </tr>
                            <tr class="bg-white">
                                <th scope="row" class="py-2.5 px-3.5 text-left font-medium text-slate-500 bg-slate-50/70">Aktuator</th>
                                <td class="py-2.5 px-3.5 text-slate-900 font-medium">4 Kanal Relai Irigasi &amp; Pompa</td>
                            </tr>
                            <tr class="bg-white">
                                <th scope="row" class="py-2.5 px-3.5 text-left font-medium text-slate-500 bg-slate-50/70">Institusi Pemilik</th>
                                <td class="py-2.5 px-3.5 text-slate-900 font-medium">{{ $inventory->school?->name ?? 'Stok Gudang Pusat' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Footer Action --}}
            <footer class="px-6 py-4 bg-slate-50 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <span class="text-[11px] text-slate-500">
                    {{ $branding['copyright'] ?? '© 2026 Bitanic — PT Makerindo' }}
                </span>
                <a
                    href="{{ route('master.trainer-kits.show', $inventory) }}"
                    class="inline-flex items-center justify-center px-4 py-2 rounded-lg bg-[#0c3c26] hover:bg-[#092d1c] text-white font-semibold text-xs transition-colors"
                >
                    Kelola di Platform Bitanic
                </a>
            </footer>
        </article>
    </main>
</body>
</html>
