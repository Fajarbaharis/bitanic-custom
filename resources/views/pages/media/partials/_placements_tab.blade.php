<div
    class="space-y-4"
    x-data="{ selectedUnitId: 'all' }"
>
    @if($isSuperuser && $schools->isNotEmpty())
        <div class="p-3.5 rounded-xl bg-white border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="text-xs text-slate-600">
                Filter tampilan unit Trainer Kit berdasarkan sekolah:
            </div>
            <form method="GET" action="{{ route('media.index') }}" class="flex items-center gap-2">
                <input type="hidden" name="tab" value="placements">
                <select
                    name="school_id"
                    onchange="this.form.requestSubmit()"
                    class="px-3 py-1.5 rounded-lg bg-slate-50 border border-slate-200 text-xs font-medium text-slate-700 focus:bg-white focus:ring-2 focus:ring-emerald-600 cursor-pointer"
                >
                    <option value="">Semua Sekolah</option>
                    @foreach($schools as $sch)
                        <option value="{{ $sch->id }}" {{ (string) $selectedSchoolId === (string) $sch->id ? 'selected' : '' }}>
                            {{ $sch->name }}
                        </option>
                    @endforeach
                </select>
            </form>
        </div>
    @endif

    @if(!empty($isGuruScheduleLocked))
        <div class="bg-white border border-slate-200 rounded-xl py-14 px-6 text-center space-y-3">
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-amber-50 border border-amber-200 text-xs font-semibold text-amber-800">
                <i data-lucide="calendar-clock" class="w-3.5 h-3.5 text-amber-600"></i>
                <span>Pengaturan Laci Berbasis Jadwal</span>
            </div>
            <div class="space-y-1">
                <h3 class="text-sm font-bold text-slate-900">Jadwal Praktikum Belum Aktif / Sudah Habis</h3>
                <p class="text-xs text-slate-500 max-w-md mx-auto">
                    Pengaturan media tanam pada laci Trainer Kit untuk Guru hanya tersedia selama jadwal praktikum kelas bimbingan Anda sedang berlangsung.
                </p>
            </div>
            <div class="pt-1">
                <a
                    href="{{ route('schedules.index') }}"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold transition-colors"
                >
                    <i data-lucide="calendar" class="w-4 h-4"></i>
                    <span>Buka Jadwal Praktikum</span>
                </a>
            </div>
        </div>
    @elseif($deviceCards->isEmpty())
        <div class="bg-white border border-slate-200 rounded-xl py-14 px-6 text-center space-y-3">
            <div class="space-y-1">
                <h3 class="text-sm font-bold text-slate-900">Belum ada unit Trainer Kit aktif</h3>
                <p class="text-xs text-slate-500 max-w-md mx-auto">
                    Tambahkan atau aktifkan unit Trainer Kit terlebih dahulu, atau kelola racikan media tanam di tab <strong>Master Racikan</strong>.
                </p>
            </div>
            <div class="pt-1">
                <button
                    type="button"
                    @click="switchTab('catalog')"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors cursor-pointer"
                >
                    <span>Buka Master Racikan</span>
                </button>
            </div>
        </div>
    @else
        {{-- Filter Cepat Unit (muncul saat unit lebih dari 1) --}}
        @if($deviceCards->count() > 1)
            <div class="flex items-center gap-2 flex-wrap" role="group" aria-label="Filter cepat unit Trainer Kit">
                <button
                    type="button"
                    @click="selectedUnitId = 'all'"
                    :class="selectedUnitId === 'all' ? 'bg-[#0c3c26] text-white border-[#0c3c26]' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                    class="px-3 py-1.5 rounded-lg border text-xs font-semibold transition-colors cursor-pointer min-h-[36px]"
                >
                    Semua Unit (<span class="font-tabular">{{ $deviceCards->count() }}</span>)
                </button>
                @foreach($deviceCards as $filterCard)
                    @php $fDev = $filterCard['device']; @endphp
                    <button
                        type="button"
                        @click="selectedUnitId = '{{ $fDev->id }}'"
                        :class="selectedUnitId === '{{ $fDev->id }}' ? 'bg-[#0c3c26] text-white border-[#0c3c26]' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'"
                        class="px-3 py-1.5 rounded-lg border text-xs font-medium transition-colors cursor-pointer min-h-[36px] inline-flex items-center gap-1.5"
                    >
                        <span class="font-mono font-semibold">{{ $fDev->code }}</span>
                        <span class="font-tabular opacity-75">{{ $filterCard['filled_slots'] }}/3</span>
                    </button>
                @endforeach
            </div>
        @endif

        <div class="space-y-4">
            @foreach($deviceCards as $card)
                @php
                    /** @var \App\Models\Device $dev */
                    $dev = $card['device'];
                    $isOnline = $card['is_online'];
                    $filledSlots = $card['filled_slots'];
                    $latestReading = $dev->latestReading;
                @endphp
                <section
                    x-show="selectedUnitId === 'all' || selectedUnitId === '{{ $dev->id }}'"
                    class="bg-white border border-slate-200 rounded-xl overflow-hidden"
                    aria-label="Unit {{ $dev->code }}"
                >
                    {{-- Compact 1-Row Unit Header --}}
                    <div class="px-4 py-3 border-b border-slate-200 bg-slate-50/70 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 min-w-0">
                            <span class="font-mono text-xs font-bold text-slate-900">{{ $dev->code }}</span>
                            <span class="text-xs font-semibold text-slate-700 truncate">{{ $dev->name }}</span>

                            <span class="inline-flex items-center gap-1.5 text-[11px] font-semibold {{ $isOnline ? 'text-emerald-700' : 'text-slate-500' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $isOnline ? 'bg-emerald-600' : 'bg-slate-400' }}" aria-hidden="true"></span>
                                {{ $isOnline ? 'Online' : 'Offline' }}
                            </span>

                            @if($isSuperuser && empty($selectedSchoolId) && $dev->school)
                                <span class="text-[11px] text-slate-500">· {{ $dev->school->name }}</span>
                            @endif

                            <span class="text-[11px] text-slate-500">
                                · {{ $dev->bench_location ?: 'Lokasi belum diatur' }}
                            </span>

                            <span class="text-[11px] text-slate-500 font-tabular">
                                · {{ $latestReading ? $latestReading->recorded_at?->diffForHumans() : 'Belum ada telemetri' }}
                            </span>
                        </div>

                        <div class="flex items-center gap-3 shrink-0 text-xs">
                            <span class="font-tabular font-semibold text-slate-600">
                                {{ $filledSlots }}/3 Laci
                            </span>
                            <a
                                href="{{ route('iot.index', array_filter(['device_id' => $dev->id, 'media_slot' => $card['active_sensor_slot'], 'school_id' => $isSuperuser ? $dev->school_id : null])) }}"
                                class="font-semibold text-emerald-700 hover:text-emerald-800 hover:underline whitespace-nowrap"
                            >
                                Monitoring Unit
                            </a>
                        </div>
                    </div>

                    {{-- 3 Physical Drawers in Hairline Grid --}}
                    <div class="grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-slate-200">
                        @foreach([1 => 'Laci Kiri', 2 => 'Laci Tengah', 3 => 'Laci Kanan'] as $slotNum => $slotPosition)
                            @php
                                $slotData = $card['slots'][$slotNum] ?? ['media' => null];
                                /** @var \App\Models\Media|null $slotMedia */
                                $slotMedia = $slotData['media'];
                                $status = $slotData['status'] ?? 'pending';
                                $isSensorProbed = ! empty($slotData['is_sensor_probed']);
                                $isLive = ! empty($slotData['is_live']);

                                $statusMeta = match ($status) {
                                    'optimal' => ['label' => 'Optimal', 'badge' => 'bg-emerald-50 text-emerald-800 border-emerald-200', 'dot' => 'bg-emerald-600'],
                                    'warning' => ['label' => 'Perhatian', 'badge' => 'bg-amber-50 text-amber-800 border-amber-200', 'dot' => 'bg-amber-500'],
                                    'critical' => ['label' => 'Kritis', 'badge' => 'bg-rose-50 text-rose-800 border-rose-200', 'dot' => 'bg-rose-600'],
                                    default => ['label' => 'Menunggu', 'badge' => 'bg-slate-100 text-slate-600 border-slate-200', 'dot' => 'bg-slate-400'],
                                };

                                $assignPayload = [
                                    'device_id' => (int) $dev->id,
                                    'school_id' => (int) $dev->school_id,
                                    'device_code' => (string) $dev->code,
                                    'device_name' => (string) $dev->name,
                                    'media_slot' => $slotNum,
                                    'slot_title' => "Media {$slotNum} ({$slotPosition})",
                                    'current_media_id' => $slotMedia?->id ? (int) $slotMedia->id : null,
                                    'current_media_name' => $slotMedia?->name,
                                ];
                            @endphp

                            <div class="p-4 flex flex-col justify-between gap-3 {{ $isSensorProbed ? 'bg-emerald-50/35' : ($slotMedia ? 'bg-white' : 'bg-slate-50/40') }}">
                                <div class="space-y-2">
                                    {{-- Row 1: Drawer Identity + Single Status --}}
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5 min-w-0">
                                            <span class="text-xs font-semibold text-slate-800">
                                                <span class="font-mono">M{{ $slotNum }}</span> · {{ $slotPosition }}
                                            </span>
                                            @if($isSensorProbed)
                                                <span class="text-[11px] font-semibold text-emerald-700 whitespace-nowrap">· Probe Aktif</span>
                                            @endif
                                        </div>

                                        @if($slotMedia)
                                            @if($isSensorProbed)
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border text-[11px] font-semibold shrink-0 {{ $statusMeta['badge'] }}">
                                                    <span class="w-1.5 h-1.5 rounded-full {{ $statusMeta['dot'] }}" aria-hidden="true"></span>
                                                    <span>{{ $isLive ? 'Live · '.$statusMeta['label'] : $statusMeta['label'] }}</span>
                                                </span>
                                            @else
                                                <span class="px-2 py-0.5 rounded-md border border-slate-200 bg-slate-50 text-slate-600 text-[11px] font-medium shrink-0" title="Probe sensor sedang tidak di laci ini; menampilkan status terakhir tersimpan">
                                                    Standby · {{ $statusMeta['label'] }}
                                                </span>
                                            @endif
                                        @else
                                            <span class="text-[11px] font-medium text-slate-400 shrink-0">Kosong</span>
                                        @endif
                                    </div>

                                    {{-- Row 2: Clean Text Content (No Pill Soup) --}}
                                    @if($slotMedia)
                                        <div class="space-y-1">
                                            <div class="flex items-baseline justify-between gap-2">
                                                <h3 class="text-sm font-bold text-slate-900 truncate">
                                                    {{ ! empty($slotData['primary_plant']) ? $slotData['primary_plant'] : 'Uji Substrat (Tanpa Tanaman)' }}
                                                </h3>
                                                @if(! empty($slotData['growth_progress']))
                                                    @php $gp = $slotData['growth_progress']; @endphp
                                                    <span class="font-tabular text-xs font-semibold shrink-0 {{ $gp['is_harvest_ready'] ? 'text-amber-700' : 'text-slate-700' }}">
                                                        HST {{ $gp['hst'] }}{{ $gp['growing_days'] ? '/'.$gp['growing_days'].' hr' : ' hr' }}
                                                    </span>
                                                @endif
                                            </div>

                                            <p class="text-xs text-slate-500 truncate" title="{{ $slotMedia->name }} · {{ $slotMedia->soilType?->name ?? 'Acuan Standar Umum' }}">
                                                <span class="font-medium text-slate-700">{{ $slotMedia->name }}</span>
                                                · {{ $slotMedia->soilType?->name ?? 'Acuan Standar Umum' }}
                                            </p>

                                            @if(($slotData['plant_count'] ?? 0) > 1)
                                                <p class="text-[11px] text-amber-700">
                                                    +{{ $slotData['plant_count'] - 1 }} komoditas lama (edit media untuk 1 tanaman)
                                                </p>
                                            @endif
                                        </div>
                                    @else
                                        <p class="text-xs text-slate-500 py-1.5">
                                            Laci belum berisi media tanam. Pasang racikan untuk mulai evaluasi sensor.
                                        </p>
                                    @endif
                                </div>

                                {{-- Row 3: Single Compact Action Row --}}
                                <div class="pt-2.5 border-t border-slate-100 flex items-center justify-between gap-2">
                                    @if($slotMedia)
                                        @php
                                            $canActivateSensorSlot = Auth::check() && in_array(Auth::user()->role, ['superuser', 'admin', 'admin_sekolah', 'super_admin_sekolah'], true);
                                        @endphp
                                        @can('manage', \App\Models\Media::class)
                                            @if(! $isSensorProbed && $canActivateSensorSlot)
                                                <form method="POST" action="{{ route('media.slots.activate-sensor') }}" class="inline">
                                                    @csrf
                                                    <input type="hidden" name="device_id" value="{{ $dev->id }}">
                                                    <input type="hidden" name="media_slot" value="{{ $slotNum }}">
                                                    @if($isSuperuser)
                                                        <input type="hidden" name="school_id" value="{{ $dev->school_id }}">
                                                    @endif
                                                    <button
                                                        type="submit"
                                                        class="inline-flex items-center px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-semibold transition-colors cursor-pointer min-h-[34px]"
                                                        title="Arahkan pembacaan probe sensor 7-in-1 ke laci ini"
                                                    >
                                                        Ukur Laci Ini
                                                    </button>
                                                </form>
                                            @else
                                                <a
                                                    href="{{ route('iot.index', array_filter(['device_id' => $dev->id, 'media_slot' => $slotNum, 'school_id' => $isSuperuser ? $dev->school_id : null])) }}"
                                                    class="inline-flex items-center px-2.5 py-1.5 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold transition-colors min-h-[34px]"
                                                >
                                                    Monitoring
                                                </a>
                                            @endif

                                            <div
                                                class="relative flex items-center gap-1.5"
                                                x-data="{ menuOpen: false }"
                                                @keydown.escape.window="menuOpen = false"
                                                @click.outside="menuOpen = false"
                                            >
                                                <button
                                                    type="button"
                                                    @click="openAssignModal(@js($assignPayload))"
                                                    class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors cursor-pointer min-h-[34px]"
                                                >
                                                    Ganti
                                                </button>

                                                <button
                                                    type="button"
                                                    @click="menuOpen = ! menuOpen"
                                                    :aria-expanded="menuOpen ? 'true' : 'false'"
                                                    aria-label="Opsi laci Media {{ $slotNum }}"
                                                    class="w-8 h-[34px] inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 transition-colors cursor-pointer"
                                                >
                                                    <i data-lucide="more-horizontal" class="w-4 h-4" aria-hidden="true"></i>
                                                </button>

                                                <div
                                                    x-show="menuOpen"
                                                    x-cloak
                                                    class="absolute right-0 bottom-full mb-1.5 w-44 rounded-lg bg-white border border-slate-200 shadow-lg py-1 z-20 text-xs"
                                                    role="menu"
                                                >
                                                    @if(! $isSensorProbed)
                                                        <a
                                                            href="{{ route('iot.index', array_filter(['device_id' => $dev->id, 'media_slot' => $slotNum, 'school_id' => $isSuperuser ? $dev->school_id : null])) }}"
                                                            class="block px-3 py-2 text-slate-700 hover:bg-slate-50 font-medium"
                                                            role="menuitem"
                                                        >
                                                            Monitoring Laci
                                                        </a>
                                                    @endif

                                                    <form method="POST" action="{{ route('media.harvest', $slotMedia->id) }}" onsubmit="return confirm('Selesaikan / panen siklus media ini? Data tetap tersimpan di Arsip Siklus.');">
                                                        @csrf
                                                        <input type="hidden" name="_redirect_tab" value="placements">
                                                        <button
                                                            type="submit"
                                                            class="w-full text-left px-3 py-2 text-amber-800 hover:bg-amber-50 font-medium cursor-pointer"
                                                            role="menuitem"
                                                        >
                                                            Panen / Selesai
                                                        </button>
                                                    </form>

                                                    <form method="POST" action="{{ route('media.slots.unassign') }}">
                                                        @csrf
                                                        <input type="hidden" name="device_id" value="{{ $dev->id }}">
                                                        <input type="hidden" name="media_slot" value="{{ $slotNum }}">
                                                        @if($isSuperuser)
                                                            <input type="hidden" name="school_id" value="{{ $dev->school_id }}">
                                                        @endif
                                                        <button
                                                            type="submit"
                                                            class="w-full text-left px-3 py-2 text-rose-700 hover:bg-rose-50 font-medium cursor-pointer"
                                                            role="menuitem"
                                                        >
                                                            Kosongkan Laci
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        @else
                                            <a
                                                href="{{ route('iot.index', array_filter(['device_id' => $dev->id, 'media_slot' => $slotNum, 'school_id' => $isSuperuser ? $dev->school_id : null])) }}"
                                                class="inline-flex items-center px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors min-h-[34px]"
                                            >
                                                Monitoring
                                            </a>
                                        @endcan
                                    @else
                                        @can('manage', \App\Models\Media::class)
                                            <button
                                                type="button"
                                                @click="openAssignModal(@js($assignPayload))"
                                                class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-lg border border-emerald-200 bg-emerald-50/70 hover:bg-emerald-100 text-emerald-800 text-xs font-semibold transition-colors cursor-pointer min-h-[36px]"
                                            >
                                                <i data-lucide="plus" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                                <span>Pasang Media</span>
                                            </button>
                                        @else
                                            <span class="text-xs text-slate-400">Slot kosong</span>
                                        @endcan
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    @endif
</div>
