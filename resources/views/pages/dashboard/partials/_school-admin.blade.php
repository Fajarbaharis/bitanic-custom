@php
    $saSchool = $schoolAdminData['school'];
    $saKpi = $schoolAdminData['kpi'];
    $saTelemetryChart = $schoolAdminData['telemetry_24h_chart'];
    $saLksChart = $schoolAdminData['lks_status_chart'];
    $saLabChart = $schoolAdminData['lab_usage_7d_chart'];
    $saIrrigChart = $schoolAdminData['irrigation_7d_chart'];
    $saClassrooms = $schoolAdminData['classroom_summaries'];
    $saFleet = $schoolAdminData['fleet_with_slots'];
    $saAuditLogs = $schoolAdminData['recent_audit_logs'];
    $saAlerts = $schoolAdminData['action_alerts'];

    $nowHourWib = (int) \Carbon\Carbon::now('Asia/Jakarta')->format('G');
    $assignedStudentsCount = max(0, (int) $saKpi['students_count'] - (int) $saKpi['unassigned_students_count']);
    $assignedPct = $saKpi['students_count'] > 0
        ? (int) round(($assignedStudentsCount / $saKpi['students_count']) * 100)
        : 0;

    $lksTotalTracked = max(0, (int) $saKpi['reports_graded'] + (int) $saKpi['reports_submitted'] + (int) $saKpi['reports_revision']);
    $lksGradedPct = $lksTotalTracked > 0 ? round(($saKpi['reports_graded'] / $lksTotalTracked) * 100, 1) : 0;
    $lksSubmittedPct = $lksTotalTracked > 0 ? round(($saKpi['reports_submitted'] / $lksTotalTracked) * 100, 1) : 0;
    $lksRevisionPct = $lksTotalTracked > 0 ? max(0, round(100 - $lksGradedPct - $lksSubmittedPct, 1)) : 0;

    $mediaFillPct = $saKpi['total_media_slots'] > 0
        ? (int) round(($saKpi['active_media_slots'] / $saKpi['total_media_slots']) * 100)
        : 0;

    $todaySchedulesCol = $todaySchedulesList ?? collect();
    $todaySessionsCount = $todaySchedulesCol->count();
    $runningSessionsCount = $todaySchedulesCol->filter(
        fn ($sched) => ($sched->getAttribute('session_status') ?? null) === 'running'
    )->count();
@endphp

