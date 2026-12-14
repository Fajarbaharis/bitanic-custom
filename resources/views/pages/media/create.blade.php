@extends('layouts.app')

@section('content')
<div class="max-w-5xl mx-auto space-y-6">
    <!-- Breadcrumb & Navigation -->
    <x-breadcrumb :items="[
        ['label' => \App\Support\BreadcrumbGroup::for('agronomy')],
        ['label' => 'Media Tanam', 'url' => route('media.index')],
        ['label' => 'Tambah Plot'],
    ]" />

    <!-- Header (Unboxed, Bitanic Standard) -->
    <div>
        <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
            Tambah Plot Media Tanam
        </h1>
        <p class="text-xs sm:text-sm text-slate-500 mt-1">
            Buat racikan substrat media tanam beserta 1 komoditas tanaman utama untuk ditempatkan pada laci Trainer Kit.
        </p>
    </div>

    <!-- Form Surface -->
    <div class="bg-white border border-slate-200/80 rounded-2xl shadow-2xs p-5 sm:p-6">
        @include('pages.media.partials._form', [
            'mode' => 'create',
            'action' => route('media.store'),
            'submitLabel' => 'Simpan Media Tanam',
        ])
    </div>
</div>
@endsection
