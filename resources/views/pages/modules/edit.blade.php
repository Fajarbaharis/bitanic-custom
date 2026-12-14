@extends('layouts.app')

@section('content')
<div class="max-w-5xl mx-auto space-y-5">
    <!-- Breadcrumb & Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('modules')],
                ['label' => 'Modul Praktikum', 'url' => route('modules.index')],
                ['label' => 'Modul #' . $module->meeting_number, 'url' => route('modules.show', $module->id)],
                ['label' => 'Edit Modul'],
            ]" />
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
                    Edit Modul Praktikum #{{ $module->meeting_number }}
                </h1>
                @if($module->isGlobal())
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                        Standar Nasional
                    </span>
                @else
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
                        Kustom: {{ $module->school?->name ?? 'Sekolah Mitra' }}
                    </span>
                @endif
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                Perbarui identitas, cakupan, skema alat, langkah kerja, rubrik penilaian, atau pertanyaan laporan praktikum.
            </p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <a
                href="{{ route('modules.show', $module->id) }}"
                class="px-3.5 py-2 text-xs font-semibold rounded-xl bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 transition-colors"
            >
                Kembali ke Detail
            </a>

            @can('delete', $module)
                <button
                    type="button"
                    @click="$dispatch('open-confirm-modal', {
                        actionUrl: '{{ route('modules.destroy', $module->id) }}',
                        method: 'DELETE',
                        theme: 'danger',
                        countdown: 5,
                        title: 'Hapus Modul Praktikum',
                        badge: 'Tindakan Kritis & Permanen',
                        itemName: '{{ addslashes($module->title) }} (Pertemuan #{{ $module->meeting_number }})',
                        itemDetails: 'Modul praktikum kurikulum ini akan dihapus secara permanen beserta panduan langkah praktikum di dalamnya. Tindakan ini tidak dapat dibatalkan.',
                        confirmText: 'Ya, Hapus Permanen Sekarang'
                    })"
                    class="px-3.5 py-2 text-xs font-semibold rounded-xl bg-rose-50 border border-rose-200 text-rose-700 hover:bg-rose-100 transition-colors flex items-center gap-1.5 cursor-pointer"
                >
                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                    <span>Hapus Modul</span>
                </button>
            @endcan
        </div>
    </div>

    @include('pages.modules._form', [
        'isEdit' => true,
        'formAction' => route('modules.update', $module->id),
        'module' => $module,
        'schools' => $schools,
        'nextMeetingNumber' => $module->meeting_number,
        'suggestedBadges' => $suggestedBadges ?? collect(),
    ])
</div>
@endsection
