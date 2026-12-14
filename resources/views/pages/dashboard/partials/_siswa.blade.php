@php
    $progress = $siswaData['progress'] ?? [];
    $percent = (int) ($progress['percent'] ?? 0);
    $radius = 38;
    $circumference = 2 * M_PI * $radius;
    $dashOffset = $circumference * (1 - max(0, min(100, $percent)) / 100);
    $nextModule = $siswaData['next_module'] ?? null;
    $moduleCards = $siswaData['module_cards'] ?? [];
    $todaySchedules = $siswaData['today_schedules'] ?? [];
    $activeKit = $siswaData['active_kit'] ?? null;
    $recentTasks = $siswaData['recent_tasks'] ?? [];
    $latestAchievement = $siswaData['latest_achievement'] ?? null;
@endphp

<div class="space-y-6">
    {{-- Header Salam Personal --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
                Selamat Datang, {{ $user?->name ?? 'Siswa' }}!
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-0.5 flex items-center gap-2 flex-wrap">
                <span>Belajar Precision Agriculture dari Dasar hingga Praktik</span>
                @if(! empty($siswaData['classroom_label']) || ! empty($siswaData['department_label']))
                    <span class="text-slate-300">•</span>
                    <span class="font-medium text-slate-700">
                        {{ collect([$siswaData['classroom_label'] ?? null, $siswaData['department_label'] ?? null])->filter()->implode(' · ') }}
                    </span>
                @endif
            </p>
        </div>

        <div class="text-xs font-medium text-slate-500 font-tabular shrink-0">
            {{ $siswaData['today_label'] ?? '' }}
        </div>
    </div>

    {{-- Baris 1: Hero Learning Path (8 col) + Progres Belajar (4 col) --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">
        {{-- Hero Card --}}
        <section class="lg:col-span-8 rounded-2xl bg-leaf-900 text-white p-6 sm:p-7 flex flex-col justify-between gap-5 relative overflow-hidden border border-leaf-900/30 shadow-2xs">
            <div class="absolute inset-0 pointer-events-none select-none" aria-hidden="true">
                <img
                    src="{{ asset('images/pertnianhijau.png') }}"
                    alt=""
                    class="w-full h-full object-cover object-center"
                />
                <div
                    class="absolute inset-0"
                    style="background: linear-gradient(105deg, rgba(12, 60, 38, 0.96) 0%, rgba(12, 60, 38, 0.86) 45%, rgba(20, 83, 45, 0.55) 75%, rgba(20, 83, 45, 0.30) 100%);"
                ></div>
            </div>
            <div class="relative z-10 space-y-2.5 max-w-lg">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-white/15 text-leaf-50 border border-white/15">
                    Kurikulum Merdeka ATPH 4.0
                </span>
                <h2 class="text-xl sm:text-2xl font-bold tracking-tight leading-snug">
                    Precision Agriculture Learning Path
                </h2>
                <p class="text-xs sm:text-sm text-leaf-100 leading-relaxed">
                    Kuasai sensor tanah, kontrol irigasi &amp; fertigasi, analisis telemetri, dan praktik budidaya presisi menggunakan Trainer Kit Bitanic.
                </p>
            </div>

            <div class="relative z-10 flex flex-wrap items-center gap-3">
                @if($nextModule)
                    <a
                        href="{{ $nextModule['url'] }}"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white text-leaf-900 hover:bg-leaf-50 text-xs sm:text-sm font-bold shadow-2xs transition-colors"
                    >
                        <span>Lanjutkan Belajar</span>
                        <i data-lucide="arrow-right" class="w-4 h-4"></i>
                    </a>
                    <span class="text-xs text-leaf-100/90">
                        Berikutnya: <strong class="text-white">Pertemuan {{ $nextModule['meeting_number'] ?? '—' }} — {{ $nextModule['title'] }}</strong>
                    </span>
                @else
                    <a
                        href="{{ route('modules.index') }}"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white text-leaf-900 hover:bg-leaf-50 text-xs sm:text-sm font-bold shadow-2xs transition-colors"
                    >
                        <span>Buka Daftar Modul</span>
                        <i data-lucide="arrow-right" class="w-4 h-4"></i>
                    </a>
                @endif
            </div>
        </section>

        {{-- Ringkasan Progres Belajar --}}
        <section class="lg:col-span-4 rounded-2xl bg-white border border-slate-200/90 p-5 shadow-2xs flex items-center justify-between gap-4">
            <div class="relative w-24 h-24 shrink-0 flex items-center justify-center">
                <svg class="w-24 h-24 -rotate-90" viewBox="0 0 96 96" aria-hidden="true">
                    <circle cx="48" cy="48" r="{{ $radius }}" stroke-width="8" class="stroke-slate-100" fill="none" />
                    <circle
                        cx="48"
                        cy="48"
                        r="{{ $radius }}"
                        stroke-width="8"
                        stroke-linecap="round"
                        class="stroke-emerald-600 transition-all duration-500"
                        fill="none"
                        stroke-dasharray="{{ number_format($circumference, 2, '.', '') }}"
                        stroke-dashoffset="{{ number_format($dashOffset, 2, '.', '') }}"
                    />
                </svg>
                <div class="absolute inset-0 flex flex-col items-center justify-center text-center">
                    <span class="text-lg font-bold text-slate-900 font-tabular leading-none">{{ $percent }}%</span>
                    <span class="text-[10px] font-medium text-slate-500 mt-0.5">Progres</span>
                </div>
            </div>

            <div class="flex-1 min-w-0 space-y-2.5">
                <div class="flex items-center gap-2 text-xs">
                    <i data-lucide="book-open" class="w-4 h-4 text-emerald-600 shrink-0"></i>
                    <span class="font-bold font-tabular text-slate-900">{{ $progress['completed_modules'] ?? 0 }}</span>
                    <span class="text-slate-600 truncate">Modul Selesai</span>
                </div>
                <div class="flex items-center gap-2 text-xs">
                    <i data-lucide="flask-conical" class="w-4 h-4 text-emerald-600 shrink-0"></i>
                    <span class="font-bold font-tabular text-slate-900">{{ $progress['submitted_reports'] ?? 0 }}</span>
                    <span class="text-slate-600 truncate">Laporan Terkirim</span>
                </div>
                <div class="flex items-center gap-2 text-xs">
                    <i data-lucide="award" class="w-4 h-4 text-emerald-600 shrink-0"></i>
                    <span class="font-bold font-tabular text-slate-900">{{ $progress['average_score'] !== null ? number_format((float) $progress['average_score'], 1) : '—' }}</span>
                    <span class="text-slate-600 truncate">Rata-rata Nilai</span>
                </div>
            </div>
        </section>
    </div>

    {{-- Baris 2: Modul Pembelajaran (8 col) + Jadwal Hari Ini & Trainer Kit Status (4 col) --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        {{-- Modul Pembelajaran --}}
        <section class="lg:col-span-8 rounded-2xl bg-white border border-slate-200/90 p-5 shadow-2xs space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">Modul Pembelajaran</h2>
                    <p class="text-xs text-slate-500">Progres penyelesaian modul praktikum Anda.</p>
                </div>
                <a href="{{ route('modules.index') }}" class="text-xs font-semibold text-emerald-700 hover:text-emerald-800 hover:underline shrink-0">
                    Lihat semua →
                </a>
            </div>

            @if(empty($moduleCards))
                <div class="py-10 text-center text-xs text-slate-500 border border-dashed border-slate-200 rounded-xl">
                    Belum ada modul praktikum yang tersedia untuk sekolah Anda.
                </div>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3.5">
                    @foreach($moduleCards as $card)
                        <a
                            href="{{ $card['url'] }}"
                            class="group rounded-xl border border-slate-200 hover:border-emerald-300 bg-slate-50/40 hover:bg-emerald-50/30 p-3.5 flex flex-col justify-between gap-3 transition-colors"
                        >
                            <div class="flex items-start gap-2.5">
                                <span class="w-7 h-7 rounded-lg bg-emerald-100 text-emerald-800 border border-emerald-200 flex items-center justify-center text-xs font-bold font-tabular shrink-0">
                                    {{ $card['meeting_number'] ?? $loop->iteration }}
                                </span>
                                <div class="min-w-0">
                                    <h3 class="text-xs font-bold text-slate-900 group-hover:text-emerald-800 line-clamp-2 leading-snug">
                                        {{ $card['title'] }}
                                    </h3>
                                    <span class="inline-block mt-1 text-[10px] font-semibold {{ $card['status_key'] === 'graded' ? 'text-emerald-700' : ($card['status_key'] === 'revision' ? 'text-amber-700' : 'text-slate-500') }}">
                                        {{ $card['status_label'] }}
                                    </span>
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <div class="flex-1 h-1.5 rounded-full bg-slate-200 overflow-hidden">
                                    <div
                                        class="h-full rounded-full transition-all {{ $card['status_key'] === 'revision' ? 'bg-amber-500' : 'bg-emerald-600' }}"
                                        style="width: {{ $card['progress_percent'] }}%;"
                                    ></div>
                                </div>
                                <span class="text-[11px] font-semibold font-tabular text-slate-600 shrink-0">
                                    {{ $card['progress_percent'] }}%
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Kolom Kanan: Jadwal Hari Ini + Trainer Kit Status --}}
        <div class="lg:col-span-4 space-y-5">
            {{-- Jadwal Hari Ini --}}
            <section class="rounded-2xl bg-white border border-slate-200/90 p-5 shadow-2xs space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <i data-lucide="calendar-days" class="w-4 h-4 text-emerald-700"></i>
                        <h2 class="text-sm font-bold text-slate-900">Jadwal Hari Ini</h2>
                    </div>
                    <a href="{{ route('schedules.index') }}" class="text-[11px] font-semibold text-emerald-700 hover:underline">
                        Semua jadwal
                    </a>
                </div>

                @if(empty($todaySchedules))
                    <p class="text-xs text-slate-500 py-3">
                        Tidak ada jadwal praktikum hari ini.
                    </p>
                @else
                    <ul class="space-y-2.5">
                        @foreach($todaySchedules as $sched)
                            <li class="flex items-start gap-2.5 text-xs">
                                <span class="w-2 h-2 rounded-full bg-emerald-600 mt-1.5 shrink-0"></span>
                                <div class="min-w-0">
                                    <div class="font-semibold text-slate-800 truncate">
                                        <span class="font-tabular text-emerald-700">{{ $sched['time_label'] }}</span>
                                        <span class="text-slate-400 mx-1">—</span>
                                        <span>{{ $sched['title'] }}</span>
                                    </div>
                                    @if(! empty($sched['device_code']))
                                        <div class="text-[11px] text-slate-500 font-mono">{{ $sched['device_code'] }}</div>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Trainer Kit Status --}}
            <section class="rounded-2xl bg-white border border-slate-200/90 p-5 shadow-2xs space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-slate-900">Trainer Kit Status</h2>
                    <a href="{{ route('iot-monitoring.index') }}" class="text-[11px] font-semibold text-emerald-700 hover:underline">
                        Monitoring →
                    </a>
                </div>

                @if(! $activeKit)
                    <p class="text-xs text-slate-500 py-2">
                        Belum ada unit Trainer Kit yang terhubung ke jadwal kelas Anda.
                    </p>
                @else
                    <div class="flex items-center justify-between gap-2 text-xs">
                        <div class="flex items-center gap-1.5 min-w-0">
                            <span class="w-2 h-2 rounded-full shrink-0 {{ $activeKit['is_online'] ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                            <span class="font-semibold text-slate-800 truncate">{{ $activeKit['code'] }} — {{ $activeKit['status_label'] }}</span>
                        </div>
                        @if(! empty($activeKit['provenance']))
                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold {{ $activeKit['provenance'] === 'hardware' ? 'bg-emerald-100 text-emerald-800' : 'bg-indigo-100 text-indigo-800' }}">
                                {{ $activeKit['provenance'] === 'hardware' ? 'Hardware' : 'Simulasi' }}
                            </span>
                        @endif
                    </div>

                    <div class="grid grid-cols-4 gap-2 pt-1">
                        <div class="rounded-lg bg-slate-50 border border-slate-200/80 p-2 text-center">
                            <div class="text-[10px] text-slate-500">Tanah</div>
                            <div class="text-xs font-bold font-tabular text-slate-900 mt-0.5">
                                {{ $activeKit['humidity'] !== null ? number_format($activeKit['humidity'], 0).'%' : '—' }}
                            </div>
                        </div>
                        <div class="rounded-lg bg-slate-50 border border-slate-200/80 p-2 text-center">
                            <div class="text-[10px] text-slate-500">Suhu</div>
                            <div class="text-xs font-bold font-tabular text-slate-900 mt-0.5">
                                {{ $activeKit['temperature'] !== null ? number_format($activeKit['temperature'], 1).'°C' : '—' }}
                            </div>
                        </div>
                        <div class="rounded-lg bg-slate-50 border border-slate-200/80 p-2 text-center">
                            <div class="text-[10px] text-slate-500">pH</div>
                            <div class="text-xs font-bold font-tabular text-slate-900 mt-0.5">
                                {{ $activeKit['ph'] !== null ? number_format($activeKit['ph'], 1) : '—' }}
                            </div>
                        </div>
                        <div class="rounded-lg bg-slate-50 border border-slate-200/80 p-2 text-center">
                            <div class="text-[10px] text-slate-500">EC</div>
                            <div class="text-xs font-bold font-tabular text-slate-900 mt-0.5">
                                {{ $activeKit['ec'] !== null ? number_format($activeKit['ec'], 0) : '—' }}
                            </div>
                        </div>
                    </div>

                    <p class="text-[11px] text-slate-500">
                        @if($activeKit['recorded_at_label'])
                            Pembacaan terakhir: <span class="font-tabular text-slate-700">{{ $activeKit['recorded_at_label'] }}</span>
                        @else
                            Belum ada transmisi data sensor.
                        @endif
                    </p>
                @endif
            </section>
        </div>
    </div>

    {{-- Baris 3: Tugas & Laporan Terbaru (7 col) + Capaian Terbaru (5 col) --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        <section class="lg:col-span-7 rounded-2xl bg-white border border-slate-200/90 p-5 shadow-2xs space-y-3">
            <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <i data-lucide="clipboard-list" class="w-4 h-4 text-slate-700"></i>
                    <h2 class="text-sm font-bold text-slate-900">Tugas &amp; Laporan Terbaru</h2>
                </div>
                <a href="{{ route('reports.index') }}" class="text-xs font-semibold text-emerald-700 hover:underline">
                    Lihat laporan →
                </a>
            </div>

            @if(empty($recentTasks))
                <p class="text-xs text-slate-500 py-4">Belum ada tugas modul praktikum yang tersedia.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-slate-200 text-slate-500 font-semibold">
                                <th class="py-2 pr-3">Modul / Tugas</th>
                                <th class="py-2 px-3">Nilai</th>
                                <th class="py-2 pl-3 text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($recentTasks as $task)
                                <tr class="hover:bg-slate-50/70">
                                    <td class="py-2.5 pr-3">
                                        <a href="{{ $task['url'] }}" class="font-semibold text-slate-800 hover:text-emerald-700">
                                            {{ $task['title'] }}
                                        </a>
                                    </td>
                                    <td class="py-2.5 px-3 font-tabular text-slate-700">
                                        {{ $task['score'] !== null ? number_format($task['score'], 1) : '—' }}
                                    </td>
                                    <td class="py-2.5 pl-3 text-right">
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold border {{ match ($task['status_key']) {
                                            'graded' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                                            'submitted' => 'bg-blue-50 text-blue-800 border-blue-200',
                                            'revision' => 'bg-amber-50 text-amber-800 border-amber-200',
                                            default => 'bg-slate-100 text-slate-600 border-slate-200',
                                        } }}">
                                            {{ $task['status_label'] }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="lg:col-span-5 rounded-2xl bg-white border border-slate-200/90 p-5 shadow-2xs flex flex-col justify-between gap-4">
            <div class="flex items-center gap-2">
                <i data-lucide="trophy" class="w-4 h-4 text-emerald-700"></i>
                <h2 class="text-sm font-bold text-slate-900">Capaian Terbaru</h2>
            </div>

            @if(! $latestAchievement)
                <div class="py-4 text-xs text-slate-500 leading-relaxed">
                    Belum ada laporan praktikum yang dinilai guru. Selesaikan LKS pada modul aktif untuk melihat capaian kompetensi Anda di sini.
                </div>
            @else
                <div class="flex items-center gap-4">
                    <div class="w-16 h-16 rounded-2xl bg-emerald-50 border border-emerald-200 flex flex-col items-center justify-center shrink-0">
                        <span class="text-xl font-bold font-tabular text-emerald-800 leading-none">{{ number_format($latestAchievement['score'], 0) }}</span>
                        <span class="text-[10px] font-semibold text-emerald-700 mt-0.5">Nilai</span>
                    </div>
                    <div class="min-w-0 space-y-1">
                        <div class="text-sm font-bold text-slate-900 truncate">{{ $latestAchievement['module_title'] }}</div>
                        @if(! empty($latestAchievement['feedback']))
                            <p class="text-xs text-slate-600 line-clamp-2">{{ $latestAchievement['feedback'] }}</p>
                        @endif
                        <div class="text-[11px] font-medium text-emerald-700">
                            Dinilai: {{ $latestAchievement['graded_at_label'] }}
                        </div>
                    </div>
                </div>

                <div class="pt-2 border-t border-slate-100 flex justify-end">
                    <a href="{{ $latestAchievement['report_url'] }}" class="text-xs font-semibold text-emerald-700 hover:underline">
                        Lihat detail penilaian →
                    </a>
                </div>
            @endif
        </section>
    </div>
</div>
