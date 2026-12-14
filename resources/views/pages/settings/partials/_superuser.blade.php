@php
    $suDefaultTab = request()->query('tab');
    if (! in_array($suDefaultTab, ['branding', 'kit-format', 'audit'], true)) {
        $suDefaultTab = (request()->has('page') || request()->has('search') || request()->has('role')) ? 'audit' : 'branding';
    }
@endphp

<div class="space-y-6" x-data="{ suTab: '{{ $suDefaultTab }}' }">
    {{-- ZONA 1: ASYMMETRIC HERO SPLIT (7 COLS KIRI HIJAU GELAP + 5 COLS KANAN PUTIH) --}}
    <section class="grid grid-cols-1 lg:grid-cols-12 gap-5" aria-label="Ringkasan Identitas dan Pemeliharaan Platform">
        {{-- Kiri: Kartu Hijau Gelap (#0c3c26) --}}
        <div class="lg:col-span-7 rounded-xl bg-[#0c3c26] text-white p-5 sm:p-6 flex flex-col justify-between gap-5 border border-[#0c3c26]">
            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                <div class="space-y-2">
                    <div class="text-xs font-medium text-emerald-200/90">Konfigurasi Operasional Platform</div>
                    <div class="text-2xl sm:text-3xl font-bold tracking-tight text-white">
                        {{ $platformBranding['version'] }}
                    </div>
                    <p class="text-xs text-emerald-100/80">
                        {{ $platformBranding['copyright'] }}
                    </p>
                </div>

                <form method="POST" action="{{ route('settings.clear-cache') }}" class="shrink-0">
                    @csrf
                    <input type="hidden" name="tab" :value="suTab">
                    <button
                        type="submit"
                        class="inline-flex items-center justify-center gap-2 min-h-[40px] px-3.5 py-2 rounded-lg bg-white/10 hover:bg-white/20 border border-white/15 text-xs font-semibold text-white transition-colors cursor-pointer"
                    >
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                        <span>Bersihkan Cache Platform</span>
                    </button>
                </form>
            </div>

            <div class="pt-4 border-t border-white/15 grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="px-3.5 py-2.5 rounded-lg bg-white/5 border border-white/10">
                    <div class="text-[11px] text-emerald-200/75">Sekolah Mitra</div>
                    <div class="font-tabular text-lg font-bold text-white mt-0.5">
                        {{ $superuserStats['schools_active'] }} <span class="text-xs font-normal text-emerald-200/70">/ {{ $superuserStats['schools_total'] }} aktif</span>
                    </div>
                </div>
                <div class="px-3.5 py-2.5 rounded-lg bg-white/5 border border-white/10">
                    <div class="text-[11px] text-emerald-200/75">Perangkat Terdaftar</div>
                    <div class="font-tabular text-lg font-bold text-white mt-0.5">
                        {{ $superuserStats['devices_total'] }} <span class="text-xs font-normal text-emerald-200/70">unit</span>
                    </div>
                </div>
                <div class="px-3.5 py-2.5 rounded-lg bg-white/5 border border-white/10">
                    <div class="text-[11px] text-emerald-200/75">Saran Serial Berikutnya</div>
                    <div class="font-mono text-xs font-bold text-emerald-200 mt-1.5 truncate" title="{{ $suggestedSerialNumber }}">
                        {{ $suggestedSerialNumber }}
                    </div>
                </div>
            </div>
        </div>

        {{-- Kanan: Pintasan Operasional Superuser --}}
        <div class="lg:col-span-5 rounded-xl bg-white border border-slate-200 p-5 sm:p-6 flex flex-col justify-between gap-4">
            <div>
                <h2 class="text-base font-bold text-slate-900">Pintasan Operasional Superuser</h2>
                <p class="text-xs text-slate-500 mt-0.5">Akses langsung modul pengelolaan inti di level platform pusat.</p>
            </div>

            <div class="divide-y divide-slate-100 border border-slate-200 rounded-lg overflow-hidden">
                <a href="{{ route('master.schools.index') }}" class="px-3.5 py-2.5 bg-white hover:bg-slate-50 transition-colors flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-xs font-semibold text-slate-900">Master Sekolah Mitra</div>
                        <div class="text-[11px] text-slate-500 truncate">Kelola profil sekolah, wilayah, dan akun admin sekolah</div>
                    </div>
                    <span class="text-[11px] font-semibold text-emerald-700 shrink-0">Buka</span>
                </a>
                <a href="{{ route('master.licenses.index') }}" class="px-3.5 py-2.5 bg-white hover:bg-slate-50 transition-colors flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-xs font-semibold text-slate-900">Master Lisensi LMS</div>
                        <div class="text-[11px] text-slate-500 truncate">Aktivasi, perpanjangan termin, dan masa berlaku lisensi</div>
                    </div>
                    <span class="text-[11px] font-semibold text-emerald-700 shrink-0">Buka</span>
                </a>
                <a href="{{ route('master.trainer-kits.index') }}" class="px-3.5 py-2.5 bg-white hover:bg-slate-50 transition-colors flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-xs font-semibold text-slate-900">Inventori Trainer Kit</div>
                        <div class="text-[11px] text-slate-500 truncate">Stok pabrik, alokasi sekolah, BAST, dan label QR unit</div>
                    </div>
                    <span class="text-[11px] font-semibold text-emerald-700 shrink-0">Buka</span>
                </a>
                <a href="{{ route('serial-debugger.index') }}" class="px-3.5 py-2.5 bg-white hover:bg-slate-50 transition-colors flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-xs font-semibold text-slate-900">Debugger Serial Modbus</div>
                        <div class="text-[11px] text-slate-500 truncate">Inspeksi register Modbus RS485 dan simulasi frame RTU</div>
                    </div>
                    <span class="text-[11px] font-semibold text-emerald-700 shrink-0">Buka</span>
                </a>
            </div>
        </div>
    </section>

    {{-- ZONA 2: STRUCTURED OPERATIONAL METRIC RAIL (3 KOLOM) --}}
    <section class="rounded-xl bg-white border border-slate-200 divide-y lg:divide-y-0 lg:divide-x divide-slate-200 grid grid-cols-1 lg:grid-cols-3" aria-label="Ringkasan Status Konfigurasi Platform">
        {{-- Blok 1: Branding Platform --}}
        <div class="p-5 flex flex-col justify-between gap-3">
            <div class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold text-slate-600">Branding &amp; Identitas</span>
                    <button type="button" @click="suTab = 'branding'" class="text-xs font-semibold text-emerald-700 hover:underline cursor-pointer">Ubah</button>
                </div>
                <div class="text-lg font-bold text-slate-900">
                    {{ !empty($platformBranding['logo_light_path']) || !empty($platformBranding['logo_dark_path']) ? 'Logo Kustom Aktif' : 'Logo Bawaan Sistem' }}
                </div>
                <div class="text-xs text-slate-500">
                    Latar gelap: <strong class="text-slate-700">{{ !empty($platformBranding['logo_light_path']) ? 'Kustom' : 'Default' }}</strong>
                    · Latar terang: <strong class="text-slate-700">{{ !empty($platformBranding['logo_dark_path']) ? 'Kustom' : 'Default' }}</strong>
                </div>
            </div>
        </div>

        {{-- Blok 2: Standar Format Trainer Kit --}}
        <div class="p-5 flex flex-col justify-between gap-3">
            <div class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold text-slate-600">Standar Format Trainer Kit</span>
                    <button type="button" @click="suTab = 'kit-format'" class="text-xs font-semibold text-emerald-700 hover:underline cursor-pointer">Atur</button>
                </div>
                <div class="text-lg font-bold text-slate-900 truncate">{{ $trainerKitConfig['model_name'] }}</div>
                <div class="text-xs text-slate-500 font-mono truncate">
                    {{ $trainerKitConfig['hardware_revision'] }} · Prefix: "{{ $trainerKitConfig['serial_prefix'] }}" ({{ $trainerKitConfig['serial_digits'] }} digit)
                </div>
            </div>
        </div>

        {{-- Blok 3: Audit Trail Platform Global --}}
        <div class="p-5 flex flex-col justify-between gap-3">
            <div class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold text-slate-600">Audit Trail Platform Global</span>
                    <button type="button" @click="suTab = 'audit'" class="text-xs font-semibold text-emerald-700 hover:underline cursor-pointer">Lihat Log</button>
                </div>
                <div class="flex items-baseline gap-2">
                    <span class="font-tabular text-2xl font-bold text-slate-900">{{ $superuserStats['audit_total'] }}</span>
                    <span class="text-xs text-slate-500">total peristiwa tercatat</span>
                </div>
                <div class="text-xs text-slate-500 font-tabular">
                    {{ $superuserStats['audit_24h'] }} aktivitas dalam 24 jam terakhir
                </div>
            </div>
        </div>
    </section>

    {{-- ZONA 2B: SAKELAR MODE SIMULASI GLOBAL (SUPERUSER) --}}
    @php
        $simEnabled = (bool) ($simulationStats['enabled'] ?? false);
        $simCount = (int) ($simulationStats['simulation_count'] ?? 0);
        $hwCount = (int) ($simulationStats['hardware_count'] ?? 0);
    @endphp
    <section
        class="rounded-xl bg-white border {{ $simEnabled ? 'border-indigo-300' : 'border-slate-200' }} p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4"
        x-data="{ confirmDisableSimOpen: false }"
        aria-label="Kontrol Mode Simulasi Platform"
    >
        <div class="space-y-1.5 min-w-0">
            <div class="flex flex-wrap items-center gap-2.5">
                <h2 class="text-sm font-bold text-slate-900">Mode Simulasi Platform (IoT &amp; Praktikum)</h2>
                @if($simEnabled)
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 text-[11px] font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-600"></span>
                        Sedang Aktif
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200 text-[11px] font-semibold">
                        Nonaktif (Data Alat Asli)
                    </span>
                @endif
            </div>
            <p class="text-xs text-slate-600 leading-relaxed max-w-2xl">
                @if($simEnabled)
                    Seluruh halaman Monitoring IoT otomatis menghasilkan data sensor simulasi dan mengizinkan uji kontrol relai tanpa alat fisik. Saat dimatikan, semua data simulasi dihapus otomatis agar tidak tercampur dengan data perangkat asli.
                @else
                    Nyalakan untuk menjalankan demo atau praktikum tanpa perangkat fisik terhubung. Saat dimatikan kembali, seluruh rekaman simulasi akan dibersihkan otomatis.
                @endif
            </p>
            <div class="flex flex-wrap items-center gap-3 pt-1 text-[11px] text-slate-500 font-tabular">
                <span>Tersimpan: <strong class="text-slate-700">{{ number_format($simCount, 0, ',', '.') }}</strong> data simulasi</span>
                <span aria-hidden="true">·</span>
                <span><strong class="text-slate-700">{{ number_format($hwCount, 0, ',', '.') }}</strong> data perangkat asli</span>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a
                href="{{ route('iot.index') }}"
                class="inline-flex items-center justify-center min-h-[40px] px-3.5 py-2 rounded-lg bg-white hover:bg-slate-50 border border-slate-200 text-xs font-semibold text-slate-700 transition-colors"
            >
                Buka Monitoring IoT
            </a>

            @if($simEnabled)
                <button
                    type="button"
                    @click="confirmDisableSimOpen = true"
                    class="inline-flex items-center justify-center gap-2 min-h-[40px] px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold transition-colors cursor-pointer"
                >
                    <i data-lucide="power-off" class="w-3.5 h-3.5"></i>
                    <span>Matikan &amp; Hapus Data Simulasi</span>
                </button>
            @else
                <form method="POST" action="{{ route('settings.simulation.toggle') }}">
                    @csrf
                    <input type="hidden" name="enabled" value="1">
                    <button
                        type="submit"
                        class="inline-flex items-center justify-center gap-2 min-h-[40px] px-4 py-2 rounded-lg bg-[#0c3c26] hover:bg-[#092e1d] text-white text-xs font-semibold transition-colors cursor-pointer"
                    >
                        <i data-lucide="play-circle" class="w-3.5 h-3.5"></i>
                        <span>Nyalakan Mode Simulasi</span>
                    </button>
                </form>
            @endif
        </div>

        {{-- Modal Konfirmasi Penghapusan Data Simulasi --}}
        @if($simEnabled)
            <div
                x-show="confirmDisableSimOpen"
                x-cloak
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50"
                @keydown.escape.window="confirmDisableSimOpen = false"
            >
                <div
                    class="w-full max-w-md rounded-xl bg-white border border-slate-200 p-6 shadow-xl space-y-4"
                >
                    <div class="space-y-1.5">
                        <h3 class="text-base font-bold text-slate-900">Matikan Mode Simulasi &amp; Bersihkan Data?</h3>
                        <p class="text-xs text-slate-600 leading-relaxed">
                            Sistem akan menonaktifkan Mode Simulasi Global dan menghapus <strong class="font-tabular text-slate-900">{{ number_format($simCount, 0, ',', '.') }} baris</strong> telemetri berlabel simulasi agar tidak tercampur dengan data nyata.
                        </p>
                        <p class="text-xs text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2">
                            Data sensor perangkat asli (<strong class="font-tabular">{{ number_format($hwCount, 0, ',', '.') }} baris</strong>) tidak akan dihapus.
                        </p>
                    </div>
                    <div class="flex items-center justify-end gap-2.5 pt-2">
                        <button
                            type="button"
                            @click="confirmDisableSimOpen = false"
                            class="min-h-[38px] px-3.5 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer"
                        >
                            Batal
                        </button>
                        <form method="POST" action="{{ route('settings.simulation.toggle') }}">
                            @csrf
                            <input type="hidden" name="enabled" value="0">
                            <button
                                type="submit"
                                class="min-h-[38px] px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold cursor-pointer"
                            >
                                Ya, Matikan &amp; Hapus Simulasi
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    </section>

    {{-- ZONA 3: TAB OPERASIONAL SUPERUSER --}}
    <div class="flex items-center gap-2 border-b border-slate-200 pb-2 flex-wrap">
        <button
            type="button"
            @click="suTab = 'branding'"
            :class="suTab === 'branding' ? 'bg-[#0c3c26] text-white shadow-2xs' : 'bg-white text-slate-600 hover:bg-slate-50 border border-slate-200'"
            class="px-4 py-2 rounded-xl text-xs font-semibold transition-colors flex items-center gap-2 cursor-pointer"
        >
            <i data-lucide="palette" class="w-3.5 h-3.5"></i>
            <span>Branding &amp; Identitas</span>
        </button>
        <button
            type="button"
            @click="suTab = 'kit-format'"
            :class="suTab === 'kit-format' ? 'bg-[#0c3c26] text-white shadow-2xs' : 'bg-white text-slate-600 hover:bg-slate-50 border border-slate-200'"
            class="px-4 py-2 rounded-xl text-xs font-semibold transition-colors flex items-center gap-2 cursor-pointer"
        >
            <i data-lucide="cpu" class="w-3.5 h-3.5"></i>
            <span>Standar Format Trainer Kit</span>
        </button>
        <button
            type="button"
            @click="suTab = 'audit'"
            :class="suTab === 'audit' ? 'bg-[#0c3c26] text-white shadow-2xs' : 'bg-white text-slate-600 hover:bg-slate-50 border border-slate-200'"
            class="px-4 py-2 rounded-xl text-xs font-semibold transition-colors flex items-center gap-2 cursor-pointer"
        >
            <i data-lucide="history" class="w-3.5 h-3.5"></i>
            <span>Audit Trail Platform Global</span>
        </button>
    </div>

    {{-- Tab 1: Branding & Identitas Platform --}}
    <div x-show="suTab === 'branding'" x-cloak class="space-y-6">
        @include('pages.settings.partials._branding-form')
    </div>

    {{-- Tab 2: Standar Format Trainer Kit --}}
    <div x-show="suTab === 'kit-format'" x-cloak class="space-y-6">
        <div class="p-5 sm:p-6 rounded-xl bg-white border border-slate-200 shadow-2xs space-y-5">
            <div class="border-b border-slate-100 pb-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Standar Format &amp; Identitas Bawaan Trainer Kit</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Nilai bawaan yang dipakai otomatis saat Superuser mendaftarkan unit fisik baru di Inventori Trainer Kit.</p>
                </div>
                <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 border border-slate-200 font-mono text-[11px] font-semibold self-start sm:self-auto">
                    Preview: {{ $suggestedSerialNumber }}
                </span>
            </div>

            <form method="POST" action="{{ route('settings.trainer-kit-config.update') }}" class="space-y-5">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                    <div class="space-y-1.5">
                        <label for="su_model_name" class="font-semibold text-slate-700 block">
                            Nama Model Bawaan <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="su_model_name"
                            type="text"
                            name="model_name"
                            value="{{ old('model_name', $trainerKitConfig['model_name']) }}"
                            required
                            maxlength="120"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-slate-900 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26]"
                        />
                        <p class="text-[11px] text-slate-400">Contoh: Bitanic Trainer Kit V2</p>
                    </div>

                    <div class="space-y-1.5">
                        <label for="su_hardware_revision" class="font-semibold text-slate-700 block">
                            Revisi Hardware Bawaan <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="su_hardware_revision"
                            type="text"
                            name="hardware_revision"
                            value="{{ old('hardware_revision', $trainerKitConfig['hardware_revision']) }}"
                            required
                            maxlength="40"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-slate-900 font-mono focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26]"
                        />
                        <p class="text-[11px] text-slate-400">Contoh: rev2.0</p>
                    </div>

                    <div class="space-y-1.5">
                        <label for="su_serial_prefix" class="font-semibold text-slate-700 block">
                            Prefix Nomor Seri <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="su_serial_prefix"
                            type="text"
                            name="serial_prefix"
                            value="{{ old('serial_prefix', $trainerKitConfig['serial_prefix']) }}"
                            required
                            maxlength="60"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-slate-900 font-mono focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26]"
                        />
                        <p class="text-[11px] text-slate-400">Awalan nomor seri sebelum angka urut otomatis.</p>
                    </div>

                    <div class="space-y-1.5">
                        <label for="su_serial_digits" class="font-semibold text-slate-700 block">
                            Jumlah Digit Nomor Urut <span class="text-rose-500">*</span>
                        </label>
                        <select
                            id="su_serial_digits"
                            name="serial_digits"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white text-slate-900 font-tabular focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26]"
                        >
                            @foreach([2, 3, 4, 5, 6] as $digitOpt)
                                <option value="{{ $digitOpt }}" @selected((int) old('serial_digits', $trainerKitConfig['serial_digits']) === $digitOpt)>
                                    {{ $digitOpt }} Digit (Contoh: {{ str_pad('1', $digitOpt, '0', STR_PAD_LEFT) }})
                                </option>
                            @endforeach
                        </select>
                        <p class="text-[11px] text-slate-400">Panjang angka nol di depan urutan serial.</p>
                    </div>
                </div>

                <div class="pt-4 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <button
                        type="submit"
                        name="reset_to_default"
                        value="1"
                        class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors cursor-pointer"
                    >
                        Reset ke Standar Pabrik
                    </button>
                    <button
                        type="submit"
                        class="px-5 py-2.5 rounded-xl bg-[#0c3c26] hover:bg-[#092d1c] text-white text-xs font-semibold transition-colors shadow-2xs cursor-pointer"
                    >
                        Simpan Standar Format
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Tab 3: Audit Trail Platform Global --}}
    @php
        $af = $auditFilters ?? [
            'search' => $auditSearch ?? '',
            'role' => $auditRole ?? '',
            'school_id' => '',
            'action' => '',
            'correlation_id' => '',
            'date_from' => '',
            'date_to' => '',
            'all_time' => false,
        ];
    @endphp
    <div x-show="suTab === 'audit'" x-cloak x-data="{ detailLog: null }" class="space-y-4">
        <div class="bg-white rounded-xl border border-slate-200 p-4 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-3 border-b border-slate-100">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900">Audit Trail Platform Global</h3>
                    <p class="text-xs text-slate-500">
                        Jejak aktivitas lintas sekolah &amp; platform.
                        @if(!($af['all_time'] ?? false) && ($af['date_from'] ?? '') !== '')
                            Menampilkan periode mulai <span class="font-tabular font-medium text-slate-700">{{ $af['date_from'] }}</span>{{ ($af['date_to'] ?? '') !== '' ? ' s.d. ' . $af['date_to'] : '' }}.
                        @elseif($af['all_time'] ?? false)
                            Menampilkan seluruh rentang waktu.
                        @endif
                    </p>
                </div>
                <a
                    href="{{ route('settings.audit.export', request()->query()) }}"
                    class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors shrink-0"
                >
                    <i data-lucide="download" class="w-3.5 h-3.5 text-slate-500"></i>
                    <span>Export CSV</span>
                </a>
            </div>

            <form method="GET" action="{{ route('settings.index') }}" class="space-y-3">
                <input type="hidden" name="tab" value="audit">
                @if(($af['correlation_id'] ?? '') !== '')
                    <input type="hidden" name="correlation_id" value="{{ $af['correlation_id'] }}">
                @endif

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                    <div class="relative sm:col-span-2 lg:col-span-1">
                        <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                        <input
                            type="text"
                            name="search"
                            value="{{ $af['search'] ?? '' }}"
                            placeholder="Cari aktor, aksi, target, atau detail..."
                            class="w-full pl-9 pr-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                        >
                    </div>

                    <div>
                        <select
                            name="audit_school_id"
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                        >
                            <option value="">Semua Lingkup / Sekolah</option>
                            <option value="global" @selected(($af['school_id'] ?? '') === 'global')>Global Platform (Tanpa Sekolah)</option>
                            @foreach($schools as $schoolOption)
                                <option value="{{ $schoolOption->id }}" @selected((string) ($af['school_id'] ?? '') === (string) $schoolOption->id)>
                                    {{ $schoolOption->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <select
                            name="role"
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                        >
                            <option value="">Semua Peran Aktor</option>
                            <option value="superuser" @selected(($af['role'] ?? '') === 'superuser')>Superuser</option>
                            <option value="admin_sekolah" @selected(($af['role'] ?? '') === 'admin_sekolah')>Admin Sekolah</option>
                            <option value="super_admin_sekolah" @selected(($af['role'] ?? '') === 'super_admin_sekolah')>Super Admin Sekolah</option>
                            <option value="admin" @selected(($af['role'] ?? '') === 'admin')>Admin</option>
                            <option value="guru" @selected(($af['role'] ?? '') === 'guru')>Guru</option>
                            <option value="system" @selected(($af['role'] ?? '') === 'system')>Sistem</option>
                        </select>
                    </div>

                    <div>
                        <select
                            name="action"
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                        >
                            <option value="">Semua Jenis Aksi</option>
                            @foreach(($auditActionOptions ?? collect()) as $actionOption)
                                <option value="{{ $actionOption }}" @selected(($af['action'] ?? '') === $actionOption)>
                                    {{ $actionOption }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <div class="flex items-center gap-1.5">
                        <label for="audit-date-from" class="text-[11px] font-medium text-slate-500">Dari</label>
                        <input
                            id="audit-date-from"
                            type="text"
                            data-datepicker
                            name="date_from"
                            value="{{ $af['date_from'] ?? '' }}"
                            placeholder="DD/MM/YYYY"
                            class="w-28 text-xs bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1.5 text-slate-700 font-tabular focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                        >
                    </div>
                    <div class="flex items-center gap-1.5">
                        <label for="audit-date-to" class="text-[11px] font-medium text-slate-500">Sampai</label>
                        <input
                            id="audit-date-to"
                            type="text"
                            data-datepicker
                            name="date_to"
                            value="{{ $af['date_to'] ?? '' }}"
                            placeholder="DD/MM/YYYY"
                            class="w-28 text-xs bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1.5 text-slate-700 font-tabular focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                        >
                    </div>
                    <label class="inline-flex items-center gap-1.5 text-xs text-slate-600 cursor-pointer select-none px-1">
                        <input
                            type="checkbox"
                            name="all_time"
                            value="1"
                            @checked($af['all_time'] ?? false)
                            class="rounded border-slate-300 text-[#0c3c26] focus:ring-[#0c3c26]"
                        >
                        <span>Semua Waktu</span>
                    </label>

                    <div class="flex items-center gap-2 ml-auto">
                        <a
                            href="{{ route('settings.index', ['tab' => 'audit']) }}"
                            class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 text-xs font-medium transition-colors"
                        >
                            Reset
                        </a>
                        <button
                            type="submit"
                            class="px-4 py-1.5 rounded-lg bg-[#0c3c26] hover:bg-[#092d1c] text-white text-xs font-semibold transition-colors cursor-pointer shrink-0"
                        >
                            Filter Log
                        </button>
                    </div>
                </div>

                @if(($af['correlation_id'] ?? '') !== '')
                    <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-lg bg-emerald-50 border border-emerald-200 text-xs text-emerald-900">
                        <div>
                            Filter Correlation ID: <span class="font-mono font-semibold">{{ $af['correlation_id'] }}</span>
                        </div>
                        <a
                            href="{{ route('settings.index', ['tab' => 'audit']) }}"
                            class="text-emerald-700 hover:text-emerald-900 font-semibold underline"
                        >
                            Hapus Filter Correlation
                        </a>
                    </div>
                @endif
            </form>

            <div class="overflow-x-auto border border-slate-200 rounded-lg">
                <table class="w-full text-left text-xs min-w-[760px]">
                    <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold">
                        <tr>
                            <th class="py-2.5 px-3.5">Waktu (WIB)</th>
                            <th class="py-2.5 px-3">Aktor &amp; Peran</th>
                            <th class="py-2.5 px-3">Sekolah / Lingkup</th>
                            <th class="py-2.5 px-3">Aksi &amp; Rincian</th>
                            <th class="py-2.5 px-3 text-right">Inspeksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        @forelse($auditLogs as $log)
                            @php
                                $logPayload = [
                                    'id' => $log->id,
                                    'waktu' => $log->created_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y, H:i:s'),
                                    'actor_name' => $log->actor_name ?: ($log->user?->name ?? 'Sistem'),
                                    'actor_role' => $log->actor_role ?: 'system',
                                    'school' => $log->school?->name ?? 'Global Platform',
                                    'action' => $log->action,
                                    'target_type' => $log->target_type,
                                    'target_id' => $log->target_id,
                                    'ip_address' => $log->ip_address,
                                    'correlation_id' => $log->correlation_id,
                                    'details' => $log->details,
                                    'diff' => $log->diff,
                                    'correlation_url' => $log->correlation_id
                                        ? route('settings.index', ['tab' => 'audit', 'correlation_id' => $log->correlation_id])
                                        : null,
                                ];
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="py-2.5 px-3.5 font-tabular text-slate-500 whitespace-nowrap">
                                    {{ $log->created_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y, H:i') }}
                                </td>
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    <div class="font-semibold text-slate-900">{{ $log->actor_name ?: ($log->user?->name ?? 'Sistem') }}</div>
                                    <div class="text-[11px] text-slate-400 font-mono">{{ $log->actor_role ?: 'system' }}</div>
                                </td>
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    @if($log->school)
                                        <span class="text-slate-700 font-medium">{{ $log->school->name }}</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[11px] font-medium">Global Platform</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-mono text-[11px] font-semibold text-slate-800">{{ $log->action }}</span>
                                        @if($log->diff)
                                            <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-medium">Diff</span>
                                        @endif
                                        @if($log->target_type)
                                            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px]">
                                                {{ class_basename($log->target_type) }}{{ $log->target_id ? '#' . $log->target_id : '' }}
                                            </span>
                                        @endif
                                    </div>
                                    @if($log->details)
                                        <div class="text-[11px] text-slate-500 mt-0.5 line-clamp-2">{{ $log->details }}</div>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                    <button
                                        type="button"
                                        x-on:click='detailLog = @json($logPayload)'
                                        class="px-2.5 py-1 rounded border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-[11px] font-medium transition-colors cursor-pointer"
                                    >
                                        Detail
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-8 text-center text-slate-500">
                                    Tidak ada catatan audit yang sesuai filter.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($auditLogs->hasPages())
                <div class="pt-2">
                    {{ $auditLogs->links() }}
                </div>
            @endif
        </div>

        {{-- Modal Detail Inspector Audit Log --}}
        <div
            x-show="detailLog !== null"
            x-cloak
            x-on:keydown.escape.window="detailLog = null"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50"
            role="dialog"
            aria-modal="true"
            aria-label="Detail Catatan Audit"
        >
            <div
                class="bg-white rounded-xl border border-slate-200 shadow-xl w-full max-w-2xl max-h-[85vh] overflow-y-auto"
            >
                <div class="flex items-center justify-between px-5 py-3.5 border-b border-slate-200">
                    <div>
                        <h4 class="text-sm font-semibold text-slate-900" x-text="detailLog?.action"></h4>
                        <p class="text-[11px] text-slate-500 font-tabular" x-text="'ID #' + (detailLog?.id ?? '') + ' • ' + (detailLog?.waktu ?? '') + ' WIB'"></p>
                    </div>
                    <button
                        type="button"
                        x-on:click="detailLog = null"
                        class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 cursor-pointer"
                        aria-label="Tutup modal detail"
                    >
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>

                <div class="p-5 space-y-4 text-xs">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 bg-slate-50 rounded-lg p-3.5 border border-slate-200">
                        <div>
                            <div class="text-[11px] text-slate-500">Aktor &amp; Peran</div>
                            <div class="font-semibold text-slate-900" x-text="detailLog?.actor_name"></div>
                            <div class="font-mono text-[11px] text-slate-500" x-text="detailLog?.actor_role"></div>
                        </div>
                        <div>
                            <div class="text-[11px] text-slate-500">Lingkup Sekolah</div>
                            <div class="font-semibold text-slate-900" x-text="detailLog?.school"></div>
                        </div>
                        <div>
                            <div class="text-[11px] text-slate-500">IP Address</div>
                            <div class="font-mono text-slate-800" x-text="detailLog?.ip_address || '—'"></div>
                        </div>
                        <div>
                            <div class="text-[11px] text-slate-500">Target Entitas</div>
                            <div class="font-mono text-slate-800" x-text="detailLog?.target_type ? (detailLog.target_type + (detailLog.target_id ? ' #' + detailLog.target_id : '')) : '—'"></div>
                        </div>
                        <div class="sm:col-span-2">
                            <div class="text-[11px] text-slate-500">Correlation ID</div>
                            <div class="flex flex-wrap items-center gap-2 mt-0.5">
                                <span class="font-mono text-[11px] text-slate-800 break-all" x-text="detailLog?.correlation_id || '—'"></span>
                                <template x-if="detailLog?.correlation_url">
                                    <a
                                        :href="detailLog.correlation_url"
                                        class="text-[11px] font-semibold text-[#0c3c26] hover:underline"
                                    >
                                        Filter Correlation ID ini
                                    </a>
                                </template>
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="text-[11px] font-semibold text-slate-600 mb-1">Rincian Kejadian</div>
                        <div class="p-3 rounded-lg border border-slate-200 bg-white text-slate-700 whitespace-pre-wrap" x-text="detailLog?.details || 'Tidak ada rincian tambahan.'"></div>
                    </div>

                    <template x-if="detailLog?.diff">
                        <div>
                            <div class="text-[11px] font-semibold text-slate-600 mb-1">Perubahan Data (Diff)</div>
                            <pre class="p-3 rounded-lg bg-slate-900 text-slate-100 font-mono text-[11px] overflow-x-auto" x-text="JSON.stringify(detailLog.diff, null, 2)"></pre>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>
