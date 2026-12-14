@extends('layouts.app')

@section('content')
@php
    $kitCount = $license->school?->trainerKitInventories?->count() ?? 0;
    $handedOverKitCount = $license->school?->trainerKitInventories?->whereNotNull('handover_date')->count() ?? 0;
    $unhandedKits = $license->school?->trainerKitInventories?->whereNull('handover_date') ?? collect();
    $unhandedKitCount = $unhandedKits->count();
    $unhandedKit = $unhandedKits->first();

    if ($license->terms->isEmpty()) {
        if ($kitCount === 0) {
            $effectiveStatusLabel = 'Belum Ada Unit';
            $effectiveStatusClass = 'bg-slate-100 text-slate-600 border-slate-200';
            $effectiveStatusIcon = 'package-x';
        } elseif ($handedOverKitCount === 0) {
            $effectiveStatusLabel = 'Menunggu BAST';
            $effectiveStatusClass = 'bg-amber-50 text-amber-700 border-amber-200';
            $effectiveStatusIcon = 'clock';
        } else {
            $effectiveStatusLabel = 'Siap Diaktivasi';
            $effectiveStatusClass = 'bg-emerald-50 text-emerald-700 border-emerald-200';
            $effectiveStatusIcon = 'check-circle';
        }
    } else {
        $effectiveStatusLabel = $license->status_label;
        $effectiveStatusClass = $license->status_badge_class;
        $effectiveStatusIcon = $license->computed_status === 'active' ? 'check-circle-2' : 'alert-circle';
    }
@endphp
<div
    class="space-y-6"
    x-data="{
        showActivateModal: false,
        showRenewModal: false,
        showCorrectModal: false,
        showBatchBastModal: false,
    }"
