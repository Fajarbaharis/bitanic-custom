@extends('layouts.app')

@section('content')
@php
    $initials = strtoupper(substr($user->name ?? 'U', 0, 2));
    $summaryType = $roleSummary['type'] ?? 'siswa';
    $isSuperuserProfile = $summaryType === 'superuser';
    $isSchoolAdminProfile = $summaryType === 'school_admin';
    $isGuru = $summaryType === 'guru';
    $isSiswa = $summaryType === 'siswa';
    $homeroomNames = $user->homeroomClassrooms->pluck('name')->filter()->values();
@endphp

<div class="space-y-6">
    {{-- Page Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">
                Pengaturan Profil &amp; Akun
            </h1>
            <p class="text-sm text-slate-500 mt-1">
                Kelola informasi pribadi, kontak, dan keamanan kata sandi akun Bitanic Anda.
            </p>
        </div>
        <a
            href="{{ route('dashboard') }}"
            class="inline-flex items-center gap-2 self-start sm:self-auto px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 transition-colors"
        >
            <i data-lucide="arrow-left" class="w-4 h-4 text-slate-400" aria-hidden="true"></i>
            <span>Kembali ke Dashboard</span>
        </a>
    </div>

    @if (session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 flex items-center gap-2.5" role="status">
            <i data-lucide="check-circle-2" class="w-4.5 h-4.5 text-emerald-600 shrink-0" aria-hidden="true"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        {{-- Kolom Kiri: Ringkasan Akun & Keamanan Kata Sandi (Compact) --}}
        <div class="space-y-6">
            {{-- Kartu 1: Ringkasan Akun & Konteks Peran (Read-Only) --}}
            <section class="bg-white border border-slate-200/90 rounded-2xl p-5 sm:p-6 shadow-2xs space-y-5" aria-labelledby="account-summary-heading">
                <div class="flex items-center gap-3.5">
                    <div class="w-12 h-12 rounded-2xl bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold text-base shrink-0">
                        {{ $initials }}
                    </div>
                    <div class="min-w-0">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[10px] font-semibold mb-1">
                            {{ $roleSummary['role_label'] ?? ucfirst($user->role) }}
                        </span>
                        <h2 id="account-summary-heading" class="text-base font-bold text-slate-900 truncate">
                            {{ $user->name }}
                        </h2>
                        <p class="text-xs text-slate-500 truncate">{{ $user->email }}</p>
                    </div>
                </div>

                <div class="border-t border-slate-100 pt-4 space-y-3 text-xs">
                    @if ($isSuperuserProfile)
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-slate-500">Cakupan Akses</span>
                            <span class="font-semibold text-emerald-800 text-right">Platform Pusat (Nasional)</span>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-slate-500">Sekolah Mitra Aktif</span>
                            <span class="font-tabular font-semibold text-slate-800 text-right">
                                {{ $roleSummary['schools_active'] ?? 0 }} / {{ $roleSummary['schools_total'] ?? 0 }} sekolah
                            </span>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-slate-500">Trainer Kit Terdaftar</span>
                            <span class="font-tabular font-semibold text-slate-800 text-right">
                                {{ $roleSummary['devices_total'] ?? 0 }} unit
                            </span>
                        </div>
                    @elseif ($isSchoolAdminProfile)
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-slate-500">Sekolah</span>
                            <span class="font-semibold text-slate-800 text-right">{{ $user->school?->name ?? '—' }}</span>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-slate-500">Status Lisensi</span>
                            <span class="font-semibold text-right {{ ($roleSummary['license_status'] ?? null) === 'active' ? 'text-emerald-700' : 'text-amber-700' }}">
                                @if(($roleSummary['license_status'] ?? null) === 'active')
                                    Aktif @if(!empty($roleSummary['license_expires_at'])) (s.d. {{ $roleSummary['license_expires_at'] }}) @endif
                                @elseif(!empty($roleSummary['license_status']))
                                    {{ ucfirst((string) $roleSummary['license_status']) }}
                                @else
                                    Belum Terdaftar
                                @endif
                            </span>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-slate-500">Civitas Sekolah</span>
                            <span class="font-tabular font-semibold text-slate-800 text-right">
                                {{ $roleSummary['teachers_count'] ?? 0 }} Guru · {{ $roleSummary['students_count'] ?? 0 }} Siswa
                            </span>
                        </div>
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-slate-500">Trainer Kit</span>
                            <span class="font-tabular font-semibold text-slate-800 text-right">
                                {{ $roleSummary['devices_count'] ?? 0 }} unit
                            </span>
                        </div>
                    @else
                        <div class="flex items-start justify-between gap-3">
                            <span class="text-slate-500">Sekolah</span>
                            <span class="font-semibold text-slate-800 text-right">{{ $user->school?->name ?? '—' }}</span>
                        </div>

                        <div class="flex items-start justify-between gap-3">
                            <span class="text-slate-500">{{ $isGuru ? 'NIP / NUPTK' : 'NIS / NISN' }}</span>
                            <span class="font-mono font-tabular font-semibold text-slate-800 text-right">
                                {{ $profile?->identifier_number ?: '—' }}
                            </span>
                        </div>

                        @if ($isGuru)
                            <div class="flex items-start justify-between gap-3">
                                <span class="text-slate-500">Program Keahlian</span>
                                <span class="font-semibold text-slate-800 text-right">{{ $profile?->department ?: '—' }}</span>
                            </div>

                            <div class="flex items-start justify-between gap-3">
                                <span class="text-slate-500">Kelas Binaan</span>
                                <span class="font-semibold text-slate-800 text-right">
                                    {{ $homeroomNames->isNotEmpty() ? $homeroomNames->join(', ') : '—' }}
                                </span>
                            </div>
                        @endif

                        @if ($isSiswa)
                            <div class="flex items-start justify-between gap-3">
                                <span class="text-slate-500">Kelas</span>
                                <span class="font-semibold text-slate-800 text-right">
                                    {{ $profile?->classroom?->name ?? $profile?->class_grade ?? '—' }}
                                </span>
                            </div>

                            <div class="flex items-start justify-between gap-3">
                                <span class="text-slate-500">Kelompok Praktikum</span>
                                <span class="font-semibold text-slate-800 text-right">
                                    {{ $profile?->studentGroup?->name ?? $profile?->group_name ?? '—' }}
                                </span>
                            </div>

                            <div class="flex items-start justify-between gap-3">
                                <span class="text-slate-500">Trainer Kit</span>
                                <span class="font-mono font-tabular font-semibold text-slate-800 text-right">
                                    {{ $profile?->assigned_kit_id ?: '—' }}
                                </span>
                            </div>
                        @endif
                    @endif
                </div>
            </section>

            {{-- Kartu 2 (Compact): Keamanan Akun & Kata Sandi --}}
            <section
                class="bg-white border border-slate-200/90 rounded-2xl p-4 sm:p-5 shadow-2xs"
                aria-labelledby="password-form-heading"
                x-data="{ showCurrent: false, showNew: false, showConfirm: false }"
            >
                <div class="border-b border-slate-100 pb-3 mb-4">
                    <h2 id="password-form-heading" class="text-sm font-bold text-slate-900">
                        Keamanan Akun &amp; Kata Sandi
                    </h2>
                    <p class="text-[11px] text-slate-500 mt-0.5 leading-relaxed">
                        Minimal 8 karakter dengan huruf besar, huruf kecil, dan angka.
                    </p>
                    @if ($user->password_changed_at)
                        <p class="text-[11px] text-slate-400 mt-1">
                            Diubah: {{ $user->password_changed_at->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMM YYYY, HH:mm') }} WIB
                        </p>
                    @endif
                </div>

                <form method="POST" action="{{ route('profile.password.update') }}" class="space-y-3">
                    @csrf
                    @method('PUT')

                    <div>
                        <label for="current-password" class="block text-[11px] font-semibold text-slate-700 mb-1">
                            Kata Sandi Saat Ini <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <input
                                id="current-password"
                                name="current_password"
                                :type="showCurrent ? 'text' : 'password'"
                                required
                                autocomplete="current-password"
                                class="w-full rounded-xl border border-slate-200 bg-white pl-3 pr-9 py-2 text-xs text-slate-900 focus:border-[#0c3c26] focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/15"
                            />
                            <button
                                type="button"
                                @click="showCurrent = ! showCurrent"
                                class="absolute inset-y-0 right-0 px-2.5 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer"
                                aria-label="Tampilkan atau sembunyikan kata sandi saat ini"
                            >
                                <i data-lucide="eye" x-show="!showCurrent" class="w-3.5 h-3.5"></i>
                                <i data-lucide="eye-off" x-show="showCurrent" x-cloak class="w-3.5 h-3.5"></i>
                            </button>
                        </div>
                        @error('current_password')
                            <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="new-password" class="block text-[11px] font-semibold text-slate-700 mb-1">
                            Kata Sandi Baru <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <input
                                id="new-password"
                                name="password"
                                :type="showNew ? 'text' : 'password'"
                                required
                                autocomplete="new-password"
                                class="w-full rounded-xl border border-slate-200 bg-white pl-3 pr-9 py-2 text-xs text-slate-900 focus:border-[#0c3c26] focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/15"
                            />
                            <button
                                type="button"
                                @click="showNew = ! showNew"
                                class="absolute inset-y-0 right-0 px-2.5 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer"
                                aria-label="Tampilkan atau sembunyikan kata sandi baru"
                            >
                                <i data-lucide="eye" x-show="!showNew" class="w-3.5 h-3.5"></i>
                                <i data-lucide="eye-off" x-show="showNew" x-cloak class="w-3.5 h-3.5"></i>
                            </button>
                        </div>
                        @error('password')
                            <p class="mt-1 text-[11px] text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="confirm-password" class="block text-[11px] font-semibold text-slate-700 mb-1">
                            Konfirmasi Kata Sandi Baru <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <input
                                id="confirm-password"
                                name="password_confirmation"
                                :type="showConfirm ? 'text' : 'password'"
                                required
                                autocomplete="new-password"
                                class="w-full rounded-xl border border-slate-200 bg-white pl-3 pr-9 py-2 text-xs text-slate-900 focus:border-[#0c3c26] focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/15"
                            />
                            <button
                                type="button"
                                @click="showConfirm = ! showConfirm"
                                class="absolute inset-y-0 right-0 px-2.5 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer"
                                aria-label="Tampilkan atau sembunyikan konfirmasi kata sandi"
                            >
                                <i data-lucide="eye" x-show="!showConfirm" class="w-3.5 h-3.5"></i>
                                <i data-lucide="eye-off" x-show="showConfirm" x-cloak class="w-3.5 h-3.5"></i>
                            </button>
                        </div>
                    </div>

                    <div class="pt-1">
                        <button
                            type="submit"
                            class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold transition-colors shadow-2xs cursor-pointer"
                        >
                            <i data-lucide="key-round" class="w-3.5 h-3.5" aria-hidden="true"></i>
                            <span>Perbarui Kata Sandi</span>
                        </button>
                    </div>
                </form>
            </section>
        </div>

        {{-- Kolom Kanan: Form Informasi Pribadi & Kontak --}}
        <div class="lg:col-span-2">
            <section class="bg-white border border-slate-200/90 rounded-2xl p-5 sm:p-6 shadow-2xs" aria-labelledby="profile-form-heading">
                <div class="border-b border-slate-100 pb-4 mb-5">
                    <h2 id="profile-form-heading" class="text-base font-bold text-slate-900">
                        Informasi Pribadi &amp; Kontak
                    </h2>
                    <p class="text-xs text-slate-500 mt-1">
                        Perbarui nama tampilan, alamat email aktif, dan detail kontak Anda.
                    </p>
                </div>

                <form
                    method="POST"
                    action="{{ route('profile.update') }}"
                    x-data="{ originalEmail: @js(strtolower($user->email)), emailInput: @js(old('email', $user->email)), get emailChanged() { return (this.emailInput || '').trim().toLowerCase() !== this.originalEmail; } }"
                    class="space-y-4"
                >
                    @csrf
                    @method('PUT')

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="profile-name" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Nama Lengkap <span class="text-rose-500">*</span>
                            </label>
                            <input
                                id="profile-name"
                                name="name"
                                type="text"
                                required
                                value="{{ old('name', $user->name) }}"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 focus:border-[#0c3c26] focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/15"
                            />
                            @error('name')
                                <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="profile-email" class="block text-xs font-semibold text-slate-700 mb-1.5">
                                Alamat Email <span class="text-rose-500">*</span>
                            </label>
                            <input
                                id="profile-email"
                                name="email"
                                type="email"
                                required
                                x-model="emailInput"
                                class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 focus:border-[#0c3c26] focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/15"
                            />
                            @error('email')
                                <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div x-show="emailChanged" x-cloak class="rounded-xl border border-amber-200 bg-amber-50 p-3.5 space-y-1.5">
                        <label for="profile-current-password" class="block text-xs font-semibold text-amber-950">
                            Konfirmasi Kata Sandi Saat Ini <span class="text-rose-500">*</span>
                        </label>
                        <input
                            id="profile-current-password"
                            name="current_password"
                            type="password"
                            :required="emailChanged"
                            autocomplete="current-password"
                            placeholder="Masukkan kata sandi saat ini untuk mengubah email"
                            class="w-full rounded-xl border border-amber-300 bg-white px-3.5 py-2 text-xs text-slate-900 focus:border-[#0c3c26] focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/15"
                        />
                        @error('current_password')
                            <p class="text-xs text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="profile-phone" class="block text-xs font-semibold text-slate-700 mb-1.5">
                            Nomor HP / WhatsApp
                        </label>
                        <input
                            id="profile-phone"
                            name="phone"
                            type="text"
                            value="{{ old('phone', $profile?->phone) }}"
                            placeholder="Contoh: 081234567890"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-900 font-tabular focus:border-[#0c3c26] focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/15"
                        />
                        @error('phone')
                            <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="pt-2 flex justify-end">
                        <button
                            type="submit"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-[#0c3c26] hover:bg-[#092e1d] text-white text-xs sm:text-sm font-semibold transition-colors shadow-2xs cursor-pointer"
                        >
                            <i data-lucide="save" class="w-4 h-4" aria-hidden="true"></i>
                            <span>Simpan Perubahan Profil</span>
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</div>
@endsection
