@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="{ activeTab: '{{ request('tab', 'theory') }}' }">
    <!-- Breadcrumb & Actions -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <a
            href="{{ route('modules.index') }}"
            class="text-xs font-semibold text-slate-500 hover:text-emerald-700 flex items-center gap-1.5 transition-colors"
        >
            <i data-lucide="arrow-left" class="w-4 h-4"></i>
            <span>Kembali ke Katalog Modul</span>
        </a>

        <div class="flex items-center gap-2 flex-wrap">
            <span class="px-2.5 py-0.5 rounded text-xs font-mono font-bold bg-slate-100 text-slate-700">
                Pertemuan #{{ $module->meeting_number }}
            </span>
            <span class="px-2.5 py-0.5 rounded text-xs font-bold uppercase bg-emerald-50 text-emerald-800 border border-emerald-200">
                {{ $module->badge }}
            </span>

            @can('update', $module)
                <a
                    href="{{ route('modules.edit', $module->id) }}"
                    class="px-2.5 py-1 text-xs font-semibold rounded-lg bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 transition-colors flex items-center gap-1"
                >
                    <i data-lucide="edit-3" class="w-3.5 h-3.5 text-slate-500"></i>
                    <span>Edit Modul</span>
                </a>
            @endcan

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
                        itemName: '{{ $module->title }} (Pertemuan #{{ $module->meeting_number }})',
                        itemDetails: 'Modul praktikum kurikulum ini akan dihapus secara permanen beserta panduan langkah praktikum di dalamnya. Tindakan ini tidak dapat dibatalkan.',
                        confirmText: 'Ya, Hapus Permanen Sekarang'
                    })"
                    class="px-2.5 py-1 text-xs font-semibold rounded-lg bg-rose-50 border border-rose-200 text-rose-700 hover:bg-rose-100 transition-colors flex items-center gap-1 cursor-pointer"
                >
                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                    <span>Hapus</span>
                </button>
            @endcan
        </div>
    </div>

    <!-- Main Module Header -->
    <div class="p-6 rounded-2xl bg-white border border-slate-200 shadow-sm space-y-3">
        <x-breadcrumb :items="[
            ['label' => \App\Support\BreadcrumbGroup::for('modules')],
            ['label' => 'Modul Praktikum', 'url' => route('modules.index')],
            ['label' => 'Modul #' . $module->meeting_number],
        ]" />
        <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
            {{ $module->title }}
        </h1>
        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed max-w-4xl">
            {{ $module->subtitle }}
        </p>

        <div class="pt-2 flex items-center gap-4 text-xs font-mono text-slate-500 flex-wrap">
            <span class="flex items-center gap-1.5">
                <i data-lucide="clock" class="w-4 h-4 text-slate-400"></i>
                <span>Durasi: {{ $module->duration_minutes }} Menit ({{ max(1, (int) round($module->duration_minutes / 45)) }} JP)</span>
            </span>
            @if(!empty($module->activity_mode))
                <span>•</span>
                <span class="flex items-center gap-1.5 font-sans font-medium text-slate-600">
                    <i data-lucide="compass" class="w-4 h-4 text-slate-400"></i>
                    <span>Mode: {{ $module->activity_mode }}</span>
                </span>
            @endif
            <span>•</span>
            <span class="flex items-center gap-1.5 font-sans font-medium text-slate-600">
                <i data-lucide="{{ $module->isGroupMode() ? 'users' : 'user' }}" class="w-4 h-4 text-slate-400"></i>
                <span>LKS: {{ $module->isGroupMode() ? 'Kelompok (Ketua)' : 'Individu' }}</span>
            </span>
            <span>•</span>
            @if($module->isGlobal())
                <span class="flex items-center gap-1.5 text-emerald-700 font-semibold">
                    <i data-lucide="check-circle" class="w-4 h-4 text-emerald-600"></i>
                    <span>Standar Industri Pertanian Presisi 4.0</span>
                </span>
            @else
                <span class="flex items-center gap-1.5 text-indigo-700 font-semibold">
                    <i data-lucide="building-2" class="w-4 h-4 text-indigo-600"></i>
                    <span>Modul Kustom: {{ $module->school?->name ?? 'Sekolah Mitra' }}</span>
                </span>
                @if($module->creator)
                    <span>•</span>
                    <span class="text-slate-500 font-normal">
                        Oleh: {{ $module->creator->name }}
                    </span>
                @endif
            @endif
        </div>
    </div>

    @if(session('success'))
        <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-medium flex items-center gap-2">
            <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600 shrink-0"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 text-xs space-y-1">
            <div class="font-semibold">Mohon periksa kembali pengisian Anda:</div>
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Tab Navigation -->
    <div class="flex items-center border-b border-slate-200 gap-2 overflow-x-auto text-xs font-semibold">
        <button
            type="button"
            @click="activeTab = 'theory'"
            :class="activeTab === 'theory' ? 'border-emerald-600 text-emerald-800 border-b-2 font-bold' : 'text-slate-500 hover:text-slate-800'"
            class="py-3 px-4 flex items-center gap-2 transition-colors shrink-0"
        >
            <i data-lucide="book-open" class="w-4 h-4"></i>
            <span>1. Teori & Capaian</span>
        </button>

        <button
            type="button"
            @click="activeTab = 'wiring'"
            :class="activeTab === 'wiring' ? 'border-emerald-600 text-emerald-800 border-b-2 font-bold' : 'text-slate-500 hover:text-slate-800'"
            class="py-3 px-4 flex items-center gap-2 transition-colors shrink-0"
        >
            <i data-lucide="cpu" class="w-4 h-4"></i>
            <span>2. Skema Wiring & Terminal</span>
        </button>

        <button
            type="button"
            @click="activeTab = 'steps'"
            :class="activeTab === 'steps' ? 'border-emerald-600 text-emerald-800 border-b-2 font-bold' : 'text-slate-500 hover:text-slate-800'"
            class="py-3 px-4 flex items-center gap-2 transition-colors shrink-0"
        >
            <i data-lucide="list-ordered" class="w-4 h-4"></i>
            <span>3. Langkah Kerja (SOP)</span>
        </button>

        <button
            type="button"
            @click="activeTab = 'lks'"
            :class="activeTab === 'lks' ? 'border-emerald-600 text-emerald-800 border-b-2 font-bold' : 'text-slate-500 hover:text-slate-800'"
            class="py-3 px-4 flex items-center gap-2 transition-colors shrink-0"
        >
            <i data-lucide="file-text" class="w-4 h-4"></i>
            <span>4. Laporan Praktikum</span>
        </button>

        <button
            type="button"
            @click="activeTab = 'rubric'"
            :class="activeTab === 'rubric' ? 'border-emerald-600 text-emerald-800 border-b-2 font-bold' : 'text-slate-500 hover:text-slate-800'"
            class="py-3 px-4 flex items-center gap-2 transition-colors shrink-0"
        >
            <i data-lucide="award" class="w-4 h-4"></i>
            <span>5. Rubrik Penilaian Guru</span>
        </button>

        <button
            type="button"
            @click="activeTab = 'pdf'"
            :class="activeTab === 'pdf' ? 'border-emerald-600 text-emerald-800 border-b-2 font-bold' : 'text-slate-500 hover:text-slate-800'"
            class="py-3 px-4 flex items-center gap-2 transition-colors shrink-0"
        >
            <i data-lucide="file" class="w-4 h-4"></i>
            <span>6. Materi Modul (PDF Viewer)</span>
        </button>
    </div>

    <!-- Tab 1: Teori & Capaian -->
    <div x-show="activeTab === 'theory'" class="space-y-6">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-6">
                <!-- Capaian Pembelajaran -->
                <div class="p-5 rounded-xl bg-white border border-slate-200 shadow-sm space-y-2">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Capaian Pembelajaran (CP)</h3>
                    <p class="text-sm text-slate-800 leading-relaxed font-medium">
                        {{ $module->capaian_pembelajaran }}
                    </p>
                </div>

                <!-- Landasan Teori -->
                <div class="p-5 rounded-xl bg-white border border-slate-200 shadow-sm space-y-3">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Landasan Teori Agronomi</h3>
                    <p class="text-xs sm:text-sm text-slate-700 leading-relaxed">
                        {{ $module->theory_summary }}
                    </p>
                </div>

                <!-- Tujuan Instruksional Khusus -->
                <div class="p-5 rounded-xl bg-white border border-slate-200 shadow-sm space-y-3">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Tujuan Pembelajaran</h3>
                    <ul class="space-y-2 text-xs text-slate-700">
                        @foreach($module->tujuan_pembelajaran ?? [] as $tujuan)
                            <li class="flex items-start gap-2">
                                <i data-lucide="check" class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5"></i>
                                <span>{{ $tujuan }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <!-- Sidebar Alat, Bahan & K3 -->
            <div class="space-y-6">
                <div class="p-5 rounded-xl bg-white border border-slate-200 shadow-sm space-y-3">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Alat & Bahan Praktikum</h3>
                    <ul class="space-y-2 text-xs text-slate-700">
                        @foreach($module->alat_bahan ?? [] as $alat)
                            <li class="flex items-center gap-2 p-2 rounded-lg bg-slate-50 border border-slate-100">
                                <i data-lucide="wrench" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                                <span>{{ $alat }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>

                @if(!empty($module->safety_checklist))
                    <div class="p-5 rounded-xl bg-white border border-slate-200 shadow-sm space-y-3">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Keselamatan Kerja (K3) &amp; Pemeriksaan Awal</h3>
                        <ul class="space-y-2 text-xs text-slate-700">
                            @foreach($module->safety_checklist as $k3Item)
                                <li class="flex items-start gap-2 p-2 rounded-lg bg-amber-50/50 border border-amber-100">
                                    <i data-lucide="shield-check" class="w-3.5 h-3.5 text-amber-700 shrink-0 mt-0.5"></i>
                                    <span>{{ $k3Item }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Tab 2: Wiring & Register Modbus -->
    <div x-show="activeTab === 'wiring'" class="space-y-6">
        <div class="p-5 rounded-xl bg-white border border-slate-200 shadow-sm space-y-4">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Skema Terminal & Pinout Hardware Kit</h3>
                <p class="text-xs text-slate-500">Koneksi kelistrikan dan proteksi arus trainer kit laboratorium</p>
            </div>

            @if(empty($module->wiring_pinout))
                <div class="p-6 rounded-xl bg-slate-50 border border-slate-200/80 text-center space-y-1.5">
                    <p class="text-xs font-semibold text-slate-700">Tidak Ada Perubahan Pengkabelan Khusus</p>
                    <p class="text-[11px] text-slate-500 max-w-md mx-auto">
                        Pertemuan ini tidak memerlukan skema wiring/pinout tambahan di luar instalasi standar meja Trainer Kit.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50 text-slate-500 font-mono text-[11px] uppercase">
                                <th class="py-2.5 px-3">Pin / Jalur</th>
                                <th class="py-2.5 px-3">Port Fisik</th>
                                <th class="py-2.5 px-3">Komponen Terpasang</th>
                                <th class="py-2.5 px-3">Fungsi Teknis</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-mono text-[11px]">
                            @foreach($module->wiring_pinout ?? [] as $pin)
                                <tr class="hover:bg-slate-50">
                                    <td class="py-2.5 px-3 font-bold text-emerald-800">{{ $pin['pin'] ?? '-' }}</td>
                                    <td class="py-2.5 px-3 text-slate-700">{{ $pin['port'] ?? '-' }}</td>
                                    <td class="py-2.5 px-3 text-slate-900 font-sans font-medium">{{ $pin['component'] ?? '-' }}</td>
                                    <td class="py-2.5 px-3 text-slate-500 font-sans">{{ $pin['functionDesc'] ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <!-- Tab 3: Langkah Kerja (SOP) -->
    <div x-show="activeTab === 'steps'" class="space-y-4">
        @foreach($module->steps ?? [] as $step)
            <div class="p-5 rounded-xl bg-white border border-slate-200 shadow-sm space-y-2">
                <div class="flex items-center gap-3">
                    <span class="w-7 h-7 rounded-lg bg-emerald-600 text-white font-mono font-bold text-xs flex items-center justify-center">
                        {{ $step['stepNumber'] ?? $loop->iteration }}
                    </span>
                    <h4 class="text-sm font-bold text-slate-900">{{ $step['title'] }}</h4>
                </div>
                <p class="text-xs sm:text-sm text-slate-700 leading-relaxed pl-10">
                    {{ $step['instruction'] }}
                </p>
            </div>
        @endforeach
    </div>

    <!-- Tab 4: Laporan Praktikum -->
    <div x-show="activeTab === 'lks'" x-cloak class="space-y-6">
        @if(Auth::user()?->isSiswa())
            @include('pages.modules.partials._lks-student-form')
        @else
            @include('pages.modules.partials._lks-teacher-preview')
        @endif
    </div>

    <!-- Tab 5: Rubrik Penilaian Guru -->
    <div x-show="activeTab === 'rubric'" x-cloak class="space-y-6">
        <div class="p-6 rounded-2xl bg-white border border-slate-200 shadow-sm space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Rubrik Asesmen Kompetensi Vokasi 4-Skala</h3>
                    <p class="text-xs text-slate-500">
                        Standar evaluasi Kurikulum Merdeka SMK · Skala: <span class="font-tabular font-semibold">4=100 · 3=85 · 2=70 · 1=55</span> (KKTP Tuntas ≥ 75)
                    </p>
                </div>
                @if($module->usesK3Gate())
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50 border border-amber-200 text-[11px] font-semibold text-amber-900 shrink-0">
                        <i data-lucide="shield-alert" class="w-3.5 h-3.5 text-amber-700"></i>
                        <span>Aturan K3 Wajib Lulus Aktif</span>
                    </span>
                @endif
            </div>

            <!-- Rubric Criteria Reference -->
            <div class="space-y-4">
                @foreach($module->rubric ?? [] as $aspect)
                    @php
                        $isK3Aspect = $module->usesK3Gate() && (
                            ($aspect['is_k3_gate'] ?? null) === true
                            || (! array_key_exists('is_k3_gate', $aspect) && ($aspect['id'] ?? '') === 'r1')
                        );
                    @endphp
                    <div class="p-4 rounded-xl border border-slate-200 bg-slate-50 space-y-3">
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                            <div class="flex items-center gap-2">
                                <h4 class="text-xs font-bold text-slate-900">{{ $aspect['name'] }}</h4>
                                @if($isK3Aspect)
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-200">
                                        Wajib Lulus K3
                                    </span>
                                @endif
                            </div>
                            <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-emerald-100 text-emerald-800">
                                Bobot: {{ $aspect['weight'] }}%
                            </span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2 text-[11px]">
                            <div class="p-2.5 rounded bg-white border border-slate-200 space-y-1">
                                <span class="text-[10px] font-bold text-emerald-700 block uppercase">4 · Sangat Kompeten (100)</span>
                                <p class="text-slate-600">{{ $aspect['criteria']['score4'] ?? '-' }}</p>
                            </div>
                            <div class="p-2.5 rounded bg-white border border-slate-200 space-y-1">
                                <span class="text-[10px] font-bold text-blue-700 block uppercase">3 · Kompeten (85)</span>
                                <p class="text-slate-600">{{ $aspect['criteria']['score3'] ?? '-' }}</p>
                            </div>
                            <div class="p-2.5 rounded bg-white border border-slate-200 space-y-1">
                                <span class="text-[10px] font-bold text-amber-700 block uppercase">2 · Cukup Kompeten (70)</span>
                                <p class="text-slate-600">{{ $aspect['criteria']['score2'] ?? '-' }}</p>
                            </div>
                            <div class="p-2.5 rounded bg-white border border-slate-200 space-y-1">
                                <span class="text-[10px] font-bold text-rose-700 block uppercase">1 · Belum Kompeten (55)</span>
                                <p class="text-slate-600">{{ $aspect['criteria']['score1'] ?? '-' }}</p>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <!-- Centralized Reports Summary for Teacher/Staff (Grading happens on /reports/{report}) -->
            @if(Auth::check() && (Auth::user()->isGuru() || Auth::user()->isSuperuser() || Auth::user()->isAdmin()))
                <div class="pt-6 border-t border-slate-200 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="space-y-0.5">
                            <h4 class="text-xs font-bold text-slate-900 uppercase tracking-wider">Ringkasan Laporan Siswa Masuk ({{ $allReports->count() }})</h4>
                            <p class="text-[11px] text-slate-500">Pemeriksaan detail bukti telemetri, tabel log, penilaian rubrik, dan permintaan revisi dipusatkan di halaman Detail Laporan.</p>
                        </div>

                        <div class="flex items-center gap-2 flex-wrap">
                            @if($classrooms->isNotEmpty())
                                <form method="GET" action="{{ route('modules.show', $module->id) }}" class="flex items-center gap-2">
                                    <input type="hidden" name="tab" value="rubric">
                                    <label for="classroom_id" class="text-xs font-medium text-slate-600 whitespace-nowrap">Rombel:</label>
                                    <select
                                        name="classroom_id"
                                        id="classroom_id"
                                        onchange="this.form.submit()"
                                        class="px-2.5 py-1.5 text-xs rounded-xl bg-slate-50 border border-slate-200 text-slate-800 focus:bg-white focus:ring-1 focus:ring-emerald-500 cursor-pointer"
                                    >
                                        <option value="">Semua Kelas Binaan</option>
                                        @foreach($classrooms as $cls)
                                            <option value="{{ $cls->id }}" {{ (string) $selectedClassroomId === (string) $cls->id ? 'selected' : '' }}>
                                                {{ $cls->name }}{{ $cls->department ? ' (' . $cls->department . ')' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @if(!empty($selectedClassroomId))
                                        <a
                                            href="{{ route('modules.show', ['id' => $module->id, 'tab' => 'rubric']) }}"
                                            class="text-xs text-slate-500 hover:text-slate-800 font-medium px-2 py-1 rounded hover:bg-slate-100 transition-colors"
                                        >
                                            Reset
                                        </a>
                                    @endif
                                </form>
                            @endif

                            <a
                                href="{{ route('reports.index', ['module_id' => $module->id]) }}"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors"
                            >
                                <span>Buka Hub Laporan</span>
                                <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                            </a>
                        </div>
                    </div>

                    @if($allReports->isEmpty())
                        <div class="p-8 text-center bg-slate-50 rounded-xl border border-slate-200/80 space-y-2">
                            <div class="w-10 h-10 mx-auto rounded-full bg-slate-100 flex items-center justify-center text-slate-400">
                                <i data-lucide="inbox" class="w-5 h-5"></i>
                            </div>
                            <h5 class="text-xs font-bold text-slate-800">Belum Ada Pengumpulan Laporan</h5>
                            <p class="text-[11px] text-slate-500 max-w-sm mx-auto">
                                @if(!empty($selectedClassroomId))
                                    Tidak ada laporan praktikum yang masuk dari rombel/kelas yang dipilih.
                                @else
                                    Siswa binaan belum mengumpulkan laporan praktikum digital untuk modul pertemuan ini.
                                @endif
                            </p>
                        </div>
                    @else
                        <div class="overflow-x-auto border border-slate-200 rounded-xl">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 text-slate-600 text-[11px] border-b border-slate-200">
                                    <tr>
                                        <th class="py-2.5 px-3.5 font-semibold">Praktikan / Kelompok</th>
                                        <th class="py-2.5 px-3.5 font-semibold">Kelas &amp; Kit</th>
                                        <th class="py-2.5 px-3.5 font-semibold text-center">Status &amp; K3</th>
                                        <th class="py-2.5 px-3.5 font-semibold text-center">Nilai</th>
                                        <th class="py-2.5 px-3.5 font-semibold text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($allReports as $rep)
                                        @php
                                            $repClassroomName = $rep->user?->profile?->classroom?->name ?? $rep->user?->profile?->class_grade ?? '—';
                                        @endphp
                                        <tr class="hover:bg-slate-50/70">
                                            <td class="py-3 px-3.5">
                                                <div class="font-semibold text-slate-900">
                                                    {{ $rep->user->name ?? 'Siswa' }}
                                                </div>
                                                @if($rep->studentGroup)
                                                    <div class="text-[11px] text-indigo-700 font-medium mt-0.5">
                                                        Kelompok: {{ $rep->studentGroup->name }}
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="py-3 px-3.5 text-[11px] text-slate-600">
                                                <div>{{ $repClassroomName }}</div>
                                                @if($rep->device)
                                                    <div class="font-mono text-slate-500">{{ $rep->device->code }}</div>
                                                @endif
                                            </td>
                                            <td class="py-3 px-3.5 text-center">
                                                @php
                                                    $stClass = match ($rep->status) {
                                                        'graded' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                                                        'submitted' => 'bg-amber-50 text-amber-800 border-amber-200',
                                                        'revision' => 'bg-rose-50 text-rose-800 border-rose-200',
                                                        default => 'bg-slate-100 text-slate-700 border-slate-200',
                                                    };
                                                    $stText = match ($rep->status) {
                                                        'graded' => 'Selesai Dinilai',
                                                        'submitted' => 'Menunggu Review',
                                                        'revision' => 'Perlu Revisi',
                                                        'draft' => 'Draft',
                                                        default => ucfirst($rep->status ?? 'Draft'),
                                                    };
                                                @endphp
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ $stClass }}">
                                                    {{ $stText }}
                                                </span>
                                                @if($rep->k3_passed === false)
                                                    <div class="mt-1">
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800">
                                                            Remedial K3
                                                        </span>
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="py-3 px-3.5 text-center font-tabular font-bold text-slate-900">
                                                {{ $rep->final_grade !== null ? number_format((float) $rep->final_grade, 1) : '—' }}
                                            </td>
                                            <td class="py-3 px-3.5 text-right">
                                                <a
                                                    href="{{ route('reports.show', $rep->id) }}"
                                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg {{ $rep->status === 'submitted' ? 'bg-[#0c3c26] hover:bg-[#082819] text-white' : 'bg-slate-100 hover:bg-emerald-50 text-slate-700 hover:text-emerald-800' }} text-xs font-semibold transition-colors"
                                                >
                                                    <span>{{ $rep->status === 'graded' ? 'Lihat / Ubah Nilai' : 'Periksa & Nilai' }}</span>
                                                    <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <!-- Tab 6: Materi Modul (PDF Viewer) -->
    <div x-show="activeTab === 'pdf'" x-cloak class="space-y-4">
        @if(!empty($module->pdf_path))
            <div class="p-4 rounded-xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                        <i data-lucide="file-text" class="w-4 h-4 text-emerald-600"></i>
                        <span>Buku Panduan / Materi Praktikum #{{ $module->meeting_number }} (PDF)</span>
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">Format dokumen panduan resmi untuk siswa dan guru saat praktikum.</p>
                </div>
                <a
                    href="{{ asset('storage/' . $module->pdf_path) }}"
                    target="_blank"
                    download
                    class="px-3.5 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold flex items-center gap-1.5 transition-colors shadow-2xs cursor-pointer"
                >
                    <i data-lucide="download" class="w-3.5 h-3.5"></i>
                    <span>Unduh PDF</span>
                </a>
            </div>

            <div class="rounded-2xl border border-slate-200 overflow-hidden bg-slate-100 shadow-sm">
                <iframe
                    src="{{ asset('storage/' . $module->pdf_path) }}"
                    class="w-full h-[650px] sm:h-[800px] border-0"
                    title="PDF Viewer Modul Praktikum #{{ $module->meeting_number }}"
                >
                    <div class="p-6 text-center text-xs text-slate-500">
                        Browser Anda tidak mendukung pratinjau PDF langsung. 
                        <a href="{{ asset('storage/' . $module->pdf_path) }}" class="text-emerald-700 underline font-semibold">Klik di sini untuk mengunduh berkas PDF</a>.
                    </div>
                </iframe>
            </div>
        @else
            <div class="p-8 rounded-2xl bg-white border border-slate-200 text-center space-y-3 shadow-2xs">
                <div class="w-12 h-12 rounded-xl bg-slate-100 flex items-center justify-center mx-auto text-slate-400">
                    <i data-lucide="file-text" class="w-6 h-6"></i>
                </div>
                <h4 class="text-sm font-semibold text-slate-700">Berkas Materi PDF Belum Diunggah</h4>
                <p class="text-xs text-slate-500 max-w-md mx-auto">
                    Guru atau Superuser dapat mengunggah buku panduan praktikum format PDF untuk pertemuan #{{ $module->meeting_number }} ini melalui menu Edit Modul.
                </p>
                @can('update', $module)
                    <a href="{{ route('modules.edit', $module->id) }}" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold transition-colors">
                        <i data-lucide="upload" class="w-3.5 h-3.5"></i>
                        <span>Unggah Berkas PDF Sekarang</span>
                    </a>
                @endcan
            </div>
        @endif
    </div>
</div>
@endsection
