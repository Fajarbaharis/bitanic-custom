@props([
    'media' => null,
    'evaluations' => [],
    'device' => null,
    'totalPlots' => 0,
    'context' => 'monitoring',
    'schoolId' => null,
    'resolutionMode' => null,
    'selectedSlot' => null,
    'slotContexts' => [],
    'thresholdSource' => null,
    'thresholds' => null,
    'isExplicitSlotFilter' => false,
    'compact' => false,
])

@if($device)
    @php
        $canManageMedia = Auth::check() && Auth::user()->can('manage', App\Models\Media::class);
        $isSiswa = Auth::check() && Auth::user()->isSiswa();
        $isCompact = (bool) $compact || $context === 'monitoring';
        $mediaFilterParams = array_filter([
            'device_id' => $device->id,
            'media_slot' => $selectedSlot,
            'school_id' => $schoolId,
        ]);
        $sensorQueryParams = array_filter([
            'device_id' => $device->id,
            'media_slot' => $selectedSlot,
            'school_id' => $schoolId,
        ]);
        $targetRouteName = $context === 'analytics' ? 'analytics.index' : 'iot.index';

        $modeLabel = match ($resolutionMode) {
            'session' => 'Plot Khusus Sesi Aktif',
            'device_cycle' => 'Plot Siklus Alat',
            default => 'Plot Media Aktif',
        };

        $primaryEval = $evaluations[0] ?? null;
        $primaryEvalStatus = $primaryEval['status'] ?? 'pending';
        $statusStyle = match ($primaryEvalStatus) {
            'optimal' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
            'warning' => 'bg-amber-50 text-amber-800 border-amber-200',
            'critical' => 'bg-rose-50 text-rose-800 border-rose-200',
            default => 'bg-slate-100 text-slate-600 border-slate-200',
        };
        $dotStyle = match ($primaryEvalStatus) {
            'optimal' => 'bg-emerald-600',
            'warning' => 'bg-amber-500',
            'critical' => 'bg-rose-600',
            default => 'bg-slate-400',
        };
        $statusText = match ($primaryEvalStatus) {
            'optimal' => 'Optimal',
            'warning' => 'Perhatian',
            'critical' => 'Kritis',
            default => 'Menunggu Sensor',
        };

        $cropTitle = $primaryEval['tanaman']
            ?? $media?->cropType?->name
            ?? $media?->primary_plant_name
            ?? $media?->name;

        $growthProgress = $media
            ? app(\App\Services\PlantConditionEvaluator::class)->resolveGrowthProgress($media, $media->school_id)
            : null;
    @endphp

    @if($isCompact)
        <div x-data="{ expanded: false }" class="px-3.5 py-2.5 sm:px-4 sm:py-3 rounded-xl bg-white border border-slate-200 space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2.5 text-xs">
                <div class="flex items-center gap-2 flex-wrap min-w-0">
                    @if(!empty($slotContexts))
                        <div class="flex items-center gap-1 flex-wrap">
                            @foreach($slotContexts as $slotNum => $slotInfo)
                                @php
                                    $isSlotActive = (int) ($selectedSlot ?? 0) === (int) $slotNum;
                                    $isProbeActive = (int) ($device->active_media_slot ?? 0) === (int) $slotNum;
                                    $slotHasMedia = ! empty($slotInfo['media']);
                                    $canMutateActiveSlot = $context === 'monitoring'
                                        && Auth::check()
                                        && in_array(Auth::user()->role, ['superuser', 'admin', 'admin_sekolah', 'super_admin_sekolah'], true);
                                    $slotBtnClasses = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-semibold border transition-colors cursor-pointer '
                                        . ($isSlotActive
                                            ? 'bg-[#0c3c26] text-white border-[#0c3c26]'
                                            : ($slotHasMedia
                                                ? 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200'
                                                : 'bg-white text-slate-400 border-slate-200/80 hover:text-slate-600'));
                                    $slotTitle = $slotHasMedia
                                        ? 'Laci '.$slotNum.': '.$slotInfo['media']->name
                                        : 'Belum ada plot terdaftar di Laci '.$slotNum;
                                    if ($canMutateActiveSlot) {
                                        $slotTitle .= $isProbeActive
                                            ? ' · Probe sensor aktif di laci ini'
                                            : ' · Klik untuk arahkan probe sensor ke laci ini';
                                    } elseif ($context === 'monitoring') {
                                        $slotTitle .= $isProbeActive
                                            ? ' · Probe sensor aktif di laci ini'
                                            : ' · Klik untuk lihat tampilan laci ini (read-only)';
                                    }
                                @endphp
                                @if($canMutateActiveSlot)
                                    <form method="POST" action="{{ route('iot.active-slot') }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="device_id" value="{{ $device->id }}">
                                        <input type="hidden" name="media_slot" value="{{ $slotNum }}">
                                        @if($schoolId)
                                            <input type="hidden" name="school_id" value="{{ $schoolId }}">
                                        @endif
                                        <button
                                            type="submit"
                                            class="{{ $slotBtnClasses }}"
                                            title="{{ $slotTitle }}"
                                            aria-pressed="{{ $isSlotActive ? 'true' : 'false' }}"
                                        >
                                            <span class="w-1.5 h-1.5 rounded-full {{ $isSlotActive ? 'bg-emerald-300' : ($slotHasMedia ? 'bg-emerald-500' : 'bg-slate-300') }}"></span>
                                            <span>Laci {{ $slotNum }}</span>
                                        </button>
                                    </form>
                                @else
                                    @php
                                        $slotUrl = route($targetRouteName, array_filter([
                                            'device_id' => $device->id,
                                            'media_slot' => $slotNum,
                                            'school_id' => $schoolId,
                                        ]));
                                    @endphp
                                    <a
                                        href="{{ $slotUrl }}"
                                        class="{{ $slotBtnClasses }}"
                                        title="{{ $slotTitle }}"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full {{ $isSlotActive ? 'bg-emerald-300' : ($slotHasMedia ? 'bg-emerald-500' : 'bg-slate-300') }}"></span>
                                        <span>Laci {{ $slotNum }}</span>
                                    </a>
                                @endif
                            @endforeach
                        </div>
                        <span class="text-slate-200 hidden sm:inline" aria-hidden="true">|</span>
                    @endif

                    @if($media)
                        <div class="flex items-center gap-2 flex-wrap min-w-0">
                            <span class="font-bold text-slate-900 truncate">{{ $cropTitle }}</span>
                            @if($primaryEval)
                                <span class="inline-flex items-center gap-1 text-[11px] font-semibold {{ match ($primaryEvalStatus) { 'optimal' => 'text-emerald-700', 'warning' => 'text-amber-700', 'critical' => 'text-rose-700', default => 'text-slate-500' } }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $dotStyle }}"></span>
                                    <span>{{ $statusText }}</span>
                                </span>
                            @endif
                            @if($growthProgress)
                                <span class="text-[11px] text-slate-500 font-tabular hidden sm:inline">
                                    · HST {{ $growthProgress['hst'] }}{{ $growthProgress['growing_days'] ? '/'.$growthProgress['growing_days'].' hr' : ' hr' }}
                                </span>
                            @endif
                        </div>
                    @else
                        <span class="text-[11px] text-slate-500">
                            Belum ada plot di {{ $selectedSlot ? 'Laci '.$selectedSlot : 'stasiun ini' }} · Acuan standar praktikum
                        </span>
                    @endif
                </div>

                <div class="flex items-center gap-2.5 shrink-0 ml-auto">
                    @if($media)
                        @if(! $isSiswa)
                            <a
                                href="{{ route('analytics.index', $sensorQueryParams) }}"
                                class="text-[11px] font-semibold text-slate-600 hover:text-emerald-700 hover:underline hidden sm:inline"
                            >
                                Analitik
                            </a>
                        @endif
                        <button
                            type="button"
                            @click="expanded = !expanded"
                            class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700 hover:text-emerald-800 cursor-pointer"
                        >
                            <span x-text="expanded ? 'Tutup Detail' : 'Detail Plot'">Detail Plot</span>
                            <span x-text="expanded ? '▴' : '▾'">▾</span>
                        </button>
                    @elseif($canManageMedia)
                        <a
                            href="{{ route('media.create', $mediaFilterParams) }}"
                            class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700 hover:text-emerald-800 hover:underline"
                        >
                            <span>Hubungkan Plot &rarr;</span>
                        </a>
                    @endif
                </div>
            </div>

            @if($media)
                <div x-show="expanded" x-cloak class="pt-2.5 border-t border-slate-100 flex flex-col lg:flex-row lg:items-center justify-between gap-3 text-xs">
                    <div class="space-y-1 min-w-0">
                        <div class="flex items-center gap-x-2.5 gap-y-1 flex-wrap text-slate-600">
                            <span>{{ $modeLabel }}</span>
                            <span class="text-slate-300" aria-hidden="true">·</span>
                            <span>{{ $media->media_slot ? 'Laci '.$media->media_slot.' ('.$media->name.')' : 'Plot: '.$media->name }}</span>
                            @if($media->soilType)
                                <span class="text-slate-300" aria-hidden="true">·</span>
                                <span>Substrat: <strong class="font-medium text-slate-800">{{ $media->soilType->name }}</strong></span>
                            @endif
                        </div>

                        @if(!empty($thresholds['ph']) || !empty($thresholds['moisture']) || !empty($thresholds['ec']))
                            <div class="text-[11px] text-slate-500 font-tabular leading-relaxed">
                                <span class="font-sans font-medium text-slate-600">Target Aktif:</span>
                                @if(!empty($thresholds['ph'])) pH {{ $thresholds['ph']['ideal_min'] }}–{{ $thresholds['ph']['ideal_max'] }} @endif
                                @if(!empty($thresholds['moisture'])) · Kelembapan {{ $thresholds['moisture']['ideal_min'] }}–{{ $thresholds['moisture']['ideal_max'] }}% @endif
                                @if(!empty($thresholds['ec'])) · EC {{ number_format((float) $thresholds['ec']['ideal_min'], 0, ',', '.') }}–{{ number_format((float) $thresholds['ec']['ideal_max'], 0, ',', '.') }} µS/cm @endif
                                @if(!empty($thresholds['temperature'])) · Suhu {{ $thresholds['temperature']['ideal_min'] }}–{{ $thresholds['temperature']['ideal_max'] }}°C @endif
                            </div>
                        @endif
                    </div>

                    @if($canManageMedia)
                        <div class="flex items-center gap-2 shrink-0">
                            <a href="{{ route('media.edit', $media->id) }}" class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-[11px] font-medium">Edit Plot</a>
                            <a href="{{ route('media.index', $mediaFilterParams) }}" class="px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-800 text-[11px] font-semibold">Kelola Media &rarr;</a>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    @else
    <div class="p-4 sm:p-5 rounded-xl bg-white border border-slate-200 space-y-3.5">
        {{-- Header: Judul Formal & Pemilih Laci --}}
        @if(!empty($slotContexts))
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="text-xs font-bold text-slate-900">Konteks Media Tanam</span>
                    @if($media)
                        <span class="text-slate-300" aria-hidden="true">·</span>
                        <span class="text-xs text-slate-500">{{ $modeLabel }}</span>
                    @endif
                </div>

                @if(! Auth::user()?->isSiswa())
                    <div class="flex items-center gap-1.5 flex-wrap">
                        @if($context === 'analytics' && $isExplicitSlotFilter)
                            <a
                                href="{{ route('analytics.index', array_filter(['device_id' => $device->id, 'school_id' => $schoolId])) }}"
                                class="inline-flex items-center px-2.5 py-1 rounded-lg text-[11px] font-semibold border bg-white hover:bg-slate-50 text-slate-600 border-slate-200 transition-colors"
                                title="Tampilkan seluruh histori sensor perangkat ini tanpa filter laci"
                            >
                                Semua Laci
                            </a>
                        @endif
                        @foreach($slotContexts as $slotNum => $slotInfo)
                            @php
                                $isSlotActive = (int) ($selectedSlot ?? 0) === (int) $slotNum;
                                $slotHasMedia = ! empty($slotInfo['media']);
                                $slotUrl = route($targetRouteName, array_filter([
                                    'device_id' => $device->id,
                                    'media_slot' => $slotNum,
                                    'school_id' => $schoolId,
                                ]));
                            @endphp
                            <a
                                href="{{ $slotUrl }}"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-semibold border transition-colors {{ $isSlotActive ? 'bg-[#0c3c26] text-white border-[#0c3c26]' : ($slotHasMedia ? 'bg-slate-50 hover:bg-slate-100 text-slate-700 border-slate-200' : 'bg-white text-slate-400 border-slate-200/80 hover:text-slate-600') }}"
                                title="{{ $slotHasMedia ? 'Laci '.$slotNum.': '.$slotInfo['media']->name : 'Belum ada plot terdaftar di Laci '.$slotNum }}"
                            >
                                <span class="w-1.5 h-1.5 rounded-full {{ $isSlotActive ? 'bg-emerald-300' : ($slotHasMedia ? 'bg-emerald-500' : 'bg-slate-300') }}"></span>
                                <span>Laci {{ $slotNum }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        @if($media)
            <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4">
                {{-- Kiri: Identitas Komoditas, Substrat & Target Aktif --}}
                <div class="space-y-1.5 min-w-0">
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h3 class="text-sm font-bold text-slate-900">{{ $cropTitle }}</h3>

                        @if($primaryEval)
                            <span
                                class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full border text-[11px] font-semibold {{ $statusStyle }}"
                                title="{{ $primaryEval['kondisi'] ?? '' }}"
                            >
                                <span class="w-1.5 h-1.5 rounded-full {{ $dotStyle }}"></span>
                                <span>{{ $statusText }}</span>
                            </span>
                        @endif
                    </div>

                    <div class="flex items-center gap-x-3 gap-y-1 flex-wrap text-xs text-slate-600">
                        @if($media->media_slot)
                            <span>Laci {{ $media->media_slot }} ({{ $media->name }})</span>
                        @else
                            <span>Plot: {{ $media->name }}</span>
                        @endif

                        @if($media->soilType)
                            <span class="text-slate-300" aria-hidden="true">·</span>
                            <span>Substrat: <strong class="font-medium text-slate-800">{{ $media->soilType->name }}</strong></span>
                        @endif

                        @if($growthProgress)
                            <span class="text-slate-300" aria-hidden="true">·</span>
                            <span class="font-tabular">
                                Umur: <strong class="font-medium text-slate-800">HST {{ $growthProgress['hst'] }}{{ $growthProgress['growing_days'] ? '/'.$growthProgress['growing_days'].' hr' : ' hr' }}</strong>
                                @if($growthProgress['is_harvest_ready'])
                                    <span class="text-amber-700 font-semibold">(Siap Panen)</span>
                                @endif
                            </span>
                        @endif
                    </div>

                    @if(!empty($thresholds['ph']) || !empty($thresholds['moisture']) || !empty($thresholds['ec']))
                        <div class="text-[11px] text-slate-500 font-tabular pt-0.5 leading-relaxed">
                            <span class="font-sans font-medium text-slate-600">Target Aktif:</span>
                            @if(!empty($thresholds['ph']))
                                pH {{ $thresholds['ph']['ideal_min'] }}–{{ $thresholds['ph']['ideal_max'] }}
                            @endif
                            @if(!empty($thresholds['moisture']))
                                · Kelembapan {{ $thresholds['moisture']['ideal_min'] }}–{{ $thresholds['moisture']['ideal_max'] }}%
                            @endif
                            @if(!empty($thresholds['ec']))
                                · EC {{ number_format((float) $thresholds['ec']['ideal_min'], 0, ',', '.') }}–{{ number_format((float) $thresholds['ec']['ideal_max'], 0, ',', '.') }} µS/cm
                            @endif
                            @if(!empty($thresholds['temperature']))
                                · Suhu {{ $thresholds['temperature']['ideal_min'] }}–{{ $thresholds['temperature']['ideal_max'] }}°C
                            @endif
                            @if(!empty($thresholds['nitrogen']))
                                · N {{ $thresholds['nitrogen']['ideal_min'] }}–{{ $thresholds['nitrogen']['ideal_max'] }}
                            @endif
                            @if(!empty($thresholds['phosphorus']))
                                · P {{ $thresholds['phosphorus']['ideal_min'] }}–{{ $thresholds['phosphorus']['ideal_max'] }}
                            @endif
                            @if(!empty($thresholds['potassium']))
                                · K {{ $thresholds['potassium']['ideal_min'] }}–{{ $thresholds['potassium']['ideal_max'] }} mg/kg
                            @endif
                        </div>
                    @elseif($media->soilType && ($media->soilType->ideal_ph_min !== null || $media->soilType->ideal_moisture_min !== null || $media->soilType->ideal_ec_min !== null))
                        <div class="text-[11px] text-slate-500 font-tabular pt-0.5">
                            <span class="font-sans font-medium text-slate-600">Target Tanah:</span>
                            @if($media->soilType->ideal_ph_min !== null && $media->soilType->ideal_ph_max !== null)
                                pH {{ number_format((float) $media->soilType->ideal_ph_min, 1) }}–{{ number_format((float) $media->soilType->ideal_ph_max, 1) }}
                            @endif
                            @if($media->soilType->ideal_moisture_min !== null && $media->soilType->ideal_moisture_max !== null)
                                · Lengas {{ number_format((float) $media->soilType->ideal_moisture_min, 0) }}–{{ number_format((float) $media->soilType->ideal_moisture_max, 0) }}%
                            @endif
                            @if($media->soilType->ideal_ec_min !== null && $media->soilType->ideal_ec_max !== null)
                                · EC {{ number_format((float) $media->soilType->ideal_ec_min, 0) }}–{{ number_format((float) $media->soilType->ideal_ec_max, 0) }} µS
                            @endif
                        </div>
                    @endif
                </div>

                {{-- Kanan: Tautan Aksi Ringkas & Formal --}}
                <div class="flex items-center gap-2 flex-wrap shrink-0">
                    @if($context === 'monitoring' && ! $isSiswa)
                        <a
                            href="{{ route('analytics.index', $sensorQueryParams) }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-medium transition-colors"
                        >
                            <span>Analitik</span>
                        </a>
                    @elseif($context === 'analytics')
                        <a
                            href="{{ route('iot.index', $sensorQueryParams) }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-medium transition-colors"
                        >
                            <span>Monitoring Live</span>
                        </a>
                    @endif

                    @if($canManageMedia)
                        <a
                            href="{{ route('media.edit', $media->id) }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-medium transition-colors"
                            title="Ubah tanaman atau jenis tanah pada plot ini"
                        >
                            <span>Edit Plot</span>
                        </a>
                        <a
                            href="{{ route('media.index', $mediaFilterParams) }}"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-800 text-xs font-semibold transition-colors"
                        >
                            <span>Kelola Media</span>
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                    @endif
                </div>
            </div>
        @else
            {{-- Kondisi Laci Kosong yang Jujur --}}
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                <div class="text-slate-600">
                    Belum ada plot <strong class="text-slate-800 font-semibold">Media Tanam</strong> yang terhubung ke {{ $selectedSlot ? 'Laci '.$selectedSlot.' pada ' : '' }}stasiun <span class="font-mono font-semibold text-slate-800">{{ $device->code }}</span>. Kartu sensor menggunakan acuan standar praktikum.
                </div>

                @if($canManageMedia)
                    <a
                        href="{{ route('media.create', $mediaFilterParams) }}"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-[#0c3c26] hover:bg-[#092e1d] text-white text-xs font-semibold transition-colors shrink-0 self-start sm:self-auto"
                    >
                        <span>Hubungkan Plot Media</span>
                    </a>
                @endif
            </div>
        @endif
    </div>
    @endif
@endif
