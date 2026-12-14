@extends('layouts.app')

@section('content')
<div
    class="space-y-6"
    x-data="{
        editModalOpen: false,
        saleModalOpen: false,
        activateModalOpen: false,
        handoverModalOpen: false,
        warrantyModalOpen: false
    }"
>
    <!-- Breadcrumb & Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('kits')],
                ['label' => 'Armada Trainer Kit', 'url' => route('master.trainer-kits.index')],
                ['label' => $inventory->serial_number],
            ]" />
            <div class="flex items-center gap-3">
                <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-mono">
                    {{ $inventory->serial_number }}
                </h1>
                @php
                    $statusClasses = [
                        'pending_registration' => 'bg-amber-50 text-amber-800 border-amber-200',
                        'registered' => 'bg-slate-100 text-slate-700 border-slate-200',
                        'sold' => 'bg-blue-50 text-blue-700 border-blue-200',
                        'assigned' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                        'activated' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                        'maintenance' => 'bg-amber-50 text-amber-700 border-amber-200',
                        'decommissioned' => 'bg-rose-50 text-rose-700 border-rose-200',
                    ];
                    $statusLabels = [
                        'pending_registration' => 'Belum Diregistrasi',
                        'registered' => 'Stok Pabrik',
                        'sold' => 'Terjual / Dimiliki',
                        'assigned' => 'Terhubung Unit Aktif',
                        'activated' => 'Aktif Operasional',
                        'maintenance' => 'Perawatan',
                        'decommissioned' => 'Dipensiunkan',
                    ];
                @endphp
                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold border {{ $statusClasses[$inventory->status] ?? 'bg-slate-100 text-slate-700' }}">
                    {{ $statusLabels[$inventory->status] ?? ucfirst($inventory->status) }}
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                {{ $inventory->model_name }} • {{ $inventory->hardware_revision ?? 'rev1.0' }}
            </p>
        </div>

        <!-- Header Utility Actions -->
        <div class="flex items-center gap-2">
            <a
                href="{{ route('master.trainer-kits.index') }}"
                class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 shadow-2xs transition-colors cursor-pointer"
            >
                <i data-lucide="arrow-left" class="w-4 h-4 text-slate-500"></i>
                <span>Kembali ke Master</span>
            </a>

            <button
                type="button"
                @click="editModalOpen = true"
                class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 shadow-2xs transition-colors cursor-pointer"
            >
                <i data-lucide="edit-3" class="w-4 h-4 text-slate-500"></i>
                <span>Edit Spesifikasi</span>
            </button>
        </div>
    </div>

    <!-- Lifecycle Progress & Guided Action Card (hidden once all steps are complete) -->
    @if(! ($inventory->status === 'activated' && ! empty($inventory->handover_date)))
    <div class="bg-white border border-slate-200/90 rounded-2xl p-5 shadow-xs space-y-4">
        <!-- Progress Steps Bar -->
        <div class="border-b border-slate-100 pb-4">
            <div class="flex items-center justify-between text-xs mb-3">
                <span class="font-bold text-slate-900 flex items-center gap-2">
                    <i data-lucide="git-commit" class="w-4 h-4 text-[#0c3c26]"></i>
                    <span>Tahapan Siklus Hidup Hardware</span>
                </span>
                <span class="text-[11px] text-slate-500 font-mono">
                    Status Saat Ini: <strong class="text-slate-800">{{ $statusLabels[$inventory->status] ?? ucfirst($inventory->status) }}</strong>
                </span>
            </div>

            <!-- Steps Pipeline -->
            @php
                $isRegistered = $inventory->status !== 'pending_registration';
                $isSold = in_array($inventory->status, ['sold', 'assigned', 'activated'], true) || !empty($inventory->school_id);
                $hasHandover = !empty($inventory->handover_date);
                $isActivated = $inventory->status === 'activated';
            @endphp
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <!-- Step 1: Registrasi Pabrik -->
                <div class="p-3 rounded-xl border {{ $isRegistered ? 'bg-slate-50 border-slate-300 text-slate-800' : 'bg-amber-50/70 border-amber-200 text-amber-900' }}">
                    <div class="flex items-center gap-1.5 text-xs font-semibold">
                        <i data-lucide="{{ $isRegistered ? 'check' : 'scan-line' }}" class="w-3.5 h-3.5 {{ $isRegistered ? 'text-emerald-600' : 'text-amber-600' }}"></i>
                        <span>1. Registrasi QR Pabrik</span>
                    </div>
                    <p class="text-[11px] {{ $isRegistered ? 'text-slate-500' : 'text-amber-700 font-medium' }} mt-0.5">
                        {{ $isRegistered ? 'Lolos scan QR & masuk stok pabrik' : 'Menunggu scan Bitanic Scanner' }}
                    </p>
                </div>

                <!-- Step 2: Kepemilikan Sekolah -->
                <div class="p-3 rounded-xl border {{ $isSold ? 'bg-blue-50/70 border-blue-200 text-blue-900' : 'bg-slate-50/50 border-slate-200 text-slate-400' }}">
                    <div class="flex items-center gap-1.5 text-xs font-semibold">
                        <i data-lucide="{{ $isSold ? 'check' : 'circle' }}" class="w-3.5 h-3.5 {{ $isSold ? 'text-blue-600' : 'text-slate-300' }}"></i>
                        <span>2. Milik Sekolah</span>
                    </div>
                    <p class="text-[11px] {{ $isSold ? 'text-blue-700 font-medium' : 'text-slate-400' }} mt-0.5 truncate">
                        {{ $inventory->school ? $inventory->school->name : 'Belum dialokasi' }}
                    </p>
                </div>

                <!-- Step 3: BAST & Garansi -->
                <div class="p-3 rounded-xl border {{ $hasHandover ? 'bg-emerald-50/70 border-emerald-200 text-emerald-900' : 'bg-slate-50/50 border-slate-200 text-slate-400' }}">
                    <div class="flex items-center gap-1.5 text-xs font-semibold">
                        <i data-lucide="{{ $hasHandover ? 'check' : 'circle' }}" class="w-3.5 h-3.5 {{ $hasHandover ? 'text-emerald-600' : 'text-slate-300' }}"></i>
                        <span>3. BAST &amp; Garansi</span>
                    </div>
                    <p class="text-[11px] {{ $hasHandover ? 'text-emerald-700 font-medium' : 'text-slate-400' }} mt-0.5">
                        {{ $hasHandover ? ($isActivated ? 'Garansi aktif & unit beroperasi' : 'Garansi aktif 1 tahun') : 'Menunggu serah terima' }}
                    </p>
                </div>
            </div>
        </div>

        <!-- Dynamic Action Guidance according to current status -->
        @if($inventory->status === 'pending_registration')
            <!-- State 0: Pending Physical QR Registration -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 p-4 rounded-xl bg-amber-50/60 border border-amber-200">
                <div class="flex items-start gap-3">
                    <div class="p-2 rounded-lg bg-amber-100 text-amber-800 shrink-0 mt-0.5">
                        <i data-lucide="scan-line" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h4 class="text-xs font-bold text-amber-950">Menunggu Scan Verifikasi QR di Pabrik</h4>
                        <p class="text-xs text-amber-900/90 mt-0.5 leading-relaxed">
                            Nomor seri telah dibuat, tetapi unit belum lolos scan registrasi melalui <strong>Bitanic Scanner (PWA)</strong>. Sebelum diregistrasikan, QR unit diblokir di Chrome/pemindai umum dan unit belum dapat dijual atau di-BAST.
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <form method="POST" action="{{ route('master.trainer-kits.manual-register', $inventory) }}" class="inline">
                        @csrf
                        <button
                            type="submit"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-xl border border-emerald-200 bg-white text-[#0c3c26] hover:bg-emerald-50 shadow-2xs transition-colors cursor-pointer"
                            title="Registrasikan unit ini secara manual tanpa scan kamera"
                        >
                            <i data-lucide="check" class="w-4 h-4"></i>
                            <span>Registrasikan Manual</span>
                        </button>
                    </form>
                    <a
                        href="{{ route('master.trainer-kits.scanner') }}"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2 text-xs font-semibold rounded-xl bg-[#0c3c26] text-white hover:bg-[#092d1c] shadow-2xs transition-colors"
                    >
                        <i data-lucide="scan-line" class="w-4 h-4"></i>
                        <span>Buka Bitanic Scanner</span>
                    </a>
                </div>
            </div>
        @elseif($inventory->status === 'registered')
            <!-- State 1: Factory Stock -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 p-4 rounded-xl bg-slate-50 border border-slate-200">
                <div class="flex items-start gap-3">
                    <div class="p-2 rounded-lg bg-blue-100 text-blue-700 shrink-0 mt-0.5">
                        <i data-lucide="package" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h4 class="text-xs font-bold text-slate-900">Unit Siap Dialokasikan ke Sekolah</h4>
                        <p class="text-xs text-slate-600 mt-0.5 leading-relaxed">
                            Hardware ini masih berada di stok gudang pusat Makerindo/Bitanic. Langkah berikutnya adalah mencatat penjualan atau penetapan unit ke SMK mitra pemesan.
                        </p>
                    </div>
                </div>
                <div class="shrink-0">
                    <button
                        type="button"
                        @click="saleModalOpen = true"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-4 py-2 text-xs font-semibold rounded-xl bg-blue-600 text-white hover:bg-blue-700 shadow-2xs transition-colors cursor-pointer"
                    >
                        <i data-lucide="shopping-cart" class="w-4 h-4"></i>
                        <span>Tetapkan Kepemilikan Sekolah</span>
                    </button>
                </div>
            </div>
        @elseif($inventory->status === 'sold')
            <!-- State 2: Sold but not yet assigned to operational unit -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 p-4 rounded-xl bg-blue-50/50 border border-blue-200">
                <div class="flex items-start gap-3">
                    <div class="p-2 rounded-lg bg-blue-100 text-blue-700 shrink-0 mt-0.5">
                        <i data-lucide="building-2" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h4 class="text-xs font-bold text-blue-900">Dimiliki oleh {{ $inventory->school?->name }} (Menunggu BAST Fisik)</h4>
                        <p class="text-xs text-blue-800/90 mt-0.5 leading-relaxed">
                            Unit telah sah dimiliki sekolah. Catat BAST serah terima fisik saat barang tiba di sekolah untuk memulai garansi 1 tahun sekaligus mengaktifkan unit secara otomatis (siap pakai).
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    @if(! $inventory->handover_date)
                        <button
                            type="button"
                            @click="handoverModalOpen = true"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-xl bg-amber-600 text-white hover:bg-amber-700 shadow-2xs transition-colors cursor-pointer"
                        >
                            <i data-lucide="file-check" class="w-4 h-4"></i>
                            <span>Catat BAST &amp; Aktifkan Unit</span>
                        </button>
                    @endif
                </div>
            </div>
        @elseif($inventory->status === 'assigned')
            <!-- State 3: Assigned to operational unit (awaiting BAST or legacy activation) -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 p-4 rounded-xl bg-indigo-50/50 border border-indigo-200">
                <div class="flex items-start gap-3">
                    <div class="p-2 rounded-lg bg-indigo-100 text-indigo-700 shrink-0 mt-0.5">
                        <i data-lucide="radio" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h4 class="text-xs font-bold text-indigo-900">Terhubung ke Unit Sekolah: {{ $inventory->device?->name }} ({{ $inventory->device?->code }})</h4>
                        <p class="text-xs text-indigo-800/90 mt-0.5 leading-relaxed">
                            @if(! $inventory->handover_date)
                                Unit telah terhubung ke perangkat sekolah. Catat BAST serah terima fisik untuk memulai garansi 1 tahun sekaligus menandai unit aktif operasional.
                            @else
                                BAST fisik sudah tercatat. Klik Aktivasi Operasional untuk menyelaraskan status unit menjadi aktif operasional.
                            @endif
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    @if(! $inventory->handover_date)
                        <button
                            type="button"
                            @click="handoverModalOpen = true"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-xl bg-amber-600 text-white hover:bg-amber-700 shadow-2xs transition-colors cursor-pointer"
                        >
                            <i data-lucide="file-check" class="w-4 h-4"></i>
                            <span>Catat BAST &amp; Aktifkan Unit</span>
                        </button>
                    @else
                        <button
                            type="button"
                            @click="activateModalOpen = true"
                            class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold rounded-xl bg-[#0c3c26] text-white hover:bg-[#092d1c] shadow-2xs transition-colors cursor-pointer"
                        >
                            <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                            <span>Aktivasi Operasional</span>
                        </button>
                    @endif
                </div>
            </div>
        @elseif($inventory->status === 'activated')
            <!-- State 4: Fully Activated -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 p-4 rounded-xl bg-emerald-50/50 border border-emerald-200">
                <div class="flex items-start gap-3">
                    <div class="p-2 rounded-lg bg-emerald-100 text-emerald-700 shrink-0 mt-0.5">
                        <i data-lucide="check-circle-2" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h4 class="text-xs font-bold text-emerald-950">Unit Aktif Operasional di {{ $inventory->school?->name }}</h4>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ $inventory->warranty_status_badge_class }}">
                                Garansi: {{ $inventory->warranty_status_label }}
                            </span>
                        </div>
                        <p class="text-xs text-emerald-800/90 mt-0.5 leading-relaxed">
                            Unit aktif sebagai <strong class="font-mono">{{ $inventory->device?->name ?? 'Unit Trainer Kit' }} ({{ $inventory->device?->code ?? '—' }})</strong> dan siap digunakan untuk kegiatan pembelajaran praktikum ATPH 4.0.
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    @if($inventory->handover_date)
                        <button
                            type="button"
                            @click="warrantyModalOpen = true"
                            class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 transition-colors cursor-pointer"
                        >
                            <i data-lucide="calendar" class="w-3.5 h-3.5 text-slate-400"></i>
                            <span>Koreksi Garansi</span>
                        </button>
                    @else
                        <button
                            type="button"
                            @click="handoverModalOpen = true"
                            class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-xl bg-amber-600 text-white hover:bg-amber-700 shadow-2xs transition-colors cursor-pointer"
                        >
                            <i data-lucide="file-check" class="w-3.5 h-3.5"></i>
                            <span>Catat BAST Fisik</span>
                        </button>
                    @endif
                </div>
            </div>
        @elseif($inventory->status === 'maintenance')
            <!-- State 5: Maintenance -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 p-4 rounded-xl bg-amber-50/60 border border-amber-200">
                <div class="flex items-start gap-3">
                    <div class="p-2 rounded-lg bg-amber-100 text-amber-800 shrink-0 mt-0.5">
                        <i data-lucide="wrench" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h4 class="text-xs font-bold text-amber-950">Unit Sedang Dalam Perawatan / Perbaikan</h4>
                        <p class="text-xs text-amber-800 mt-0.5 leading-relaxed">
                            Hardware ini dinonaktifkan sementara dari aktivitas praktikum karena proses servis sensor atau kalibrasi kelistrikan.
                        </p>
                    </div>
                </div>
                <div class="shrink-0">
                    <button
                        type="button"
                        @click="editModalOpen = true"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-xl bg-amber-600 text-white hover:bg-amber-700 transition-colors cursor-pointer"
                    >
                        <i data-lucide="edit-3" class="w-4 h-4"></i>
                        <span>Ubah Status Perawatan</span>
                    </button>
                </div>
            </div>
        @elseif($inventory->status === 'decommissioned')
            <!-- State 6: Decommissioned -->
            <div class="flex items-start gap-3 p-4 rounded-xl bg-rose-50/50 border border-rose-200 text-xs text-rose-900">
                <i data-lucide="archive" class="w-5 h-5 text-rose-600 shrink-0 mt-0.5"></i>
                <div>
                    <h4 class="font-bold">Unit Dipensiunkan (Purna-Tugas)</h4>
                    <p class="text-rose-700 mt-0.5 leading-relaxed">
                        Unit ini telah diarsipkan dan tidak lagi aktif digunakan untuk operasional praktikum maupun layanan garansi.
                    </p>
                </div>
            </div>
        @endif
    </div>
    @endif

    <!-- Information Grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Col 1 & 2: Hardware & Ownership Details -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Hardware Spec Card -->
            <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2 text-slate-900 font-bold text-sm">
                        <i data-lucide="cpu" class="w-4 h-4 text-[#0c3c26]"></i>
                        <span>Spesifikasi Hardware & Registri Pabrik</span>
                    </div>
                    <span class="text-[11px] text-slate-400 font-mono">ID: #{{ $inventory->id }}</span>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 gap-4 text-xs">
                    <div>
                        <span class="text-slate-400 block text-[11px]">Nomor Seri Fisik</span>
                        <span class="font-mono font-bold text-slate-900 text-sm">{{ $inventory->serial_number }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Model Trainer Kit</span>
                        <span class="font-semibold text-slate-800">{{ $inventory->model_name }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Revisi Hardware</span>
                        <span class="font-mono text-slate-800">{{ $inventory->hardware_revision ?? 'rev1.0' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Waktu Pendaftaran</span>
                        <span class="font-tabular text-slate-800">{{ $inventory->registered_at?->translatedFormat('d M Y, H:i') ?? '—' }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 block text-[11px]">Pendaftar (Operator QC)</span>
                        <span class="text-slate-800">{{ $inventory->registeredBy?->name ?? 'Sistem' }}</span>
                    </div>
                </div>

                @if($inventory->notes)
                    <div class="pt-3 border-t border-slate-100 text-xs">
                        <span class="text-slate-400 block text-[11px] mb-1">Catatan Tambahan:</span>
                        <p class="text-slate-700 bg-slate-50 p-3 rounded-xl whitespace-pre-line">{{ $inventory->notes }}</p>
                    </div>
                @endif
            </div>

            <!-- Ownership & School Binding Card -->
            <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2 text-slate-900 font-bold text-sm">
                        <i data-lucide="building-2" class="w-4 h-4 text-blue-600"></i>
                        <span>Kepemilikan Sekolah & Dokumen Penjualan</span>
                    </div>
                </div>

                @if($inventory->school)
                    <div class="space-y-4 text-xs">
                        <div class="flex items-start justify-between p-3.5 rounded-xl bg-blue-50/50 border border-blue-100">
                            <div>
                                <span class="text-blue-600 text-[11px] font-semibold uppercase tracking-wider block">Institusi Pemilik Saat Ini</span>
                                <h3 class="text-sm font-bold text-slate-900 mt-0.5">{{ $inventory->school->name }}</h3>
                                <p class="text-slate-500 text-[11px] mt-0.5">
                                    NPSN: {{ $inventory->school->npsn ?? '—' }} • {{ $inventory->school->city }}, {{ $inventory->school->province }}
                                </p>
                            </div>
                            <a
                                href="{{ route('master.schools.show', $inventory->school) }}"
                                class="inline-flex items-center gap-1 px-2.5 py-1 text-[11px] font-semibold text-blue-700 bg-white border border-blue-200 rounded-lg hover:bg-blue-50 transition-colors"
                            >
                                <span>Profil Sekolah</span>
                                <i data-lucide="arrow-right" class="w-3 h-3"></i>
                            </a>
                        </div>

                        <!-- Sale Records History -->
                        <div>
                            <span class="text-slate-500 font-semibold text-xs block mb-2">Riwayat Berkas & Transaksi Penjualan</span>
                            <div class="border border-slate-200 rounded-xl overflow-hidden divide-y divide-slate-100">
                                @forelse($inventory->saleRecords as $sale)
                                    <div class="p-3 text-xs flex items-center justify-between hover:bg-slate-50 transition-colors">
                                        <div>
                                            <div class="font-mono font-semibold text-slate-900">{{ $sale->sale_reference }}</div>
                                            <div class="text-[11px] text-slate-500">
                                                Sekolah: {{ $sale->school?->name }} • Dicatat oleh: {{ $sale->soldBy?->name ?? 'Admin' }}
                                            </div>
                                            @if($sale->notes)
                                                <div class="text-[11px] text-slate-400 italic mt-0.5">{{ $sale->notes }}</div>
                                            @endif
                                        </div>
                                        <div class="text-right text-[11px] text-slate-500 font-tabular">
                                            {{ $sale->sold_at?->translatedFormat('d M Y') ?? '—' }}
                                        </div>
                                    </div>
                                @empty
                                    <div class="p-4 text-center text-slate-400 text-xs">Belum ada dokumen penjualan resmi.</div>
                                @endforelse
                            </div>
                        </div>
                    </div>
                @else
                    <div class="text-center py-6 text-xs text-slate-500 space-y-2">
                        <i data-lucide="package-search" class="w-8 h-8 mx-auto text-slate-300"></i>
                        @if($inventory->isPendingRegistration())
                            <p class="font-medium text-amber-800">Unit Menunggu Scan Registrasi QR</p>
                            <p class="text-slate-400 text-[11px] max-w-sm mx-auto">
                                Unit ini belum melalui scan verifikasi melalui Bitanic Scanner sehingga belum dapat dijual atau dialokasikan ke sekolah.
                            </p>
                        @else
                            <p class="font-medium text-slate-700">Unit Berstatus Stok Pabrik / Gudang Pusat</p>
                            <p class="text-slate-400 text-[11px] max-w-sm mx-auto">
                                Unit ini belum dialokasikan ke sekolah manapun. Klik tombol "Tetapkan Kepemilikan Sekolah" di atas untuk mencatat penjualan atau transfer unit.
                            </p>
                        @endif
                    </div>
                @endif
            </div>

            <!-- Physical Handover & 1-Year Warranty Card (DEVICE-04-03) -->
            <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2 text-slate-900 font-bold text-sm">
                        <i data-lucide="shield-check" class="w-4 h-4 text-amber-600"></i>
                        <span>Serah Terima Fisik (BAST) &amp; Garansi Hardware</span>
                    </div>
                    <div>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ $inventory->warranty_status_badge_class }}">
                            Garansi: {{ $inventory->warranty_status_label }}
                        </span>
                    </div>
                </div>

                @if($inventory->school_id && $inventory->handover_date)
                    <div class="space-y-4 text-xs">
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3.5">
                            <div>
                                <span class="text-slate-400 block text-[11px]">Nomor Dokumen BAST</span>
                                <span class="font-mono font-bold text-slate-900">{{ $inventory->handover?->bast_number ?? '—' }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[11px]">Tanggal Serah Terima</span>
                                <span class="font-tabular font-medium text-slate-800">{{ $inventory->handover_date?->translatedFormat('d M Y') ?? '—' }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[11px]">Pihak Penerima (Sekolah)</span>
                                <span class="font-medium text-slate-800">{{ $inventory->handover?->recipient_name ?? '—' }}</span>
                                @if($inventory->handover?->recipient_title)
                                    <span class="text-[10px] text-slate-400 block">{{ $inventory->handover->recipient_title }}</span>
                                @endif
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[11px]">Mulai Garansi Resmi</span>
                                <span class="font-tabular font-semibold text-emerald-700">{{ $inventory->warranty_start_date?->format('d/m/Y') ?? '—' }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[11px]">Berakhir Garansi (1 Tahun)</span>
                                <span class="font-tabular font-semibold text-slate-900">{{ $inventory->warranty_expiration_date?->format('d/m/Y') ?? '—' }}</span>
                            </div>
                            <div>
                                <span class="text-slate-400 block text-[11px]">Petugas Pencatat</span>
                                <span class="text-slate-800">{{ $inventory->handover?->recordedBy?->name ?? 'Super Administrator' }}</span>
                            </div>
                        </div>

                        <!-- Warranty Correction History -->
                        @if($inventory->warrantyLogs->isNotEmpty())
                            <div class="pt-2">
                                <span class="text-slate-500 font-semibold text-xs block mb-2">Riwayat Koreksi Tanggal Garansi</span>
                                <div class="border border-slate-200 rounded-xl overflow-hidden divide-y divide-slate-100">
                                    @foreach($inventory->warrantyLogs as $wLog)
                                        <div class="p-3 text-xs flex items-start justify-between hover:bg-slate-50 transition-colors">
                                            <div class="space-y-0.5">
                                                <div class="font-medium text-slate-900 flex items-center gap-2">
                                                    <span class="font-tabular text-slate-500 line-through">{{ $wLog->old_start_date?->format('d/m/Y') ?? '—' }}</span>
                                                    <i data-lucide="arrow-right" class="w-3.5 h-3.5 text-slate-400"></i>
                                                    <span class="font-tabular font-bold text-slate-900">{{ $wLog->new_start_date?->format('d/m/Y') }}</span>
                                                    <span class="text-[10px] text-slate-400 font-tabular">(Exp: {{ $wLog->new_expiration_date?->format('d/m/Y') }})</span>
                                                </div>
                                                <p class="text-[11px] text-slate-600 italic">"{{ $wLog->reason }}"</p>
                                                <div class="text-[10px] text-slate-400">
                                                    Oleh: {{ $wLog->user?->name ?? 'Superuser' }} • {{ $wLog->created_at?->format('d/m/Y, H:i') }}
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                @elseif($inventory->school_id)
                    <div class="text-center py-6 text-xs text-slate-500 space-y-2">
                        <i data-lucide="file-clock" class="w-8 h-8 mx-auto text-amber-400"></i>
                        <p class="font-medium text-slate-700">Belum Ada Dokumen Serah Terima (BAST)</p>
                        <p class="text-slate-400 text-[11px] max-w-sm mx-auto">
                            Unit telah dimiliki oleh sekolah <strong class="text-slate-700">{{ $inventory->school->name }}</strong>, namun BAST fisik dan tanggal mulai garansi 1 tahun belum dicatat oleh Superuser.
                        </p>
                        <div class="pt-2">
                            <button
                                type="button"
                                @click="handoverModalOpen = true"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-xl bg-amber-600 text-white hover:bg-amber-700 transition-colors cursor-pointer"
                            >
                                <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                                <span>Catat BAST Sekarang</span>
                            </button>
                        </div>
                    </div>
                @else
                    <div class="text-center py-6 text-xs text-slate-400">
                        <p>Unit berstatus stok pabrik. Penetapan sekolah dan BAST diperlukan sebelum garansi dapat dimulai.</p>
                    </div>
                @endif
            </div>

        </div>

        <!-- Col 3: QR Code Label & Lifecycle Audit Trail Timeline -->
        <div class="space-y-6">
            @php
                $qrSpecUrl = rtrim((string) config('app.url'), '/').route('kit.spec', ['serial' => $inventory->serial_number], false);
                $stkColor = $trainerKitConfig['sticker_accent_color'];
            @endphp
            <div
                x-data="{
                    qrUrl: @js($qrSpecUrl),
                    serial: @js($inventory->serial_number),
                    model: @js($inventory->model_name),
                    revision: @js($inventory->hardware_revision ?? 'rev2.0'),
                    qrDataUrl: '',
                    init() {
                        const renderQr = () => {
                            if (window.QRCode) {
                                window.QRCode.toDataURL(this.qrUrl, {
                                    width: 240,
                                    margin: 1,
                                    color: { dark: '#0f172a', light: '#ffffff' }
                                }).then(url => { this.qrDataUrl = url; });
                            } else {
                                setTimeout(renderQr, 80);
                            }
                        };
                        renderQr();
                    },
                    printSticker() {
                        window.bitanicPrintQrSticker?.(this.serial, this.model, this.qrDataUrl, null, this.revision);
                    },
                    downloadSticker() {
                        window.bitanicDownloadQrStickerPng?.(this.serial, this.model, this.qrDataUrl, null, this.revision);
                    }
                }"
                class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs space-y-4"
            >
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2 text-slate-900 font-bold text-sm">
                        <i data-lucide="qr-code" class="w-4 h-4 text-[#0c3c26]"></i>
                        <span>Stiker QR Unit</span>
                    </div>
                    <a
                        href="{{ $qrSpecUrl }}"
                        target="_blank"
                        class="text-[11px] font-semibold text-emerald-700 hover:underline"
                    >
                        Buka Kartu Spec ↗
                    </a>
                </div>

                <div class="rounded-xl overflow-hidden shadow-2xs border-2 bg-white" style="border-color: {{ $stkColor }};">
                    <div class="px-3 py-1.5 text-white flex items-center justify-between gap-2" style="background-color: {{ $stkColor }};">
                        <span class="text-[10px] font-extrabold tracking-wider uppercase truncate">{{ $trainerKitConfig['sticker_header_title'] }}</span>
                        @if(!empty($trainerKitConfig['sticker_header_badge']))
                            <span class="text-[9px] font-bold px-1.5 py-0.5 rounded-full bg-white/20 whitespace-nowrap">{{ $trainerKitConfig['sticker_header_badge'] }}</span>
                        @endif
                    </div>
                    <div class="p-3 flex items-center gap-3">
                        <div class="p-1.5 rounded-lg border border-slate-200 bg-white shrink-0">
                            <img
                                x-show="qrDataUrl"
                                x-cloak
                                :src="qrDataUrl"
                                alt="QR Code {{ $inventory->serial_number }}"
                                class="w-20 h-20 object-contain"
                            >
                            <div x-show="!qrDataUrl" class="w-20 h-20 flex items-center justify-center text-[10px] text-slate-400">
                                Memuat...
                            </div>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="font-mono text-[11px] font-extrabold text-slate-900 break-all leading-tight">{{ $inventory->serial_number }}</div>
                            <div class="text-[10px] font-semibold text-slate-500 mt-0.5 truncate">{{ $inventory->model_name }} · <span class="font-mono">{{ $inventory->hardware_revision ?? 'rev2.0' }}</span></div>
                            @if($trainerKitConfig['sticker_show_specs'])
                                <div class="mt-1.5 pt-1.5 border-t border-slate-200 space-y-0.5 text-[9px]">
                                    @if(!empty($trainerKitConfig['sticker_spec_sensor']))<div class="flex justify-between gap-2"><span class="text-slate-400">Sensor</span><span class="font-semibold text-slate-800 truncate">{{ $trainerKitConfig['sticker_spec_sensor'] }}</span></div>@endif
                                    @if(!empty($trainerKitConfig['sticker_spec_comm']))<div class="flex justify-between gap-2"><span class="text-slate-400">Komunikasi</span><span class="font-semibold text-slate-800 truncate">{{ $trainerKitConfig['sticker_spec_comm'] }}</span></div>@endif
                                    @if(!empty($trainerKitConfig['sticker_spec_actuator']))<div class="flex justify-between gap-2"><span class="text-slate-400">Aktuator</span><span class="font-semibold text-slate-800 truncate">{{ $trainerKitConfig['sticker_spec_actuator'] }}</span></div>@endif
                                </div>
                            @endif
                        </div>
                    </div>
                    @if(!empty($trainerKitConfig['sticker_footer_text']))
                        <div class="px-2.5 py-1 bg-slate-50 border-t border-slate-200 text-center text-[9px] font-bold truncate" style="color: {{ $stkColor }};">
                            {{ $trainerKitConfig['sticker_footer_text'] }}
                        </div>
                    @endif
                </div>

                <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="downloadSticker()"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-xl border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 transition-colors cursor-pointer"
                    >
                        <i data-lucide="download" class="w-3.5 h-3.5"></i>
                        <span>Unduh PNG</span>
                    </button>
                    <button
                        type="button"
                        @click="printSticker()"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-2 text-xs font-semibold rounded-xl bg-[#0c3c26] text-white hover:bg-[#092d1c] transition-colors cursor-pointer"
                    >
                        <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                        <span>Cetak Stiker</span>
                    </button>
                </div>
            </div>

            <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2 text-slate-900 font-bold text-sm">
                        <i data-lucide="history" class="w-4 h-4 text-slate-600"></i>
                        <span>Audit Siklus Hidup (Lifecycle)</span>
                    </div>
                    <span class="text-[11px] text-slate-400 font-tabular">{{ $inventory->lifecycleLogs->count() }} Peristiwa</span>
                </div>

                <div class="relative pl-4 space-y-4 before:absolute before:left-1.5 before:top-2 before:bottom-2 before:w-0.5 before:bg-slate-200">
                    @forelse($inventory->lifecycleLogs as $log)
                        <div class="relative text-xs group">
                            <!-- Bullet -->
                            <div class="absolute -left-4 top-1 w-2.5 h-2.5 rounded-full border-2 border-white bg-slate-400 group-first:bg-[#0c3c26]"></div>

                            <div class="space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-slate-900 text-xs font-mono">{{ $log->action }}</span>
                                    <span class="text-[10px] text-slate-400 font-tabular">{{ $log->created_at?->format('d/m/Y, H:i') }}</span>
                                </div>

                                @if($log->from_status !== $log->to_status)
                                    <div class="flex items-center gap-1.5 text-[11px] text-slate-500 font-mono">
                                        <span>{{ $log->from_status ?? 'awal' }}</span>
                                        <i data-lucide="arrow-right" class="w-3 h-3 text-slate-400"></i>
                                        <span class="font-semibold text-slate-800">{{ $log->to_status }}</span>
                                    </div>
                                @endif

                                @if($log->details)
                                    <p class="text-[11px] text-slate-600 leading-relaxed bg-slate-50 p-2 rounded-lg">
                                        {{ $log->details }}
                                    </p>
                                @endif

                                <div class="text-[10px] text-slate-400">
                                    Oleh: <span class="font-medium text-slate-600">{{ $log->user?->name ?? 'Sistem' }}</span>
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-slate-400 py-3">Belum ada riwayat tercatat.</p>
                    @endforelse
                </div>
            </div>

            <!-- Danger Zone: Delete unregistered or factory stock -->
            @if(in_array($inventory->status, ['pending_registration', 'registered'], true) && $inventory->saleRecords->isEmpty())
                <div class="p-4 rounded-2xl border border-rose-200 bg-rose-50/60 space-y-3 text-xs">
                    <div class="flex items-center gap-2 text-rose-800 font-bold">
                        <i data-lucide="alert-octagon" class="w-4 h-4"></i>
                        <span>Hapus Unit Pabrik</span>
                    </div>
                    <p class="text-rose-700 text-[11px] leading-relaxed">
                        Unit ini belum memiliki riwayat penjualan ataupun penugasan sekolah. Anda dapat menghapusnya secara aman dari registri inventaris.
                    </p>
                    <button
                        type="button"
                        @click="$dispatch('open-confirm-modal', {
                            actionUrl: '{{ route('master.trainer-kits.destroy', $inventory) }}',
                            method: 'DELETE',
                            theme: 'danger',
                            countdown: 5,
                            title: 'Hapus Unit Trainer Kit Pabrik',
                            badge: 'Tindakan Kritis & Permanen',
                            itemName: '{{ $inventory->serial_number }} (Batch {{ $inventory->batch_code }})',
                            itemDetails: 'Menghapus nomor seri unit trainer kit ini dari registri pabrik secara permanen. Tindakan ini tidak dapat dibatalkan.',
                            confirmText: 'Ya, Hapus Permanen Sekarang'
                        })"
                        class="w-full py-2 px-3 text-xs font-semibold text-rose-700 hover:text-white bg-white hover:bg-rose-600 border border-rose-300 rounded-xl transition-colors cursor-pointer"
                    >
                        Hapus dari Inventaris
                    </button>
                </div>
            @endif
        </div>
    </div>

    <!-- Edit Metadata Modal -->
    <div x-show="editModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity"></div>
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl border border-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-sm font-bold text-slate-900">Edit Spesifikasi Unit</h3>
                    <button type="button" @click="editModalOpen = false" class="text-slate-400 hover:text-slate-600">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>
                <form method="POST" action="{{ route('master.trainer-kits.update', $inventory) }}" class="space-y-3.5">
                    @csrf
                    @method('PUT')

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Model Name</label>
                            <input
                                type="text"
                                name="model_name"
                                value="{{ old('model_name', $inventory->model_name) }}"
                                required
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800"
                            >
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Hardware Revision</label>
                            <input
                                type="text"
                                name="hardware_revision"
                                value="{{ old('hardware_revision', $inventory->hardware_revision) }}"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono"
                            >
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Status Operasional</label>
                        <select
                            name="status"
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800"
                        >
                                <option value="pending_registration" {{ $inventory->status === 'pending_registration' ? 'selected' : '' }}>Belum Diregistrasi (Pending QR)</option>
                                <option value="registered" {{ $inventory->status === 'registered' ? 'selected' : '' }}>Stok Pabrik (Registered)</option>
                                <option value="sold" {{ $inventory->status === 'sold' ? 'selected' : '' }}>Terjual (Sold)</option>
                                <option value="assigned" {{ $inventory->status === 'assigned' ? 'selected' : '' }}>Terhubung Unit Aktif (Assigned)</option>
                                <option value="activated" {{ $inventory->status === 'activated' ? 'selected' : '' }}>Aktif Operasional (Activated)</option>
                                <option value="maintenance" {{ $inventory->status === 'maintenance' ? 'selected' : '' }}>Perawatan (Maintenance)</option>
                                <option value="decommissioned" {{ $inventory->status === 'decommissioned' ? 'selected' : '' }}>Dipensiunkan (Decommissioned)</option>
                            </select>
                        </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Tambahan</label>
                        <textarea
                            name="notes"
                            rows="3"
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl p-3 text-slate-800"
                        >{{ old('notes', $inventory->notes) }}</textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="editModalOpen = false" class="px-3.5 py-2 text-xs font-medium text-slate-600 rounded-xl border border-slate-200 hover:bg-slate-50">Batal</button>
                        <button type="submit" class="px-4 py-2 text-xs font-semibold text-white bg-[#0c3c26] rounded-xl hover:bg-[#092d1c]">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Sale & Ownership Modal -->
    <div x-show="saleModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity"></div>
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl border border-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-sm font-bold text-slate-900">Tetapkan Kepemilikan Sekolah</h3>
                    <button type="button" @click="saleModalOpen = false" class="text-slate-400 hover:text-slate-600">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>
                <form method="POST" action="{{ route('master.trainer-kits.sale', $inventory) }}" class="space-y-3.5">
                    @csrf

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">
                            Pilih Institusi Sekolah Mitra <span class="text-rose-500">*</span>
                        </label>
                        <select
                            name="school_id"
                            required
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:bg-white"
                        >
                            <option value="">-- Pilih Sekolah --</option>
                            @foreach($schools as $sch)
                                <option value="{{ $sch->id }}" {{ $inventory->school_id === $sch->id ? 'selected' : '' }}>
                                    {{ $sch->name }} (NPSN: {{ $sch->npsn ?? '—' }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">
                                No. Referensi Transaksi / PO <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                name="sale_reference"
                                required
                                value="{{ old('sale_reference', $suggestedSaleReference) }}"
                                placeholder="Contoh: PO-2026-0042 / BAST-SMK"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono focus:bg-white focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500"
                            >
                            <span class="text-[10px] text-slate-400 mt-1 block">Nomor PO otomatis dibuat sistem. Dapat disesuaikan bila perlu.</span>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal Transaksi</label>
                            <input
                                type="text"
                                data-datepicker
                                name="sold_at"
                                value="{{ date('Y-m-d') }}"
                                placeholder="DD/MM/YYYY"
                                class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono"
                            >
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Tambahan</label>
                        <textarea
                            name="notes"
                            rows="2"
                            placeholder="Catatan pengiriman, kontak perwakilan sekolah, dsb..."
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl p-3 text-slate-800"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="saleModalOpen = false" class="px-3.5 py-2 text-xs font-medium text-slate-600 rounded-xl border border-slate-200 hover:bg-slate-50">Batal</button>
                        <button type="submit" class="px-4 py-2 text-xs font-semibold text-white bg-blue-600 rounded-xl hover:bg-blue-700">Simpan Kepemilikan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>



    <!-- Activation Confirmation Modal -->
    <div x-show="activateModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity"></div>
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <i data-lucide="check-circle-2" class="w-5 h-5 text-emerald-600"></i>
                        <h3 class="text-sm font-bold text-slate-900">Konfirmasi Aktivasi Unit</h3>
                    </div>
                    <button type="button" @click="activateModalOpen = false" class="text-slate-400 hover:text-slate-600">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                <div class="space-y-3 text-xs text-slate-600 leading-relaxed">
                    <p>
                        Unit dengan nomor seri <strong class="text-slate-900 font-mono">{{ $inventory->serial_number }}</strong> akan diaktifkan untuk sekolah <strong class="text-slate-900">{{ $inventory->school?->name }}</strong>.
                    </p>
                    <div class="p-3 bg-emerald-50 rounded-xl border border-emerald-200 text-emerald-800 text-[11px]">
                        Status unit akan berubah menjadi <strong>Aktif Operasional (Activated)</strong> dan siap digunakan untuk kegiatan belajar praktikum ATPH 4.0.
                    </div>
                </div>

                <form method="POST" action="{{ route('master.trainer-kits.activate', $inventory) }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Aktivasi (Opsional)</label>
                        <textarea
                            name="notes"
                            rows="2"
                            placeholder="Catatan serah terima atau komisioning..."
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl p-3 text-slate-800"
                        ></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" @click="activateModalOpen = false" class="px-3.5 py-2 text-xs font-medium text-slate-600 rounded-xl border border-slate-200 hover:bg-slate-50">Batal</button>
                        <button type="submit" class="px-4 py-2 text-xs font-semibold text-white bg-[#0c3c26] rounded-xl hover:bg-[#092d1c]">Konfirmasi Aktivasi</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Handover & BAST Modal -->
    <div x-show="handoverModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity"></div>
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative bg-white rounded-2xl max-w-3xl w-full p-6 shadow-xl border border-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <i data-lucide="file-check" class="w-5 h-5 text-amber-600"></i>
                        <h3 class="text-sm font-bold text-slate-900">Catat Serah Terima (BAST) &amp; Mulai Garansi</h3>
                    </div>
                    <button type="button" @click="handoverModalOpen = false" class="text-slate-400 hover:text-slate-600">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                @php
                    $hasExistingLicense = $schoolLicense && $schoolLicense->terms->isNotEmpty();
                    $currentExpirationString = $hasExistingLicense ? ($licenseResolution['continuous_expiration_date']?->toDateString() ?? $schoolLicense->expiration_date?->toDateString()) : null;
                    $currentLicenseStatus = $hasExistingLicense ? ($licenseResolution['status'] ?? $schoolLicense->computed_status) : ($schoolLicense ? 'pending' : 'none');
                    $currentDaysRemaining = $hasExistingLicense ? ($licenseResolution['days_remaining'] ?? 0) : 0;
                @endphp

                <form
                    method="POST"
                    action="{{ route('master.trainer-kits.handover', $inventory) }}"
                    class="space-y-4"
                    x-data="{
                        handoverDate: '{{ date('Y-m-d') }}',
                        hasExistingLicense: @js($hasExistingLicense),
                        currentExpiration: @js($currentExpirationString),
                        currentStatus: @js($currentLicenseStatus),
                        currentDaysRemaining: @js($currentDaysRemaining),
                        get newExpiration() {
                            if (!this.handoverDate) return null;
                            const d = new Date(this.handoverDate);
                            if (isNaN(d.getTime())) return null;
                            d.setFullYear(d.getFullYear() + 1);
                            return d.toISOString().split('T')[0];
                        },
                        get effectiveExpiration() {
                            if (!this.hasExistingLicense || !this.currentExpiration) {
                                return this.newExpiration;
                            }
                            if (!this.newExpiration) return this.currentExpiration;
                            return this.newExpiration > this.currentExpiration ? this.newExpiration : this.currentExpiration;
                        },
                        get isFloorProtected() {
                            return this.hasExistingLicense && this.currentExpiration && this.newExpiration && this.currentExpiration >= this.newExpiration;
                        }
                    }"
                >
                    @csrf

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5 items-start">
                        <!-- Left Column: Data Dokumen BAST & Fisik Hardware -->
                        <div class="space-y-3">
                            <div class="flex items-center gap-1.5 pb-1 border-b border-slate-100">
                                <i data-lucide="file-text" class="w-3.5 h-3.5 text-slate-500"></i>
                                <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wide">Data Dokumen &amp; Penerima</span>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">
                                    Nomor Berita Acara Serah Terima (BAST) <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    type="text"
                                    name="bast_number"
                                    required
                                    value="{{ old('bast_number', $suggestedBastNumber) }}"
                                    placeholder="Contoh: BAST/2026/0001"
                                    class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono focus:bg-white focus:border-amber-500 focus:ring-1 focus:ring-amber-500"
                                >
                                <span class="text-[10px] text-slate-400 mt-0.5 block">Nomor BAST resmi dibuat otomatis oleh sistem.</span>
                            </div>

                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Tanggal BAST <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        data-datepicker
                                        name="handover_date"
                                        data-max-date="{{ date('Y-m-d') }}"
                                        value="{{ date('Y-m-d') }}"
                                        x-model="handoverDate"
                                        placeholder="DD/MM/YYYY"
                                        required
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800"
                                    >
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Mulai Garansi
                                    </label>
                                    <input
                                        type="text"
                                        data-datepicker
                                        name="warranty_start_date"
                                        value="{{ date('Y-m-d') }}"
                                        placeholder="DD/MM/YYYY"
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800"
                                    >
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Nama Penerima <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        name="recipient_name"
                                        required
                                        placeholder="Nama guru / staf"
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800"
                                    >
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Jabatan
                                    </label>
                                    <input
                                        type="text"
                                        name="recipient_title"
                                        placeholder="Contoh: Kepala Lab"
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800"
                                    >
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">
                                    No. Telp / WhatsApp Penerima
                                </label>
                                <input
                                    type="text"
                                    name="recipient_phone"
                                    placeholder="Contoh: 0812-3456-7890"
                                    class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-tabular"
                                >
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Tambahan (Opsional)</label>
                                <input
                                    type="text"
                                    name="notes"
                                    placeholder="Kondisi fisik kit saat diterima, kelengkapan kabel..."
                                    class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800"
                                >
                            </div>
                        </div>

                        <!-- Right Column: Identitas Sekolah & Dampak Lisensi LMS -->
                        <div class="space-y-3">
                            <div class="flex items-center gap-1.5 pb-1 border-b border-slate-100">
                                <i data-lucide="shield-check" class="w-3.5 h-3.5 text-emerald-600"></i>
                                <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wide">Institusi &amp; Lisensi LMS</span>
                            </div>

                            <!-- Recipient School Banner -->
                            <div class="p-3 bg-amber-50/60 rounded-xl border border-amber-200/80 text-xs text-amber-950">
                                <div class="flex items-center gap-2">
                                    <i data-lucide="building-2" class="w-4 h-4 text-amber-700 shrink-0"></i>
                                    <span class="font-bold">{{ $inventory->school?->name ?? 'Sekolah Penerima' }}</span>
                                </div>
                                <p class="text-[11px] text-amber-800/90 mt-1 leading-relaxed">
                                    Pencatatan BAST fisik ini resmi memulai <strong>Garansi Hardware 1 Tahun</strong> untuk unit ini dan memperbarui hak akses <strong>Lisensi LMS Sekolah</strong>.
                                </p>
                            </div>

                            <!-- Impact Preview Card -->
                            <div class="p-3.5 rounded-xl border bg-slate-50/80 border-slate-200 text-xs space-y-2">
                                <div class="flex items-center justify-between">
                                    <span class="font-semibold text-slate-700 flex items-center gap-1.5">
                                        <i data-lucide="shield" class="w-4 h-4 text-emerald-600"></i>
                                        <span>Estimasi Dampak Lisensi LMS</span>
                                    </span>
                                    <template x-if="hasExistingLicense">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold"
                                            :class="currentStatus === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'">
                                            Status: <span x-text="currentStatus === 'active' ? 'Aktif' : 'Kedaluwarsa'"></span>
                                        </span>
                                    </template>
                                </div>

                                <div class="text-[11px] text-slate-600 space-y-1">
                                    <template x-if="hasExistingLicense">
                                        <div>
                                            <div class="flex items-baseline justify-between py-1 border-b border-slate-200/60">
                                                <span class="text-slate-500">Masa Aktif Berjalan:</span>
                                                <span class="font-mono font-medium text-slate-800" x-text="currentExpiration ? (window.formatBitanicDate ? window.formatBitanicDate(currentExpiration) : currentExpiration) + ' (' + currentDaysRemaining + ' hari lagi)' : '—'"></span>
                                            </div>
                                            <div class="flex items-baseline justify-between py-1 border-b border-slate-200/60">
                                                <span class="text-slate-500">Tanggal Kedaluwarsa Baru:</span>
                                                <span class="font-mono font-bold text-emerald-700" x-text="effectiveExpiration ? (window.formatBitanicDate ? window.formatBitanicDate(effectiveExpiration) : effectiveExpiration) : '—'"></span>
                                            </div>
                                            <div class="pt-1 text-[11px]">
                                                <template x-if="isFloorProtected">
                                                     <p class="text-amber-700 flex items-start gap-1">
                                                         <i data-lucide="info" class="w-3.5 h-3.5 text-amber-600 shrink-0 mt-0.5"></i>
                                                         <span><strong>Floor Protection:</strong> Masa aktif saat ini lebih panjang dari BAST unit ini, sehingga tanggal kedaluwarsa tetap dipertahankan.</span>
                                                     </p>
                                                </template>
                                                <template x-if="!isFloorProtected">
                                                     <p class="text-emerald-700 flex items-start gap-1">
                                                         <i data-lucide="check" class="w-3.5 h-3.5 text-emerald-600 shrink-0 mt-0.5"></i>
                                                         <span>Masa aktif lisensi sekolah diperbarui menjadi 365 hari ke depan terhitung sejak tanggal BAST ini.</span>
                                                     </p>
                                                </template>
                                            </div>
                                        </div>
                                    </template>
                                    <template x-if="!hasExistingLicense">
                                        <div class="pt-1">
                                            <label class="flex items-start gap-2.5 p-2.5 rounded-lg border border-emerald-200 bg-emerald-50/60 cursor-pointer hover:bg-emerald-50 transition">
                                                <input
                                                    type="checkbox"
                                                    name="auto_activate_license"
                                                    value="1"
                                                    checked
                                                    class="rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500 mt-0.5"
                                                >
                                                <div class="text-[11px] leading-relaxed">
                                                    <span class="font-semibold text-emerald-900 block">Langsung aktifkan lisensi tahun pertama sekolah</span>
                                                    <span class="text-emerald-700">Masa aktif 1 tahun penuh akan otomatis berjalan terhitung sejak tanggal serah terima fisik (BAST) ini tanpa perlu aktivasi manual lagi di Master Lisensi.</span>
                                                </div>
                                            </label>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="handoverModalOpen = false" class="px-3.5 py-2 text-xs font-medium text-slate-600 rounded-xl border border-slate-200 hover:bg-slate-50">Batal</button>
                        <button type="submit" class="px-4 py-2 text-xs font-semibold text-white bg-amber-600 rounded-xl hover:bg-amber-700">Simpan BAST &amp; Aktifkan Garansi</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Warranty Correction Modal -->
    <div x-show="warrantyModalOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity"></div>
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <i data-lucide="calendar" class="w-5 h-5 text-slate-700"></i>
                        <h3 class="text-sm font-bold text-slate-900">Koreksi Tanggal Mulai Garansi</h3>
                    </div>
                    <button type="button" @click="warrantyModalOpen = false" class="text-slate-400 hover:text-slate-600">
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                <form method="POST" action="{{ route('master.trainer-kits.warranty.correct', $inventory) }}" class="space-y-3.5">
                    @csrf

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">
                            Tanggal Mulai Garansi Baru <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            data-datepicker
                            name="warranty_start_date"
                            value="{{ old('warranty_start_date', $inventory->warranty_start_date?->format('Y-m-d') ?? date('Y-m-d')) }}"
                            placeholder="DD/MM/YYYY"
                            required
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800"
                        >
                        <span class="text-[10px] text-slate-400">
                            Tanggal berakhir akan otomatis dihitung ulang (+1 tahun kalender).
                        </span>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">
                            Alasan Koreksi (Audit Trail) <span class="text-rose-500">*</span>
                        </label>
                        <textarea
                            name="correction_reason"
                            rows="3"
                            required
                            minlength="5"
                            placeholder="Jelaskan alasan koreksi tanggal garansi secara rinci..."
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl p-3 text-slate-800"
                        ></textarea>
                        <span class="text-[10px] text-slate-400">
                            Minimal 5 karakter. Alasan ini akan dicatat permanen dalam audit log sistem.
                        </span>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="warrantyModalOpen = false" class="px-3.5 py-2 text-xs font-medium text-slate-600 rounded-xl border border-slate-200 hover:bg-slate-50">Batal</button>
                        <button type="submit" class="px-4 py-2 text-xs font-semibold text-white bg-slate-800 rounded-xl hover:bg-slate-900">Simpan Koreksi</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@include('pages.master.trainer-kits.partials._sticker-print-script')