{{-- ZONA 1: ASYMMETRIC HERO SPLIT (FOCAL READINESS 7 COLS + PRIORITY TRIAGE 5 COLS) --}}
<section class="grid grid-cols-1 lg:grid-cols-12 gap-5" aria-label="Kesiapan Armada Lab dan Antrean Tindak Lanjut">
    {{-- Kiri: Titik Fokus Utama — Kesiapan Armada & Snapshot Perangkat --}}
    <div class="lg:col-span-7 rounded-xl bg-[#0c3c26] text-white p-5 sm:p-6 flex flex-col justify-between gap-5 border border-[#0c3c26]">
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
            <div class="space-y-2">
                <div class="text-xs font-medium text-emerald-200/90">Kesiapan Armada Lab Saat Ini</div>
                <div class="flex items-baseline gap-3">
                    <span class="font-tabular text-4xl sm:text-5xl font-bold tracking-tight text-white">
                        {{ $onlineKitsCount }}<span class="text-xl sm:text-2xl font-medium text-emerald-200/75"> / {{ $totalKitsCount }}</span>
                    </span>
                    <span class="text-sm text-emerald-100/90">unit Trainer Kit terhubung</span>
                </div>
                <p class="text-xs text-emerald-100/80">
                    @if($totalKitsCount === 0)
                        Belum ada perangkat terdaftar pada sekolah ini.
                    @elseif(count($anomalies) > 0)
                        <span class="font-tabular font-semibold text-amber-300">{{ count($anomalies) }} parameter sensor</span> melewati ambang batas pada telemetri hardware terbaru.
                    @else
                        {{ max(0, $totalKitsCount - $onlineKitsCount) }} unit offline, {{ $todaySessionsCount }} sesi praktikum terjadwal hari ini.
                    @endif
                </p>
            </div>

            <a href="{{ url('/iot-monitoring') }}" class="inline-flex items-center justify-center min-h-[40px] px-3.5 py-2 rounded-lg bg-white/10 hover:bg-white/20 border border-white/15 text-xs font-semibold text-white transition-colors shrink-0">
                Pantau Telemetri
            </a>
        </div>

        {{-- Daftar Kesiapan Per Unit Kit (Compact Heartbeat Matrix) --}}
        <div class="pt-4 border-t border-white/15">
            @if(! empty($saFleet))
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    @foreach(array_slice($saFleet, 0, 6) as $kit)
                        <a href="{{ url('/iot-monitoring?device_id='.$kit['id']) }}" class="group flex items-center justify-between gap-3 px-3 py-2.5 rounded-lg bg-white/5 hover:bg-white/10 border border-white/10 transition-colors min-h-[44px]">
                            <div class="min-w-0 flex items-center gap-2.5">
                                <span class="w-2 h-2 rounded-full shrink-0 {{ $kit['is_online'] ? 'bg-emerald-400' : 'bg-slate-400' }}" aria-hidden="true"></span>
                                <div class="min-w-0">
                                    <div class="font-mono text-xs font-semibold text-white truncate">{{ $kit['code'] }}</div>
                                    <div class="text-[11px] text-emerald-100/70 truncate">{{ $kit['is_online'] ? 'Online' : 'Offline' }} · {{ $kit['last_seen_human'] }}</div>
                                </div>
                            </div>
                            <div class="text-right shrink-0 font-tabular text-[11px] text-emerald-100/90">
                                @if($kit['ph'] !== null || $kit['humidity'] !== null)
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
                    <span>Belum ada Trainer Kit IoT yang terhubung ke sekolah ini.</span>
                    <a href="{{ url('/trainer-kits') }}" class="font-semibold text-white underline underline-offset-2 shrink-0">Daftarkan Unit</a>
                </div>
            @endif
        </div>
    </div>

    {{-- Kanan: Antrean Tindakan Prioritas (Decision-First Triage) --}}
    <div class="lg:col-span-5 rounded-xl bg-white border border-slate-200 p-5 sm:p-6 flex flex-col justify-between gap-4">
        <div class="flex items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900">Perlu Tindak Lanjut</h2>
                <p class="text-xs text-slate-500 mt-0.5">Antrean kendala akademik, perangkat, dan lisensi yang aktif saat ini.</p>
            </div>
            @if(! empty($saAlerts))
                <span class="px-2 py-0.5 rounded-md bg-amber-50 border border-amber-200 text-xs font-tabular font-semibold text-amber-800 shrink-0">
                    {{ count($saAlerts) }} item
                </span>
            @endif
        </div>

        @if(! empty($saAlerts))
            <div class="divide-y divide-slate-100 border border-slate-200 rounded-lg overflow-hidden">
                @foreach(array_slice($saAlerts, 0, 5) as $alert)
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
                <div class="text-sm font-semibold text-slate-900">Tidak ada antrean mendesak</div>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Seluruh armada perangkat, penempatan siswa ke kelompok, pelaporan LKS, dan status lisensi sekolah terpantau normal.
                </p>
            </div>
        @endif

        <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
            <span>Status Sesi Hari Ini</span>
            <span class="font-tabular font-semibold text-slate-800">
                {{ $runningSessionsCount }} berlangsung · {{ $todaySessionsCount }} terjadwal
            </span>
        </div>
    </div>
</section>

