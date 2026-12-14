@php
    $boardRoute = $boardRoute ?? route('schedules.index');
    $boardBaseParams = $boardBaseParams ?? [];
    $boardResetUrl = $boardRoute . ($boardBaseParams ? ('?' . http_build_query($boardBaseParams)) : '');
    $boardDevices = $boardDevices ?? $devices;
    $boardDepartments = $boardDepartments ?? ($departments ?? collect());
    $boardClassrooms = $boardClassrooms ?? $classrooms;
    $filterDepartmentId = $filterDepartmentId ?? null;
    $restrictPastSchedule = $restrictPastSchedule ?? false;

    $weekStartId = $weekStart->copy()->locale('id');
    $weekEndId = $weekEnd->copy()->locale('id');
    if ($weekStartId->year !== $weekEndId->year) {
        $weekRangeLabel = $weekStartId->translatedFormat('d M Y') . ' – ' . $weekEndId->translatedFormat('d M Y');
    } elseif ($weekStartId->month !== $weekEndId->month) {
        $weekRangeLabel = $weekStartId->translatedFormat('d M') . ' – ' . $weekEndId->translatedFormat('d M Y');
    } else {
        $weekRangeLabel = $weekStartId->format('d') . ' – ' . $weekEndId->translatedFormat('d M Y');
    }

    $todayWibBoard = \Carbon\Carbon::now('Asia/Jakarta')->toDateString();
    $isCurrentWeekBoard = $todayWibBoard >= $weekStart->toDateString() && $todayWibBoard <= $weekEnd->toDateString();
@endphp

