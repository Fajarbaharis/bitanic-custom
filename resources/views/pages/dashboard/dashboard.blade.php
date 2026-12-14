@extends('layouts.app')

@section('content')
<div class="space-y-6">

    @php
        $isSiswa = (bool) $user?->isSiswa();
        $isGuru = (bool) $user?->isGuru();
        $isSuperuser = (bool) $user?->isSuperuser();
        $isSchoolAdmin = (bool) ($user && $user->isAdmin());
        $isAdmin = $isSuperuser || $isSchoolAdmin;

        $offlineKitsCount = max(0, $totalKitsCount - $onlineKitsCount);

        $rolePillLabel = match (true) {
            $isGuru => 'Guru Pembimbing',
            $isSuperuser => 'Superuser Platform',
            (bool) $user?->isSuperSchoolAdmin() => 'Super Admin Sekolah',
            $isSchoolAdmin => 'Admin Sekolah',
            $isSiswa => 'Siswa Praktikan',
            default => 'Pengguna Bitanic',
        };

        $welcomeGreeting = 'Selamat datang, ' . ($user?->name ?? 'Pengguna Bitanic') . '.';

        $welcomeCondition = match (true) {
            $totalKitsCount === 0 => 'Belum ada Trainer Kit terdaftar pada laboratorium.',
            $offlineKitsCount === $totalKitsCount => $offlineKitsCount . ' dari ' . $totalKitsCount . ' unit Trainer Kit belum mengirim telemetri. Periksa koneksi kit agar siap dipakai.',
            $offlineKitsCount > 0 => $offlineKitsCount . ' dari ' . $totalKitsCount . ' unit Trainer Kit sedang offline. Segera lakukan pengecekan unit.',
            default => 'Semua ' . $totalKitsCount . ' unit Trainer Kit aktif terhubung dan siap digunakan untuk kegiatan praktikum.',
        };
    @endphp

    {{-- PAGE HEADER --}}
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end justify-between border-b border-slate-200/80 pb-4">
        <div class="min-w-0">
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('dashboard')],
                ['label' => 'Dashboard'],
            ]" />
            @if(! empty($schoolAdminData))
                <h1 class="text-page-title text-slate-900 truncate">{{ $schoolAdminData['school']['name'] }}</h1>
                <p class="text-supporting text-slate-500 mt-1">
                    NPSN <span class="font-tabular text-slate-700">{{ $schoolAdminData['school']['npsn'] }}</span>,
                    {{ $schoolAdminData['school']['city'] }}, {{ $schoolAdminData['school']['province'] }}
                    · Ringkasan operasional lab, armada Trainer Kit, dan progres praktikum.
                </p>
            @elseif(! empty($guruData))
                <h1 class="text-page-title text-slate-900 truncate">Dashboard Guru Pembimbing</h1>
                <p class="text-supporting text-slate-500 mt-1">
                    {{ $user?->school?->name ?? 'Sekolah' }}
                    @if($user?->profile?->department)
                        · Program Keahlian <span class="font-semibold text-slate-700">{{ $user->profile->department }}</span>
                    @endif
                    · Ringkasan kelas binaan, jadwal praktikum, dan penilaian LKS.
                </p>
            @else
                <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900 font-sans">Dashboard</h1>
                <p class="text-sm text-slate-500 mt-1">
                    {{ $isSuperuser && ! $selectedSchoolId ? 'Pusat kendali eksekutif, sebaran geografis sekolah mitra, lisensi institusional, dan armada IoT nasional.' : 'Ringkasan aktivitas akademik dan kondisi laboratorium.' }}
                </p>
            @endif
        </div>

        @if(! empty($schoolAdminData) || ! empty($guruData))
            <div class="text-xs text-slate-500 shrink-0 font-tabular self-start sm:self-end">
                {{ \Carbon\Carbon::now('Asia/Jakarta')->locale('id')->translatedFormat('l, d/m/Y · H:i') }} WIB
            </div>
        @elseif($user && $user->school)
            <div class="flex items-center gap-2 shrink-0 self-start sm:self-auto">
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white border border-slate-200 text-xs font-semibold text-slate-700 shadow-2xs">
                    <i data-lucide="building-2" class="w-3.5 h-3.5 text-slate-500"></i>
                    {{ $user->school->name }}
                </span>
            </div>
        @endif
    </header>

    @if(! empty($superuserData))
        @include('pages.dashboard.partials._superuser')

    @elseif(! empty($schoolAdminData))
        @include('pages.dashboard.partials._school-admin')

    @elseif(! empty($guruData))
        @include('pages.dashboard.partials._guru')

    @elseif($isSiswa && ! empty($siswaData))
        @include('pages.dashboard.partials._siswa')

    @else
        {{-- AUTHENTICATED DASHBOARD (Fallback) --}}

        {{-- 1. WELCOME BANNER CARD WITH CONTOUR ARTWORK --}}
        <section class="relative overflow-hidden rounded-2xl bg-white border border-slate-200/90 p-5 sm:p-6 shadow-2xs" aria-labelledby="welcome-heading">
            {{-- Subtle Topographic Contour Lines SVG (decorative backdrop on right) --}}
            <div class="absolute right-0 top-0 bottom-0 w-1/2 pointer-events-none opacity-40 hidden sm:block" aria-hidden="true">
                <svg class="w-full h-full text-slate-300" viewBox="0 0 500 200" fill="none" preserveAspectRatio="none">
                    <path d="M50,20 C150,70 300,10 500,50" stroke="currentColor" stroke-width="1.2" stroke-dasharray="2 3"/>
                    <path d="M0,60 C120,110 320,40 500,90" stroke="currentColor" stroke-width="1.2"/>
                    <path d="M0,100 C140,150 330,70 500,130" stroke="currentColor" stroke-width="1.2" stroke-dasharray="2 3"/>
                    <path d="M0,140 C160,190 350,110 500,170" stroke="currentColor" stroke-width="1.2"/>
                    <path d="M0,180 C180,220 380,140 500,200" stroke="currentColor" stroke-width="1.2"/>
                </svg>
            </div>

            <div class="relative z-10 space-y-4">
                {{-- Academic School Scope --}}
                @if($user?->school)
                    <div class="flex items-center gap-1.5 text-xs font-semibold text-slate-500">
                        <i data-lucide="building-2" class="w-3.5 h-3.5 text-slate-400"></i>
                        <span>{{ $user->school->name }}</span>
                    </div>
                @endif

                {{-- Greeting & Condition --}}
                <div class="space-y-1">
                    <h2 id="welcome-heading" class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">
                        {{ $welcomeGreeting }}
                    </h2>
                    <p class="text-xs sm:text-sm text-slate-600 max-w-2xl leading-relaxed">
                        {{ $welcomeCondition }}
                    </p>
                </div>

                {{-- Quick Action Shortcuts --}}
                <div class="pt-2 flex flex-wrap items-center gap-2 text-xs">
                    @if($isSiswa)
                        <a
                            href="{{ url('/iot-monitoring') }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 transition-colors font-medium"
                        >
                            <i data-lucide="gauge" class="w-3.5 h-3.5 text-emerald-600"></i>
                            <span>Monitoring IoT</span>
                        </a>
                        <a
                            href="{{ url('/modules') }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 transition-colors font-medium"
                        >
                            <i data-lucide="book-open" class="w-3.5 h-3.5 text-slate-500"></i>
                            <span>Modul Praktikum</span>
                        </a>
                        <a
                            href="{{ url('/reports') }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 transition-colors font-medium"
                            title="Laporan Praktikum Saya"
                        >
                            <i data-lucide="file-check" class="w-3.5 h-3.5 text-slate-500"></i>
                            <span>Laporan Praktikum</span>
                        </a>
                    @else
                        <a
                            href="{{ url('/iot-monitoring') }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 transition-colors font-medium"
                        >
                            <i data-lucide="gauge" class="w-3.5 h-3.5 text-slate-500"></i>
                            <span>Monitoring IoT</span>
                        </a>
                        <a
                            href="{{ url('/trainer-kits') }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 transition-colors font-medium"
                        >
                            <i data-lucide="cpu" class="w-3.5 h-3.5 text-slate-500"></i>
                            <span>Trainer Kit</span>
                        </a>
                        <a
                            href="{{ url('/telemetry/history') }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 transition-colors font-medium"
                        >
                            <i data-lucide="database" class="w-3.5 h-3.5 text-slate-500"></i>
                            <span>Riwayat Telemetri</span>
                        </a>
                    @endif
                </div>
            </div>
        </section>

        {{-- 2. SUMMARY METRICS ROW (1 Hero Dark Card + 2x2 White Cards Grid) --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-5" aria-labelledby="summary-heading">
            <h2 id="summary-heading" class="sr-only">Ringkasan Operasional Laboratorium</h2>

            {{-- Left Featured Card: Dark Forest Green (#0c3c26) --}}
            <div class="lg:col-span-4 rounded-2xl bg-[#0c3c26] text-white p-5 flex flex-col justify-between shadow-xs">
                <div class="space-y-4">
                    {{-- Title --}}
                    <div class="flex items-center gap-2 text-emerald-200 text-xs font-semibold">
                        <i data-lucide="check-circle" class="w-4 h-4 text-emerald-400"></i>
                        <span>Armada Trainer Kit</span>
                    </div>

                    {{-- Big Counter --}}
                    <div>
                        <span class="text-xs text-emerald-300 block mb-0.5">Unit Online</span>
                        <div class="flex items-baseline gap-2">
                            <span class="font-tabular text-4xl sm:text-5xl font-bold tracking-tight text-white">{{ $onlineKitsCount }}</span>
                            <span class="text-sm font-medium text-emerald-200/80">/ {{ $totalKitsCount }}</span>
                            <span class="text-xs text-emerald-300/80">
                                @if($totalKitsCount === 0)
                                    Belum ada Trainer Kit terdaftar
                                @elseif($onlineKitsCount === $totalKitsCount)
                                    Armada siap pakai
                                @else
                                    {{ $offlineKitsCount }} tidak terhubung
                                @endif
                            </span>
                        </div>
                    </div>

                    {{-- Status Breakdown Bar --}}
                    <div class="flex items-center gap-3 text-[11px] font-medium border-t border-white/10 pt-3">
                        <span class="inline-flex items-center gap-1 text-emerald-300">
                            <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                            Online: {{ $onlineKitsCount }}
                        </span>
                        <span class="inline-flex items-center gap-1 text-amber-300">
                            <span class="w-2 h-2 rounded-xs bg-amber-400"></span>
                            Peringatan: {{ count($anomalies) }}
                        </span>
                        <span class="inline-flex items-center gap-1 text-slate-300">
                            <span class="w-2 h-2 rounded-xs bg-slate-400"></span>
                            Offline: {{ $offlineKitsCount }}
                        </span>
                    </div>
                </div>

                {{-- Individual Kit Status Chips (Grid 3x2) --}}
                <div class="mt-5 grid grid-cols-3 gap-2">
                    @forelse($devices->take(6) as $kit)
                        @php $kitOnline = (bool) ($kit->is_online ?? false); @endphp
                        <a
                            href="{{ url('/iot-monitoring?device_id=' . $kit->id) }}"
                            class="px-2 py-1.5 rounded-lg bg-white/10 hover:bg-white/15 border border-white/10 flex items-center gap-1.5 text-[11px] font-medium transition-colors"
                            title="{{ $kit->code }}: {{ $kitOnline ? 'Online' : 'Offline' }}"
                        >
                            <span class="w-1.5 h-1.5 rounded-full {{ $kitOnline ? 'bg-emerald-400' : 'bg-slate-400' }}"></span>
                            <span class="font-mono text-white truncate">{{ $kit->code }}</span>
                        </a>
                    @empty
                        <div class="col-span-3 text-center py-2 text-xs text-emerald-200/60">
                            Belum ada Trainer Kit terdaftar
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- Right 3-Card White Metric Cards Grid (Attendance removed per meeting mandate) --}}
            <div class="lg:col-span-8 grid grid-cols-1 sm:grid-cols-3 gap-4">
                {{-- 1. Jadwal Terdekat --}}
                <div class="p-4 rounded-xl bg-white border border-slate-200/90 shadow-2xs flex flex-col justify-between">
                    <div class="space-y-1.5">
                        <dt class="flex items-center justify-between gap-2 text-xs font-semibold text-slate-500">
                            <span class="inline-flex items-center gap-1.5">
                                <i data-lucide="calendar" class="w-3.5 h-3.5 text-slate-400"></i>
                                <span>{{ $isSiswa ? 'Jadwal Praktikum Anda' : 'Jadwal terdekat' }}</span>
                            </span>
                            @if($todaySchedule && $todaySchedule->getAttribute('session_status') === 'running')
                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-semibold">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>Berlangsung
                                </span>
                            @endif
                        </dt>
                        <dd class="text-sm font-bold text-slate-900 mt-1 line-clamp-2">
                            {{ $todaySchedule?->title ?? 'Tidak ada jadwal berikutnya' }}
                        </dd>
                        @if($todaySchedule && ($todaySchedule->device || $todaySchedule->classroom))
                            <div class="flex items-center gap-1.5 flex-wrap pt-0.5">
                                @if($todaySchedule->device)
                                    <span class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono text-[10px] font-semibold text-slate-700">
                                        {{ $todaySchedule->device->code }}
                                    </span>
                                @endif
                                @if($todaySchedule->classroom)
                                    <span class="px-1.5 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-[10px] font-medium text-emerald-800">
                                        {{ $todaySchedule->classroom->name }}
                                    </span>
                                @endif
                            </div>
                        @endif
                    </div>
                    <dd class="text-xs text-slate-500 mt-3 space-y-1.5">
                        @if($todaySchedule)
                            <div class="font-tabular">
                                {{ $todaySchedule->activity_date?->format('d/m/Y') }} · {{ substr($todaySchedule->start_time ?? '', 0, 5) }}–{{ substr($todaySchedule->end_time ?? '', 0, 5) }} WIB
                            </div>
                            @if($todaySchedule->device_id || $todaySchedule->module_practicum_id)
                                <div class="flex items-center gap-3 pt-0.5 text-[11px] font-semibold">
                                    @if($todaySchedule->device_id)
                                        <a href="{{ url('/iot-monitoring?device_id=' . $todaySchedule->device_id) }}" class="text-emerald-700 hover:text-emerald-800 inline-flex items-center gap-1">
                                            <span>Monitoring Kit</span>
                                            <i data-lucide="arrow-up-right" class="w-3 h-3"></i>
                                        </a>
                                    @endif
                                    @if($todaySchedule->module_practicum_id)
                                        <a href="{{ route('modules.show', $todaySchedule->module_practicum_id) }}" class="text-slate-600 hover:text-slate-900 inline-flex items-center gap-1">
                                            <span>Buka Modul</span>
                                        </a>
                                    @endif
                                </div>
                            @endif
                        @else
                            Belum ada jadwal terdaftar untuk {{ $totalKitsCount }} unit Trainer Kit
                        @endif
                    </dd>
                </div>

                {{-- 2. Laporan Praktikum Menunggu Review / Laporan Praktikum Saya --}}
                <div class="p-4 rounded-xl bg-white border border-slate-200/90 shadow-2xs flex flex-col justify-between">
                    <div class="space-y-1">
                        <dt class="flex items-center gap-1.5 text-xs font-semibold text-slate-500">
                            <i data-lucide="file-check" class="w-3.5 h-3.5 text-slate-400"></i>
                            <span>{{ $isSiswa ? 'Laporan Praktikum Saya' : 'Laporan Praktikum Masuk' }}</span>
                        </dt>
                        <dd class="flex items-baseline gap-1.5 mt-1">
                            <span class="font-tabular text-2xl font-bold {{ $isSiswa && $studentReportsNeedingRevisionCount ? 'text-indigo-700' : ($isSiswa ? 'text-slate-900' : ($pendingReportsCount > 0 ? 'text-amber-700' : 'text-slate-900')) }}">{{ $isSiswa ? $studentOwnReportsCount : $pendingReportsCount }}</span>
                            <span class="text-xs font-medium text-slate-500">{{ $isSiswa ? 'laporan terkumpul' : 'laporan praktikan' }}</span>
                        </dd>
                    </div>
                    <dd class="text-xs text-slate-500 mt-3">
                        @if($isSiswa)
                            @if($studentOwnReportsCount === 0)
                                Belum ada laporan dikumpulkan.
                            @elseif($studentReportsNeedingRevisionCount > 0)
                                {{ $studentReportsNeedingRevisionCount }} laporan perlu revisi.
                            @else
                                Semua laporan telah direview.
                            @endif
                        @else
                            {{ $pendingReportsCount > 0 ? 'Laporan praktikan menunggu' : 'Antrean penilaian kosong.' }}
                        @endif
                    </dd>
                </div>

                {{-- 3. Peringatan Anomali --}}
                <div class="p-4 rounded-xl bg-white border border-slate-200/90 shadow-2xs flex flex-col justify-between">
                    <div class="space-y-1">
                        <dt class="flex items-center gap-1.5 text-xs font-semibold text-slate-500">
                            <i data-lucide="alert-triangle" class="w-3.5 h-3.5 text-amber-500"></i>
                            <span>Peringatan Anomali</span>
                        </dt>
                        <dd class="flex items-baseline gap-1.5 mt-1">
                            <span class="font-tabular text-2xl font-bold {{ count($anomalies) > 0 ? 'text-rose-700' : 'text-slate-900' }}">{{ $affectedStationsCount }}</span>
                            <span class="text-xs font-medium text-slate-500">unit terdampak</span>
                        </dd>
                    </div>
                    <dd class="text-xs text-slate-500 mt-3">
                        @if($hasFreshHardwareTelemetry && count($anomalies) > 0)
                            <span class="text-rose-600 font-medium">{{ count($anomalies) }} parameter melewati ambang pada data terbaru</span>
                        @elseif($totalKitsCount === 0)
                            Belum ada Trainer Kit terdaftar untuk diperiksa
                        @elseif($onlineKitsCount === 0)
                            <span class="text-amber-700 font-medium">{{ $offlineKitsCount }} unit offline</span> belum dievaluasi karena tidak ada data hardware segar.
                        @else
                            Belum ada data hardware segar untuk diperiksa
                        @endif
                    </dd>
                </div>

                {{-- Fitur Rekap Kehadiran Siswa: Ditiadakan dari UI aktif dashboard per notulensi 23 Nov 2026 --}}
                @if($attendanceDisplayPercent !== null)
                    <div class="hidden" data-feature="kehadiran-ditiadakan" aria-hidden="true">
                        <span>{{ $isSiswa ? 'Kehadiran Praktikum Saya' : 'Rata-rata Kehadiran Siswa' }}</span>
                        <span>{{ number_format($attendanceDisplayPercent, 1) }}</span>
                    </div>
                @endif
            </div>
        </section>

        {{-- 3. MIDDLE ROW (Agenda Praktikum Terdekat + Kesiapan Laboratorium Checklist) --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-5" aria-labelledby="agenda-heading">
            {{-- Left: Agenda Praktikum Terdekat (Timetable Grid + Sesi Hari Ini) --}}
            <div class="lg:col-span-8 rounded-2xl bg-white border border-slate-200/90 p-5 space-y-4 shadow-2xs">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 id="agenda-heading" class="text-sm font-bold text-slate-900 flex items-center gap-2">
                            <i data-lucide="clock" class="w-4 h-4 text-slate-500"></i>
                            <span>Agenda Praktikum Terdekat</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">Pemakaian Trainer Kit per jam &amp; daftar sesi hari ini.</p>
                    </div>
                    <a href="{{ url('/schedules') }}" class="text-xs font-semibold text-emerald-700 hover:text-emerald-800 inline-flex items-center gap-1 transition-colors">
                        <span>Kalender lengkap</span>
                        <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                    </a>
                </div>

                {{-- Timetable Grid --}}
                <div class="overflow-x-auto border border-slate-200 rounded-xl">
                    <table class="w-full text-xs text-center border-collapse min-w-[560px]">
                        <thead>
                            <tr class="bg-slate-50/70 border-b border-slate-200 text-slate-500 font-mono text-[11px]">
                                <th class="w-16 py-2 px-2 text-left font-sans font-semibold text-slate-700">Unit Kit</th>
                                @foreach(range(6, 17) as $hour)
                                    <th class="py-2 px-1 border-l border-slate-200 font-medium">{{ sprintf('%02d', $hour) }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-mono">
                            @forelse($devices->take(6) as $dev)
                                <tr>
                                    <td class="py-2.5 px-2 text-left font-semibold text-slate-800 bg-slate-50/40 whitespace-nowrap">
                                        {{ $dev->code }}
                                    </td>
                                    @foreach(range(6, 17) as $hour)
                                        @php
                                            $allocated = $hourlyAllocations[$dev->id][$hour] ?? null;
                                        @endphp
                                        <td class="py-2.5 px-1 border-l border-slate-100 text-slate-300">
                                            @if($allocated)
                                                <span class="inline-block w-full h-4 rounded bg-emerald-600/80 hover:bg-emerald-600 transition-colors cursor-pointer" title="{{ $allocated['title'] }} ({{ sprintf('%02d:00', $hour) }})"></span>
                                            @else
                                                <span class="inline-block w-full h-4 rounded bg-transparent"></span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="13" class="py-6 text-center text-slate-400 font-sans">
                                        Belum Ada Jadwal Praktikum
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Daftar Jadwal Praktikum Hari Ini (Role-Scoped) --}}
                @php
                    $displaySchedules = ($todaySchedulesList ?? collect())->isNotEmpty()
                        ? $todaySchedulesList->take(4)
                        : ($upcomingSchedules ?? collect())->take(3);
                @endphp
                @if($displaySchedules->isNotEmpty())
                    <div class="space-y-2 pt-1">
                        <div class="flex items-center justify-between text-[11px] font-semibold text-slate-500 uppercase tracking-wider">
                            <span>{{ ($todaySchedulesList ?? collect())->isNotEmpty() ? ($isSiswa ? 'Jadwal Praktikum Anda Hari Ini' : 'Jadwal Praktikum Hari Ini') : 'Agenda Mendatang' }}</span>
                            <span class="font-tabular normal-case font-medium">{{ $displaySchedules->count() }} sesi</span>
                        </div>
                        <div class="divide-y divide-slate-100 border border-slate-200/80 rounded-xl overflow-hidden bg-slate-50/40">
                            @foreach($displaySchedules as $sched)
                                @php
                                    $sStatus = $sched->getAttribute('session_status') ?? 'upcoming';
                                @endphp
                                <div class="px-3.5 py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs bg-white/80">
                                    <div class="min-w-0 space-y-0.5">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="font-tabular font-semibold text-slate-800">
                                                {{ $sched->activity_date?->format('d/m/Y') }} · {{ substr($sched->start_time ?? '', 0, 5) }}–{{ substr($sched->end_time ?? '', 0, 5) }}
                                            </span>
                                            @if($sStatus === 'running')
                                                <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-semibold">Berlangsung</span>
                                            @elseif($sStatus === 'finished')
                                                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 border border-slate-200 text-[10px] font-medium">Selesai</span>
                                            @else
                                                <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-medium">Akan Datang</span>
                                            @endif
                                            @if($sched->device)
                                                <span class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono text-[10px] font-semibold text-slate-700">
                                                    {{ $sched->device->code }}
                                                </span>
                                            @endif
                                        </div>
                                        <div class="font-medium text-slate-800 truncate">
                                            {{ $sched->title }}
                                            @if($sched->classroom)
                                                <span class="text-slate-500 font-normal">
                                                    — {{ $sched->classroom->name }}@if($sched->studentGroup) ({{ $sched->studentGroup->name }})@endif
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                    @if($sched->device_id || $sched->module_practicum_id)
                                        <div class="flex items-center gap-2 shrink-0 text-[11px] font-semibold">
                                            @if($sched->device_id)
                                                <a href="{{ url('/iot-monitoring?device_id=' . $sched->device_id) }}" class="px-2 py-1 rounded-lg bg-slate-50 hover:bg-emerald-50 text-slate-700 hover:text-emerald-700 border border-slate-200 transition-colors">
                                                    Monitoring
                                                </a>
                                            @endif
                                            @if($sched->module_practicum_id)
                                                <a href="{{ route('modules.show', $sched->module_practicum_id) }}" class="px-2 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 transition-colors">
                                                    Modul #{{ $sched->modulePracticum?->meeting_number ?? '' }}
                                                </a>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Schedule Caption (Clock centralized to widget) --}}
                <div class="space-y-1 text-xs text-slate-500">
                    <p class="flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full {{ $todaySchedulesCount > 0 ? 'bg-emerald-600' : 'bg-slate-400' }} shrink-0"></span>
                        @if($todaySchedulesCount > 0)
                            <span>{{ $todaySchedulesCount }} alokasi sesi praktikum aktif hari ini pada rentang jam operasional (06.00–18.00).</span>
                        @else
                            <span>Sesi praktikum belum ada jadwal. Sesi yang ditambahkan guru atau admin tampil sebagai balok pada baris unit Trainer Kit.</span>
                        @endif
                    </p>
                </div>
            </div>

            {{-- Right: Kesiapan Laboratorium Checklist --}}
            <div class="lg:col-span-4 rounded-2xl bg-white border border-slate-200/90 p-5 space-y-4 shadow-2xs flex flex-col justify-between">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="check-circle" class="w-4 h-4 text-emerald-600"></i>
                        <span>Kesiapan laboratorium</span>
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">Ringkasan kondisi saat ini.</p>
                </div>

                <div class="divide-y divide-slate-100 space-y-2 text-xs">
                    {{-- 1. Kit Terhubung --}}
                    <div class="pt-2 flex items-center justify-between gap-3">
                        <div class="flex items-start gap-2.5 min-w-0">
                            <i data-lucide="{{ $onlineKitsCount > 0 ? 'check-circle' : 'alert-triangle' }}" class="w-4 h-4 shrink-0 mt-0.5 {{ $onlineKitsCount > 0 ? 'text-emerald-600' : 'text-amber-500' }}"></i>
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-800">Kit terhubung</p>
                                <p class="text-[11px] text-slate-400 truncate">Kit yang mengirim telemetri</p>
                            </div>
                        </div>
                        <span class="font-semibold {{ $onlineKitsCount === 0 ? 'text-amber-700' : 'text-emerald-700' }} shrink-0">
                            {{ $onlineKitsCount }} dari {{ $totalKitsCount }}
                        </span>
                    </div>

                    {{-- 2. Telemetri Segar --}}
                    <div class="pt-2 flex items-center justify-between gap-3">
                        <div class="flex items-start gap-2.5 min-w-0">
                            <i data-lucide="{{ $hasFreshHardwareTelemetry ? 'check-circle' : 'alert-triangle' }}" class="w-4 h-4 shrink-0 mt-0.5 {{ $hasFreshHardwareTelemetry ? 'text-emerald-600' : 'text-amber-500' }}"></i>
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-800">Telemetri segar</p>
                                <p class="text-[11px] text-slate-400 truncate">Data hardware terbaru</p>
                            </div>
                        </div>
                        <span class="font-semibold {{ $hasFreshHardwareTelemetry ? 'text-emerald-700' : 'text-slate-500' }} shrink-0">
                            {{ $hasFreshHardwareTelemetry ? 'Tersedia' : 'Tidak ada' }}
                        </span>
                    </div>

                    {{-- 3. Jadwal Praktikum --}}
                    <div class="pt-2 flex items-center justify-between gap-3">
                        <div class="flex items-start gap-2.5 min-w-0">
                            <i data-lucide="calendar" class="w-4 h-4 shrink-0 mt-0.5 {{ $todaySchedulesCount > 0 ? 'text-emerald-600' : 'text-slate-400' }}"></i>
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-800">Jadwal praktikum</p>
                                <p class="text-[11px] text-slate-400 truncate">Sesi terdaftar hari ini</p>
                            </div>
                        </div>
                        <span class="font-semibold {{ $todaySchedulesCount > 0 ? 'text-emerald-700' : 'text-slate-500' }} shrink-0">
                            {{ $todaySchedulesCount > 0 ? $todaySchedulesCount . ' sesi aktif' : 'Belum ada' }}
                        </span>
                    </div>

                    {{-- 4. Antrean Penilaian Laporan Praktikum --}}
                    <div class="pt-2 flex items-center justify-between gap-3">
                        <div class="flex items-start gap-2.5 min-w-0">
                            <i data-lucide="file-check" class="w-4 h-4 shrink-0 mt-0.5 text-emerald-600"></i>
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-800">Antrean penilaian Laporan</p>
                                <p class="text-[11px] text-slate-400 truncate">Laporan praktikum masuk</p>
                            </div>
                        </div>
                        <span class="font-semibold {{ $pendingReportsCount > 0 ? 'text-amber-700' : 'text-emerald-700' }} shrink-0">
                            {{ $pendingReportsCount > 0 ? $pendingReportsCount . ' laporan' : 'Kosong' }}
                        </span>
                    </div>
                </div>

                <div class="pt-2">
                    <a
                        href="{{ url('/schedules') }}"
                        class="w-full py-2 px-3 rounded-lg bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 text-xs font-semibold flex items-center justify-center gap-1.5 transition-colors"
                    >
                        <span>Lihat Manajemen Jadwal</span>
                        <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                    </a>
                </div>
            </div>
        </section>

        {{-- 4. HARDWARE FLEET TABLE (Status Armada Trainer Kit IoT) --}}
        <section class="rounded-2xl bg-white border border-slate-200/90 p-5 space-y-4 shadow-2xs" aria-labelledby="fleet-heading">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h3 id="fleet-heading" class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="cpu" class="w-4 h-4 text-emerald-700"></i>
                        <span>Status Trainer Kit IoT</span>
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">Kondisi telemetri terkini pada masing-masing unit Trainer Kit siswa.</p>
                </div>

                <div class="flex items-center gap-3 text-xs">
                    <span class="inline-flex items-center gap-1 text-slate-600">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        {{ $onlineKitsCount }} online
                    </span>
                    <span class="inline-flex items-center gap-1 text-slate-600">
                        <span class="w-2 h-2 rounded-full bg-slate-400"></span>
                        {{ $offlineKitsCount }} offline
                    </span>
                    @if(! $isSiswa)
                        <a href="{{ url('/trainer-kits') }}" class="font-semibold text-emerald-700 hover:text-emerald-800 inline-flex items-center gap-1 transition-colors">
                            <span>Kelola armada kit</span>
                            <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                        </a>
                    @else
                        <a href="{{ url('/iot-monitoring') }}" class="font-semibold text-emerald-700 hover:text-emerald-800 inline-flex items-center gap-1 transition-colors">
                            <span>Buka Monitoring IoT</span>
                            <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                        </a>
                    @endif
                </div>
            </div>

            {{-- Scroll Cue for Mobile --}}
            <p class="flex items-center gap-1.5 text-xs text-slate-500 lg:hidden">
                <i data-lucide="chevrons-right" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                <span>Geser tabel ke samping untuk melihat semua kolom</span>
            </p>

            <div class="overflow-x-auto border border-slate-200 rounded-xl">
                <table class="w-full text-xs min-w-[840px]" role="table">
                    <thead>
                        <tr class="text-left font-semibold text-slate-500 bg-slate-50/70 border-b border-slate-200 whitespace-nowrap">
                            <th class="py-3 px-3 w-44 min-w-[150px]">Unit Trainer Kit</th>
                            <th class="py-3 px-3 w-28 min-w-[90px] text-center">Status</th>
                            <th class="py-3 px-3 w-28 min-w-[90px] text-center">pH</th>
                            <th class="py-3 px-3 w-28 min-w-[90px] text-center">Kelembapan Tanah (%)</th>
                            <th class="py-3 px-3 w-24 min-w-[80px] text-right">EC (µS/cm)</th>
                            <th class="py-3 px-3 w-32 min-w-[110px]">Terakhir</th>
                            <th class="py-3 px-3 w-24 min-w-[80px] text-center">Sumber</th>
                            <th class="py-3 px-4 w-28 min-w-[90px] text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($devices as $kit)
                            @php
                                $latest = $kit->latestReading;
                                $isOnline = (bool) ($kit->is_online ?? false);
                                $phVal = $latest && $latest->ph !== null ? (float) $latest->ph : null;
                                $humVal = $latest && $latest->humidity !== null ? (float) $latest->humidity : null;
                                $ecVal = $latest && $latest->ec !== null ? (float) $latest->ec : null;
                            @endphp
                            <tr class="hover:bg-slate-50/60 transition-colors">
                                {{-- Unit Trainer Kit --}}
                                <td class="py-3 px-3">
                                    <div>
                                        <span class="font-mono text-xs font-bold text-slate-900">{{ $kit->code }}</span>
                                        <p class="text-xs text-slate-700 font-medium mt-0.5 truncate">{{ $kit->bench_location ?? $kit->name }}</p>
                                        @if($isSuperuser && $kit->school)
                                            <p class="text-[11px] text-slate-400 mt-0.5 truncate max-w-[200px]">{{ $kit->school->name }}</p>
                                        @endif
                                    </div>
                                </td>

                                {{-- Status --}}
                                <td class="py-3 px-3 text-center">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-semibold {{ $isOnline ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-slate-100 text-slate-700 border border-slate-200' }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $isOnline ? 'bg-emerald-600' : 'bg-slate-400' }}" aria-hidden="true"></span>
                                        {{ $isOnline ? 'Online' : 'Offline' }}
                                    </span>
                                </td>

                                {{-- pH with Range Bar --}}
                                <td class="py-3 px-3 text-center">
                                    <div class="space-y-1">
                                        <span class="font-tabular text-xs font-semibold {{ $phVal !== null && $phVal < 5.5 ? 'text-rose-600' : 'text-slate-800' }}">
                                            {{ $phVal !== null ? number_format($phVal, 2) : '—' }}
                                        </span>
                                        <div class="w-20 mx-auto">
                                            <div class="h-1.5 w-full bg-slate-100 rounded-full overflow-hidden flex">
                                                <div class="w-[39%] bg-rose-200" title="0-5.5 (Masam)"></div>
                                                <div class="w-[21%] bg-emerald-300" title="5.5-7.5 (Optimal)"></div>
                                                <div class="w-[40%] bg-amber-200" title="7.5-14 (Basa)"></div>
                                            </div>
                                            <div class="flex justify-between text-[9px] text-slate-400 mt-0.5 font-mono">
                                                <span>0</span>
                                                <span>14</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                {{-- Kelembapan Tanah with Range Bar --}}
                                <td class="py-3 px-3 text-center">
                                    <div class="space-y-1">
                                        <span class="font-tabular text-xs font-semibold {{ $humVal !== null && $humVal < 25 ? 'text-rose-600' : 'text-slate-800' }}">
                                            {{ $humVal !== null ? number_format($humVal, 1) : '—' }}
                                        </span>
                                        <div class="w-20 mx-auto">
                                            <div class="h-1.5 w-full bg-slate-100 rounded-full overflow-hidden flex">
                                                <div class="w-[25%] bg-rose-200" title="0-25% (Kering)"></div>
                                                <div class="w-[45%] bg-emerald-300" title="25-70% (Optimal)"></div>
                                                <div class="w-[30%] bg-amber-200" title="70-100% (Basah)"></div>
                                            </div>
                                            <div class="flex justify-between text-[9px] text-slate-400 mt-0.5 font-mono">
                                                <span>0</span>
                                                <span>100</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                {{-- EC --}}
                                <td class="py-3 px-3 text-right">
                                    <span class="font-tabular text-xs font-semibold text-slate-800">
                                        {{ $ecVal !== null ? number_format($ecVal, 0) : '—' }}
                                    </span>
                                </td>

                                {{-- Terakhir --}}
                                <td class="py-3 px-3 text-slate-500 text-xs">
                                    {{ $latest?->recorded_at ? $latest->recorded_at->diffForHumans() : 'Belum Ada Transmisi Data' }}
                                </td>

                                {{-- Sumber (Provenance) --}}
                                <td class="py-3 px-3 text-center">
                                    @if($latest?->provenance)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-medium {{ $latest->provenance === 'hardware' ? 'bg-emerald-50 text-emerald-700' : ($latest->provenance === 'simulation' ? 'bg-indigo-50 text-indigo-700' : 'bg-slate-100 text-slate-600') }}">
                                            {{ $latest->provenance === 'hardware' ? 'Hardware' : ($latest->provenance === 'simulation' ? 'Simulasi' : 'Fixture') }}
                                        </span>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>

                                {{-- Aksi --}}
                                <td class="py-3 px-3 text-right">
                                    <a
                                        href="{{ url('/iot-monitoring?device_id=' . $kit->id) }}"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-white hover:bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-semibold transition-colors"
                                        aria-label="Lihat detail unit {{ $kit->code }}"
                                    >
                                        <span>Detail</span>
                                        <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-8 text-center space-y-1">
                                    <p class="text-xs font-semibold text-slate-700">Belum Ada Trainer Kit Terdaftar</p>
                                    <p class="text-xs text-slate-500">Unit Trainer Kit akan tampil di sini setelah didaftarkan.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- 5. BOTTOM ROW (Tren Telemetri 24 Jam + Anomali Lahan) --}}
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-5" aria-labelledby="tren-heading">
            {{-- Left: Tren Telemetri 24 Jam --}}
            <div class="lg:col-span-7 rounded-2xl bg-white border border-slate-200/90 p-5 space-y-4 shadow-2xs">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                    <div>
                        <h3 id="tren-heading" class="text-sm font-bold text-slate-900 flex items-center gap-2">
                            <i data-lucide="trending-up" class="w-4 h-4 text-slate-500"></i>
                            <span>Tren telemetri 24 jam</span>
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">Rata-rata seluruh Trainer Kit pada cakupan sekolah.</p>
                    </div>

                    {{-- Legend --}}
                    <div class="flex items-center gap-3 text-[11px] font-medium text-slate-500">
                        <span class="inline-flex items-center gap-1">
                            <span class="w-3 h-0.5 bg-emerald-600 rounded-full"></span>
                            pH
                        </span>
                        <span class="inline-flex items-center gap-1">
                            <span class="w-3 h-0.5 bg-teal-500 rounded-full"></span>
                            Kelembapan Tanah (%)
                        </span>
                        <span class="inline-flex items-center gap-1">
                            <span class="w-3 h-0.5 bg-amber-500 rounded-full"></span>
                            EC (µS/cm)
                        </span>
                    </div>
                </div>

                {{-- Chart Canvas with Empty State Overlay --}}
                <div class="relative h-48 w-full border border-slate-100 rounded-xl bg-slate-50/40 p-4 flex flex-col justify-between">
                    {{-- Y Axis Grid Lines --}}
                    <div class="absolute inset-x-4 inset-y-4 flex flex-col justify-between pointer-events-none opacity-40">
                        <div class="border-b border-slate-200 flex justify-between text-[9px] text-slate-400 font-mono"><span>100</span></div>
                        <div class="border-b border-slate-200 flex justify-between text-[9px] text-slate-400 font-mono"><span>75</span></div>
                        <div class="border-b border-slate-200 flex justify-between text-[9px] text-slate-400 font-mono"><span>50</span></div>
                        <div class="border-b border-slate-200 flex justify-between text-[9px] text-slate-400 font-mono"><span>25</span></div>
                        <div class="border-b border-slate-200 flex justify-between text-[9px] text-slate-400 font-mono"><span>0</span></div>
                    </div>

                    {{-- Empty State Center Message --}}
                    <div class="relative z-10 m-auto text-center space-y-1 py-4 px-6 rounded-xl bg-white/90 border border-slate-200/80 shadow-2xs">
                        <i data-lucide="wifi-off" class="w-5 h-5 text-slate-400 mx-auto"></i>
                        <p class="text-xs font-semibold text-slate-700">Menunggu transmisi pertama</p>
                        <p class="text-[11px] text-slate-500">Grafik terisi setelah kit mengirim data.</p>
                    </div>

                    {{-- X Axis Time Labels --}}
                    <div class="relative z-10 flex justify-between text-[10px] text-slate-400 font-mono px-2 pt-2 border-t border-slate-200">
                        <span>00.00</span>
                        <span>04.00</span>
                        <span>08.00</span>
                        <span>12.00</span>
                        <span>16.00</span>
                        <span>20.00</span>
                        <span>23.00</span>
                    </div>
                </div>
            </div>

            {{-- Right: Anomali Lahan dan Tindakan Lapangan --}}
            <div class="lg:col-span-5 rounded-2xl bg-white border border-slate-200/90 p-5 space-y-4 shadow-2xs flex flex-col justify-between">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                        <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-500"></i>
                        <span>Anomali lahan dan tindakan lapangan</span>
                    </h3>
                    <p class="text-xs text-slate-500 mt-0.5">Deteksi otomatis batas ambang toleransi agronomi.</p>
                </div>

                @php
                    $phHasAnomaly = collect($anomalies)->contains(fn ($a) => ($a['parameter'] ?? '') === 'pH Tanah');
                    $humHasAnomaly = collect($anomalies)->contains(fn ($a) => ($a['parameter'] ?? '') === 'Kadar Lengas');
                    $ecHasAnomaly = collect($anomalies)->contains(fn ($a) => ($a['parameter'] ?? '') === 'EC Salinitas');
                @endphp

                <div class="divide-y divide-slate-100 space-y-2 text-xs">
                    {{-- 1. pH Parameter Status --}}
                    <div class="pt-2 flex items-center justify-between gap-3">
                        <div class="flex items-start gap-2.5 min-w-0">
                            <div class="w-6 h-6 rounded-md bg-emerald-50 text-emerald-700 flex items-center justify-center shrink-0">
                                <i data-lucide="flask-conical" class="w-3.5 h-3.5"></i>
                            </div>
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-800">Keasaman (pH)</p>
                                <p class="text-[11px] text-slate-400 truncate">Batas ambang tanah dan larutan</p>
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded text-[10px] font-medium shrink-0 {{ ! $hasFreshHardwareTelemetry ? 'bg-slate-100 text-slate-600' : ($phHasAnomaly ? 'bg-rose-100 text-rose-800 font-semibold' : 'bg-emerald-50 text-emerald-700') }}">
                            {{ ! $hasFreshHardwareTelemetry ? 'Tidak dievaluasi' : ($phHasAnomaly ? 'Di luar ambang' : 'Normal') }}
                        </span>
                    </div>

                    {{-- 2. Kelembapan Media Status --}}
                    <div class="pt-2 flex items-center justify-between gap-3">
                        <div class="flex items-start gap-2.5 min-w-0">
                            <div class="w-6 h-6 rounded-md bg-teal-50 text-teal-700 flex items-center justify-center shrink-0">
                                <i data-lucide="droplet" class="w-3.5 h-3.5"></i>
                            </div>
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-800">Kelembapan media tanam</p>
                                <p class="text-[11px] text-slate-400 truncate">Batas ambang kadar air</p>
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded text-[10px] font-medium shrink-0 {{ ! $hasFreshHardwareTelemetry ? 'bg-slate-100 text-slate-600' : ($humHasAnomaly ? 'bg-rose-100 text-rose-800 font-semibold' : 'bg-emerald-50 text-emerald-700') }}">
                            {{ ! $hasFreshHardwareTelemetry ? 'Tidak dievaluasi' : ($humHasAnomaly ? 'Di luar ambang' : 'Normal') }}
                        </span>
                    </div>

                    {{-- 3. Konduktivitas EC Status --}}
                    <div class="pt-2 flex items-center justify-between gap-3">
                        <div class="flex items-start gap-2.5 min-w-0">
                            <div class="w-6 h-6 rounded-md bg-amber-50 text-amber-700 flex items-center justify-center shrink-0">
                                <i data-lucide="zap" class="w-3.5 h-3.5"></i>
                            </div>
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-800">Konduktivitas (EC)</p>
                                <p class="text-[11px] text-slate-400 truncate">Batas ambang nutrisi terlarut</p>
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded text-[10px] font-medium shrink-0 {{ ! $hasFreshHardwareTelemetry ? 'bg-slate-100 text-slate-600' : ($ecHasAnomaly ? 'bg-amber-100 text-amber-800 font-semibold' : 'bg-emerald-50 text-emerald-700') }}">
                            {{ ! $hasFreshHardwareTelemetry ? 'Tidak dievaluasi' : ($ecHasAnomaly ? 'Tinggi' : 'Normal') }}
                        </span>
                    </div>
                </div>

                {{-- Truthful Anomaly Disclaimer / Detailed Active Anomalies --}}
                @if(count($anomalies) > 0)
                    <div class="space-y-2 pt-2">
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-rose-100 text-rose-800">Perlu Intervensi</span>
                        @foreach($anomalies as $ano)
                            <div class="p-2.5 rounded-lg border border-rose-200 bg-rose-50/50 text-[11px] space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-mono font-bold text-slate-900">{{ $ano['device'] }}</span>
                                    <span class="font-semibold text-rose-700">{{ $ano['parameter'] }}: {{ $ano['value'] }}</span>
                                </div>
                                <p class="text-slate-600">{{ $ano['message'] }}</p>
                                <p class="font-medium text-emerald-800">Tindakan: {{ $ano['action'] }}</p>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="pt-2 text-[11px] text-slate-500 leading-relaxed border-t border-slate-100">
                        @if($totalKitsCount === 0)
                            <p class="text-slate-500">Data Pemantauan Tidak Tersedia. Belum ada Trainer Kit terdaftar.</p>
                        @elseif($onlineKitsCount === 0)
                            <p class="text-slate-500">Data Pemantauan Tidak Tersedia. Semua unit Trainer Kit sedang offline, jadi belum ada telemetri segar untuk dievaluasi. Hanya data hardware segar yang dihitung.</p>
                        @elseif(!$hasFreshHardwareTelemetry)
                            <p class="text-slate-500">Data Pemantauan Tidak Tersedia. Belum ada data hardware segar.</p>
                        @else
                            <p class="text-emerald-700 font-medium">Tidak Ada Anomali Terdeteksi pada data hardware terbaru.</p>
                        @endif
                    </div>
                @endif
            </div>
        </section>

    @endif
</div>
@endsection

@push('scripts')
@if (! empty($superuserData))
@php
    $suChartPayload = [
        'telemetry_7d_chart' => $superuserData['telemetry_7d_chart'] ?? [],
        'license_donut_chart' => $superuserData['license_donut_chart'] ?? [],
        'school_activity_7d_chart' => $superuserData['school_activity_7d_chart'] ?? [],
        'inventory_status_chart' => $superuserData['inventory_status_chart'] ?? [],
    ];
@endphp
<script>
window.__bitanicSuperuserCharts = window.__bitanicSuperuserCharts || [];

function destroySuperuserDashboardCharts() {
    if (! Array.isArray(window.__bitanicSuperuserCharts)) {
        window.__bitanicSuperuserCharts = [];
        return;
    }

    window.__bitanicSuperuserCharts.forEach((chart) => {
        try {
            if (chart && typeof chart.destroy === 'function') {
                chart.destroy();
            }
        } catch (e) {
            // Ignore cleanup errors during Turbo swaps
        }
    });
    window.__bitanicSuperuserCharts = [];
}

function initSuperuserDashboardCharts() {
    if (typeof window.ApexCharts === 'undefined') {
        return;
    }

    destroySuperuserDashboardCharts();

    const suData = @json($suChartPayload);
    const fontFamily = 'Inter, ui-sans-serif, system-ui, sans-serif';

    const telemetryEl = document.getElementById('su-telemetry-7d-chart');
    const telemetry = suData?.telemetry_7d_chart || {};
    if (telemetryEl && telemetry.has_data) {
        const telemetryChart = new window.ApexCharts(telemetryEl, {
            chart: {
                type: 'area',
                height: 256,
                fontFamily,
                toolbar: { show: false },
                zoom: { enabled: false },
            },
            stroke: {
                width: [2.5, 2],
                curve: 'smooth',
            },
            fill: {
                type: 'gradient',
                gradient: { opacityFrom: 0.25, opacityTo: 0.02 },
            },
            colors: ['#0c3c26', '#6366f1'],
            series: [
                { name: 'Hardware Asli', data: telemetry.hardware || [] },
                { name: 'Simulasi', data: telemetry.simulation || [] },
            ],
            xaxis: {
                categories: telemetry.categories || [],
                labels: { style: { fontSize: '11px', colors: '#64748b' } },
            },
            yaxis: {
                min: 0,
                labels: { style: { fontSize: '11px', colors: '#64748b' } },
            },
            grid: { borderColor: '#f1f5f9', strokeDashArray: 4 },
            legend: { position: 'top', horizontalAlign: 'right', fontSize: '11px' },
            dataLabels: { enabled: false },
        });
        telemetryChart.render();
        window.__bitanicSuperuserCharts.push(telemetryChart);
    }

    const licEl = document.getElementById('su-license-donut-chart');
    const lic = suData?.license_donut_chart || {};
    if (licEl && lic.has_data) {
        const licChart = new window.ApexCharts(licEl, {
            chart: { type: 'donut', height: 192, fontFamily },
            labels: lic.labels || [],
            series: lic.counts || [],
            colors: ['#0c3c26', '#f59e0b', '#dc2626', '#94a3b8'],
            legend: { position: 'bottom', fontSize: '11px' },
            dataLabels: { enabled: false },
            plotOptions: { pie: { donut: { size: '64%' } } },
        });
        licChart.render();
        window.__bitanicSuperuserCharts.push(licChart);
    }

    const actEl = document.getElementById('su-school-activity-chart');
    const act = suData?.school_activity_7d_chart || {};
    if (actEl && act.has_data) {
        const actChart = new window.ApexCharts(actEl, {
            chart: { type: 'bar', height: 224, fontFamily, toolbar: { show: false } },
            colors: ['#0c3c26', '#16a34a'],
            plotOptions: { bar: { borderRadius: 4, columnWidth: '48%' } },
            series: [
                { name: 'Sesi Praktikum', data: act.schedules || [] },
                { name: 'Laporan LKS', data: act.reports || [] },
            ],
            xaxis: {
                categories: act.categories || [],
                labels: { style: { fontSize: '11px', colors: '#64748b' } },
            },
            yaxis: {
                min: 0,
                labels: { style: { fontSize: '11px', colors: '#64748b' } },
            },
            grid: { borderColor: '#f1f5f9', strokeDashArray: 4 },
            legend: { position: 'top', horizontalAlign: 'right', fontSize: '11px' },
            dataLabels: { enabled: false },
        });
        actChart.render();
        window.__bitanicSuperuserCharts.push(actChart);
    }

    const invEl = document.getElementById('su-inventory-status-chart');
    const inv = suData?.inventory_status_chart || {};
    if (invEl && inv.has_data) {
        const invChart = new window.ApexCharts(invEl, {
            chart: { type: 'bar', height: 224, fontFamily, toolbar: { show: false } },
            colors: ['#0c3c26', '#64748b', '#3b82f6', '#f59e0b', '#dc2626'],
            plotOptions: { bar: { borderRadius: 4, distributed: true, columnWidth: '46%' } },
            series: [{ name: 'Jumlah Unit', data: inv.counts || [] }],
            xaxis: {
                categories: inv.labels || [],
                labels: { style: { fontSize: '11px', colors: '#64748b' } },
            },
            yaxis: {
                min: 0,
                labels: { style: { fontSize: '11px', colors: '#64748b' } },
            },
            grid: { borderColor: '#f1f5f9', strokeDashArray: 4 },
            legend: { show: false },
            dataLabels: { enabled: false },
        });
        invChart.render();
        window.__bitanicSuperuserCharts.push(invChart);
    }
}

document.addEventListener('DOMContentLoaded', initSuperuserDashboardCharts);
document.addEventListener('turbo:load', initSuperuserDashboardCharts);
document.addEventListener('turbo:before-cache', destroySuperuserDashboardCharts);
</script>
@endif
@if (! empty($schoolAdminData))
@php
    $saChartPayload = [
        'telemetry_24h_chart' => $schoolAdminData['telemetry_24h_chart'] ?? [],
        'lks_status_chart' => $schoolAdminData['lks_status_chart'] ?? [],
        'lab_usage_7d_chart' => $schoolAdminData['lab_usage_7d_chart'] ?? [],
        'irrigation_7d_chart' => $schoolAdminData['irrigation_7d_chart'] ?? [],
    ];
@endphp
<script>
window.__bitanicSchoolAdminCharts = window.__bitanicSchoolAdminCharts || [];

function destroySchoolAdminDashboardCharts() {
    if (! Array.isArray(window.__bitanicSchoolAdminCharts)) {
        window.__bitanicSchoolAdminCharts = [];
        return;
    }

    window.__bitanicSchoolAdminCharts.forEach((chart) => {
        try {
            if (chart && typeof chart.destroy === 'function') {
                chart.destroy();
            }
        } catch (e) {
            // Ignore cleanup errors during Turbo swaps
        }
    });
    window.__bitanicSchoolAdminCharts = [];
}

function initSchoolAdminDashboardCharts() {
    if (typeof window.ApexCharts === 'undefined') {
        return;
    }

    destroySchoolAdminDashboardCharts();

    const adminData = @json($saChartPayload);
    const fontFamily = 'Inter, ui-sans-serif, system-ui, sans-serif';
    const monoFont = 'JetBrains Mono, ui-monospace, SFMono-Regular, monospace';

    const telemetryEl = document.getElementById('admin-telemetry-24h-chart');
    const telemetry = adminData?.telemetry_24h_chart || {};
    if (telemetryEl && telemetry.has_data) {
        const telemetryChart = new window.ApexCharts(telemetryEl, {
            chart: {
                type: 'line',
                height: 280,
                fontFamily,
                toolbar: { show: false },
                zoom: { enabled: false },
            },
            stroke: {
                width: [2.5, 2.5, 2, 2],
                curve: 'smooth',
            },
            colors: ['#15803d', '#0f172a', '#d97706', '#64748b'],
            series: [
                { name: 'pH Tanah', data: telemetry.ph || [] },
                { name: 'Kelembaban (%)', data: telemetry.humidity || [] },
                { name: 'Suhu (°C)', data: telemetry.temperature || [] },
                { name: 'EC (µS/cm)', data: telemetry.ec || [] },
            ],
            xaxis: {
                categories: telemetry.categories || [],
                labels: {
                    style: { colors: '#64748b', fontSize: '11px', fontFamily: monoFont },
                },
                axisBorder: { show: false },
                axisTicks: { show: false },
            },
            yaxis: [
                {
                    seriesName: 'pH Tanah',
                    min: 0,
                    max: 14,
                    title: { text: 'pH', style: { color: '#15803d', fontSize: '11px' } },
                    labels: { style: { colors: '#64748b', fontSize: '11px', fontFamily: monoFont } },
                },
                {
                    seriesName: 'Kelembaban (%)',
                    opposite: true,
                    title: { text: '% / °C', style: { color: '#0f172a', fontSize: '11px' } },
                    labels: { style: { colors: '#64748b', fontSize: '11px', fontFamily: monoFont } },
                },
                {
                    seriesName: 'Kelembaban (%)',
                    show: false,
                },
                {
                    seriesName: 'EC (µS/cm)',
                    opposite: true,
                    show: false,
                },
            ],
            grid: {
                borderColor: '#e2e8f0',
                strokeDashArray: 4,
            },
            legend: {
                position: 'top',
                horizontalAlign: 'left',
                fontSize: '12px',
            },
            tooltip: {
                shared: true,
                intersect: false,
            },
        });
        telemetryChart.render();
        window.__bitanicSchoolAdminCharts.push(telemetryChart);
    }

    const lksEl = document.getElementById('admin-lks-donut-chart');
    const lks = adminData?.lks_status_chart || {};
    if (lksEl && lks.has_data) {
        const lksChart = new window.ApexCharts(lksEl, {
            chart: {
                type: 'donut',
                height: 250,
                fontFamily,
            },
            labels: lks.labels || [],
            series: lks.counts || [],
            colors: ['#15803d', '#475569', '#d97706', '#cbd5e1'],
            plotOptions: {
                pie: {
                    donut: {
                        size: '64%',
                        labels: {
                            show: true,
                            total: {
                                show: true,
                                label: 'Total LKS',
                                fontSize: '12px',
                                color: '#475569',
                            },
                        },
                    },
                },
            },
            dataLabels: { enabled: false },
            legend: {
                position: 'bottom',
                fontSize: '12px',
            },
        });
        lksChart.render();
        window.__bitanicSchoolAdminCharts.push(lksChart);
    }

    const labUsageEl = document.getElementById('admin-lab-usage-chart');
    const labUsage = adminData?.lab_usage_7d_chart || {};
    if (labUsageEl && labUsage.has_data) {
        const labUsageChart = new window.ApexCharts(labUsageEl, {
            chart: {
                type: 'bar',
                height: 240,
                fontFamily,
                toolbar: { show: false },
            },
            colors: ['#15803d'],
            plotOptions: {
                bar: {
                    borderRadius: 4,
                    columnWidth: '48%',
                },
            },
            dataLabels: { enabled: false },
            series: [
                {
                    name: 'Sesi Praktikum',
                    data: labUsage.counts || [],
                },
            ],
            xaxis: {
                categories: labUsage.categories || [],
                labels: {
                    style: { colors: '#64748b', fontSize: '11px', fontFamily: monoFont },
                },
                axisBorder: { show: false },
                axisTicks: { show: false },
            },
            yaxis: {
                min: 0,
                forceNiceScale: true,
                labels: {
                    style: { colors: '#64748b', fontSize: '11px', fontFamily: monoFont },
                },
            },
            grid: {
                borderColor: '#e2e8f0',
                strokeDashArray: 4,
            },
        });
        labUsageChart.render();
        window.__bitanicSchoolAdminCharts.push(labUsageChart);
    }

    const irrigationEl = document.getElementById('admin-irrigation-7d-chart');
    const irrigation = adminData?.irrigation_7d_chart || {};
    if (irrigationEl && irrigation.has_data) {
        const irrigationChart = new window.ApexCharts(irrigationEl, {
            chart: {
                type: 'bar',
                stacked: true,
                height: 240,
                fontFamily,
                toolbar: { show: false },
            },
            colors: ['#0c3c26', '#16a34a', '#be123c'],
            plotOptions: {
                bar: {
                    borderRadius: 4,
                    columnWidth: '50%',
                },
            },
            dataLabels: { enabled: false },
            series: [
                { name: 'Manual', data: irrigation.manual || [] },
                { name: 'Terjadwal', data: irrigation.schedule || [] },
                { name: 'Interlock/Ditolak', data: irrigation.blocked || [] },
            ],
            xaxis: {
                categories: irrigation.categories || [],
                labels: {
                    style: { colors: '#64748b', fontSize: '11px', fontFamily: monoFont },
                },
                axisBorder: { show: false },
                axisTicks: { show: false },
            },
            yaxis: {
                min: 0,
                forceNiceScale: true,
                labels: {
                    style: { colors: '#64748b', fontSize: '11px', fontFamily: monoFont },
                },
            },
            grid: {
                borderColor: '#e2e8f0',
                strokeDashArray: 4,
            },
            legend: {
                position: 'top',
                horizontalAlign: 'left',
                fontSize: '12px',
            },
        });
        irrigationChart.render();
        window.__bitanicSchoolAdminCharts.push(irrigationChart);
    }
}

document.addEventListener('DOMContentLoaded', initSchoolAdminDashboardCharts);
document.addEventListener('turbo:load', initSchoolAdminDashboardCharts);
document.addEventListener('turbo:before-cache', destroySchoolAdminDashboardCharts);
</script>
@endif
@if (! empty($guruData))
@php
    $guruChartPayload = [
        'lks_status_chart' => $guruData['lks_status_chart'] ?? [],
    ];
@endphp
<script>
window.__bitanicGuruCharts = window.__bitanicGuruCharts || [];

function destroyGuruDashboardCharts() {
    if (! Array.isArray(window.__bitanicGuruCharts)) {
        window.__bitanicGuruCharts = [];
        return;
    }

    window.__bitanicGuruCharts.forEach((chart) => {
        try {
            if (chart && typeof chart.destroy === 'function') {
                chart.destroy();
            }
        } catch (e) {
            // Ignore cleanup errors during Turbo swaps
        }
    });
    window.__bitanicGuruCharts = [];
}

function initGuruDashboardCharts() {
    if (typeof window.ApexCharts === 'undefined') {
        return;
    }

    destroyGuruDashboardCharts();

    const guruChartData = @json($guruChartPayload);
    const fontFamily = 'Inter, ui-sans-serif, system-ui, sans-serif';
    const lksEl = document.getElementById('guru-lks-donut-chart');
    const lks = guruChartData?.lks_status_chart || {};

    if (lksEl && lks.has_data) {
        const lksChart = new window.ApexCharts(lksEl, {
            chart: {
                type: 'donut',
                height: 240,
                fontFamily,
            },
            labels: lks.labels || [],
            series: lks.counts || [],
            colors: ['#15803d', '#475569', '#d97706', '#cbd5e1'],
            plotOptions: {
                pie: {
                    donut: {
                        size: '64%',
                        labels: {
                            show: true,
                            total: {
                                show: true,
                                label: 'Total LKS',
                                fontSize: '12px',
                                color: '#475569',
                            },
                        },
                    },
                },
            },
            dataLabels: { enabled: false },
            legend: {
                position: 'bottom',
                fontSize: '12px',
            },
        });
        lksChart.render();
        window.__bitanicGuruCharts.push(lksChart);
    }
}

document.addEventListener('DOMContentLoaded', initGuruDashboardCharts);
document.addEventListener('turbo:load', initGuruDashboardCharts);
document.addEventListener('turbo:before-cache', destroyGuruDashboardCharts);
</script>
@endif
@endpush
