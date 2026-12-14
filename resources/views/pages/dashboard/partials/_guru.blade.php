@php
    $guruClassrooms = $guruData['classrooms'] ?? collect();
    $guruActiveSessions = $guruData['active_sessions'] ?? collect();
    $guruTodaySchedules = $guruData['today_schedules'] ?? collect();
    $guruPendingReports = $guruData['recent_pending_reports'] ?? collect();
    $guruRelevantKits = $guruData['relevant_kits'] ?? [];
    $guruAlerts = $guruData['action_alerts'] ?? [];
    $guruLksChart = $guruData['lks_status_chart'] ?? ['labels' => [], 'counts' => [], 'has_data' => false];

    $studentsCount = (int) ($guruData['students_count'] ?? 0);
    $groupsCount = (int) ($guruData['groups_count'] ?? 0);
    $avgAttendance = $guruData['avg_attendance_percent'] ?? null;
    $unassignedCount = (int) ($guruData['unassigned_students_count'] ?? 0);

    $upcomingWeekCount = (int) ($guruData['upcoming_week_count'] ?? 0);
    $nextSchedule = $guruData['next_schedule'] ?? null;

    $gradedCount = (int) ($guruData['graded_reports_count'] ?? 0);
    $pendingCount = (int) ($guruData['pending_reports_count'] ?? 0);
    $revisionCount = (int) ($guruData['revision_reports_count'] ?? 0);
    $draftCount = (int) ($guruData['draft_reports_count'] ?? 0);
    $averageGrade = $guruData['average_grade'] ?? null;

    $lksTotalTracked = max(0, $gradedCount + $pendingCount + $revisionCount);
    $lksGradedPct = $lksTotalTracked > 0 ? round(($gradedCount / $lksTotalTracked) * 100, 1) : 0;
    $lksSubmittedPct = $lksTotalTracked > 0 ? round(($pendingCount / $lksTotalTracked) * 100, 1) : 0;
    $lksRevisionPct = $lksTotalTracked > 0 ? max(0, round(100 - $lksGradedPct - $lksSubmittedPct, 1)) : 0;

    $runningCount = $guruActiveSessions->count();
    $todayCount = $guruTodaySchedules->count();
    $firstActive = $guruActiveSessions->first();
@endphp

