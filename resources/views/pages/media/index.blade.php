@extends('layouts.app')

@section('content')
@php
    $initialAssignTarget = null;
    if (old('assign_mode') !== null && old('device_id') && old('media_slot')) {
        $oldDev = $devices->firstWhere('id', (int) old('device_id'));
        $slotNum = (int) old('media_slot');
        $slotPos = match ($slotNum) {
            1 => 'Laci Kiri',
            2 => 'Laci Tengah',
            3 => 'Laci Kanan',
            default => '',
        };
        if ($oldDev) {
            $initialAssignTarget = [
                'device_id' => (int) $oldDev->id,
                'school_id' => (int) $oldDev->school_id,
                'device_code' => (string) $oldDev->code,
                'device_name' => (string) $oldDev->name,
                'media_slot' => $slotNum,
                'slot_title' => "Media {$slotNum} ({$slotPos})",
                'current_media_id' => null,
                'current_media_name' => null,
            ];
        }
    }
    $hasFormValidationError = $errors->any() && old('assign_mode') === null;
    $hasAssignValidationError = $errors->any() && old('assign_mode') !== null;
@endphp

<div
    class="space-y-6"
    x-data="{
        activeTab: @js($activeTab ?? 'placements'),
        detailModalOpen: false,
        detailPlot: null,
        createModalOpen: @js($hasFormValidationError || request()->boolean('create')),
        formModalMode: @js(old('_form_mode', 'create')),
        assignModalOpen: @js($hasAssignValidationError),
        assignTarget: @js($initialAssignTarget),
        switchTab(tab) {
            this.activeTab = tab;
        },
        openDetail(payload) {
            this.detailPlot = payload;
            this.detailModalOpen = true;
        },
        closeDetail() {
            this.detailModalOpen = false;
        },
        openCreateModal(prefill = null) {
            this.formModalMode = 'create';
            this.$dispatch('media-form-reset', {
                mode: 'create',
                action: '{{ route('media.recipes.store') }}',
                name: prefill?.name || '',
                soil_type_id: prefill?.soil_type_id || '',
                planted_at: prefill?.planted_at || '',
                plant: prefill?.plant || 'Cabai Merah Keriting'
            });
            this.createModalOpen = true;
        },
        openEditModal(payload) {
            if (!payload) return;
            this.formModalMode = 'edit';
            this.$dispatch('media-form-reset', {
                mode: 'edit',
                action: payload.update_url,
                name: payload.name || '',
                soil_type_id: payload.soil_type_id || '',
                planted_at: payload.planted_at || '',
                plants: Array.isArray(payload.plants) ? payload.plants : []
            });
            this.createModalOpen = true;
        },
        closeCreateModal() {
            this.createModalOpen = false;
        },
        openAssignModal(payload) {
            if (!payload) return;
            this.assignTarget = payload;
            this.$dispatch('assign-modal-reset', payload);
            this.assignModalOpen = true;
        },
        closeAssignModal() {
            this.assignModalOpen = false;
        }
    }"
    @keydown.escape.window="closeDetail()"
