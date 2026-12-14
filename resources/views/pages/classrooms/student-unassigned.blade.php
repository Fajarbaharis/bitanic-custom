@extends('layouts.app')

@section('content')
<div class="space-y-6">
    <div class="space-y-1">
        <x-breadcrumb :items="[
            ['label' => \App\Support\BreadcrumbGroup::for('classes')],
            ['label' => 'Kelas Saya'],
        ]" />
        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900 font-sans">Kelas Saya</h1>
        <p class="text-sm text-slate-500">{{ $schoolName ?? 'Sekolah Saya' }}</p>
    </div>

    <div class="rounded-2xl bg-white border border-slate-200/90 p-8 sm:p-12 shadow-2xs text-center">
        <div class="max-w-md mx-auto space-y-3">
            <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-500 flex items-center justify-center mx-auto">
                <i data-lucide="school" class="w-6 h-6"></i>
            </div>
            <h2 class="text-base font-bold text-slate-900">Anda Belum Terdaftar di Kelas Mana Pun</h2>
            <p class="text-xs sm:text-sm text-slate-500 leading-relaxed">
                Hubungi Admin Sekolah atau Guru Pembimbing Anda untuk menempatkan akun Anda ke dalam kelas yang sesuai.
            </p>
        </div>
    </div>
</div>
@endsection