<!-- Week Navigation & Filters Bar -->
<div class="p-3.5 sm:p-4 rounded-2xl bg-white border border-slate-200/90 shadow-2xs flex flex-col xl:flex-row xl:items-center justify-between gap-3">
    <!-- Week Stepper + Date Picker + Hari Ini -->
    <div class="flex items-center gap-2 flex-wrap">
        <div class="inline-flex items-center rounded-xl border border-slate-200 bg-white overflow-hidden">
            <a
                href="{{ $boardRoute . '?' . http_build_query(array_merge($boardBaseParams, $weekQueryBase ?? [], ['week' => $prevWeek])) }}"
                class="inline-flex items-center justify-center px-2.5 py-1.5 hover:bg-slate-50 text-slate-600 hover:text-slate-900 transition-colors border-r border-slate-200"
                title="Minggu Sebelumnya"
                aria-label="Minggu Sebelumnya"
            >
                <i data-lucide="chevron-left" class="w-4 h-4"></i>
            </a>

            <div class="px-3 py-1.5 bg-slate-50/80 text-xs font-bold text-slate-800 font-tabular whitespace-nowrap">
                {{ $weekRangeLabel }}
            </div>

            <a
                href="{{ $boardRoute . '?' . http_build_query(array_merge($boardBaseParams, $weekQueryBase ?? [], ['week' => $nextWeek])) }}"
                class="inline-flex items-center justify-center px-2.5 py-1.5 hover:bg-slate-50 text-slate-600 hover:text-slate-900 transition-colors border-l border-slate-200"
                title="Minggu Depan"
                aria-label="Minggu Depan"
            >
                <i data-lucide="chevron-right" class="w-4 h-4"></i>
            </a>
        </div>

        <form method="GET" action="{{ $boardRoute }}" class="relative inline-flex items-center">
            @foreach($boardBaseParams as $paramKey => $paramVal)
                <input type="hidden" name="{{ $paramKey }}" value="{{ $paramVal }}">
            @endforeach
            @if(!empty($isSuperuser) && !empty($selectedSchoolId) && !array_key_exists('school_id', $boardBaseParams))
                <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
            @endif
            @if($filterDepartmentId)
                <input type="hidden" name="department_id" value="{{ $filterDepartmentId }}">
            @endif
            @if($filterClassroomId)
                <input type="hidden" name="classroom_id" value="{{ $filterClassroomId }}">
            @endif
            @if($filterDeviceId)
                <input type="hidden" name="device_id" value="{{ $filterDeviceId }}">
            @endif
            <i data-lucide="calendar" class="w-3.5 h-3.5 text-slate-400 pointer-events-none absolute left-2.5 z-10"></i>
            <input
                type="text"
                name="date"
                value="{{ $selectedDate ?? ($todayDate ?? $weekStart->toDateString()) }}"
                x-init="
                    if (window.flatpickr) {
                        window.flatpickr($el, {
                            locale: window.flatpickrIdLocale || 'default',
                            dateFormat: 'Y-m-d',
                            altInput: true,
                            altFormat: 'd M Y',
                            altInputClass: 'w-36 pl-8 pr-2.5 py-1.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-white focus:bg-white text-xs font-medium text-slate-700 font-tabular cursor-pointer',
                            defaultDate: '{{ $selectedDate ?? ($todayDate ?? $weekStart->toDateString()) }}',
                            onChange: () => $el.form.requestSubmit()
                        });
                    }
                "
                aria-label="Pilih tanggal untuk melihat minggu terkait"
                title="Lompat ke minggu dari tanggal yang dipilih"
                class="w-36 pl-8 pr-2.5 py-1.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-white focus:bg-white text-xs font-medium text-slate-700 font-tabular cursor-pointer"
            />
        </form>

        <a
            href="{{ $boardRoute . '?' . http_build_query(array_merge($boardBaseParams, $weekQueryBase ?? [], ['date' => $todayWibBoard])) }}"
            class="inline-flex items-center px-2.5 py-1.5 rounded-xl border text-xs font-semibold transition-colors whitespace-nowrap
                {{ $isCurrentWeekBoard ? 'border-emerald-200 bg-emerald-50 text-[#0c3c26]' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50' }}"
            title="Lompat ke minggu hari ini"
        >
            Hari Ini
        </a>
    </div>

    <!-- Department, Classroom & Device Quick Filter -->
    <form method="GET" action="{{ $boardRoute }}" class="flex items-center gap-2 flex-wrap">
        <input type="hidden" name="week" value="{{ $weekStart->toDateString() }}">
        @if(!empty($selectedDate))
            <input type="hidden" name="date" value="{{ $selectedDate }}">
        @endif
        @foreach($boardBaseParams as $paramKey => $paramVal)
            <input type="hidden" name="{{ $paramKey }}" value="{{ $paramVal }}">
        @endforeach
        @if(!empty($isSuperuser) && !empty($selectedSchoolId) && !array_key_exists('school_id', $boardBaseParams))
            <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
        @endif

        <select
            name="department_id"
            onchange="if (this.form.classroom_id) { this.form.classroom_id.value = ''; } this.form.requestSubmit()"
            class="w-full sm:w-44 truncate px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white text-xs font-medium text-slate-700 cursor-pointer"
        >
            <option value="">Semua Jurusan</option>
            @foreach($boardDepartments as $dept)
                <option value="{{ $dept->id }}" {{ (string) $filterDepartmentId === (string) $dept->id ? 'selected' : '' }}>
                    {{ $dept->name }}
                </option>
            @endforeach
        </select>

        <select
            name="classroom_id"
            onchange="this.form.requestSubmit()"
            {{ !$filterDepartmentId ? 'disabled' : '' }}
            class="w-full sm:w-44 truncate px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white text-xs font-medium text-slate-700 cursor-pointer disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed"
        >
            <option value="">
                {{ !$filterDepartmentId ? '— Pilih Jurusan dulu —' : 'Semua Kelas' }}
            </option>
            @foreach($boardClassrooms as $cls)
                <option value="{{ $cls->id }}" {{ (string) $filterClassroomId === (string) $cls->id ? 'selected' : '' }}>
                    {{ $cls->name }}
                </option>
            @endforeach
        </select>

        <select
            name="device_id"
            onchange="this.form.requestSubmit()"
            class="w-full sm:w-44 truncate px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50 focus:bg-white text-xs font-medium text-slate-700 cursor-pointer"
        >
            <option value="">Semua Kit</option>
            @foreach($boardDevices as $dev)
                <option value="{{ $dev->id }}" {{ (string) $filterDeviceId === (string) $dev->id ? 'selected' : '' }}>
                    {{ $dev->code }}
                </option>
            @endforeach
        </select>
    </form>
</div>

<!-- 7-Day Weekly Schedule Board (Senin - Minggu) -->
<div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
    @foreach($weekDays as $day)
        @php
            $canMutateDay = !empty($canManageSchedules) && ! ($restrictPastSchedule && $day['is_past']);
            $isHighlightedDay = $day['is_today'] || !empty($day['is_selected']);
        @endphp
        <div class="rounded-2xl bg-white border {{ $isHighlightedDay ? 'border-emerald-400 ring-1 ring-emerald-200/70' : 'border-slate-200/90' }} shadow-2xs flex flex-col min-h-[230px]">
            <!-- Day Card Header -->
            <div class="px-4 py-3 border-b {{ $isHighlightedDay ? 'bg-emerald-50/60 border-emerald-200/70' : 'bg-slate-50/70 border-slate-100' }} rounded-t-2xl flex items-center justify-between gap-2">
                <div>
                    <div class="flex items-center gap-1.5">
                        <h2 class="text-sm font-bold {{ $isHighlightedDay ? 'text-[#0c3c26]' : 'text-slate-900' }}">
                            {{ $day['day_name'] }}
                        </h2>
                        @if($day['is_today'])
                            <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-[#0c3c26] text-white">
                                Hari Ini
                            </span>
                        @elseif(!empty($day['is_selected']))
                            <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-600 text-white">
                                Dipilih
                            </span>
                        @endif
                    </div>
                    <p class="text-[11px] font-medium text-slate-500 font-tabular">
                        {{ \Carbon\Carbon::parse($day['date'])->locale('id')->translatedFormat('d M') }} &bull; {{ $day['schedules']->count() }} Sesi
                    </p>
                </div>

                @if($canMutateDay)
                    <button
                        type="button"
                        @click="openCreateModal('{{ $day['date'] }}', '{{ $filterClassroomId }}', '{{ $filterDeviceId }}')"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white hover:bg-emerald-50 border border-slate-200 hover:border-emerald-300 text-[11px] font-semibold text-slate-700 hover:text-[#0c3c26] transition-colors cursor-pointer shrink-0"
                        title="Tambah jadwal pada {{ $day['full_label'] }}"
                    >
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                        <span>Tambah</span>
                    </button>
                @endif
            </div>

            <!-- Day Card Sessions List -->
            <div class="p-3 space-y-2.5 flex-1 max-h-[420px] overflow-y-auto">
                @php
                    $groupedSessions = collect($day['schedules'])->groupBy(function ($s) {
                        return implode('|', [
                            substr((string) $s->start_time, 0, 5),
                            substr((string) $s->end_time, 0, 5),
                            (string) ($s->classroom_id ?? ''),
                            trim((string) $s->title),
                            (string) ($s->module_practicum_id ?? ''),
                        ]);
                    });
                @endphp

                @forelse($groupedSessions as $sessionGroup)
                    @php
                        $sched = $sessionGroup->first();
                        $isParallel = $sessionGroup->count() > 1;
                        $now = now('Asia/Jakarta');
                        $sessionStatus = 'upcoming';
                        try {
                            $sStart = \Carbon\Carbon::parse($day['date'] . ' ' . $sched->start_time, 'Asia/Jakarta');
                            $sEnd = \Carbon\Carbon::parse($day['date'] . ' ' . $sched->end_time, 'Asia/Jakarta');
                            if ($now->greaterThan($sEnd)) {
                                $sessionStatus = 'completed';
                            } elseif ($now->betweenIncluded($sStart, $sEnd)) {
                                $sessionStatus = 'ongoing';
                            }
                        } catch (\Throwable) {
                            $sessionStatus = 'upcoming';
                        }
                        $deviceCodes = $sessionGroup->pluck('device.code')->filter()->unique()->values();
                        $isGuruOwnedSession = ! empty($isGuru) && isset($ownedClassroomIds) && in_array((int) ($sched->classroom_id ?? 0), $ownedClassroomIds, true);
                    @endphp

                    <div
                        x-data="{ expanded: false }"
                        class="rounded-xl border transition-colors overflow-hidden {{ $isGuruOwnedSession ? 'border-emerald-300 border-l-4 border-l-emerald-600 bg-emerald-50/55 hover:bg-emerald-50/85 hover:border-emerald-400' : 'border-slate-200/80 bg-slate-50/50 hover:bg-white hover:border-slate-300' }}"
                    >
                        <!-- Compact Summary Header (Always Visible) -->
                        <button
                            type="button"
                            @click="expanded = !expanded"
                            :aria-expanded="expanded.toString()"
                            class="w-full text-left p-2.5 space-y-1 cursor-pointer focus:outline-none"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold {{ $isGuruOwnedSession ? 'text-emerald-950' : 'text-slate-900' }} font-tabular">
                                    {{ substr((string) $sched->start_time, 0, 5) }} – {{ substr((string) $sched->end_time, 0, 5) }}
                                </span>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    @if($sessionStatus === 'ongoing')
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                            Berlangsung
                                        </span>
                                    @elseif($sessionStatus === 'completed')
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-medium bg-slate-100 text-slate-500">
                                            Selesai
                                        </span>
                                    @else
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-medium bg-white text-slate-600 border border-slate-200">
                                            Mendatang
                                        </span>
                                    @endif
                                    <i data-lucide="chevron-down" class="w-3.5 h-3.5 text-slate-400 transition-transform duration-150" :class="expanded ? 'rotate-180' : ''"></i>
                                </div>
                            </div>

                            <p class="text-xs font-bold {{ $isGuruOwnedSession ? 'text-emerald-950' : 'text-slate-900' }} leading-snug truncate" title="{{ $sched->title }}">
                                {{ $sched->title }}
                            </p>

                            @if($sched->classroom || $deviceCodes->isNotEmpty())
                                <div class="space-y-1">
                                    @if($sched->classroom || $isParallel)
                                        <div class="flex items-center flex-wrap gap-x-1.5 gap-y-0.5 text-[11px] text-slate-500">
                                            @if($sched->classroom)
                                                <span class="font-medium {{ $isGuruOwnedSession ? 'text-emerald-900 font-semibold' : 'text-slate-700' }}">{{ $sched->classroom->name }}</span>
                                            @endif
                                            @if($isParallel)
                                                <span class="text-slate-300">&bull;</span>
                                                <span class="text-[10px] font-semibold text-slate-600">{{ $sessionGroup->count() }} Kelompok</span>
                                            @endif
                                        </div>
                                    @endif

                                    @if($deviceCodes->isNotEmpty())
                                        <div class="flex items-center flex-wrap gap-1">
                                            @foreach($deviceCodes as $code)
                                                <span class="font-mono text-[10px] text-slate-600 leading-none">
                                                    {{ $code }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </button>

                        <!-- Collapsible Details & Actions -->
                        <div x-show="expanded" x-cloak class="px-2.5 pb-2.5 pt-2 border-t border-slate-200/60 space-y-2 bg-white/80">
                            @if($sched->modulePracticum)
                                <div>
                                    <a
                                        href="{{ route('modules.show', $sched->modulePracticum->id) }}"
                                        class="inline-flex items-start gap-1 text-[11px] font-medium text-emerald-700 hover:text-emerald-900 hover:underline leading-snug"
                                    >
                                        <span>Modul {{ $sched->modulePracticum->meeting_number }}: {{ $sched->modulePracticum->title }}</span>
                                        <i data-lucide="arrow-up-right" class="w-3 h-3 shrink-0 mt-0.5"></i>
                                    </a>
                                </div>
                            @endif

                            @if(!empty($sched->agenda))
                                <p class="text-[11px] text-slate-500 leading-snug">
                                    {{ $sched->agenda }}
                                </p>
                            @endif

                            <!-- Slot List (1 item for single, multiple rows for parallel) -->
                            <div class="space-y-1.5">
                                @foreach($sessionGroup as $sessionItem)
                                    @php
                                        $sessionItemJson = [
                                            'id' => $sessionItem->id,
                                            'title' => $sessionItem->title,
                                            'activity_date' => $day['date'],
                                            'start_time' => substr((string) $sessionItem->start_time, 0, 5),
                                            'end_time' => substr((string) $sessionItem->end_time, 0, 5),
                                            'classroom_id' => $sessionItem->classroom_id,
                                            'student_group_id' => $sessionItem->student_group_id,
                                            'device_id' => $sessionItem->device_id,
                                            'media_slot' => $sessionItem->media_slot,
                                            'module_practicum_id' => $sessionItem->module_practicum_id,
                                            'agenda' => $sessionItem->agenda,
                                        ];
                                    @endphp
                                    <div class="flex items-center justify-between gap-2 rounded-lg border border-slate-200/70 bg-slate-50/70 px-2 py-1.5 text-[11px]">
                                        <div class="flex items-center gap-1.5 min-w-0">
                                            <span class="font-semibold text-slate-700 truncate">
                                                {{ $sessionItem->studentGroup?->name ?? ($sessionItem->classroom?->name ?? 'Sesi') }}
                                            </span>
                                            @if($sessionItem->device)
                                                <span class="font-mono text-[10px] text-slate-600 shrink-0">
                                                    {{ $sessionItem->device->code }}
                                                </span>
                                            @endif
                                            @if($sessionItem->media_slot)
                                                <span class="px-1 py-0.5 rounded bg-sky-50 text-sky-800 border border-sky-200 text-[9px] font-bold uppercase shrink-0">
                                                    Media {{ $sessionItem->media_slot }}
                                                </span>
                                            @endif
                                        </div>

                                        <div class="flex items-center gap-1 shrink-0">
                                            @if($sessionItem->device && empty($isGuru))
                                                <a
                                                    href="{{ route('telemetry.history', array_filter(['device_id' => $sessionItem->device->id, 'start_date' => $day['date'], 'end_date' => $day['date'], 'school_id' => !empty($isSuperuser) ? $sessionItem->school_id : null])) }}"
                                                    class="p-1 rounded-md text-slate-500 hover:text-emerald-700 hover:bg-emerald-50 transition-colors"
                                                    title="Log Sensor {{ $sessionItem->device->code }}"
                                                >
                                                    <i data-lucide="database" class="w-3.5 h-3.5"></i>
                                                </a>
                                            @endif
                                            @php
                                                $canMutateSession = $canMutateDay && (empty($isGuru) || (isset($ownedClassroomIds) && in_array((int) $sessionItem->classroom_id, $ownedClassroomIds, true)));
                                            @endphp
                                            @if($canMutateSession)
                                                <button
                                                    type="button"
                                                    @click='openEditModal(@json($sessionItemJson))'
                                                    class="p-1 rounded-md text-slate-500 hover:text-slate-900 hover:bg-slate-200/60 transition-colors cursor-pointer"
                                                    title="Edit slot ini"
                                                >
                                                    <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="$dispatch('open-confirm-modal', {
                                                        actionUrl: '{{ route('schedules.destroy', array_filter(['id' => $sessionItem->id, 'week' => $weekStart->toDateString(), 'school_id' => !empty($isSuperuser) ? ($selectedSchoolId ?? null) : null])) }}',
                                                        method: 'DELETE',
                                                        theme: 'danger',
                                                        title: 'Hapus Jadwal Praktikum',
                                                        itemName: '{{ addslashes($sessionItem->title) }}{{ $sessionItem->studentGroup ? ' (' . addslashes($sessionItem->studentGroup->name) . ')' : '' }}',
                                                        itemDetails: 'Sesi pada {{ $day['full_label'] }} ({{ substr((string) $sessionItem->start_time, 0, 5) }}–{{ substr((string) $sessionItem->end_time, 0, 5) }}) akan dihapus permanen.'
                                                    })"
                                                    class="p-1 rounded-md text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                                    title="Hapus slot ini"
                                                >
                                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="h-full min-h-[120px] flex flex-col items-center justify-center text-center px-3 py-6">
                        <p class="text-xs font-medium text-slate-400">Belum ada sesi terjadwal</p>
                        @if($canMutateDay)
                            <p class="text-[11px] text-slate-400 mt-0.5">Klik "+ Tambah" di kanan atas card.</p>
                        @endif
                    </div>
                @endforelse
            </div>
        </div>
    @endforeach
</div>

<!-- Resource Availability Overview (Classes & Trainer Kits for Selected Week) -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
    <!-- Class Schedule Status Panel -->
    <div class="p-4 sm:p-5 rounded-2xl bg-white border border-slate-200/90 shadow-2xs space-y-3">
        <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Status Jadwal Kelas (Pekan Ini)</h3>
                <p class="text-[11px] text-slate-500">Kelas yang sudah memiliki jadwal vs yang belum terjadwal pada rentang minggu terpilih.</p>
            </div>
            <span class="text-xs font-semibold text-slate-600 font-tabular shrink-0">
                {{ collect($classSummary)->where('is_scheduled', true)->count() }} / {{ count($classSummary) }} Kelas
            </span>
        </div>

        @if(count($classSummary) > 0)
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                @foreach($classSummary as $clsItem)
                    <div class="px-3 py-2 rounded-xl border {{ $clsItem['is_scheduled'] ? 'bg-emerald-50/40 border-emerald-200/80' : 'bg-slate-50 border-slate-200/80' }} flex items-center justify-between gap-2 text-xs">
                        <span class="font-semibold text-slate-800 truncate">{{ $clsItem['name'] }}</span>
                        @if($clsItem['is_scheduled'])
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 font-tabular shrink-0">
                                {{ $clsItem['week_sessions_count'] }} Sesi
                            </span>
                        @else
                            @if(!empty($canManageSchedules))
                                <button
                                    type="button"
                                    @click="openCreateModal('{{ $isCurrentWeek ? $todayDate : $weekStart->toDateString() }}', '{{ $clsItem['id'] }}')"
                                    class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-white border border-slate-300 hover:border-emerald-400 text-slate-600 hover:text-emerald-800 shrink-0 cursor-pointer"
                                >
                                    + Jadwalkan
                                </button>
                            @else
                                <span class="text-[10px] text-slate-400 shrink-0">Belum terjadwal</span>
                            @endif
                        @endif
                    </div>
                @endforeach
            </div>
        @else
            <p class="text-xs text-slate-400 py-3 text-center">Belum ada kelas terdaftar pada konteks sekolah ini.</p>
        @endif
    </div>

    <!-- Trainer Kit Usage Status Panel -->
    <div class="p-4 sm:p-5 rounded-2xl bg-white border border-slate-200/90 shadow-2xs space-y-3">
        <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Status Pemakaian Unit Trainer Kit (Pekan Ini)</h3>
                <p class="text-[11px] text-slate-500">Daftar perangkat lab beserta beban sesi pada pekan yang sedang dibuka.</p>
            </div>
            <span class="text-xs font-semibold text-slate-600 font-tabular shrink-0">
                {{ collect($deviceSummary)->where('week_sessions_count', '>', 0)->count() }} / {{ count($deviceSummary) }} Dipakai
            </span>
        </div>

        @if(count($deviceSummary) > 0)
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                @foreach($deviceSummary as $devItem)
                    <div class="px-3 py-2 rounded-xl border {{ $devItem['week_sessions_count'] > 0 ? 'bg-slate-50 border-slate-300/80' : 'bg-white border-slate-200/80' }} flex items-center justify-between gap-2 text-xs">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $devItem['is_online'] ? 'bg-emerald-500' : 'bg-slate-300' }}" title="{{ $devItem['is_online'] ? 'Online' : 'Offline' }}"></span>
                                <span class="font-mono font-bold text-slate-900">{{ $devItem['code'] }}</span>
                            </div>
                            <p class="text-[11px] text-slate-500 truncate">{{ $devItem['name'] }}</p>
                        </div>
                        @if($devItem['week_sessions_count'] > 0)
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200 font-tabular shrink-0">
                                {{ $devItem['week_sessions_count'] }} Sesi
                            </span>
                        @else
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-medium bg-slate-100 text-slate-500 shrink-0">
                                Kosong
                            </span>
                        @endif
                    </div>
                @endforeach
            </div>
        @else
            <p class="text-xs text-slate-400 py-3 text-center">Belum ada unit Trainer Kit aktif pada konteks sekolah ini.</p>
        @endif
    </div>
</div>