>
    <!-- Page Header (Unboxed, Bitanic Standard) -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('agronomy')],
                ['label' => 'Media Tanam'],
            ]" />
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
                Media Tanam
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                Penempatan racikan ke 3 laci Trainer Kit, manajemen Master Racikan, dan arsip panen siklus praktikum.
            </p>
        </div>

    </div>

    {{-- Segmented Navigation Tabs (2 Clear Views) --}}
    <div class="flex items-center justify-between border-b border-slate-200/90 gap-4">
        <div class="flex items-center gap-2 overflow-x-auto">
            <button
                type="button"
                @click="switchTab('placements')"
                :class="activeTab === 'placements' ? 'text-emerald-700 border-b-2 border-emerald-600' : 'text-slate-500 hover:text-slate-800'"
                class="pb-3 px-3 text-xs font-bold transition-all relative flex items-center gap-2 whitespace-nowrap cursor-pointer"
            >
                <i data-lucide="layout-grid" class="w-4 h-4"></i>
                <span>Penempatan Trainer Kit (3 Laci)</span>
                <span
                    :class="activeTab === 'placements' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600'"
                    class="px-2 py-0.5 rounded-full text-[10px] font-bold tabular-nums"
                >
                    {{ $deviceCards->count() }} Unit
                </span>
            </button>

            <button
                type="button"
                @click="switchTab('archive')"
                :class="activeTab === 'archive' ? 'text-emerald-700 border-b-2 border-emerald-600' : 'text-slate-500 hover:text-slate-800'"
                class="pb-3 px-3 text-xs font-bold transition-all relative flex items-center gap-2 whitespace-nowrap cursor-pointer"
            >
                <i data-lucide="archive" class="w-4 h-4"></i>
                <span>Arsip Panen</span>
                <span
                    :class="activeTab === 'archive' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600'"
                    class="px-2 py-0.5 rounded-full text-[10px] font-bold tabular-nums"
                >
                    {{ $archivedCount ?? 0 }}
                </span>
            </button>
        </div>
    </div>

    <!-- TAB 1: Penempatan Trainer Kit (3 Laci) -->
    <div x-show="activeTab === 'placements'" x-cloak>
        @include('pages.media.partials._placements_tab')
    </div>

    <!-- TAB 2: Arsip Panen (Siklus Selesai dari Laci) -->
    <div x-show="activeTab === 'archive'" x-cloak>
        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
            @if($archivedMedias->isEmpty())
                <div class="py-14 px-6 text-center space-y-2">
                    <h3 class="text-sm font-bold text-slate-900">Belum ada arsip panen</h3>
                    <p class="text-xs text-slate-500 max-w-md mx-auto">
                        Siklus tanam laci yang diselesaikan lewat tombol <strong>Panen / Selesai</strong> akan tersimpan sebagai riwayat di sini.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-slate-700">
                        <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 font-semibold text-xs">
                            <tr>
                                <th class="px-5 py-3">Nama Siklus &amp; Substrat</th>
                                <th class="px-5 py-3">Komoditas</th>
                                <th class="px-5 py-3 font-tabular">Tanggal Tanam</th>
                                <th class="px-5 py-3 font-tabular">Tanggal Panen</th>
                                <th class="px-5 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($archivedMedias as $arch)
                                @php
                                    $archPayload = [
                                        'id' => $arch->id,
                                        'name' => $arch->name,
                                        'school_name' => $arch->school?->name,
                                        'soil_name' => $arch->soilType?->name,
                                        'soil_is_global' => (bool) ($arch->soilType?->is_global ?? false),
                                        'conditions' => $arch->plants_condition ?? [],
                                        'reading' => null,
                                    ];
                                @endphp
                                <tr class="hover:bg-slate-50/70 transition-colors">
                                    <td class="px-5 py-3.5 space-y-0.5">
                                        <div class="font-bold text-slate-900">{{ $arch->name }}</div>
                                        <div class="text-xs text-slate-500">{{ $arch->soilType?->name ?? 'Tanpa acuan khusus tanah' }}</div>
                                    </td>
                                    <td class="px-5 py-3.5 font-semibold text-slate-800">
                                        {{ $arch->primary_plant_name ?? 'Uji Substrat (Tanpa Tanaman)' }}
                                    </td>
                                    <td class="px-5 py-3.5 font-tabular text-slate-600">
                                        {{ $arch->planted_at?->format('d/m/Y') ?? '-' }}
                                    </td>
                                    <td class="px-5 py-3.5 font-tabular text-amber-800 font-semibold">
                                        {{ $arch->harvested_at?->format('d/m/Y, H:i') ?? '-' }}
                                    </td>
                                    <td class="px-5 py-3.5 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button
                                                type="button"
                                                @click="openDetail(@js($archPayload))"
                                                class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors cursor-pointer"
                                            >
                                                Detail
                                            </button>
                                            @can('manage', $arch)
                                                <button
                                                    type="button"
                                                    @click="$dispatch('open-confirm-modal', {
                                                        actionUrl: '{{ route('media.destroy', $arch->id) }}',
                                                        method: 'DELETE',
                                                        theme: 'danger',
                                                        countdown: 3,
                                                        title: 'Hapus Arsip Siklus',
                                                        badge: 'Riwayat Panen',
                                                        itemName: '{{ $arch->name }}',
                                                        itemDetails: 'Catatan siklus panen ini akan dihapus permanen dari Arsip Panen.',
                                                        confirmText: 'Hapus Arsip'
                                                    })"
                                                    class="px-2.5 py-1.5 rounded-lg border border-rose-200 bg-white text-rose-700 hover:bg-rose-50 text-xs font-semibold transition-colors cursor-pointer"
                                                >
                                                    Hapus
                                                </button>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="p-4 border-t border-slate-100">
                    <x-table-pagination :paginator="$archivedMedias" />
                </div>
            @endif
        </div>
    </div>

    <!-- Detail Evaluasi Agronomi Modal -->
    <div
        x-show="detailModalOpen"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/50 backdrop-blur-xs"
        role="dialog"
        aria-modal="true"
    >
        <div class="bg-white rounded-2xl border border-slate-200 shadow-xl w-full max-w-3xl max-h-[calc(100vh-2rem)] flex flex-col overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-100 flex items-start justify-between gap-4 bg-slate-50/70 shrink-0">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 class="text-base font-bold text-slate-900 truncate" x-text="detailPlot?.name || 'Detail Media Tanam'"></h3>
                        <template x-if="detailPlot?.is_active_monitoring">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                Aktif di Monitoring
                            </span>
                        </template>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-500 mt-1">
                        <template x-if="detailPlot?.soil_name">
                            <span>Substrat: <strong class="text-slate-700" x-text="detailPlot.soil_name"></strong></span>
                        </template>
                        <template x-if="detailPlot?.device_code">
                            <span>Stasiun: <strong class="font-mono text-slate-700" x-text="detailPlot.device_code + ' (' + (detailPlot.device_name || '') + ')'"></strong></span>
                        </template>
                    </div>
                </div>
                <button
                    type="button"
                    @click="closeDetail()"
                    class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-200/70 transition-colors cursor-pointer"
                    aria-label="Tutup modal detail"
                >
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <div class="p-5 overflow-y-auto space-y-5 flex-1">
                <!-- Acuan Substrat Tanah -->
                <template x-if="detailPlot?.soil_ph || detailPlot?.soil_moisture || detailPlot?.soil_ec">
                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs">
                        <span class="font-semibold text-slate-700" x-text="(detailPlot.soil_is_global ? 'Standar Nasional: ' : 'Racikan Sekolah: ') + (detailPlot.soil_name || '')"></span>
                        <template x-if="detailPlot.soil_ph">
                            <span class="font-tabular text-slate-600">pH <strong class="text-slate-900" x-text="detailPlot.soil_ph"></strong></span>
                        </template>
                        <template x-if="detailPlot.soil_moisture">
                            <span class="font-tabular text-slate-600">Lengas <strong class="text-slate-900" x-text="detailPlot.soil_moisture"></strong></span>
                        </template>
                        <template x-if="detailPlot.soil_ec">
                            <span class="font-tabular text-slate-600">EC <strong class="text-slate-900" x-text="detailPlot.soil_ec"></strong></span>
                        </template>
                    </div>
                </template>

                <!-- Pembacaan Sensor Terakhir -->
                <template x-if="detailPlot?.reading">
                    <div class="space-y-2">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-bold text-slate-800">Pembacaan Sensor Terakhir</span>
                            <span class="text-[11px] text-slate-500 font-tabular" x-text="detailPlot.reading_time ? 'Update ' + detailPlot.reading_time : ''"></span>
                        </div>
                        <div class="grid grid-cols-3 sm:grid-cols-7 gap-2">
                            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70 text-center">
                                <div class="text-[10px] text-slate-500">pH</div>
                                <div class="text-xs font-bold text-slate-900 font-tabular mt-0.5" x-text="detailPlot.reading.ph"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70 text-center">
                                <div class="text-[10px] text-slate-500">Lengas</div>
                                <div class="text-xs font-bold text-slate-900 font-tabular mt-0.5" x-text="detailPlot.reading.humidity"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70 text-center">
                                <div class="text-[10px] text-slate-500">Suhu</div>
                                <div class="text-xs font-bold text-slate-900 font-tabular mt-0.5" x-text="detailPlot.reading.temperature"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70 text-center">
                                <div class="text-[10px] text-slate-500">EC</div>
                                <div class="text-xs font-bold text-slate-900 font-tabular mt-0.5" x-text="detailPlot.reading.ec"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70 text-center">
                                <div class="text-[10px] text-slate-500">N</div>
                                <div class="text-xs font-bold text-slate-900 font-tabular mt-0.5" x-text="detailPlot.reading.n"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70 text-center">
                                <div class="text-[10px] text-slate-500">P</div>
                                <div class="text-xs font-bold text-slate-900 font-tabular mt-0.5" x-text="detailPlot.reading.p"></div>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70 text-center">
                                <div class="text-[10px] text-slate-500">K</div>
                                <div class="text-xs font-bold text-slate-900 font-tabular mt-0.5" x-text="detailPlot.reading.k"></div>
                            </div>
                        </div>
                    </div>
                </template>

                <!-- Evaluasi Kesesuaian Komoditas -->
                <div class="space-y-2.5">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold text-slate-800">Evaluasi Kesesuaian Komoditas</span>
                        <span class="text-[11px] text-slate-500" x-text="detailPlot?.is_live ? 'Sumber: Telemetri Sensor Live' : 'Sumber: Acuan Standar'"></span>
                    </div>

                    <template x-if="!detailPlot?.conditions || detailPlot.conditions.length === 0">
                        <p class="text-xs text-slate-400 italic">Belum ada data evaluasi komoditas untuk media tanam ini.</p>
                    </template>

                    <div class="space-y-2.5">
                        <template x-for="(cond, idx) in (detailPlot?.conditions || [])" :key="idx">
                            <div
                                :class="{
                                    'bg-emerald-50/70 border-emerald-200 text-emerald-950': cond.status === 'optimal',
                                    'bg-amber-50/70 border-amber-200 text-amber-950': cond.status === 'warning',
                                    'bg-rose-50/70 border-rose-200 text-rose-950': cond.status === 'critical',
                                    'bg-slate-50 border-slate-200 text-slate-800': !['optimal', 'warning', 'critical'].includes(cond.status)
                                }"
                                class="p-3.5 rounded-xl border space-y-1.5"
                            >
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <div class="flex items-center gap-2 font-bold text-xs">
                                        <span
                                            :class="{
                                                'bg-emerald-500': cond.status === 'optimal',
                                                'bg-amber-500': cond.status === 'warning',
                                                'bg-rose-500': cond.status === 'critical',
                                                'bg-slate-400': !['optimal', 'warning', 'critical'].includes(cond.status)
                                            }"
                                            class="w-2 h-2 rounded-full shrink-0"
                                        ></span>
                                        <span x-text="cond.tanaman || 'Tanaman'"></span>
                                    </div>
                                    <div class="flex items-center gap-2 text-[10px]">
                                        <template x-if="cond.sumber_acuan">
                                            <span class="px-2 py-0.5 rounded bg-white/80 border border-slate-200/70 text-slate-600 font-medium" x-text="cond.sumber_acuan"></span>
                                        </template>
                                        <span class="font-mono uppercase font-bold opacity-80" x-text="cond.status || 'pending'"></span>
                                    </div>
                                </div>
                                <p class="text-xs leading-relaxed opacity-90" x-text="cond.kondisi || '—'"></p>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <div class="px-5 py-3.5 border-t border-slate-100 bg-slate-50/60 flex items-center justify-between gap-2 shrink-0">
                <div class="flex items-center gap-2">
                    <template x-if="detailPlot?.monitoring_url">
                        <a
                            :href="detailPlot.monitoring_url"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-emerald-50 text-xs font-semibold text-slate-700 hover:text-emerald-800 transition-colors"
                        >
                            <span>Buka Monitoring</span>
                        </a>
                    </template>
                    @can('manage', \App\Models\Media::class)
                        <template x-if="detailPlot?.update_url">
                            <button
                                type="button"
                                @click="const p = detailPlot; closeDetail(); openEditModal(p);"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors cursor-pointer"
                            >
                                <span>Edit Media</span>
                            </button>
                        </template>
                    @endcan
                </div>
                <button
                    type="button"
                    @click="closeDetail()"
                    class="px-4 py-1.5 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold transition-colors cursor-pointer"
                >
                    Tutup
                </button>
            </div>
        </div>
    </div>

    @can('manage', \App\Models\Media::class)
        <!-- Modal Tambah / Edit Media Tanam (Backdrop Locked) -->
        <div
            x-show="createModalOpen"
            x-cloak
            x-transition.opacity.duration.150ms
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-[1px]"
            role="dialog"
            aria-modal="true"
            aria-labelledby="create-media-modal-title"
        >
            <div class="fixed inset-0"></div>

            <div class="relative w-full max-w-4xl max-h-[90vh] bg-white rounded-2xl border border-slate-200 shadow-2xl flex flex-col overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 flex items-start justify-between gap-3 shrink-0 bg-slate-50/70">
                    <div>
                        <h3
                            id="create-media-modal-title"
                            class="text-base font-bold text-slate-900"
                            x-text="formModalMode === 'edit' ? 'Edit Racikan Media' : 'Tambah Racikan Media'"
                        >
                            Tambah Racikan Media
                        </h3>
                        <p
                            class="text-xs text-slate-500 mt-0.5"
                            x-text="formModalMode === 'edit'
                                ? 'Perbarui nama racikan, substrat tanah, dan komoditas utamanya di Master Racikan.'
                                : 'Buat kategori racikan tanah dan komoditas agar siap dipasang berulang kali di laci Trainer Kit.'"
                        >
                            Buat kategori racikan tanah dan komoditas agar siap dipasang berulang kali di laci Trainer Kit.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeCreateModal()"
                        class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 transition-colors cursor-pointer"
                        title="Tutup"
                    >
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>

                <div class="p-5 sm:p-6 overflow-y-auto flex-1">
                    @include('pages.media.partials._form', [
                        'mode' => 'create',
                        'inModal' => true,
                        'isRecipeForm' => true,
                        'action' => route('media.recipes.store'),
                        'submitLabel' => 'Simpan Racikan',
                        'targetSchoolId' => $createTargetSchoolId,
                    ])
                </div>
            </div>
        </div>

        <!-- Modal Pasang / Ganti Media di Laci Trainer Kit -->
        @include('pages.media.partials._assign_modal')
    @endcan
</div>
@endsection