{{-- ZONA 2: STRUCTURED OPERATIONAL METRIC RAIL (3 DIFFERENTIAL DATA BLOCKS, NO COPY-PASTE ICON BOXES) --}}
<section class="rounded-xl bg-white border border-slate-200 divide-y lg:divide-y-0 lg:divide-x divide-slate-200 grid grid-cols-1 lg:grid-cols-3" aria-label="Ringkasan Akademik, LKS, dan Irigasi">
    {{-- Blok 1: Akademik & SDM --}}
    <div class="p-5 flex flex-col justify-between gap-4">
        <div class="space-y-3">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-slate-600">Kapasitas Akademik &amp; SDM</span>
                <a href="{{ url('/classes') }}" class="text-xs font-semibold text-emerald-700 hover:underline">Kelola Rombel</a>
            </div>
            <div class="flex items-baseline gap-2.5">
                <span class="font-tabular text-3xl font-bold text-slate-900">{{ $saKpi['students_count'] }}</span>
                <span class="text-xs text-slate-500">siswa aktif · <strong class="font-tabular text-slate-800">{{ $saKpi['teachers_count'] }}</strong> guru</span>
            </div>
            <div class="text-xs text-slate-500 font-tabular">
                {{ $saKpi['classrooms_count'] }} kelas · {{ $saKpi['groups_count'] }} kelompok · {{ $saKpi['departments_count'] }} jurusan
            </div>
        </div>

        <div class="space-y-1.5">
            <div class="flex items-center justify-between text-[11px]">
                <span class="text-slate-500">Penempatan siswa ke kelompok</span>
                <span class="font-tabular font-semibold text-slate-800">{{ $assignedStudentsCount }} / {{ $saKpi['students_count'] }} ({{ $assignedPct }}%)</span>
            </div>
            <div class="h-1.5 w-full rounded-full bg-slate-100 overflow-hidden" aria-hidden="true">
                <div class="h-full bg-[#15803d]" style="width: {{ min(100, $assignedPct) }}%"></div>
            </div>
        </div>
    </div>

    {{-- Blok 2: Capaian LKS & Nilai --}}
    <div class="p-5 flex flex-col justify-between gap-4">
        <div class="space-y-3">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-slate-600">Capaian LKS &amp; Penilaian</span>
                <a href="{{ url('/reports') }}" class="text-xs font-semibold text-emerald-700 hover:underline">Hub Laporan</a>
            </div>
            <div class="flex items-baseline gap-2.5">
                <span class="font-tabular text-3xl font-bold text-slate-900">
                    {{ $saKpi['average_grade'] !== null ? number_format($saKpi['average_grade'], 1) : '—' }}
                </span>
                <span class="text-xs text-slate-500">
                    {{ $saKpi['average_grade'] !== null ? 'rata-rata nilai LKS (0-100)' : 'belum ada nilai akhir' }}
                </span>
            </div>
            <div class="text-xs text-slate-500 font-tabular">
                {{ $saKpi['reports_graded'] }} dinilai · {{ $saKpi['reports_submitted'] }} menunggu · {{ $saKpi['reports_revision'] }} revisi
            </div>
        </div>

        <div class="space-y-1.5">
            <div class="flex items-center justify-between text-[11px]">
                <span class="text-slate-500">Komposisi status laporan</span>
                <span class="font-tabular font-semibold text-slate-800">{{ $lksTotalTracked }} total LKS</span>
            </div>
            @if($lksTotalTracked > 0)
                <div class="h-1.5 w-full rounded-full bg-slate-100 overflow-hidden flex" aria-hidden="true">
                    <div class="h-full bg-[#15803d]" style="width: {{ $lksGradedPct }}%"></div>
                    <div class="h-full bg-slate-400" style="width: {{ $lksSubmittedPct }}%"></div>
                    <div class="h-full bg-amber-500" style="width: {{ $lksRevisionPct }}%"></div>
                </div>
            @else
                <div class="h-1.5 w-full rounded-full bg-slate-100" aria-hidden="true"></div>
            @endif
        </div>
    </div>

    {{-- Blok 3: Laci Media & Irigasi 7 Hari --}}
    <div class="p-5 flex flex-col justify-between gap-4">
        <div class="space-y-3">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-slate-600">Laci Media &amp; Irigasi (7 Hari)</span>
                <a href="{{ url('/irrigation') }}" class="text-xs font-semibold text-emerald-700 hover:underline">Kontrol Irigasi</a>
            </div>
            <div class="flex items-baseline gap-2.5">
                <span class="font-tabular text-3xl font-bold text-slate-900">
                    {{ $saKpi['active_media_slots'] }}<span class="text-lg font-medium text-slate-400"> / {{ $saKpi['total_media_slots'] }}</span>
                </span>
                <span class="text-xs text-slate-500">laci media terpakai</span>
            </div>
            <div class="text-xs text-slate-500 font-tabular">
                {{ $saKpi['irrigation_runs_7d'] }} sesi siram 7h · {{ $saKpi['active_irrigation_schedules'] }} jadwal aktif
            </div>
        </div>

        <div class="space-y-1.5">
            <div class="flex items-center justify-between text-[11px]">
                <span class="text-slate-500">Okupansi laci media tanam</span>
                <span class="font-tabular font-semibold text-slate-800">{{ $mediaFillPct }}%</span>
            </div>
            <div class="h-1.5 w-full rounded-full bg-slate-100 overflow-hidden" aria-hidden="true">
                <div class="h-full bg-[#0c3c26]" style="width: {{ min(100, $mediaFillPct) }}%"></div>
            </div>
        </div>
    </div>
