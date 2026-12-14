<!DOCTYPE html>
<html lang="id" class="h-full antialiased bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kontrol &amp; Pengaturan Kiosk {{ $device->code }} — Bitanic</title>
    <link rel="icon" type="image/png" href="{{ asset('logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 font-sans selection:bg-emerald-100 selection:text-emerald-900">
    <div
        class="max-w-[1400px] mx-auto px-4 sm:px-6 py-4 sm:py-6 space-y-5"
        x-data="kioskDrawerManager({
            isUnlocked: @js($isUnlocked),
            pinConfigured: @js($pinConfigured),
            hasPinError: @js($errors->has('pin')),
        })"
        x-init="init()"
    >
        {{-- Touch-Friendly Header --}}
        <header class="rounded-2xl bg-white border border-slate-200 shadow-2xs px-4 sm:px-5 py-3.5 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <a
                    href="{{ route('display.kiosk', ['device' => $device->code, 'token' => $kioskToken]) }}"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold transition-colors min-h-[44px]"
                >
                    <span>&larr; Kembali ke Monitor</span>
                </a>
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="px-2 py-0.5 rounded-md bg-[#0c3c26] text-white font-mono text-xs font-bold">{{ $device->code }}</span>
                        <h1 class="text-sm sm:text-base font-bold text-slate-900 truncate">Kontrol &amp; Pengaturan Kiosk</h1>
                    </div>
                    <p class="text-[11px] text-slate-500 truncate">{{ $device->school?->name ?? 'Laboratorium ATPH 4.0' }} · {{ $device->name }}</p>
                </div>
            </div>

            <div class="flex items-center gap-2.5 shrink-0">
                @if(! $pinConfigured)
                    <span class="px-3 py-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-semibold">
                        PIN Kiosk belum diatur di Pengaturan Sekolah
                    </span>
                @elseif($isUnlocked)
                    <span class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        Aktif Hari Ini (s.d. {{ $unlockedUntilLabel ?? '23:59 WIB' }})
                    </span>
                    <form method="POST" action="{{ route('display.kiosk.drawers.lock', ['device' => $device->code, 'token' => $kioskToken]) }}">
                        @csrf
                        <button
                            type="submit"
                            class="px-4 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold cursor-pointer min-h-[44px]"
                        >
                            Kunci Sekarang
                        </button>
                    </form>
                @else
                    <button
                        type="button"
                        @click="openPinModal()"
                        class="px-4 py-2.5 rounded-xl bg-[#0c3c26] hover:bg-[#092e1d] text-white text-xs font-bold cursor-pointer min-h-[44px]"
                    >
                        Buka Akses Laci (PIN)
                    </button>
                @endif
            </div>
        </header>

        {{-- 3-Tab Navigation --}}
        <nav class="flex flex-wrap items-center gap-2 border-b border-slate-200 pb-3" aria-label="Menu Kontrol Kiosk">
            <button
                type="button"
                @click="activeSection = 'drawers'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold transition-colors cursor-pointer min-h-[44px]"
                :class="activeSection === 'drawers' ? 'bg-[#0c3c26] text-white shadow-2xs' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-100'"
            >
                Kelola Laci &amp; Media
            </button>
            <button
                type="button"
                @click="activeSection = 'profile'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold transition-colors cursor-pointer min-h-[44px]"
                :class="activeSection === 'profile' ? 'bg-[#0c3c26] text-white shadow-2xs' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-100'"
            >
                Profil Perangkat
            </button>
            <button
                type="button"
                @click="activeSection = 'settings'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold transition-colors cursor-pointer min-h-[44px]"
                :class="activeSection === 'settings' ? 'bg-[#0c3c26] text-white shadow-2xs' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-100'"
            >
                Pengaturan Layar
            </button>
        </nav>

        {{-- Feedback Banners --}}
        @if(session('success'))
            <div class="rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-semibold text-emerald-900">
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs font-semibold text-rose-900">
                {{ session('error') }}
            </div>
        @endif
        @if($errors->any())
            <div class="rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs font-semibold text-rose-900 space-y-1">
                @foreach($errors->all() as $err)
                    <div>{{ $err }}</div>
                @endforeach
            </div>
        @endif

        @if(! $pinConfigured)
            <div class="rounded-2xl bg-amber-50/70 border border-amber-200 p-5 text-xs text-amber-950 space-y-1">
                <div class="font-bold text-sm">Mode Terkunci — PIN Kiosk Belum Dikonfigurasi</div>
                <p class="leading-relaxed">
                    Untuk menjaga keamanan data praktikum, Admin Sekolah atau Superuser harus menyetel <strong>PIN Kiosk (4–6 digit)</strong> di halaman <strong>Pengaturan Sekolah (/settings)</strong> terlebih dahulu sebelum laci dapat diubah dari layar sentuh.
                </p>
            </div>
        @endif

        {{-- TAB 1: KELOLA LACI & MEDIA --}}
        <section x-show="activeSection === 'drawers'" class="grid grid-cols-1 lg:grid-cols-3 gap-5" aria-label="Daftar Laci Trainer Kit">
            @foreach($slots as $slotInfo)
                @php
                    $slotNum = $slotInfo['slot'];
                    $media = $slotInfo['media'];
                    $isProbed = $slotInfo['is_sensor_probed'];
                    $growth = $slotInfo['growth'];
                @endphp
                <div class="rounded-2xl border p-5 flex flex-col justify-between gap-5 shadow-2xs {{ $isProbed ? 'bg-emerald-50/50 border-emerald-300' : 'bg-white border-slate-200' }}">
                    <div class="space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="px-2.5 py-1 rounded-lg bg-slate-900 text-white font-mono text-xs font-bold">
                                Laci {{ $slotNum }}
                            </span>
                            @if($isProbed)
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-[#0c3c26] text-white text-[11px] font-bold">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-300"></span>
                                    Probe Sensor Aktif
                                </span>
                            @else
                                <span class="text-[11px] font-semibold text-slate-400">Siaga</span>
                            @endif
                        </div>

                        @if($media)
                            <div class="space-y-1.5">
                                <h2 class="text-lg font-bold text-slate-900 leading-snug">
                                    {{ $media->primary_plant_name ?? 'Uji Substrat (Tanpa Tanaman)' }}
                                </h2>
                                <div class="text-xs font-medium text-slate-700">
                                    Plot: <strong>{{ $media->name }}</strong>
                                </div>
                                <div class="text-xs text-slate-500">
                                    Substrat: {{ $media->soilType?->name ?? 'Substrat Umum' }}
                                </div>
                                @if($growth)
                                    <div class="text-xs font-tabular text-emerald-700 font-semibold pt-1">
                                        HST {{ $growth['hst'] }}{{ $growth['growing_days'] ? ' / ' . $growth['growing_days'] . ' hari' : ' hari' }}
                                    </div>
                                @endif
                            </div>
                        @else
                            <div class="py-6 rounded-xl bg-slate-50 border border-dashed border-slate-200 text-center space-y-1">
                                <div class="text-sm font-bold text-slate-600">Laci Kosong</div>
                                <div class="text-xs text-slate-400">Belum ada media tanam terpasang</div>
                            </div>
                        @endif
                    </div>

                    {{-- Touch Actions --}}
                    <div class="space-y-2.5 pt-3 border-t border-slate-200/80">
                        @if(! $isProbed)
                            @if($isUnlocked)
                                <form method="POST" action="{{ route('display.kiosk.drawers.activate-slot', ['device' => $device->code, 'token' => $kioskToken]) }}">
                                    @csrf
                                    <input type="hidden" name="media_slot" value="{{ $slotNum }}">
                                    <button
                                        type="submit"
                                        class="w-full py-3 px-4 rounded-xl bg-[#0c3c26] hover:bg-[#092e1d] text-white text-xs font-bold cursor-pointer min-h-[48px] transition-colors"
                                    >
                                        Arahkan Probe Sensor ke Laci {{ $slotNum }}
                                    </button>
                                </form>
                            @else
                                <button
                                    type="button"
                                    @click="requireUnlock()"
                                    class="w-full py-3 px-4 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold cursor-pointer min-h-[48px]"
                                >
                                    Arahkan Probe Sensor ke Laci {{ $slotNum }}
                                </button>
                            @endif
                        @endif

                        @if($media)
                            @if($isUnlocked)
                                <form
                                    method="POST"
                                    action="{{ route('display.kiosk.drawers.harvest', ['device' => $device->code, 'token' => $kioskToken]) }}"
                                    onsubmit="return confirm('Tandai panen dan kosongkan Laci {{ $slotNum }}?')"
                                >
                                    @csrf
                                    <input type="hidden" name="media_id" value="{{ $media->id }}">
                                    <button
                                        type="submit"
                                        class="w-full py-3 px-4 rounded-xl bg-amber-50 hover:bg-amber-100 border border-amber-300 text-amber-900 text-xs font-bold cursor-pointer min-h-[48px] transition-colors"
                                    >
                                        Panen / Kosongkan Laci {{ $slotNum }}
                                    </button>
                                </form>
                            @else
                                <button
                                    type="button"
                                    @click="requireUnlock()"
                                    class="w-full py-3 px-4 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer min-h-[48px]"
                                >
                                    Panen / Kosongkan Laci {{ $slotNum }}
                                </button>
                            @endif
                        @else
                            <button
                                type="button"
                                @click="openAssignModal({{ $slotNum }})"
                                class="w-full py-3 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer min-h-[48px] transition-colors"
                            >
                                + Pasang Media Tanam di Laci {{ $slotNum }}
                            </button>
                        @endif
                    </div>
                </div>
            @endforeach
        </section>

        {{-- TAB 2: PROFIL PERANGKAT (READ-ONLY) --}}
        <section x-show="activeSection === 'profile'" x-cloak class="grid grid-cols-1 lg:grid-cols-2 gap-5" aria-label="Profil Perangkat Trainer Kit">
            <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 space-y-4">
                <div class="border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-bold text-slate-900">Identitas &amp; Status Perangkat</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Informasi unit Trainer Kit yang terhubung ke layar Kiosk ini.</p>
                </div>

                <dl class="divide-y divide-slate-100 text-xs">
                    <div class="py-2.5 flex items-center justify-between gap-4">
                        <dt class="text-slate-500">Kode Unit</dt>
                        <dd class="font-mono font-bold text-slate-900">{{ $device->code }}</dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-4">
                        <dt class="text-slate-500">Nama Perangkat</dt>
                        <dd class="font-semibold text-slate-800 text-right">{{ $device->name }}</dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-4">
                        <dt class="text-slate-500">Institusi Sekolah</dt>
                        <dd class="font-semibold text-slate-800 text-right">{{ $device->school?->name ?? '—' }}</dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-4">
                        <dt class="text-slate-500">Status Koneksi</dt>
                        <dd>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ ($isOnline ?? false) ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-600 border-slate-200' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ ($isOnline ?? false) ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                                {{ ($isOnline ?? false) ? 'Online' : 'Offline' }}
                            </span>
                        </dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-4">
                        <dt class="text-slate-500">Sumber Data (Provenance)</dt>
                        <dd>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ ($isSimulationMode ?? false) ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200' }}">
                                {{ ($isSimulationMode ?? false) ? 'Mode Simulasi' : 'Hardware Live' }}
                            </span>
                        </dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-4">
                        <dt class="text-slate-500">Transmisi Terakhir</dt>
                        <dd class="font-tabular text-slate-700">{{ $lastSeenHuman ?? 'Belum ada transmisi' }}</dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-4">
                        <dt class="text-slate-500">Laci Probe Aktif</dt>
                        <dd class="font-semibold text-slate-900">{{ $activeSensorSlot ? "Laci {$activeSensorSlot}" : 'Belum dipilih' }}</dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-4">
                        <dt class="text-slate-500">Acuan Ambang Batas</dt>
                        <dd class="font-semibold text-slate-800 text-right">{{ is_array($thresholdSource ?? null) ? ($thresholdSource['label'] ?? 'Standar ATPH 4.0') : ($thresholdSource ?? 'Standar ATPH 4.0') }}</dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-4">
                        <dt class="text-slate-500">Mode Operasi Kiosk</dt>
                        <dd class="font-semibold text-right {{ !empty($sessionLabel) ? 'text-indigo-700' : 'text-slate-800' }}">
                            {{ !empty($sessionLabel) ? 'Sesi Aktif: '.$sessionLabel : 'Fokus Laci Fisik (24 Jam)' }}
                        </dd>
                    </div>
                    <div class="py-2.5 flex items-center justify-between gap-4">
                        <dt class="text-slate-500">Sesi PIN Kiosk</dt>
                        <dd class="font-semibold text-emerald-700">Terbuka s.d. {{ $unlockedUntilLabel ?? '23:59 WIB' }}</dd>
                    </div>
                </dl>
            </div>

            <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 space-y-4">
                <div class="border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-bold text-slate-900">Ringkasan 3 Laci Media Tanam</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Status tanaman dan media pada masing-masing laci.</p>
                </div>
                <div class="space-y-3">
                    @foreach($slots as $slotInfo)
                        @php
                            $sNum = $slotInfo['slot'];
                            $sMedia = $slotInfo['media'];
                            $sProbed = $slotInfo['is_sensor_probed'];
                        @endphp
                        <div class="rounded-xl border p-3.5 flex items-center justify-between gap-3 {{ $sProbed ? 'bg-emerald-50/50 border-emerald-300' : 'bg-slate-50/70 border-slate-200' }}">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-bold text-slate-900">Laci {{ $sNum }}</span>
                                    @if($sProbed)
                                        <span class="px-2 py-0.5 rounded bg-emerald-600 text-white text-[10px] font-bold">Probe Aktif</span>
                                    @endif
                                </div>
                                <p class="text-xs text-slate-600 mt-0.5 truncate">
                                    @if($sMedia)
                                        {{ $sMedia->primary_plant_name ?? 'Uji Substrat' }} · {{ $sMedia->name }}
                                    @else
                                        Kosong (belum ada media tanam)
                                    @endif
                                </p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- TAB 3: PENGATURAN LAYAR & KEAMANAN --}}
        <section x-show="activeSection === 'settings'" x-cloak class="grid grid-cols-1 lg:grid-cols-2 gap-5" aria-label="Pengaturan Layar Kiosk">
            <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 space-y-5">
                <div class="border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-bold text-slate-900">Preferensi Layar Monitor</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Pengaturan disimpan lokal di browser Mini PC ini dan langsung aktif di layar Monitor.</p>
                </div>

                {{-- Interval Polling --}}
                <div class="space-y-2">
                    <label class="block text-xs font-bold text-slate-800">Interval Pembaruan Data</label>
                    <div class="grid grid-cols-4 gap-2">
                        <template x-for="sec in [5, 10, 30, 60]" :key="sec">
                            <button
                                type="button"
                                @click="setIntervalSec(sec)"
                                class="py-2.5 rounded-xl border text-xs font-bold font-tabular transition-colors cursor-pointer min-h-[44px]"
                                :class="intervalSec === sec ? 'bg-[#0c3c26] text-white border-[#0c3c26]' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                                x-text="sec + ' detik'"
                            ></button>
                        </template>
                    </div>
                </div>

                {{-- Auto-Flip --}}
                <div class="rounded-xl border border-slate-200 p-4 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold text-slate-800">Auto-Flip Kartu Sensor</p>
                        <p class="text-[11px] text-slate-500">Otomatis memutar Gauge ↔ Grafik 15 titik setiap 15 detik di layar monitor.</p>
                    </div>
                    <button
                        type="button"
                        role="switch"
                        @click="toggleAutoFlip()"
                        :aria-checked="autoFlipEnabled.toString()"
                        class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors cursor-pointer"
                        :class="autoFlipEnabled ? 'bg-emerald-600' : 'bg-slate-300'"
                    >
                        <span
                            class="inline-block h-4 w-4 rounded-full bg-white shadow-xs transition-transform"
                            :style="autoFlipEnabled ? 'transform: translateX(1.5rem)' : 'transform: translateX(0.25rem)'"
                        ></span>
                    </button>
                </div>

                {{-- Fullscreen --}}
                <div class="rounded-xl border border-slate-200 p-4 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs font-bold text-slate-800">Mode Layar Penuh (Fullscreen)</p>
                        <p class="text-[11px] text-slate-500">Maksimalkan tampilan di layar sentuh atau Mini PC lab.</p>
                    </div>
                    <button
                        type="button"
                        @click="toggleFullscreen()"
                        class="px-4 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700 shrink-0 cursor-pointer min-h-[40px]"
                        x-text="isFullscreen ? 'Keluar Fullscreen' : 'Aktifkan'"
                    ></button>
                </div>
            </div>

            <div class="rounded-2xl bg-white border border-slate-200 p-5 sm:p-6 space-y-5">
                <div class="border-b border-slate-100 pb-3">
                    <h2 class="text-sm font-bold text-slate-900">Keamanan Sesi Kiosk</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Kunci kembali layar Kiosk setelah selesai digunakan.</p>
                </div>

                <div class="rounded-xl bg-slate-50 border border-slate-200 p-4 text-xs text-slate-600 space-y-1.5">
                    <p class="font-semibold text-slate-800">Batas Akses Pengaturan</p>
                    <p class="text-[11px] leading-relaxed">
                        Pengubahan <strong>PIN Kiosk</strong>, rotasi <strong>Token Kiosk</strong>, dan pengelolaan <strong>API Key</strong> hanya dapat dilakukan oleh Admin Sekolah atau Superuser melalui Dashboard utama.
                    </p>
                </div>

                <form method="POST" action="{{ route('display.kiosk.drawers.lock', ['device' => $device->code, 'token' => $kioskToken]) }}">
                    @csrf
                    <button
                        type="submit"
                        class="w-full py-3 px-4 rounded-xl bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-700 text-xs font-bold transition-colors cursor-pointer min-h-[48px]"
                    >
                        Kunci Layar Kiosk Sekarang
                    </button>
                </form>
            </div>
        </section>

        {{-- Touchscreen PIN Keypad Modal --}}
        <div
            x-show="showPinModal"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
            role="dialog"
            aria-modal="true"
            aria-label="Masukkan PIN Kiosk"
        >
            <div class="w-full max-w-sm rounded-2xl bg-white border border-slate-200 shadow-xl p-6 space-y-5" @click.outside="showPinModal = false">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Masukkan PIN Kiosk</h3>
                        <p class="text-xs text-slate-500">Masukkan 4–6 digit PIN untuk mengelola laci.</p>
                    </div>
                    <button type="button" @click="showPinModal = false" class="p-2 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 text-sm font-bold cursor-pointer">&times;</button>
                </div>

                @if($errors->has('pin'))
                    <div class="rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-700">
                        {{ $errors->first('pin') }}
                    </div>
                @endif

                <form method="POST" action="{{ route('display.kiosk.drawers.unlock', ['device' => $device->code, 'token' => $kioskToken]) }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="pin" :value="pinInput">

                    {{-- PIN Dots Display --}}
                    <div class="h-14 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-center gap-3">
                        <template x-for="idx in 6" :key="idx">
                            <span
                                class="w-3.5 h-3.5 rounded-full transition-colors"
                                :class="pinInput.length >= idx ? 'bg-[#0c3c26]' : 'bg-slate-200'"
                            ></span>
                        </template>
                    </div>

                    {{-- Numeric Keypad --}}
                    <div class="grid grid-cols-3 gap-2.5">
                        @foreach([1, 2, 3, 4, 5, 6, 7, 8, 9] as $digit)
                            <button
                                type="button"
                                @click="appendDigit('{{ $digit }}')"
                                class="h-14 rounded-xl bg-slate-100 hover:bg-slate-200 active:bg-slate-300 text-lg font-bold font-tabular text-slate-900 cursor-pointer"
                            >
                                {{ $digit }}
                            </button>
                        @endforeach
                        <button
                            type="button"
                            @click="pinInput = ''"
                            class="h-14 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-600 cursor-pointer"
                        >
                            Ulang
                        </button>
                        <button
                            type="button"
                            @click="appendDigit('0')"
                            class="h-14 rounded-xl bg-slate-100 hover:bg-slate-200 active:bg-slate-300 text-lg font-bold font-tabular text-slate-900 cursor-pointer"
                        >
                            0
                        </button>
                        <button
                            type="button"
                            @click="pinInput = pinInput.slice(0, -1)"
                            class="h-14 rounded-xl bg-slate-100 hover:bg-slate-200 text-xs font-bold text-slate-600 cursor-pointer"
                        >
                            Hapus
                        </button>
                    </div>

                    <button
                        type="submit"
                        :disabled="pinInput.length < 4"
                        class="w-full py-3.5 rounded-xl bg-[#0c3c26] hover:bg-[#092e1d] disabled:opacity-40 text-white text-sm font-bold cursor-pointer min-h-[48px]"
                    >
                        Buka Akses Laci
                    </button>
                </form>
            </div>
        </div>

        {{-- Touch-Friendly Assign Media Modal --}}
        <div
            x-show="showAssignModal"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
            role="dialog"
            aria-modal="true"
            aria-label="Pasang Media Tanam"
        >
            <div class="w-full max-w-lg rounded-2xl bg-white border border-slate-200 shadow-xl p-6 space-y-4" @click.outside="showAssignModal = false">
                <div class="flex items-center justify-between">
                    <h3 class="text-base font-bold text-slate-900" x-text="'Pasang Media Tanam — Laci ' + assignSlot">Pasang Media Tanam</h3>
                    <button type="button" @click="showAssignModal = false" class="p-2 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 text-sm font-bold cursor-pointer">&times;</button>
                </div>

                <form method="POST" action="{{ route('display.kiosk.drawers.assign', ['device' => $device->code, 'token' => $kioskToken]) }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="media_slot" :value="assignSlot">

                    <div class="space-y-1.5">
                        <label class="text-xs font-bold text-slate-700">Nama Plot / Kelompok *</label>
                        <input
                            type="text"
                            name="name"
                            required
                            placeholder="Contoh: Cabai Rawit Kelompok 2"
                            class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26]"
                        >
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-xs font-bold text-slate-700">Komoditas / Jenis Tanaman</label>
                        <select
                            name="crop_type_id"
                            class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm text-slate-900 bg-white focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26]"
                        >
                            <option value="">Uji Substrat (Tanpa Tanaman)</option>
                            @foreach($cropTypes as $crop)
                                <option value="{{ $crop->id }}">{{ $crop->name }}@if($crop->category) ({{ $crop->category }})@endif</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-xs font-bold text-slate-700">Jenis Tanah / Substrat *</label>
                        <select
                            name="soil_type_id"
                            required
                            class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm text-slate-900 bg-white focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26]"
                        >
                            @foreach($soilTypes as $soil)
                                <option value="{{ $soil->id }}">{{ $soil->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label class="text-xs font-bold text-slate-700">Tanggal Tanam</label>
                        <input
                            type="date"
                            name="planted_at"
                            value="{{ now()->toDateString() }}"
                            class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm text-slate-900 font-tabular focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26]"
                        >
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-2">
                        <button
                            type="button"
                            @click="showAssignModal = false"
                            class="px-4 py-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer min-h-[48px]"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="px-5 py-3 rounded-xl bg-[#0c3c26] hover:bg-[#092e1d] text-white text-xs font-bold cursor-pointer min-h-[48px]"
                        >
                            Simpan ke Laci
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function kioskDrawerManager(config) {
            return {
                activeSection: 'drawers',
                isUnlocked: Boolean(config.isUnlocked),
                pinConfigured: Boolean(config.pinConfigured),
                showPinModal: Boolean(config.hasPinError),
                showAssignModal: false,
                assignSlot: 1,
                pinInput: '',
                intervalSec: 10,
                autoFlipEnabled: false,
                isFullscreen: false,

                init() {
                    try {
                        const savedSec = Number(localStorage.getItem('bitanic_kiosk_interval_sec'));
                        if ([5, 10, 30, 60].includes(savedSec)) {
                            this.intervalSec = savedSec;
                        }
                        this.autoFlipEnabled = localStorage.getItem('bitanic_kiosk_auto_flip') === 'true';
                    } catch (e) {}

                    this.isFullscreen = Boolean(document.fullscreenElement);
                    document.addEventListener('fullscreenchange', () => {
                        this.isFullscreen = Boolean(document.fullscreenElement);
                    });
                },

                setIntervalSec(sec) {
                    this.intervalSec = sec;
                    try {
                        localStorage.setItem('bitanic_kiosk_interval_sec', String(sec));
                    } catch (e) {}
                },

                toggleAutoFlip() {
                    this.autoFlipEnabled = !this.autoFlipEnabled;
                    try {
                        localStorage.setItem('bitanic_kiosk_auto_flip', this.autoFlipEnabled ? 'true' : 'false');
                    } catch (e) {}
                },

                toggleFullscreen() {
                    if (!document.fullscreenElement) {
                        document.documentElement.requestFullscreen?.().catch(() => {});
                    } else {
                        document.exitFullscreen?.().catch(() => {});
                    }
                },

                openPinModal() {
                    if (!this.pinConfigured) return;
                    this.pinInput = '';
                    this.showPinModal = true;
                },

                requireUnlock() {
                    if (!this.pinConfigured) return;
                    this.openPinModal();
                },

                openAssignModal(slotNum) {
                    if (!this.isUnlocked) {
                        this.requireUnlock();
                        return;
                    }
                    this.assignSlot = slotNum;
                    this.showAssignModal = true;
                },

                appendDigit(d) {
                    if (this.pinInput.length < 6) {
                        this.pinInput += String(d);
                    }
                },
            };
        }
    </script>
</body>
</html>
