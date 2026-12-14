@extends('layouts.app')

@section('content')
<div class="max-w-5xl mx-auto space-y-5">
    <!-- Breadcrumb & Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('modules')],
                ['label' => 'Modul Praktikum', 'url' => route('modules.index')],
                ['label' => Auth::user()->isSuperuser() ? 'Tambah Modul Praktikum' : 'Tambah Modul Kustom'],
            ]" />
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
                {{ Auth::user()->isSuperuser() ? 'Tambah Modul Praktikum Baru' : 'Tambah Modul Kustom Sekolah' }}
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                {{ Auth::user()->isSuperuser()
                    ? 'Susun modul Standar Nasional atau Modul Kustom untuk sekolah mitra secara terstruktur dalam 4 tahap.'
                    : 'Susun silabus, langkah kerja, skema wiring, rubrik penilaian 4-skala, dan pertanyaan LKS untuk siswa sekolah Anda.' }}
            </p>
        </div>

        <a
            href="{{ route('modules.index') }}"
            class="self-start sm:self-center px-3.5 py-2 text-xs font-semibold rounded-xl bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 transition-colors shrink-0"
        >
            Kembali ke Katalog
        </a>
    </div>

    <x-validation-errors title="Mohon periksa kembali isian modul:" />

    @include('pages.modules._form', [
        'isEdit' => false,
        'formAction' => route('modules.store'),
        'module' => null,
        'schools' => $schools,
        'nextMeetingNumber' => $nextMeetingNumber,
        'suggestedBadges' => $suggestedBadges ?? collect(),
    ])
</div>
@endsection