</section>

{{-- ZONA 3: QUESTION-LED ANALYTICS (8/4 THEN 6/6 ASYMMETRIC RHYTHM) --}}
<section class="space-y-5" aria-label="Grafik Analitik Operasional dan Akademik">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        {{-- Kiri (8 cols): Tren Telemetri Hardware 24 Jam --}}
        <div class="lg:col-span-8 rounded-xl bg-white border border-slate-200 p-5 sm:p-6 flex flex-col justify-between gap-4">
            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Bagaimana tren pH, lengas tanah, suhu, dan EC 24 jam terakhir?</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Rata-rata per jam dari transmisi hardware asli seluruh Trainer Kit sekolah.</p>
                </div>
                <span class="px-2.5 py-1 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200 self-start shrink-0">
                    Hardware Only
                </span>
            </div>

            @if($saTelemetryChart['has_data'])
                <div id="admin-telemetry-24h-chart" class="w-full h-64"></div>
            @else
                <div class="h-64 rounded-lg border border-dashed border-slate-200 bg-slate-50/70 flex flex-col items-center justify-center text-center px-6 gap-2">
                    <p class="text-xs font-semibold text-slate-800">Belum ada transmisi hardware dalam 24 jam terakhir</p>
                    <p class="text-xs text-slate-500 max-w-md">
                        Grafik hanya menampilkan data dari perangkat dengan provenance hardware. Pastikan Trainer Kit terhubung atau cek status perangkat di Armada Kit.
                    </p>
                    <a href="{{ url('/iot-monitoring') }}" class="mt-1 inline-flex items-center px-3 py-1.5 rounded-md border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors">
                        Periksa Monitoring Hardware
                    </a>
                </div>
            @endif
        </div>

        {{-- Kanan (4 cols): Ketuntasan LKS & Skor Modul --}}
        <div class="lg:col-span-4 rounded-xl bg-white border border-slate-200 p-5 sm:p-6 flex flex-col justify-between gap-4">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Seberapa jauh ketuntasan LKS per modul?</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Sebaran status laporan &amp; rata-rata skor modul.</p>
                </div>
                <a href="{{ url('/reports') }}" class="text-xs font-semibold text-emerald-700 hover:underline shrink-0">Detail</a>
            </div>

            @if($saLksChart['has_data'])
                <div class="space-y-4">
                    <div id="admin-lks-donut-chart" class="w-full h-48"></div>
                    @if(! empty($saLksChart['module_averages']))
                        <div class="space-y-2 pt-3 border-t border-slate-100">
                            <div class="text-[11px] font-semibold text-slate-500">Rata-rata Skor Modul Tertinggi</div>
                            @foreach($saLksChart['module_averages'] as $modAvg)
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between text-[11px] gap-2">
                                        <span class="font-medium text-slate-700 truncate" title="{{ $modAvg['title'] }}">{{ $modAvg['label'] }}</span>
                                        <span class="font-tabular font-bold text-slate-900 shrink-0">{{ number_format($modAvg['avg'], 1) }}</span>
                                    </div>
                                    <div class="h-1.5 w-full rounded-full bg-slate-100 overflow-hidden">
                                        <div class="h-full rounded-full bg-[#15803d]" style="width: {{ min(100, max(0, $modAvg['avg'])) }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @else
                <div class="flex-1 min-h-[220px] rounded-lg border border-dashed border-slate-200 bg-slate-50/70 flex flex-col items-center justify-center text-center px-5 gap-2">
                    <p class="text-xs font-semibold text-slate-800">Belum ada laporan LKS terkumpul</p>
                    <p class="text-xs text-slate-500">Grafik terisi otomatis setelah siswa mengumpulkan laporan dari Modul Praktikum.</p>
                </div>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        {{-- Kiri (6 cols): Utilisasi Lab 7 Hari --}}
        <div class="lg:col-span-6 rounded-xl bg-white border border-slate-200 p-5 sm:p-6 flex flex-col justify-between gap-4">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Kapan lab paling padat dalam 7 hari terakhir?</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Jumlah sesi praktikum terjadwal per hari &amp; beban tiap Trainer Kit.</p>
                </div>
                <a href="{{ url('/schedules') }}" class="text-xs font-semibold text-emerald-700 hover:underline shrink-0">Jadwal</a>
            </div>

            @if($saLabChart['has_data'])
                <div id="admin-lab-usage-chart" class="w-full h-56"></div>
            @else
                <div class="h-56 rounded-lg border border-dashed border-slate-200 bg-slate-50/70 flex flex-col items-center justify-center text-center px-6 gap-2">
                    <p class="text-xs font-semibold text-slate-800">Belum ada sesi praktikum dalam 7 hari terakhir</p>
                    <p class="text-xs text-slate-500 max-w-sm">Tambahkan jadwal praktikum pada menu Jadwal untuk memetakan kepadatan laboratorium.</p>
                    <a href="{{ url('/schedules') }}" class="mt-1 inline-flex items-center px-3 py-1.5 rounded-md border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors">
                        Buat Jadwal Lab
                    </a>
                </div>
            @endif

            @if(! empty($saLabChart['device_usage']))
                <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center gap-2">
                    <span class="text-[11px] font-medium text-slate-500">Beban per Unit (7h):</span>
                    @foreach($saLabChart['device_usage'] as $du)
                        <span class="px-2 py-0.5 rounded-md bg-slate-50 border border-slate-200 text-[11px] font-mono text-slate-700">
                            {{ $du['code'] }}: <strong class="text-slate-900">{{ $du['sessions'] }}</strong> sesi
                        </span>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Kanan (6 cols): Aktivitas Penyiraman 7 Hari --}}
        <div class="lg:col-span-6 rounded-xl bg-white border border-slate-200 p-5 sm:p-6 flex flex-col justify-between gap-4">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Bagaimana pola penyiraman manual vs terjadwal?</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Perbandingan perintah Manual Web, Jadwal Otomatis, dan Interlock Ditolak (7 hari).</p>
                </div>
                <a href="{{ url('/irrigation') }}" class="text-xs font-semibold text-emerald-700 hover:underline shrink-0">Irigasi</a>
            </div>

            @if($saIrrigChart['has_data'])
                <div id="admin-irrigation-7d-chart" class="w-full h-56"></div>
            @else
                <div class="h-56 rounded-lg border border-dashed border-slate-200 bg-slate-50/70 flex flex-col items-center justify-center text-center px-6 gap-2">
                    <p class="text-xs font-semibold text-slate-800">Belum ada riwayat penyiraman 7 hari terakhir</p>
                    <p class="text-xs text-slate-500 max-w-sm">Eksekusi penyiraman manual maupun jadwal otomatis akan terakumulasi di grafik ini.</p>
                    <a href="{{ url('/irrigation') }}" class="mt-1 inline-flex items-center px-3 py-1.5 rounded-md border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors">
                        Buka Kontrol Irigasi
                    </a>
                </div>
            @endif

            <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                <span>Total eksekusi 7 hari: <strong class="font-tabular text-slate-800">{{ $saKpi['irrigation_runs_7d'] }} sesi</strong></span>
                <span>Jadwal otomatis aktif: <strong class="font-tabular text-slate-800">{{ $saKpi['active_irrigation_schedules'] }} jadwal</strong></span>
            </div>
        </div>
    </div>