<div class="space-y-6">
    {{-- ZONA 1: ASYMMETRIC HERO SPLIT (7 KOLOM FOKUS PRAKTIKUM + 5 KOLOM PRIORITY TRIAGE) --}}
    <section class="grid grid-cols-1 lg:grid-cols-12 gap-5" aria-label="Status Praktikum Guru dan Antrean Tindak Lanjut">
        {{-- Kiri: Fokus Utama — Sesi Praktikum & Trainer Kit Kelas Binaan --}}
        <div class="lg:col-span-7 rounded-xl bg-[#0c3c26] text-white p-5 sm:p-6 flex flex-col justify-between gap-5 border border-[#0c3c26]">
            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                <div class="space-y-2">
                    <div class="inline-flex items-center gap-2 text-xs font-medium text-emerald-200/90">
                        <span class="w-2 h-2 rounded-full {{ $runningCount > 0 ? 'bg-emerald-400' : 'bg-emerald-200/50' }}" aria-hidden="true"></span>
                        <span>Status Praktikum Kelas Binaan</span>
                    </div>
                    <div class="flex items-baseline gap-3">
                        <span class="font-tabular text-4xl sm:text-5xl font-bold tracking-tight text-white">
                            {{ $runningCount }}<span class="text-xl sm:text-2xl font-medium text-emerald-200/75"> / {{ $todayCount }}</span>
                        </span>
                        <span class="text-sm text-emerald-100/90">sesi berlangsung hari ini</span>
                    </div>
                    <p class="text-xs text-emerald-100/80">
                        @if ($guruClassrooms->isEmpty())
                            Admin sekolah belum menugaskan kelas bimbingan kepada Anda.
                        @elseif ($runningCount > 0)
                            Trainer Kit kelas bimbingan sedang aktif dan siap dipantau langsung.
                        @elseif ($todayCount > 0)
                            {{ $todayCount }} sesi terjadwal hari ini untuk {{ $guruClassrooms->count() }} kelas binaan Anda.
                        @else
                            Tidak ada jadwal praktikum kelas binaan hari ini ({{ $upcomingWeekCount }} sesi minggu ini).
                        @endif
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    @if ($firstActive && $firstActive->device_id)
                        <a href="{{ route('iot.index', ['device_id' => $firstActive->device_id]) }}" class="inline-flex items-center justify-center min-h-[40px] px-3.5 py-2 rounded-lg bg-white text-[#0c3c26] hover:bg-emerald-50 text-xs font-semibold transition-colors shrink-0">
                            Pantau {{ $firstActive->device?->code ?? 'Kit' }}
                        </a>
                    @else
                        <a href="{{ route('schedules.index') }}" class="inline-flex items-center justify-center min-h-[40px] px-3.5 py-2 rounded-lg bg-white/10 hover:bg-white/20 border border-white/15 text-xs font-semibold text-white transition-colors shrink-0">
                            Lihat Jadwal
                        </a>
                    @endif
                </div>
            </div>

            {{-- Daftar Trainer Kit yang Dipakai Kelas Binaan Hari Ini --}}
            <div class="pt-4 border-t border-white/15">
                @if (! empty($guruRelevantKits))
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        @foreach (array_slice($guruRelevantKits, 0, 4) as $kit)
                            <a href="{{ route('iot.index', ['device_id' => $kit['id']]) }}" class="group flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg bg-white/5 hover:bg-white/10 border border-white/10 transition-colors min-h-[44px]">
                                <div class="min-w-0 flex items-center gap-2.5">
                                    <span class="w-2 h-2 rounded-full shrink-0 {{ $kit['is_online'] ? 'bg-emerald-400' : 'bg-slate-400' }}" aria-hidden="true"></span>
                                    <div class="min-w-0">
                                        <div class="font-mono text-xs font-semibold text-white truncate">{{ $kit['code'] }}</div>
                                        <div class="text-[11px] text-emerald-100/70 truncate">{{ $kit['is_online'] ? 'Online' : 'Offline' }} · {{ $kit['last_seen_human'] }}</div>
                                    </div>
                                </div>
                                <div class="text-right shrink-0 font-tabular text-[11px] text-emerald-100/90">
                                    @if ($kit['ph'] !== null || $kit['humidity'] !== null)
                                        <div>pH {{ $kit['ph'] !== null ? number_format($kit['ph'], 1) : '—' }}</div>
                                        <div class="text-emerald-200/70">{{ $kit['humidity'] !== null ? number_format($kit['humidity'], 0).'%' : '—' }}</div>
                                    @else
                                        <span class="text-emerald-200/60">Belum ada data</span>
                                    @endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                @else
                    <div class="rounded-lg bg-white/5 border border-white/10 px-4 py-3 text-xs text-emerald-100/80 flex items-center justify-between gap-3">
                        <span>Pemantauan Trainer Kit tampil otomatis saat ada jadwal praktikum kelas binaan hari ini.</span>
                        <a href="{{ route('iot.index') }}" class="font-semibold text-white underline underline-offset-2 shrink-0">Buka Monitoring</a>
                    </div>
                @endif
            </div>
        </div>

        {{-- Kanan: Antrean Tindakan Prioritas (Decision-First Triage) --}}
        <div class="lg:col-span-5 rounded-xl bg-white border border-slate-200 p-5 sm:p-6 flex flex-col justify-between gap-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Perlu Tindak Lanjut</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Prioritas penilaian LKS, kelompok kelas, dan kendala sensor.</p>
                </div>
                @if (! empty($guruAlerts))
                    <span class="px-2 py-0.5 rounded-md bg-amber-50 border border-amber-200 text-xs font-tabular font-semibold text-amber-800 shrink-0">
                        {{ count($guruAlerts) }} item
                    </span>
                @endif
            </div>

            @if (! empty($guruAlerts))
                <div class="divide-y divide-slate-100 border border-slate-200 rounded-lg overflow-hidden">
                    @foreach (array_slice($guruAlerts, 0, 4) as $alert)
                        @php
                            $barColor = match ($alert['severity']) {
                                'danger' => 'border-l-2 border-l-rose-600',
                                'warning' => 'border-l-2 border-l-amber-500',
                                default => 'border-l-2 border-l-slate-300',
                            };
                            $tagClass = match ($alert['severity']) {
                                'danger' => 'text-rose-700',
                                'warning' => 'text-amber-700',
                                default => 'text-slate-600',
                            };
                        @endphp
                        <div class="px-3.5 py-2.5 bg-white hover:bg-slate-50/70 transition-colors flex items-center justify-between gap-3 {{ $barColor }}">
                            <div class="min-w-0">
                                <div class="text-xs font-semibold text-slate-900 truncate">{{ $alert['title'] }}</div>
                                <div class="text-[11px] {{ $tagClass }} truncate mt-0.5">{{ $alert['detail'] }}</div>
                            </div>
                            <a href="{{ $alert['url'] }}" class="inline-flex items-center min-h-[36px] px-2.5 py-1 rounded-md border border-slate-200 bg-white hover:bg-slate-100 text-[11px] font-semibold text-slate-800 shrink-0 transition-colors">
                                {{ $alert['cta'] }}
                            </a>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="flex-1 rounded-lg border border-slate-200 bg-slate-50/60 p-4 flex flex-col justify-center gap-1.5">
                    <div class="text-sm font-semibold text-slate-900">Semua tugas terkendali</div>
                    <p class="text-xs text-slate-600 leading-relaxed">
                        Belum ada laporan LKS yang menunggu penilaian, kelompok siswa sudah tertata, dan tidak ada anomali perangkat.
                    </p>
                </div>
            @endif

            <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                <span>Menunggu Penilaian</span>
                <span class="font-tabular font-semibold text-slate-800">
                    {{ $pendingCount }} LKS · {{ $revisionCount }} revisi
                </span>
            </div>
        </div>
    </section>

    {{-- ZONA 2: STRUCTURED OPERATIONAL METRIC RAIL (3 BLOK MENYATU) --}}
    <section class="rounded-xl bg-white border border-slate-200 divide-y lg:divide-y-0 lg:divide-x divide-slate-200 grid grid-cols-1 lg:grid-cols-3" aria-label="Ringkasan Kelas, Penilaian LKS, dan Jadwal Guru">
        {{-- Blok 1: Kelas & Siswa Binaan --}}
        <div class="p-5 flex flex-col justify-between gap-4">
            <div class="space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold text-slate-500">Kelas &amp; Siswa Binaan</span>
                    <a href="{{ route('classes.index') }}" class="text-xs font-semibold text-[#0c3c26] hover:underline">Kelola Kelas</a>
                </div>
                <div class="flex items-baseline gap-2.5">
                    <span class="font-tabular text-3xl font-bold text-slate-900">{{ $studentsCount }}</span>
                    <span class="text-xs text-slate-500">siswa di {{ $guruClassrooms->count() }} kelas</span>
                </div>
                <div class="grid grid-cols-2 gap-2 pt-1 text-xs">
                    <div class="rounded-lg bg-slate-50 px-3 py-2 border border-slate-100">
                        <div class="text-slate-500 text-[11px]">Kelompok Praktik</div>
                        <div class="font-tabular font-bold text-slate-900 mt-0.5">{{ $groupsCount }} kelompok</div>
                    </div>
                    <div class="rounded-lg bg-slate-50 px-3 py-2 border border-slate-100">
                        <div class="text-slate-500 text-[11px]">Rata-rata Hadir</div>
                        <div class="font-tabular font-bold text-slate-900 mt-0.5">{{ $avgAttendance !== null ? $avgAttendance.'%' : '—' }}</div>
                    </div>
                </div>
            </div>
            <div class="text-[11px] text-slate-500">
                @if ($unassignedCount > 0)
                    <span class="text-amber-700 font-semibold font-tabular">{{ $unassignedCount }} siswa</span> belum masuk kelompok praktikum.
                @else
                    Seluruh siswa kelas binaan sudah tergabung dalam kelompok.
                @endif
            </div>
        </div>

        {{-- Blok 2: Progres Penilaian LKS --}}
        <div class="p-5 flex flex-col justify-between gap-4">
            <div class="space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold text-slate-500">Progres LKS Kelas Binaan</span>
                    <a href="{{ route('reports.index') }}" class="text-xs font-semibold text-[#0c3c26] hover:underline">Buka Hub LKS</a>
                </div>
                <div class="flex items-baseline gap-2.5">
                    <span class="font-tabular text-3xl font-bold text-slate-900">{{ $gradedCount }}</span>
                    <span class="text-xs text-slate-500">dinilai · {{ $pendingCount }} antrean</span>
                </div>
                <div class="space-y-1.5">
                    <div class="h-2 rounded-full bg-slate-100 overflow-hidden flex">
                        @if ($lksTotalTracked > 0)
                            <div class="bg-[#15803d] h-full" style="width: {{ $lksGradedPct }}%" title="Sudah Dinilai: {{ $gradedCount }}"></div>
                            <div class="bg-slate-600 h-full" style="width: {{ $lksSubmittedPct }}%" title="Menunggu Nilai: {{ $pendingCount }}"></div>
                            <div class="bg-amber-500 h-full" style="width: {{ $lksRevisionPct }}%" title="Revisi: {{ $revisionCount }}"></div>
                        @endif
                    </div>
                    <div class="flex items-center justify-between text-[11px] text-slate-500 font-tabular">
                        <span>{{ $gradedCount }} dinilai</span>
                        <span>{{ $pendingCount }} menunggu</span>
                        <span>{{ $revisionCount }} revisi</span>
                    </div>
                </div>
            </div>
            <div class="text-[11px] text-slate-500 flex items-center justify-between">
                <span>Rata-rata Nilai LKS</span>
                <span class="font-tabular font-semibold text-slate-800">{{ $averageGrade !== null ? $averageGrade : '—' }}</span>
            </div>
        </div>

        {{-- Blok 3: Agenda Praktikum --}}
        <div class="p-5 flex flex-col justify-between gap-4">
            <div class="space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold text-slate-500">Agenda Praktikum</span>
                    <a href="{{ route('schedules.index') }}" class="text-xs font-semibold text-[#0c3c26] hover:underline">Kelola Jadwal</a>
                </div>
                <div class="flex items-baseline gap-2.5">
                    <span class="font-tabular text-3xl font-bold text-slate-900">{{ $todayCount }}</span>
                    <span class="text-xs text-slate-500">sesi hari ini · {{ $upcomingWeekCount }} minggu ini</span>
                </div>
                <div class="rounded-lg bg-slate-50 px-3 py-2 border border-slate-100 text-xs">
                    @if ($nextSchedule)
                        <div class="text-[11px] text-slate-500">Jadwal Terdekat</div>
                        <div class="font-semibold text-slate-900 truncate mt-0.5">{{ $nextSchedule->title }}</div>
                        <div class="text-[11px] text-slate-600 font-tabular mt-0.5">
                            {{ $nextSchedule->activity_date?->locale('id')->translatedFormat('D, d/m/Y') }} · {{ substr((string) $nextSchedule->start_time, 0, 5) }} WIB
                            @if ($nextSchedule->device)
                                · {{ $nextSchedule->device->code }}
                            @endif
                        </div>
                    @else
                        <div class="text-[11px] text-slate-500">Jadwal Terdekat</div>
                        <div class="text-slate-600 mt-0.5">Belum ada agenda praktikum mendatang.</div>
                    @endif
                </div>
            </div>
            <div class="text-[11px] text-slate-500">
                <a href="{{ route('modules.index') }}" class="font-semibold text-[#0c3c26] hover:underline">Lihat 12 Modul Kurikulum Merdeka →</a>
            </div>
        </div>
    </section>

    {{-- ZONA 3: ANALITIK LKS RINGKAS & ANTREAN PENILAIAN LKS --}}
    <section class="grid grid-cols-1 lg:grid-cols-12 gap-5" aria-label="Status LKS dan Antrean Penilaian">
        {{-- Kiri: Donut Chart Status LKS Kelas Binaan --}}
        <div class="lg:col-span-5 rounded-xl bg-white border border-slate-200 p-5 flex flex-col justify-between gap-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Sebaran Status LKS</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Distribusi laporan praktikum siswa kelas binaan.</p>
                </div>
                <span class="font-tabular text-xs font-semibold text-slate-600">
                    {{ $gradedCount + $pendingCount + $revisionCount + $draftCount }} total
                </span>
            </div>

            @if ($guruLksChart['has_data'])
                <div id="guru-lks-donut-chart" class="min-h-[230px]"></div>
            @else
                <div class="flex-1 min-h-[210px] rounded-lg border border-dashed border-slate-200 bg-slate-50/60 flex items-center justify-center p-6 text-center text-xs text-slate-500">
                    Belum ada aktivitas pengumpulan LKS pada kelas binaan Anda.
                </div>
            @endif
        </div>

        {{-- Kanan: Antrean Penilaian LKS Terbaru --}}
        <div class="lg:col-span-7 rounded-xl bg-white border border-slate-200 p-5 flex flex-col justify-between gap-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Antrean Penilaian LKS</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Laporan terbaru yang menunggu verifikasi nilai Anda.</p>
                </div>
                <a href="{{ route('reports.index', ['status' => 'submitted']) }}" class="text-xs font-semibold text-[#0c3c26] hover:underline shrink-0">
                    Lihat Semua
                </a>
            </div>

            @if ($guruPendingReports->isNotEmpty())
                <div class="divide-y divide-slate-100 border border-slate-200 rounded-lg overflow-hidden">
                    @foreach ($guruPendingReports as $report)
                        <a href="{{ route('reports.show', $report->id) }}" class="flex items-center justify-between gap-3 px-4 py-3 bg-white hover:bg-slate-50/80 transition-colors">
                            <div class="min-w-0">
                                <div class="text-xs font-semibold text-slate-900 truncate">
                                    {{ $report->user?->name ?? 'Siswa' }}
                                    <span class="font-normal text-slate-500">· {{ $report->user?->profile?->classroom?->name ?? 'Kelas' }}</span>
                                </div>
                                <div class="text-[11px] text-slate-500 truncate mt-0.5">
                                    @if ($report->module)
                                        Modul #{{ $report->module->meeting_number }}: {{ $report->module->title }}
                                    @else
                                        Laporan Praktikum
                                    @endif
                                    · {{ $report->updated_at?->diffForHumans() }}
                                </div>
                            </div>
                            <span class="px-2.5 py-1 rounded-md bg-amber-50 border border-amber-200 text-amber-800 text-[11px] font-semibold shrink-0">
                                Nilai
                            </span>
                        </a>
                    @endforeach
                </div>
            @else
                <div class="flex-1 min-h-[210px] rounded-lg border border-dashed border-slate-200 bg-slate-50/60 flex items-center justify-center p-6 text-center text-xs text-slate-500">
                    Tidak ada laporan siswa bimbingan yang menunggu penilaian saat ini.
                </div>
            @endif
        </div>
    </section>

    {{-- ZONA 4: REKAP KELAS BINAAN & JADWAL HARI INI --}}
    <section class="grid grid-cols-1 lg:grid-cols-12 gap-5" aria-label="Rekap Kelas Binaan dan Jadwal Praktikum Hari Ini">
        {{-- Kiri: Rekap Kelas Binaan --}}
        <div class="lg:col-span-6 rounded-xl bg-white border border-slate-200 p-5 space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Kelas Binaan Anda</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Klik kelas untuk mengatur kelompok praktikum dan daftar siswa.</p>
                </div>
                <a href="{{ route('classes.index') }}" class="text-xs font-semibold text-[#0c3c26] hover:underline shrink-0">Lihat Semua</a>
            </div>

            @if ($guruClassrooms->isNotEmpty())
                <div class="divide-y divide-slate-100 border border-slate-200 rounded-lg overflow-hidden">
                    @foreach ($guruClassrooms as $cls)
                        <a href="{{ route('classes.show', $cls->id) }}" class="flex items-center justify-between gap-3 px-4 py-3 bg-white hover:bg-slate-50/80 transition-colors">
                            <div class="min-w-0">
                                <div class="text-xs font-semibold text-slate-900 truncate">{{ $cls->name }}</div>
                                <div class="text-[11px] text-slate-500 truncate mt-0.5">
                                    {{ $cls->departmentProgram?->code ?? 'Umum' }} · {{ $cls->academic_year ?: 'Aktif' }}
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0 text-[11px] font-tabular">
                                <span class="text-slate-600">{{ $cls->profiles_count }} siswa</span>
                                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold">{{ $cls->groups_count }} klp</span>
                                @if ((int) ($cls->reports_submitted ?? 0) > 0)
                                    <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 font-semibold">{{ $cls->reports_submitted }} LKS</span>
                                @endif
                            </div>
                        </a>
                    @endforeach
                </div>
            @else
                <div class="py-8 text-center text-xs text-slate-500 border border-dashed border-slate-200 rounded-lg">
                    Admin sekolah belum menugaskan kelas bimbingan kepada Anda.
                </div>
            @endif
        </div>

        {{-- Kanan: Jadwal Praktikum Hari Ini --}}
        <div class="lg:col-span-6 rounded-xl bg-white border border-slate-200 p-5 space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Jadwal Praktikum Hari Ini</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Sesi terjadwal untuk kelas bimbingan Anda (WIB).</p>
                </div>
                <a href="{{ route('schedules.index') }}" class="text-xs font-semibold text-[#0c3c26] hover:underline shrink-0">Kelola Jadwal</a>
            </div>

            @if ($guruTodaySchedules->isNotEmpty())
                <div class="divide-y divide-slate-100 border border-slate-200 rounded-lg overflow-hidden">
                    @foreach ($guruTodaySchedules as $sched)
                        @php
                            $status = $sched->getAttribute('session_status') ?? 'upcoming';
                            $badgeClass = match ($status) {
                                'running' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                                'finished' => 'bg-slate-100 text-slate-600 border-slate-200',
                                default => 'bg-sky-50 text-sky-800 border-sky-200',
                            };
                            $badgeLabel = match ($status) {
                                'running' => 'Berlangsung',
                                'finished' => 'Selesai',
                                default => 'Mendatang',
                            };
                        @endphp
                        <div class="px-4 py-3 bg-white flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-tabular text-xs font-bold text-slate-900">
                                        {{ substr((string) $sched->start_time, 0, 5) }}–{{ substr((string) $sched->end_time, 0, 5) }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded border text-[10px] font-semibold {{ $badgeClass }}">
                                        {{ $badgeLabel }}
                                    </span>
                                </div>
                                <div class="text-xs font-semibold text-slate-800 truncate mt-1">{{ $sched->title }}</div>
                                <div class="text-[11px] text-slate-500 truncate">
                                    {{ $sched->classroom?->name ?? 'Kelas' }}
                                    @if ($sched->studentGroup)
                                        · {{ $sched->studentGroup->name }}
                                    @endif
                                </div>
                            </div>
                            @if ($sched->device)
                                <a href="{{ route('iot.index', ['device_id' => $sched->device_id]) }}" class="px-2.5 py-1 rounded-md bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-800 font-mono text-[11px] font-semibold shrink-0 transition-colors">
                                    {{ $sched->device->code }}
                                </a>
                            @endif
                        </div>
                    @endforeach
                </div>
            @else
                <div class="py-8 text-center text-xs text-slate-500 border border-dashed border-slate-200 rounded-lg">
                    Tidak ada jadwal praktikum untuk kelas bimbingan Anda hari ini.
                </div>
            @endif
        </div>
    </section>
</div>