>
    {{-- Breadcrumb & Navigation --}}
    <x-breadcrumb :items="[
        ['label' => \App\Support\BreadcrumbGroup::for('licenses')],
        ['label' => 'Lisensi LMS', 'url' => route('master.licenses.index')],
        ['label' => $license->license_number],
    ]" />

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-mono">
                    {{ $license->license_number }}
                </h1>
                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $effectiveStatusClass }}">
                    @if(isset($effectiveStatusIcon))
                        <i data-lucide="{{ $effectiveStatusIcon }}" class="w-3.5 h-3.5"></i>
                    @endif
                    <span>{{ $effectiveStatusLabel }}</span>
                </span>
                <span class="text-xs text-slate-400 font-sans">•</span>
                <span class="text-xs text-slate-500 font-sans font-medium">
                    {{ $license->entitlement_type === 'first_year_included' ? 'Bundling Perangkat Keras' : ucfirst($license->entitlement_type) }}
                </span>
            </div>
            <p class="text-xs sm:text-sm text-slate-600 mt-1 flex items-center gap-2">
                <i data-lucide="building-2" class="w-4 h-4 text-slate-400"></i>
                <span class="font-semibold text-slate-800">{{ $license->school->name ?? 'Sekolah Tidak Terdaftar' }}</span>
                <span class="text-slate-400">(NPSN: {{ $license->school->npsn ?? '—' }})</span>
            </p>
        </div>

        {{-- Action Buttons --}}
        <div class="flex items-center gap-2 flex-wrap">
            @if($unhandedKitCount >= 1)
                <button
                    type="button"
                    @click="showBatchBastModal = true"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-amber-600 text-white text-xs font-semibold shadow-xs hover:bg-amber-700 transition-colors cursor-pointer"
                >
                    <i data-lucide="{{ $unhandedKitCount > 1 ? 'layers' : 'file-check' }}" class="w-4 h-4"></i>
                    <span>{{ $unhandedKitCount > 1 ? "Catat BAST Kolektif ({$unhandedKitCount} Unit)" : "Catat BAST ({$unhandedKit->serial_number})" }}</span>
                </button>
            @endif

            @if($license->terms->isEmpty())
                @if($handedOverKitCount > 0)
                    <button
                        type="button"
                        @click="showActivateModal = true"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#0c3c26] text-white text-xs font-semibold shadow-xs hover:bg-[#0c3c26]/90 transition-colors cursor-pointer"
                    >
                        <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                        <span>Aktivasi Tahun Pertama</span>
                    </button>
                @elseif($unhandedKitCount === 0)
                    <button
                        type="button"
                        disabled
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-200 text-slate-400 text-xs font-semibold cursor-not-allowed shadow-none"
                        title="Aktivasi terkunci: Sekolah belum memiliki kepemilikan unit Trainer Kit"
                    >
                        <i data-lucide="lock" class="w-4 h-4 text-slate-400"></i>
                        <span>Aktivasi Terkunci (Belum Ada Unit)</span>
                    </button>
                @endif
            @else
                <button
                    type="button"
                    @click="showRenewModal = true"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-700 text-white text-xs font-semibold shadow-xs hover:bg-emerald-800 transition-colors"
                >
                    <i data-lucide="refresh-cw" class="w-4 h-4"></i>
                    <span>Perpanjang Tahunan</span>
                </button>

                <button
                    type="button"
                    @click="showCorrectModal = true"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-slate-700 text-xs font-semibold shadow-2xs hover:bg-slate-50 transition-colors"
                >
                    <i data-lucide="calendar" class="w-4 h-4 text-slate-500"></i>
                    <span>Koreksi Tanggal</span>
                </button>
            @endif
        </div>
    </div>

    <x-validation-errors title="Gagal memproses perubahan lisensi:" />



    {{-- Menunggu BAST Guidance Banner --}}
    @if($unhandedKitCount > 0)
        <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 shadow-2xs">
            <div class="flex items-start gap-2.5">
                <i data-lucide="clock" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
                <div>
                    <span class="font-bold block text-slate-900">
                        @if($unhandedKitCount > 1)
                            {{ $unhandedKitCount }} Unit Trainer Kit Menunggu Serah Terima Fisik (BAST) Kolektif
                        @else
                            Unit Trainer Kit Menunggu Serah Terima Fisik (BAST)
                        @endif
                    </span>
                    <span class="text-amber-800">
                        @if($unhandedKitCount > 1)
                            Sekolah ini memiliki <strong>{{ $unhandedKitCount }} unit hardware</strong> yang belum menyelesaikan serah terima fisik ({{ $unhandedKits->pluck('serial_number')->implode(', ') }}). Anda dapat mencatat BAST secara sekaligus dalam 1 nomor berita acara.
                        @else
                            Sekolah ini telah memiliki kepemilikan unit hardware (<a href="{{ route('master.trainer-kits.show', $unhandedKit) }}" class="font-mono font-semibold underline hover:text-amber-950" title="Buka detail unit {{ $unhandedKit->serial_number }}">{{ $unhandedKit->serial_number }}</a>), namun belum menyelesaikan pencatatan serah terima fisik (BAST). Hak akses lisensi institusi akan siap diaktivasi setelah BAST tercatat resmi.
                        @endif
                    </span>
                </div>
            </div>
            @if($unhandedKitCount > 1)
                <button
                    type="button"
                    @click="showBatchBastModal = true"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-semibold text-xs shrink-0 self-start sm:self-auto transition-colors"
                >
                    <i data-lucide="layers" class="w-3.5 h-3.5"></i>
                    <span>Catat BAST Kolektif</span>
                </button>
            @else
                <button
                    type="button"
                    @click="showBatchBastModal = true"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-semibold text-xs shrink-0 self-start sm:self-auto transition-colors cursor-pointer"
                >
                    <i data-lucide="file-check" class="w-3.5 h-3.5"></i>
                    <span>Catat BAST Sekarang</span>
                </button>
            @endif
        </div>
    @endif

    {{-- Primary Info Grid --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        {{-- Status & Entitlement Overview --}}
        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
            <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                <i data-lucide="shield" class="w-4 h-4 text-[#0c3c26]"></i>
                <span>Informasi Hak Akses &amp; Validitas Lisensi</span>
            </h2>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 pt-2 border-t border-slate-100">
                <div>
                    <span class="text-[11px] font-medium text-slate-400 block">Status Operasional</span>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold border mt-1 {{ $effectiveStatusClass }}">
                        @if(isset($effectiveStatusIcon))
                            <i data-lucide="{{ $effectiveStatusIcon }}" class="w-3 h-3"></i>
                        @endif
                        <span>{{ $effectiveStatusLabel }}</span>
                    </span>
                </div>

                <div>
                    <span class="text-[11px] font-medium text-slate-400 block">Tanggal Efektif Mulai</span>
                    <span class="font-tabular text-xs font-semibold text-slate-800 mt-1 block">
                        {{ $license->start_date ? $license->start_date->format('d/m/Y') : '—' }}
                    </span>
                </div>

                <div>
                    <span class="text-[11px] font-medium text-slate-400 block">Tanggal Kedaluwarsa</span>
                    <span class="font-tabular text-xs font-semibold text-slate-800 mt-1 block">
                        {{ $license->expiration_date ? $license->expiration_date->format('d/m/Y') : '—' }}
                    </span>
                    <span class="text-[10px] text-slate-400">Pukul 00:00:00 WIB</span>
                </div>

                <div>
                    <span class="text-[11px] font-medium text-slate-400 block">Sisa Masa Aktif</span>
                    @if($license->computed_status === 'active')
                        <span class="font-tabular text-xs font-bold text-emerald-700 mt-1 block">
                            {{ $license->days_remaining }} hari tersisa
                        </span>
                    @elseif($license->computed_status === 'expired')
                        <span class="font-tabular text-xs font-bold text-rose-600 mt-1 block">
                            0 hari (Kedaluwarsa)
                        </span>
                    @else
                        <span class="text-xs text-slate-400 mt-1 block">—</span>
                    @endif
                </div>
            </div>

            <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-200/80 text-xs text-slate-600 space-y-1">
                <div class="flex items-center gap-1.5 font-semibold text-slate-700">
                    <i data-lucide="info" class="w-3.5 h-3.5 text-slate-500"></i>
                    <span>Ketentuan Hak Akses Lisensi [start_date, expiration_date)</span>
                </div>
                <p class="text-[11px] text-slate-500 leading-relaxed">
                    Lisensi berstatus <strong>Pending</strong> sebelum tanggal mulai, <strong>Aktif</strong> terhitung sejak tanggal mulai hingga pukul 23:59:59 sebelum tanggal kedaluwarsa, dan berstatus <strong>Kedaluwarsa</strong> tepat pada tanggal kedaluwarsa. Masa aktif dihitung penuh 1 tahun kalender dengan proteksi tahun kabisat (29 Feb &rarr; 28 Feb).
                </p>
            </div>
        </div>

        {{-- School Information Card --}}
        <div class="bg-white rounded-xl border border-slate-200/80 p-5 shadow-2xs space-y-3">
            <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                <i data-lucide="graduation-cap" class="w-4 h-4 text-slate-500"></i>
                <span>Profil Entitas Sekolah</span>
            </h2>

            <div class="space-y-2 text-xs pt-2 border-t border-slate-100">
                <div>
                    <span class="text-[11px] text-slate-400 block">Nama Sekolah:</span>
                    <span class="font-semibold text-slate-800">{{ $license->school->name ?? '—' }}</span>
                </div>
                <div>
                    <span class="text-[11px] text-slate-400 block">NPSN:</span>
                    <span class="font-mono text-slate-700">{{ $license->school->npsn ?? '—' }}</span>
                </div>
                <div>
                    <span class="text-[11px] text-slate-400 block">Status Sekolah:</span>
                    <span class="inline-flex items-center px-1.5 py-0.2 rounded text-[10px] font-semibold {{ $license->school->status === 'active' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600' }}">
                        {{ ucfirst($license->school->status ?? '—') }}
                    </span>
                </div>
                <div>
                    <span class="text-[11px] text-slate-400 block">Otorisasi Terakhir:</span>
                    <span class="text-slate-600">
                        {{ $license->lastAuthorizedBy->name ?? 'Sistem' }}
                        @if($license->last_authorized_at)
                            <span class="text-slate-400 font-tabular">({{ $license->last_authorized_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB)</span>
                        @endif
                    </span>
                </div>
                <div class="pt-2 border-t border-slate-100">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-medium text-slate-400">Inventaris Trainer Kit:</span>
                        <a href="{{ route('master.trainer-kits.index', ['school_id' => $license->school_id]) }}" class="text-[11px] text-[#0c3c26] hover:underline font-semibold inline-flex items-center gap-1">
                            <span>Kelola Kit</span>
                            <i data-lucide="external-link" class="w-3 h-3"></i>
                        </a>
                    </div>
                    @if($handedOverKitCount > 0)
                        <div class="mt-1 flex items-center gap-1.5 text-xs text-emerald-700 font-medium">
                            <i data-lucide="check-circle" class="w-3.5 h-3.5 text-emerald-600"></i>
                            <span>{{ $handedOverKitCount }} unit telah BAST (Memenuhi syarat aktivasi)</span>
                        </div>
                        <div class="mt-0.5 text-[11px] text-slate-500 font-mono">
                            {{ $license->school->trainerKitInventories->whereNotNull('handover_date')->pluck('serial_number')->take(3)->implode(', ') }}
                            @if($handedOverKitCount > 3) (+{{ $handedOverKitCount - 3 }} lainnya) @endif
                        </div>
                    @elseif($kitCount > 0)
                        <div class="mt-1 flex items-center gap-1.5 text-xs text-amber-700 font-medium">
                            <i data-lucide="alert-triangle" class="w-3.5 h-3.5 text-amber-600"></i>
                            <span>{{ $kitCount }} unit terdaftar (Belum ada serah terima BAST)</span>
                        </div>
                    @else
                        <div class="mt-1 flex items-center gap-1.5 text-xs text-rose-700 font-medium">
                            <i data-lucide="alert-triangle" class="w-3.5 h-3.5 text-rose-600"></i>
                            <span>0 unit terdaftar (Belum memenuhi syarat)</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Terms History --}}
    <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden space-y-0">
        <div class="p-4 border-b border-slate-200/80 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <i data-lucide="layers" class="w-4 h-4 text-[#0c3c26]"></i>
                <h3 class="text-sm font-bold text-slate-900">Riwayat Penetapan Term Lisensi</h3>
            </div>
            <span class="text-xs text-slate-400 font-medium">Append-Only Term Ledger</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-600">
                <thead class="bg-slate-50/80 text-[11px] font-semibold text-slate-700 uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="py-2.5 px-4">Term</th>
                        <th class="py-2.5 px-4">Jenis Hak Akses</th>
                        <th class="py-2.5 px-4">Periode Efektif</th>
                        <th class="py-2.5 px-4">Status Term</th>
                        <th class="py-2.5 px-4">Otorisator</th>
                        <th class="py-2.5 px-4">Catatan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($license->terms as $term)
                        <tr class="hover:bg-slate-50/50">
                            <td class="py-3 px-4 font-mono font-bold text-slate-900 whitespace-nowrap">
                                Term #{{ $term->term_number }}
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="font-medium text-slate-800">{{ $term->term_type_label }}</span>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap font-tabular">
                                {{ $term->start_date->translatedFormat('d M Y') }} s.d. {{ $term->expiration_date->translatedFormat('d M Y') }}
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                @if($term->computed_status === 'active')
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        Aktif Berjalan
                                    </span>
                                @elseif($term->computed_status === 'pending')
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                        Menunggu Periode
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                        Tuntas
                                    </span>
                                @endif
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="text-slate-700">{{ $term->authorizer->name ?? 'Superuser' }}</span>
                                <div class="text-[10px] text-slate-400 font-tabular">{{ $term->created_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y H:i') }} WIB</div>
                            </td>
                            <td class="py-3 px-4 text-slate-500 max-w-xs truncate">
                                {{ $term->notes ?? '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 px-4 text-center text-slate-400 italic">
                                Belum ada riwayat term hak akses yang ditetapkan untuk lisensi ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Automated Email Notifications & Reminders (LICENSE-05-03) --}}
    <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden space-y-0">
        <div class="p-4 border-b border-slate-200/80 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <i data-lucide="mail" class="w-4 h-4 text-emerald-700"></i>
                <h3 class="text-sm font-bold text-slate-900">Riwayat Pengingat & Notifikasi Email Otomatis</h3>
            </div>
            <span class="text-xs text-slate-400 font-medium">H-14 Automated Dispatch</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-600">
                <thead class="bg-slate-50/80 text-[11px] font-semibold text-slate-700 uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="py-2.5 px-4">Tipe Pengingat</th>
                        <th class="py-2.5 px-4">Penerima (Admin Sekolah)</th>
                        <th class="py-2.5 px-4">Term Terkait</th>
                        <th class="py-2.5 px-4">Status Pengiriman</th>
                        <th class="py-2.5 px-4">Jadwal / Waktu Kirim</th>
                        <th class="py-2.5 px-4">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($license->notifications as $notif)
                        <tr class="hover:bg-slate-50/50">
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="font-medium text-slate-900">
                                    {{ $notif->notification_type === 'reminder_h14' ? 'Pengingat H-14 Kedaluwarsa' : $notif->notification_type }}
                                </span>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <div class="font-semibold text-slate-800">{{ $notif->recipient_name ?: 'Admin Sekolah' }}</div>
                                <div class="text-[11px] text-slate-400 font-mono">{{ $notif->recipient_email }}</div>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap font-mono text-slate-700">
                                {{ $notif->term ? 'Term #' . $notif->term->term_number : '—' }}
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                @if($notif->status === 'sent')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        Terkirim
                                    </span>
                                @elseif($notif->status === 'queued')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                        Dalam Antrean
                                    </span>
                                @elseif($notif->status === 'failed')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                                        Gagal
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                        Dilewati
                                    </span>
                                @endif
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap font-tabular">
                                @if($notif->sent_at)
                                    <span class="text-slate-700">{{ $notif->sent_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y H:i') }} WIB</span>
                                @else
                                    <span class="text-slate-400">Jadwal: {{ $notif->scheduled_for->translatedFormat('d M Y') }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-slate-500 max-w-xs truncate">
                                {{ $notif->error_message ?: 'Terkirim tanpa kendala' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6 px-4 text-center text-slate-400 italic">
                                Belum ada riwayat pengiriman notifikasi pengingat untuk lisensi ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Activity & Audit Logs --}}
    <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden space-y-0">
        <div class="p-4 border-b border-slate-200/80 flex items-center justify-between">
            <div class="flex items-center gap-2">
                <i data-lucide="history" class="w-4 h-4 text-slate-500"></i>
                <h3 class="text-sm font-bold text-slate-900">Jejak Audit & Aktivitas Lisensi</h3>
            </div>
            <span class="text-xs text-slate-400 font-medium">Immutable Activity Trail</span>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse($license->logs as $log)
                <div class="p-4 hover:bg-slate-50/50 transition-colors flex items-start justify-between gap-4">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200">
                                {{ $log->action }}
                            </span>
                            <span class="text-xs text-slate-600">oleh <strong>{{ $log->user->name ?? 'Superuser' }}</strong></span>
                        </div>
                        <p class="text-xs text-slate-700 leading-relaxed">{{ $log->details }}</p>
                        @if($log->reason)
                            <p class="text-[11px] text-slate-500 italic">
                                <strong>Alasan Audit:</strong> "{{ $log->reason }}"
                            </p>
                        @endif
                    </div>
                    <div class="text-[11px] text-slate-400 whitespace-nowrap font-tabular shrink-0 text-right">
                        {{ $log->created_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') }} WIB
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-slate-400 italic text-xs">
                    Belum ada log aktivitas yang tercatat.
                </div>
            @endforelse
        </div>
    </div>

    {{-- Modal: Aktivasi Tahun Pertama --}}
    <div
        x-show="showActivateModal"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
        @keydown.escape.window="showActivateModal = false"
    >
        <div
            class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-200 space-y-4"
        >
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-base font-bold text-slate-900">Aktivasi Hak Akses Tahun Pertama</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Tetapkan tanggal mulai efektif lisensi bundling 1 tahun kalender.</p>
                </div>
                <button
                    type="button"
                    @click="showActivateModal = false"
                    class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100"
                >
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('master.licenses.activate', $license) }}" class="space-y-4">
                @csrf

                <div>
                    <label for="start_date" class="block text-xs font-semibold text-slate-700 mb-1">
                        Tanggal Mulai Efektif <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        data-datepicker
                        id="start_date"
                        name="start_date"
                        value="{{ date('Y-m-d') }}"
                        placeholder="DD/MM/YYYY"
                        required
                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                    >
                    <p class="text-[11px] text-slate-400 mt-1">
                        Tanggal kedaluwarsa akan otomatis dihitung tepat +1 tahun kalender dengan proteksi tahun kabisat.
                    </p>
                </div>

                <div>
                    <label for="notes_act" class="block text-xs font-semibold text-slate-700 mb-1">Catatan Otorisasi</label>
                    <textarea
                        id="notes_act"
                        name="notes"
                        rows="2"
                        placeholder="Contoh: Aktivasi hak akses LMS hasil komisioning paket pengadaan 2026."
                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="showActivateModal = false"
                        class="px-3.5 py-2 text-xs font-medium text-slate-600 hover:bg-slate-100 rounded-xl transition-colors"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        class="px-4 py-2 text-xs font-semibold text-white bg-[#0c3c26] rounded-xl hover:bg-[#092d1c] shadow-xs transition-colors"
                    >
                        Aktifkan Lisensi
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal: Perpanjangan Tahunan --}}
    <div
        x-show="showRenewModal"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
        @keydown.escape.window="showRenewModal = false"
    >
        <div
            class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-200 space-y-4"
        >
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-base font-bold text-slate-900">Perpanjangan Tahunan Lisensi LMS</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Tambahkan term hak akses baru tanpa menimpa riwayat masa lalu.</p>
                </div>
                <button
                    type="button"
                    @click="showRenewModal = false"
                    class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100"
                >
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('master.licenses.renew', $license) }}" class="space-y-4">
                @csrf

                @if($license->computed_status === \App\Models\SchoolLicense::STATUS_ACTIVE && $license->expiration_date)
                    @php
                        $chainedStart = $license->expiration_date->copy();
                        $chainedEnd = $chainedStart->copy()->addYearNoOverflow();
                    @endphp
                    <div class="rounded-xl bg-emerald-50/70 border border-emerald-200/80 p-3.5 space-y-1">
                        <div class="text-xs font-semibold text-emerald-900">
                            Penyambungan Otomatis (+365 Hari / 1 Tahun Penuh)
                        </div>
                        <p class="text-[11px] text-emerald-800 leading-relaxed">
                            Lisensi saat ini masih aktif (sisa <strong class="font-tabular">{{ $license->days_remaining }} hari</strong> hingga <strong class="font-tabular">{{ $chainedStart->format('d/m/Y') }}</strong>).
                            Term perpanjangan otomatis disambung mulai <strong class="font-tabular">{{ $chainedStart->format('d/m/Y') }}</strong> s.d. <strong class="font-tabular">{{ $chainedEnd->format('d/m/Y') }}</strong> sehingga sisa masa aktif tidak hangus.
                        </p>
                    </div>
                @else
                    <div>
                        <label for="renewal_start_date" class="block text-xs font-semibold text-slate-700 mb-1">
                            Tanggal Mulai Term Baru (Opsional)
                        </label>
                        <input
                            type="text"
                            data-datepicker
                            id="renewal_start_date"
                            name="renewal_start_date"
                            placeholder="DD/MM/YYYY (kosongkan untuk hari ini)"
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                        >
                        <p class="text-[11px] text-slate-400 mt-1">
                            Jika dikosongkan, term perpanjangan otomatis dimulai hari ini ({{ now('Asia/Jakarta')->format('d/m/Y') }} WIB).
                        </p>
                    </div>
                @endif

                <div>
                    <label for="notes_ren" class="block text-xs font-semibold text-slate-700 mb-1">Catatan / Rujukan Administrasi</label>
                    <textarea
                        id="notes_ren"
                        name="notes"
                        rows="2"
                        placeholder="Contoh: Rujukan kontrak perpanjangan tahunan nomor KTR-2027-01."
                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="showRenewModal = false"
                        class="px-3.5 py-2 text-xs font-medium text-slate-600 hover:bg-slate-100 rounded-xl transition-colors"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        class="px-4 py-2 text-xs font-semibold text-white bg-emerald-700 rounded-xl hover:bg-emerald-800 shadow-xs transition-colors"
                    >
                        Otorisasi Perpanjangan
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal: Koreksi Tanggal --}}
    <div
        x-show="showCorrectModal"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
        @keydown.escape.window="showCorrectModal = false"
    >
        <div
            class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-200 space-y-4"
        >
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-base font-bold text-slate-900">Koreksi Tanggal Lisensi LMS</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Penyesuaian tanggal efektif dengan pencatatan alasan audit wajib.</p>
                </div>
                <button
                    type="button"
                    @click="showCorrectModal = false"
                    class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100"
                >
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('master.licenses.correct', $license) }}" class="space-y-4">
                @csrf

                <div>
                    <label for="corr_start_date" class="block text-xs font-semibold text-slate-700 mb-1">
                        Tanggal Mulai Efektif Baru <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        data-datepicker
                        id="corr_start_date"
                        name="start_date"
                        value="{{ $license->start_date ? $license->start_date->format('Y-m-d') : date('Y-m-d') }}"
                        placeholder="DD/MM/YYYY"
                        required
                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                    >
                </div>

                <div>
                    <label for="correction_reason" class="block text-xs font-semibold text-slate-700 mb-1">
                        Alasan Koreksi Audit (Wajib minimal 5 karakter) <span class="text-rose-500">*</span>
                    </label>
                    <textarea
                        id="correction_reason"
                        name="correction_reason"
                        rows="3"
                        required
                        placeholder="Contoh: Koreksi penyesuaian tanggal aktivasi sesuai surat perjanjian adendum nomor 02."
                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="showCorrectModal = false"
                        class="px-3.5 py-2 text-xs font-medium text-slate-600 hover:bg-slate-100 rounded-xl transition-colors"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        class="px-4 py-2 text-xs font-semibold text-white bg-[#0c3c26] rounded-xl hover:bg-[#0c3c26]/90 shadow-xs transition-colors"
                    >
                        Simpan Koreksi
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal: Catat BAST Kolektif --}}
    @if($unhandedKitCount > 0)
    <div
        x-show="showBatchBastModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto"
        role="dialog"
        aria-modal="true"
        @keydown.escape.window="showBatchBastModal = false"
    >
        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity"></div>
        <div class="flex min-h-full items-center justify-center p-4">
            <div
                class="relative bg-white rounded-2xl max-w-3xl w-full p-6 shadow-xl border border-slate-200 space-y-4"
            >
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <i data-lucide="{{ $unhandedKitCount > 1 ? 'layers' : 'file-check' }}" class="w-5 h-5 text-amber-600"></i>
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">{{ $unhandedKitCount > 1 ? 'Catat Serah Terima (BAST) Kolektif' : 'Catat Serah Terima (BAST)' }}</h3>
                            <p class="text-[11px] text-slate-500">{{ $unhandedKitCount > 1 ? 'Proses serah terima fisik multi-unit sekaligus untuk ' . $license->school->name : 'Proses serah terima fisik unit untuk ' . $license->school->name }}</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="showBatchBastModal = false"
                        class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100"
                    >
                        <i data-lucide="x" class="w-5 h-5"></i>
                    </button>
                </div>

                <form
                    method="POST"
                    action="{{ route('master.trainer-kits.batch-handover') }}"
                    class="space-y-4"
                >
                    @csrf

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5 items-start">
                        <!-- Left Column: Data Dokumen BAST & Penerima -->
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
                                    value="{{ old('bast_number', $suggestedBastNumber ?? '') }}"
                                    placeholder="Contoh: BAST/2026/0001"
                                    class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono focus:bg-white focus:border-amber-500 focus:ring-1 focus:ring-amber-500"
                                >
                                <span class="text-[10px] text-slate-400 mt-0.5 block">Satu nomor BAST resmi menaungi seluruh unit terpilih.</span>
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
                                        placeholder="DD/MM/YYYY"
                                        required
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 font-mono"
                                    >
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Nama Penerima Fisik <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        name="recipient_name"
                                        required
                                        placeholder="Nama Kepala Sekolah/Guru"
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800"
                                    >
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Jabatan Penerima</label>
                                    <input
                                        type="text"
                                        name="recipient_title"
                                        placeholder="Misal: Kepala Lab / Kaprog"
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800"
                                    >
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">No. Kontak Penerima</label>
                                    <input
                                        type="text"
                                        name="recipient_phone"
                                        placeholder="0812xxxxxxx"
                                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800"
                                    >
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Serah Terima Kolektif</label>
                                <textarea
                                    name="notes"
                                    rows="2"
                                    placeholder="Catatan kondisi serah terima fisik, kelengkapan aksesoris, dll..."
                                    class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl p-3 text-slate-800"
                                ></textarea>
                            </div>
                        </div>

                        <!-- Right Column: Daftar Unit & Dampak Lisensi -->
                        <div class="space-y-3">
                            <div class="flex items-center justify-between pb-1 border-b border-slate-100">
                                <div class="flex items-center gap-1.5">
                                    <i data-lucide="cpu" class="w-3.5 h-3.5 text-slate-500"></i>
                                    <span class="text-[11px] font-bold text-slate-700 uppercase tracking-wide">Pilih Unit Yang Diserahterimakan</span>
                                </div>
                                <span class="text-[10px] text-slate-400 font-mono">{{ $unhandedKitCount }} Unit Menunggu</span>
                            </div>

                            <!-- List of Unit Checkboxes -->
                            <div class="space-y-1.5 max-h-48 overflow-y-auto pr-1">
                                @foreach($unhandedKits as $uKit)
                                    <label class="flex items-center justify-between p-2.5 rounded-xl border border-slate-200 bg-slate-50/60 hover:bg-slate-100/80 cursor-pointer transition-colors">
                                        <div class="flex items-center gap-2.5">
                                            <input
                                                type="checkbox"
                                                name="inventory_ids[]"
                                                value="{{ $uKit->id }}"
                                                checked
                                                class="rounded border-slate-300 text-amber-600 focus:ring-amber-500"
                                            >
                                            <div>
                                                <a href="{{ route('master.trainer-kits.show', $uKit) }}" target="_blank" class="font-mono font-bold text-xs text-slate-900 hover:text-[#0c3c26] hover:underline block" title="Buka detail unit di tab baru">{{ $uKit->serial_number }}</a>
                                                <span class="text-[10px] text-slate-500">{{ $uKit->model_name }}</span>
                                            </div>
                                        </div>
                                        <span class="text-[10px] px-2 py-0.5 rounded-md bg-amber-100 text-amber-800 font-medium">
                                            Siap BAST
                                        </span>
                                    </label>
                                @endforeach
                            </div>

                            <!-- License Impact Box -->
                            <div class="p-3.5 rounded-xl border border-emerald-200 bg-emerald-50/60 space-y-2">
                                <div class="flex items-center gap-2">
                                    <i data-lucide="shield-check" class="w-4 h-4 text-emerald-700 shrink-0"></i>
                                    <span class="text-xs font-bold text-emerald-950">Dampak Lisensi LMS Institusi</span>
                                </div>

                                @if($license->terms->isEmpty())
                                    <p class="text-[11px] text-emerald-900 leading-relaxed">
                                        Ini merupakan serah terima fisik unit pertama untuk sekolah. Anda dapat langsung mengaktifkan hak akses LMS tahun pertama bersamaan dengan BAST ini.
                                    </p>
                                    <label class="flex items-start gap-2 pt-1 cursor-pointer">
                                        <input
                                            type="checkbox"
                                            name="auto_activate_license"
                                            value="1"
                                            checked
                                            class="mt-0.5 rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500"
                                        >
                                        <span class="text-xs font-semibold text-emerald-900">
                                            Aktivasi Langsung Lisensi LMS Tahun Pertama (1 Tahun dari Tanggal BAST)
                                        </span>
                                    </label>
                                @else
                                    <p class="text-[11px] text-emerald-900 leading-relaxed">
                                        Sekolah telah memiliki lisensi aktif. BAST unit tambahan ini akan memperbarui/memperpanjang hak akses lisensi institusi menjadi 1 tahun dari tanggal BAST secara otomatis (dengan perlindungan <em>floor protection</em>).
                                    </p>
                                    <div class="text-[11px] text-slate-600 bg-white/80 p-2 rounded-lg border border-emerald-200/60 font-mono">
                                        Kedaluwarsa Saat Ini: {{ $license->expiration_date ? $license->expiration_date->format('d/m/Y') : '—' }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button
                            type="button"
                            @click="showBatchBastModal = false"
                            class="px-3.5 py-2 text-xs font-medium text-slate-600 hover:bg-slate-100 rounded-xl transition-colors"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            class="px-4 py-2 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 rounded-xl shadow-xs transition-colors cursor-pointer"
                        >
                            {{ $unhandedKitCount > 1 ? 'Catat BAST Kolektif & Mulai Garansi' : 'Simpan BAST & Mulai Garansi' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
</div>
@endsection