</section>

{{-- ZONA 4: OKUPANSI LAB HARIAN & TABEL ARMADA + 3 LACI MEDIA --}}
<section class="space-y-5" aria-label="Okupansi Lab dan Tabel Status Armada">
    {{-- Matriks Pemakaian Kit Per Jam (06:00 - 17:00 WIB) --}}
    <div class="rounded-xl bg-white border border-slate-200 p-5 sm:p-6 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900">Okupansi Trainer Kit Hari Ini (06:00 - 17:00 WIB)</h2>
                <p class="text-xs text-slate-500 mt-0.5">Alokasi jam pakai per unit meja praktikum dan daftar sesi aktif hari ini.</p>
            </div>
            <a href="{{ url('/schedules') }}" class="text-xs font-semibold text-emerald-700 hover:underline shrink-0">
                Lihat Kalender Lengkap
            </a>
        </div>

        <div class="overflow-x-auto border border-slate-200 rounded-lg">
            <table class="w-full text-xs text-center border-collapse min-w-[620px]">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-mono text-[11px]">
                        <th class="w-32 py-2.5 px-3 text-left font-sans font-semibold text-slate-700">Unit Kit</th>
                        @foreach(range(6, 17) as $hour)
                            <th class="py-2.5 px-1 border-l border-slate-200 font-medium {{ $hour === $nowHourWib ? 'bg-emerald-50 text-emerald-800 font-bold' : '' }}">
                                {{ sprintf('%02d', $hour) }}
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-mono">
                    @forelse($devices as $dev)
                        <tr>
                            <td class="py-2.5 px-3 text-left font-semibold text-slate-800 bg-slate-50/40 whitespace-nowrap">
                                {{ $dev->code }}
                            </td>
                            @foreach(range(6, 17) as $hour)
                                @php $allocated = $hourlyAllocations[$dev->id][$hour] ?? null; @endphp
                                <td class="py-2.5 px-1 border-l border-slate-100 {{ $hour === $nowHourWib ? 'bg-emerald-50/40' : '' }}">
                                    @if($allocated)
                                        <span class="inline-block w-full h-4 rounded-sm bg-[#15803d] hover:bg-[#0c3c26] transition-colors" title="{{ $allocated['title'] }} ({{ sprintf('%02d:00', $hour) }})"></span>
                                    @else
                                        <span class="inline-block w-full h-4 rounded-sm bg-transparent"></span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="13" class="py-6 text-center text-slate-500 font-sans">Belum ada unit Trainer Kit terdaftar pada sekolah ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(($todaySchedulesList ?? collect())->isNotEmpty())
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3 pt-1">
                @foreach($todaySchedulesList->take(6) as $sched)
                    @php $sStatus = $sched->getAttribute('session_status') ?? 'upcoming'; @endphp
                    <div class="p-3.5 rounded-lg border border-slate-200 bg-slate-50/50 text-xs space-y-1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-tabular font-bold text-slate-800">{{ substr($sched->start_time ?? '', 0, 5) }} - {{ substr($sched->end_time ?? '', 0, 5) }} WIB</span>
                            <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold border {{ $sStatus === 'running' ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : ($sStatus === 'finished' ? 'bg-slate-100 text-slate-600 border-slate-200' : 'bg-amber-50 text-amber-800 border-amber-200') }}">
                                {{ $sStatus === 'running' ? 'Berlangsung' : ($sStatus === 'finished' ? 'Selesai' : 'Akan Datang') }}
                            </span>
                        </div>
                        <div class="font-semibold text-slate-900 truncate">{{ $sched->title }}</div>
                        <div class="text-[11px] text-slate-500 truncate">
                            {{ $sched->device?->code ?? 'Tanpa Kit' }} · {{ $sched->classroom?->name ?? 'Belum ditautkan' }}@if($sched->studentGroup) ({{ $sched->studentGroup->name }})@endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Tabel Armada Trainer Kit & 3 Laci Media --}}
    <div class="rounded-xl bg-white border border-slate-200 p-5 sm:p-6 space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900">Armada Trainer Kit &amp; Okupansi Laci Media (1-3)</h2>
                <p class="text-xs text-slate-500 mt-0.5">Koneksi perangkat, isi media &amp; tanaman per laci, serta pembacaan sensor terakhir.</p>
            </div>
            <div class="flex items-center gap-4 text-xs">
                <a href="{{ url('/trainer-kits') }}" class="font-semibold text-emerald-700 hover:underline">Kelola Armada</a>
                <a href="{{ url('/media') }}" class="font-semibold text-slate-700 hover:underline">Kelola Media</a>
            </div>
        </div>

        <div class="overflow-x-auto border border-slate-200 rounded-lg">
            <table class="w-full text-xs min-w-[920px]">
                <thead>
                    <tr class="text-left font-semibold text-slate-600 bg-slate-50 border-b border-slate-200 whitespace-nowrap">
                        <th class="py-3 px-3.5">Unit Kit</th>
                        <th class="py-3 px-3">Koneksi</th>
                        <th class="py-3 px-3">Isi Laci Media 1, 2, 3</th>
                        <th class="py-3 px-3 text-right">pH</th>
                        <th class="py-3 px-3 text-right">Lengas</th>
                        <th class="py-3 px-3 text-right">EC</th>
                        <th class="py-3 px-3 text-right">Suhu</th>
                        <th class="py-3 px-3">Sumber</th>
                        <th class="py-3 px-3.5 text-right">Tindakan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($saFleet as $kit)
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td class="py-3 px-3.5 whitespace-nowrap">
                                <div class="font-mono font-bold text-slate-900">{{ $kit['code'] }}</div>
                                <div class="text-[11px] text-slate-500 truncate max-w-[170px]">{{ $kit['name'] }}</div>
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5 font-semibold {{ $kit['is_online'] ? 'text-emerald-800' : 'text-slate-600' }}">
                                    <span class="w-2 h-2 rounded-full {{ $kit['is_online'] ? 'bg-emerald-600' : 'bg-slate-400' }}" aria-hidden="true"></span>
                                    <span>{{ $kit['is_online'] ? 'Online' : 'Offline' }}</span>
                                </div>
                                <div class="text-[11px] text-slate-500 mt-0.5">{{ $kit['last_seen_human'] }}</div>
                            </td>
                            <td class="py-3 px-3">
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach([1, 2, 3] as $slotNum)
                                        @php $sl = $kit['slots'][$slotNum]; @endphp
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border text-[11px] {{ $sl['occupied'] ? 'bg-emerald-50/70 border-emerald-200 text-emerald-900' : 'bg-slate-50 border-slate-200 text-slate-500' }}">
                                            <strong class="font-mono">M{{ $slotNum }}:</strong>
                                            <span>{{ $sl['occupied'] ? ($sl['plant_name'] ?? $sl['media_name']) : 'Kosong' }}</span>
                                            @if($sl['occupied'] && $sl['hst'] !== null)
                                                <span class="font-tabular text-emerald-700">({{ $sl['hst'] }}h)</span>
                                            @endif
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="py-3 px-3 text-right font-tabular font-semibold text-slate-800 whitespace-nowrap">
                                {{ $kit['ph'] !== null ? number_format($kit['ph'], 2) : '—' }}
                            </td>
                            <td class="py-3 px-3 text-right font-tabular font-semibold text-slate-800 whitespace-nowrap">
                                {{ $kit['humidity'] !== null ? number_format($kit['humidity'], 1).'%' : '—' }}
                            </td>
                            <td class="py-3 px-3 text-right font-tabular font-semibold text-slate-800 whitespace-nowrap">
                                {{ $kit['ec'] !== null ? number_format($kit['ec'], 0) : '—' }}
                            </td>
                            <td class="py-3 px-3 text-right font-tabular font-semibold text-slate-800 whitespace-nowrap">
                                {{ $kit['temperature'] !== null ? number_format($kit['temperature'], 1).'°C' : '—' }}
                            </td>
                            <td class="py-3 px-3 whitespace-nowrap">
                                @if($kit['provenance'])
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold {{ $kit['provenance'] === 'hardware' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : ($kit['provenance'] === 'simulation' ? 'bg-indigo-50 text-indigo-700 border border-indigo-200' : 'bg-slate-100 text-slate-700 border border-slate-200') }}">
                                        {{ $kit['provenance'] === 'hardware' ? 'Hardware' : ($kit['provenance'] === 'simulation' ? 'Simulasi' : 'Fixture') }}
                                    </span>
                                @else
                                    <span class="text-slate-400">Belum ada</span>
                                @endif
                            </td>
                            <td class="py-3 px-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <a href="{{ url('/iot-monitoring?device_id='.$kit['id']) }}" class="font-semibold text-emerald-700 hover:underline">Monitor</a>
                                    <span class="text-slate-300">|</span>
                                    <a href="{{ url('/irrigation?device_id='.$kit['id']) }}" class="font-semibold text-slate-700 hover:underline">Irigasi</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-8 text-center text-slate-500">Belum ada unit Trainer Kit terdaftar pada sekolah ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>

