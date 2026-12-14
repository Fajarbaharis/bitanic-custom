@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="{ showInitModal: false, selectedSchoolId: '' }">
    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('licenses')],
                ['label' => 'Lisensi LMS'],
            ]" />
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
                Master Lisensi LMS Sekolah
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                Registri dan tata kelola hak akses lisensi perangkat lunak Bitanic LMS (Prinsip: 1 Sekolah = 1 Lisensi).
            </p>
        </div>

        <div class="flex items-center gap-2">
            @if($availableSchools->isNotEmpty())
                <button
                    type="button"
                    @click="selectedSchoolId = ''; showInitModal = true"
                    class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-2xs transition-colors"
                >
                    <i data-lucide="key" class="w-4 h-4 text-slate-500"></i>
                    <span>Inisialisasi Manual ({{ $availableSchools->count() }})</span>
                </button>
            @endif
        </div>
    </div>

    <x-validation-errors title="Gagal memproses permintaan lisensi:" />

    {{-- Filter & Search Toolbar --}}
    <div class="bg-white border border-slate-200 rounded-xl p-3">
        <form
            id="licenses-filter-form"
            method="GET"
            action="{{ route('master.licenses.index') }}"
            data-turbo-frame="licenses_table"
            data-turbo-action="advance"
            x-data="{
                search: '{{ addslashes($search ?? '') }}',
                isSearching: false
            }"
            @turbo:submit-start.window="if ($event.detail?.form?.id === 'licenses-filter-form') isSearching = true"
            @turbo:submit-end.window="if ($event.detail?.form?.id === 'licenses-filter-form') isSearching = false"
            class="flex flex-col sm:flex-row sm:items-center gap-3"
        >
            <div class="relative flex-1">
                <i data-lucide="search" x-show="!isSearching" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <svg x-show="isSearching" x-cloak class="w-4 h-4 text-emerald-600 animate-spin absolute left-3 top-1/2 -translate-y-1/2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <input
                    type="text"
                    name="search"
                    x-model="search"
                    @input.debounce.450ms="$el.form.requestSubmit()"
                    value="{{ $search }}"
                    placeholder="Cari nomor lisensi, NPSN, nama sekolah, wilayah..."
                    class="w-full pl-9 pr-8 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                >
                <button
                    type="button"
                    x-show="search && search.length > 0"
                    x-cloak
                    @click="search = ''; $nextTick(() => { $el.form.requestSubmit(); })"
                    class="absolute right-3 top-1/2 -translate-y-1/2 p-0.5 rounded-full text-slate-400 hover:text-slate-600 hover:bg-slate-200 transition-colors cursor-pointer"
                    title="Bersihkan pencarian"
                >
                    <i data-lucide="x" class="w-3.5 h-3.5"></i>
                </button>
            </div>

            <div class="sm:w-56">
                <select
                    name="status"
                    class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26] cursor-pointer"
                    onchange="this.form.requestSubmit()"
                >
                    <option value="">Semua Status Lisensi</option>
                    <option value="active" {{ $statusFilter === 'active' ? 'selected' : '' }}>Lisensi Aktif</option>
                    <option value="pending" {{ $statusFilter === 'pending' ? 'selected' : '' }}>Menunggu Efektif / Belum Diaktivasi</option>
                    <option value="expired" {{ $statusFilter === 'expired' ? 'selected' : '' }}>Kedaluwarsa</option>
                    <option value="uninitialized" {{ $statusFilter === 'uninitialized' ? 'selected' : '' }}>Belum Memiliki Lisensi</option>
                </select>
            </div>
        </form>
    </div>

    {{-- Licenses Table (Rooted in School Directory) --}}
    <turbo-frame id="licenses_table" target="_top">
    <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-600">
                <thead class="bg-slate-50/80 text-[11px] font-semibold text-slate-700 uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-4">Sekolah / NPSN</th>
                        <th class="py-3 px-4 text-center">Trainer Kit</th>
                        <th class="py-3 px-4">Nomor Lisensi</th>
                        <th class="py-3 px-4 text-center">Status Hak Akses</th>
                        <th class="py-3 px-4">Periode Efektif</th>
                        <th class="py-3 px-4">Sisa Hari</th>
                        <th class="py-3 px-4">Riwayat Term</th>
                        <th class="py-3 px-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($schools as $school)
                        @php
                            $lic = $school->license;
                            $kitCount = $school->trainer_kit_inventories_count ?? 0;
                            $handedOverCount = $school->handed_over_kits_count ?? 0;
                        @endphp
                        <tr id="school-license-row-{{ $school->id }}" class="hover:bg-slate-50/60 transition-colors">
                            {{-- Sekolah / NPSN --}}
                            <td class="py-3.5 px-4">
                                <div class="font-semibold text-slate-900">{{ $school->name }}</div>
                                <div class="text-[11px] text-slate-400 font-mono mt-0.5">
                                    NPSN: {{ $school->npsn ?: '—' }}
                                </div>
                            </td>

                            {{-- Unit Kit --}}
                            <td class="py-3.5 px-4 whitespace-nowrap text-center font-tabular">
                                @php
                                    $activeKits = $handedOverCount;
                                    $pendingKits = max(0, $kitCount - $handedOverCount);
                                @endphp
                                @if($activeKits > 0)
                                    <div class="inline-flex flex-col items-center">
                                        <span class="font-semibold text-slate-800" title="{{ $activeKits }} unit Trainer Kit aktif / sudah BAST">
                                            {{ $activeKits }} Kit
                                        </span>
                                        @if($pendingKits > 0)
                                            <span class="text-[10px] text-slate-500 font-normal" title="{{ $pendingKits }} unit menunggu serah terima (BAST)">
                                                +{{ $pendingKits }} menunggu BAST
                                            </span>
                                        @endif
                                    </div>
                                @elseif($pendingKits > 0)
                                    <span class="text-slate-600 font-medium" title="{{ $pendingKits }} unit terjual tapi belum serah terima fisik (BAST)">
                                        {{ $pendingKits }} Menunggu BAST
                                    </span>
                                @else
                                    <span class="text-slate-400">0</span>
                                @endif
                            </td>

                            {{-- Nomor Lisensi --}}
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                @if($lic)
                                    <span class="font-mono font-bold text-slate-900 text-xs">{{ $lic->license_number }}</span>
                                    <div class="text-[10px] text-slate-400 mt-0.5">
                                        {{ $lic->entitlement_type === 'first_year_included' ? 'Bundling Kit (1 Thn)' : ucfirst($lic->entitlement_type) }}
                                    </div>
                                @else
                                    <span class="font-mono text-slate-400 text-xs">—</span>
                                    <div class="text-[10px] text-slate-400 mt-0.5">Belum Terbit</div>
                                @endif
                            </td>

                            {{-- Status Hak Akses --}}
                            <td class="py-3.5 px-4 whitespace-nowrap text-center">
                                @if($lic)
                                    @if($lic->terms->isEmpty())
                                        @if($kitCount === 0)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-medium border bg-slate-100 text-slate-600 border-slate-200">
                                                <i data-lucide="package-x" class="w-3 h-3 text-slate-400"></i>
                                                <span>Belum Ada Unit</span>
                                            </span>
                                        @elseif($handedOverCount === 0)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-medium border bg-amber-50 text-amber-700 border-amber-200">
                                                <i data-lucide="clock" class="w-3 h-3 text-amber-500"></i>
                                                <span>Menunggu BAST</span>
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-medium border bg-emerald-50 text-emerald-700 border-emerald-200">
                                                <i data-lucide="check-circle" class="w-3 h-3 text-emerald-600"></i>
                                                <span>Siap Diaktivasi</span>
                                            </span>
                                        @endif
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-medium border {{ $lic->status_badge_class }}">
                                            {{ $lic->status_label }}
                                        </span>
                                    @endif
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-medium border bg-slate-100 text-slate-500 border-slate-200">
                                        Belum Memiliki Lisensi
                                    </span>
                                @endif
                            </td>

                            {{-- Periode Efektif --}}
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                @if($lic && $lic->start_date && $lic->expiration_date)
                                    <div class="font-tabular font-medium text-slate-800">
                                        {{ $lic->start_date->format('d/m/Y') }} – {{ $lic->expiration_date->format('d/m/Y') }}
                                    </div>
                                @else
                                    <span class="text-slate-400 italic">Belum Ditetapkan</span>
                                @endif
                            </td>

                            {{-- Sisa Hari --}}
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                @if($lic)
                                    @if($lic->computed_status === 'active')
                                        <span class="font-tabular font-semibold text-emerald-700">
                                            {{ $lic->days_remaining }} hari
                                        </span>
                                    @elseif($lic->computed_status === 'expired')
                                        <span class="font-tabular text-rose-600 font-medium">0 hari (Kedaluwarsa)</span>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>

                            {{-- Riwayat Term --}}
                            <td class="py-3.5 px-4 whitespace-nowrap">
                                @if($lic && $lic->terms->isNotEmpty())
                                    <span class="inline-flex items-center gap-1 text-slate-700 font-tabular">
                                        <i data-lucide="layers" class="w-3.5 h-3.5 text-slate-400"></i>
                                        <span>Periode Lisensi #{{ $lic->terms->count() }}</span>
                                    </span>
                                @else
                                    <span class="text-slate-400 font-mono text-xs">—</span>
                                @endif
                            </td>

                            {{-- Aksi --}}
                            <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                @if($lic)
                                    @if($lic->terms->isEmpty())
                                        @if($kitCount === 0)
                                            <button
                                                type="button"
                                                disabled
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 text-xs font-medium text-slate-400 cursor-not-allowed opacity-60 shadow-none"
                                                title="Terkunci: Sekolah belum memiliki kepemilikan unit Trainer Kit resmi"
                                            >
                                                <i data-lucide="lock" class="w-3.5 h-3.5 text-slate-400"></i>
                                                <span>Terkunci</span>
                                            </button>
                                        @elseif($handedOverCount === 0)
                                            <a
                                                href="{{ route('master.licenses.show', $lic) }}"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs font-medium text-slate-700 hover:bg-slate-100 hover:text-slate-900 transition-colors"
                                                title="Unit terdaftar, menunggu serah terima fisik (BAST)"
                                            >
                                                <span>Kelola</span>
                                                <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                                            </a>
                                        @else
                                            <a
                                                href="{{ route('master.licenses.show', $lic) }}"
                                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-emerald-300 bg-emerald-50 text-xs font-semibold text-emerald-800 hover:bg-emerald-100 transition-colors"
                                                title="BAST fisik terverifikasi: Klik untuk mengaktifkan lisensi tahun pertama"
                                            >
                                                <span>Aktivasi</span>
                                                <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                                            </a>
                                        @endif
                                    @elseif($lic->computed_status === 'expired')
                                        <a
                                            href="{{ route('master.licenses.show', $lic) }}"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-rose-200 bg-rose-50 text-xs font-semibold text-rose-800 hover:bg-rose-100 transition-colors"
                                        >
                                            <span>Perpanjang</span>
                                            <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                                        </a>
                                    @else
                                        <a
                                            href="{{ route('master.licenses.show', $lic) }}"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs font-medium text-slate-700 hover:bg-slate-100 hover:text-slate-900 transition-colors"
                                        >
                                            <span>Kelola</span>
                                            <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                                        </a>
                                    @endif
                                @else
                                    <button
                                        type="button"
                                        disabled
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 text-xs font-medium text-slate-400 cursor-not-allowed opacity-60 shadow-none"
                                        title="Terkunci: Sekolah belum memiliki registri lisensi"
                                    >
                                        <i data-lucide="lock" class="w-3.5 h-3.5 text-slate-400"></i>
                                        <span>Terkunci</span>
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-12 px-4 text-center">
                                <div class="max-w-sm mx-auto space-y-2">
                                    <i data-lucide="shield-alert" class="w-8 h-8 text-slate-300 mx-auto"></i>
                                    <p class="text-sm font-semibold text-slate-700">Tidak Ada Data Sekolah</p>
                                    <p class="text-xs text-slate-400">
                                        Tidak ditemukan data sekolah yang cocok dengan filter atau kriteria pencarian Anda.
                                    </p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-table-pagination :paginator="$schools" />
    </div>
    </turbo-frame>

    {{-- Modal: Inisialisasi Lisensi Sekolah --}}
    <div
        x-show="showInitModal"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
        @keydown.escape.window="showInitModal = false"
    >
        <div
            class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-200 space-y-4"
        >
            <div class="flex items-start justify-between">
                <div>
                    <h3 class="text-base font-bold text-slate-900">Inisialisasi Lisensi Sekolah</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Daftarkan entitas sekolah ke registri lisensi LMS dalam status pending.</p>
                </div>
                <button
                    type="button"
                    @click="showInitModal = false"
                    class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100"
                >
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('master.licenses.store') }}" class="space-y-4">
                @csrf

                <div>
                    <label for="school_id" class="block text-xs font-semibold text-slate-700 mb-1">
                        Pilih Sekolah Aktif <span class="text-rose-500">*</span>
                    </label>
                    <select
                        id="school_id"
                        name="school_id"
                        x-model="selectedSchoolId"
                        required
                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                    >
                        <option value="">-- Pilih Sekolah --</option>
                        @foreach($availableSchools as $sc)
                            <option value="{{ $sc->id }}">{{ $sc->name }} (NPSN: {{ $sc->npsn ?: '—' }})</option>
                        @endforeach
                    </select>
                    <p class="text-[11px] text-slate-400 mt-1">Hanya menampilkan sekolah berstatus aktif yang belum memiliki registri lisensi.</p>
                </div>

                <div>
                    <label for="notes" class="block text-xs font-semibold text-slate-700 mb-1">Catatan Inisialisasi</label>
                    <textarea
                        id="notes"
                        name="notes"
                        rows="2"
                        placeholder="Contoh: Registri lisensi pengadaan Trainer Kit tahap 1."
                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-slate-800 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                    ></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        @click="showInitModal = false"
                        class="px-3.5 py-2 text-xs font-medium text-slate-600 hover:bg-slate-100 rounded-xl transition-colors"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        class="px-4 py-2 text-xs font-semibold text-white bg-[#0c3c26] rounded-xl hover:bg-[#0c3c26]/90 shadow-xs transition-colors"
                    >
                        Simpan Registri
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