{{-- ZONA 5: REKAP AKADEMIK KELAS & AUDIT TRAIL SEKOLAH (7/5) --}}
<section class="grid grid-cols-1 lg:grid-cols-12 gap-5" aria-label="Rekap Kelas dan Audit Trail Sekolah">
    {{-- Kiri: Tabel Rekap Kelas & Progres Praktikum --}}
    <div class="lg:col-span-7 rounded-xl bg-white border border-slate-200 p-5 sm:p-6 space-y-4">
        <div class="flex items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900">Rekap Akademik per Kelas</h2>
                <p class="text-xs text-slate-500 mt-0.5">Wali kelas, sebaran siswa &amp; kelompok, serta capaian nilai LKS.</p>
            </div>
            <a href="{{ url('/classes') }}" class="text-xs font-semibold text-emerald-700 hover:underline shrink-0">Kelola Kelas</a>
        </div>

        <div class="overflow-x-auto border border-slate-200 rounded-lg">
            <table class="w-full text-xs min-w-[580px]">
                <thead>
                    <tr class="text-left font-semibold text-slate-600 bg-slate-50 border-b border-slate-200 whitespace-nowrap">
                        <th class="py-2.5 px-3.5">Kelas &amp; Jurusan</th>
                        <th class="py-2.5 px-3">Wali Kelas</th>
                        <th class="py-2.5 px-3 text-right">Siswa</th>
                        <th class="py-2.5 px-3 text-right">Grup</th>
                        <th class="py-2.5 px-3 text-right">LKS Selesai</th>
                        <th class="py-2.5 px-3.5 text-right">Avg Nilai</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($saClassrooms as $cls)
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <td class="py-2.5 px-3.5">
                                <div class="font-bold text-slate-900">{{ $cls['name'] }}</div>
                                <div class="text-[11px] text-slate-500">{{ $cls['department_name'] }} · {{ $cls['academic_year'] }}</div>
                            </td>
                            <td class="py-2.5 px-3 text-slate-700">{{ $cls['homeroom_teacher'] }}</td>
                            <td class="py-2.5 px-3 text-right font-tabular font-semibold text-slate-800">{{ $cls['students_count'] }}</td>
                            <td class="py-2.5 px-3 text-right font-tabular text-slate-600">{{ $cls['groups_count'] }}</td>
                            <td class="py-2.5 px-3 text-right font-tabular">
                                <span class="font-semibold text-slate-800">{{ $cls['reports_graded'] }}</span>
                                <span class="text-slate-400">/ {{ $cls['reports_total'] }}</span>
                                @if($cls['reports_submitted'] > 0)
                                    <span class="ml-1 px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-semibold">
                                        +{{ $cls['reports_submitted'] }} tunggu
                                    </span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3.5 text-right font-tabular font-bold {{ $cls['average_grade'] !== null ? 'text-emerald-700' : 'text-slate-400' }}">
                                {{ $cls['average_grade'] !== null ? number_format($cls['average_grade'], 1) : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-500">Belum ada kelas terdaftar pada sekolah ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Kanan: Audit Trail Aktivitas Sekolah --}}
    <div class="lg:col-span-5 rounded-xl bg-white border border-slate-200 p-5 sm:p-6 space-y-4">
        <div class="flex items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900">Audit Trail Aktivitas Sekolah</h2>
                <p class="text-xs text-slate-500 mt-0.5">Riwayat perubahan konfigurasi, pengguna, dan perangkat terkini.</p>
            </div>
            <a href="{{ url('/settings') }}" class="text-xs font-semibold text-emerald-700 hover:underline shrink-0">Lihat semua</a>
        </div>

        @if(! empty($saAuditLogs))
            <div class="divide-y divide-slate-100 border border-slate-200 rounded-lg overflow-hidden">
                @foreach($saAuditLogs as $alog)
                    <div class="px-3.5 py-2.5 bg-white text-xs space-y-0.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-slate-900 truncate">{{ $alog['actor_name'] }} <span class="text-[11px] font-normal text-slate-500">({{ $alog['actor_role'] }})</span></span>
                            <span class="font-tabular text-[11px] text-slate-500 shrink-0">{{ $alog['time_label'] }}</span>
                        </div>
                        <div class="text-[11px] text-slate-600 line-clamp-2">{{ $alog['details'] }}</div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="rounded-lg border border-dashed border-slate-200 bg-slate-50/70 px-4 py-8 text-center space-y-1">
                <p class="text-xs font-semibold text-slate-800">Belum ada catatan audit pada sekolah ini</p>
                <p class="text-xs text-slate-500">Aktivitas perubahan akun, kelas, dan pengaturan akan otomatis terekam di sini.</p>
            </div>
        @endif
    </div>
</section>
