@extends('layouts.app')

@section('content')
@php
    $logsForJs = $logs->map(function ($log) {
        $decoded = is_array($log->decoded_registers) ? $log->decoded_registers : [];
        return [
            'id' => $log->id,
            'device_code' => $log->device_code,
            'school_name' => $log->school?->name ?? '—',
            'direction' => $log->direction,
            'provenance' => $log->provenance,
            'protocol' => $log->protocol,
            'slave_id' => sprintf('0x%02X', (int) $log->slave_id),
            'function_code' => '0x' . str_pad((string) $log->function_code, 2, '0', STR_PAD_LEFT),
            'raw_hex' => $log->raw_hex,
            'crc_expected' => $log->crc_expected,
            'crc_actual' => $log->crc_actual,
            'crc_valid' => (bool) $log->crc_valid,
            'status' => $log->status,
            'scenario' => $log->scenario,
            'byte_count' => $decoded['byte_count'] ?? null,
            'diagnostic' => $decoded['diagnostic'] ?? null,
            'registers' => $decoded['registers'] ?? [],
            'recorded_at' => $log->recorded_at?->timezone('Asia/Jakarta')->format('H:i:s.v') ?? '—',
            'recorded_date' => $log->recorded_at?->timezone('Asia/Jakarta')->format('d/m/Y') ?? '—',
        ];
    })->values();

    $initialSelectedId = $selectedLogId
        ? (int) $selectedLogId
        : ($logs->firstWhere('direction', 'RX')?->id ?? $logs->first()?->id);
@endphp

<div
    x-data="{
        logs: @js($logsForJs),
        selectedId: {{ $initialSelectedId ? (int) $initialSelectedId : 'null' }},
        showManualDecode: false,
        manualHex: '{{ $sampleNormalHex }}',
        copied: false,

        get selected() {
            if (!this.logs.length) return null;
            return this.logs.find(item => Number(item.id) === Number(this.selectedId)) || this.logs[0];
        },

        selectLog(id) {
            this.selectedId = id;
            this.copied = false;
        },

        copyHex() {
            if (!this.selected || !this.selected.raw_hex) return;
            navigator.clipboard?.writeText(this.selected.raw_hex);
            this.copied = true;
            setTimeout(() => { this.copied = false; }, 1800);
        }
    }"
    class="space-y-6"
>
    <!-- Header & Context Bar -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="space-y-1">
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('iot')],
                ['label' => 'Debugger Serial'],
            ]" />
            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-2xl font-bold text-slate-900 tracking-tight font-sans">
                    Debugger Serial Modbus
                </h1>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200/80">
                    <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                    Mode Simulasi Web
                </span>
            </div>
            <p class="text-xs text-slate-500">
                Simulator &amp; inspektor frame protokol Modbus RS485 RTU (9600 bps, 8-N-1) sensor tanah 7-in-1 &bull; {{ $schoolName }}
            </p>
        </div>

        <div class="flex items-center gap-2.5 shrink-0 flex-wrap">
            @if($isSuperuser && $schools->isNotEmpty())
                <form method="GET" action="{{ route('serial-debugger.index') }}" class="flex items-center gap-2">
                    <label for="school_id_filter" class="text-xs font-semibold text-slate-600">Sekolah:</label>
                    <select
                        id="school_id_filter"
                        name="school_id"
                        onchange="this.form.requestSubmit()"
                        class="px-3 py-1.5 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500 shadow-2xs cursor-pointer"
                    >
                        <option value="">Semua Sekolah</option>
                        @foreach($schools as $sch)
                            <option value="{{ $sch->id }}" {{ (string) $selectedSchoolId === (string) $sch->id ? 'selected' : '' }}>
                                {{ $sch->name }}
                            </option>
                        @endforeach
                    </select>
                </form>
            @endif

            <a
                href="{{ route('telemetry.history', array_filter(['school_id' => $isSuperuser ? $selectedSchoolId : null, 'device_id' => $selectedDeviceId])) }}"
                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-2xs transition-colors"
            >
                <i data-lucide="database" class="w-4 h-4 text-slate-500"></i>
                <span>Riwayat Telemetri</span>
            </a>
        </div>
    </div>

    <x-validation-errors title="Terdapat kesalahan input:" />

    <!-- Summary Strip -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="p-4 rounded-2xl bg-white border border-slate-200/90 shadow-2xs flex items-center justify-between">
            <div>
                <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Total Frame Tercatat</p>
                <p class="text-2xl font-bold text-slate-900 font-tabular mt-1">{{ $stats['total'] }}</p>
            </div>
            <div class="w-9 h-9 rounded-xl bg-slate-100 text-slate-600 flex items-center justify-center">
                <i data-lucide="terminal" class="w-4.5 h-4.5"></i>
            </div>
        </div>

        <div class="p-4 rounded-2xl bg-white border border-slate-200/90 shadow-2xs flex items-center justify-between">
            <div>
                <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">CRC-16 Valid (OK)</p>
                <p class="text-2xl font-bold text-emerald-700 font-tabular mt-1">{{ $stats['ok'] }}</p>
            </div>
            <div class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center">
                <i data-lucide="check-circle-2" class="w-4.5 h-4.5"></i>
            </div>
        </div>

        <div class="p-4 rounded-2xl bg-white border border-slate-200/90 shadow-2xs flex items-center justify-between">
            <div>
                <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Error / Timeout</p>
                <p class="text-2xl font-bold text-rose-700 font-tabular mt-1">{{ $stats['errors'] }}</p>
            </div>
            <div class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center">
                <i data-lucide="alert-triangle" class="w-4.5 h-4.5"></i>
            </div>
        </div>
    </div>

    <!-- Simulation Action Bar & Manual Hex Playground -->
    <div class="rounded-2xl bg-white border border-slate-200/90 p-4 shadow-2xs space-y-4">
        @if($devices->isNotEmpty())
            <form method="POST" action="{{ route('serial-debugger.simulate') }}" class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                @csrf
                @if($isSuperuser && $selectedSchoolId)
                    <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
                @endif
                <input type="hidden" name="filter_device_id" value="{{ $selectedDeviceId }}">

                <div class="flex flex-col sm:flex-row sm:items-center gap-2.5 flex-1">
                    <label for="sim_device_id" class="text-xs font-semibold text-slate-700 shrink-0">Unit Target:</label>
                    <select
                        id="sim_device_id"
                        name="device_id"
                        required
                        class="px-3 py-2 rounded-xl border border-slate-300 bg-slate-50 focus:bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500 sm:min-w-[240px] cursor-pointer"
                    >
                        @foreach($devices as $dev)
                            <option value="{{ $dev->id }}" {{ (string) $selectedDeviceId === (string) $dev->id ? 'selected' : '' }}>
                                {{ $dev->code }} &mdash; {{ $dev->name }}
                            </option>
                        @endforeach
                    </select>

                    <div class="flex items-center gap-2 flex-wrap">
                        <button
                            type="submit"
                            name="scenario"
                            value="normal"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#092e1d] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                        >
                            <i data-lucide="play" class="w-3.5 h-3.5"></i>
                            <span>Polling Normal</span>
                        </button>

                        <button
                            type="submit"
                            name="scenario"
                            value="anomaly"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                        >
                            <span>Simulasi Anomali</span>
                        </button>

                        <button
                            type="submit"
                            name="scenario"
                            value="crc_error"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white border border-slate-300 hover:bg-rose-50 hover:border-rose-200 hover:text-rose-700 text-slate-700 text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                        >
                            <span>Simulasi CRC Error</span>
                        </button>

                        <button
                            type="submit"
                            name="scenario"
                            value="timeout"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                        >
                            <span>Simulasi Timeout</span>
                        </button>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button
                        type="button"
                        @click="showManualDecode = !showManualDecode"
                        :class="showManualDecode ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border text-xs font-semibold transition-colors cursor-pointer"
                    >
                        <i data-lucide="code-2" class="w-3.5 h-3.5"></i>
                        <span>Uji Hex Manual</span>
                    </button>

                    @if($stats['total'] > 0)
                        <button
                            type="button"
                            @click="$dispatch('open-confirm-modal', {
                                actionUrl: '{{ route('serial-debugger.clear', array_filter(['school_id' => $isSuperuser ? $selectedSchoolId : null, 'device_id' => $selectedDeviceId])) }}',
                                method: 'DELETE',
                                theme: 'danger',
                                countdown: 3,
                                title: 'Bersihkan Log Simulasi',
                                message: 'Semua catatan frame simulasi serial pada tampilan ini akan dihapus. Data telemetri utama dan log hardware asli tetap dipertahankan.',
                                confirmText: 'Ya, Bersihkan'
                            })"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-white border border-slate-300 hover:bg-rose-50 hover:border-rose-200 hover:text-rose-700 text-slate-600 text-xs font-semibold transition-colors cursor-pointer"
                            title="Hapus semua log simulasi"
                        >
                            <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                            <span>Bersihkan</span>
                        </button>
                    @endif
                </div>
            </form>

            <!-- Collapsible Manual Hex Decode Playground -->
            <div x-show="showManualDecode" x-cloak class="pt-4 border-t border-slate-100">
                <form method="POST" action="{{ route('serial-debugger.decode') }}" class="space-y-3">
                    @csrf
                    @if($isSuperuser && $selectedSchoolId)
                        <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
                    @endif
                    <input type="hidden" name="filter_device_id" value="{{ $selectedDeviceId }}">

                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <h3 class="text-xs font-bold text-slate-800">Uji Decode Frame Hex Manual</h3>
                            <p class="text-[11px] text-slate-500">Tempelkan string hex Modbus RTU untuk memeriksa validitas CRC-16 dan mengonversi nilai 7 register sensor.</p>
                        </div>
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <button type="button" @click="manualHex = '{{ $sampleNormalHex }}'" class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-[11px] font-medium text-slate-700 cursor-pointer">
                                Contoh RX Valid
                            </button>
                            <button type="button" @click="manualHex = '{{ $sampleCrcErrorHex }}'" class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-[11px] font-medium text-slate-700 cursor-pointer">
                                Contoh CRC Rusak
                            </button>
                            <button type="button" @click="manualHex = '{{ $sampleTxHex }}'" class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-[11px] font-medium text-slate-700 cursor-pointer">
                                Contoh TX Request
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-col sm:flex-row gap-2.5">
                        <select
                            name="device_id"
                            required
                            class="px-3 py-2 rounded-xl border border-slate-300 bg-slate-50 text-xs font-semibold text-slate-800 sm:w-52 cursor-pointer"
                        >
                            @foreach($devices as $dev)
                                <option value="{{ $dev->id }}" {{ (string) $selectedDeviceId === (string) $dev->id ? 'selected' : '' }}>
                                    {{ $dev->code }}
                                </option>
                            @endforeach
                        </select>

                        <input
                            type="text"
                            name="raw_hex"
                            x-model="manualHex"
                            required
                            placeholder="Contoh: 01 03 0E 02 AD 01 06 06 72 00 40 00 70 00 36 00 B9 XX XX"
                            class="flex-1 px-3 py-2 rounded-xl border border-slate-300 bg-slate-50 focus:bg-white font-mono text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500"
                        />

                        <button
                            type="submit"
                            class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold shadow-2xs transition-colors shrink-0 cursor-pointer"
                        >
                            Decode &amp; Catat
                        </button>
                    </div>
                </form>
            </div>
        @else
            <div class="py-3 text-center text-xs text-slate-500">
                Belum ada unit Trainer Kit terdaftar pada sekolah ini untuk dijalankan simulasi serial.
            </div>
        @endif
    </div>

    <!-- Filter Stream Bar -->
    <div class="bg-white border border-slate-200 rounded-xl p-3">
        <form method="GET" action="{{ route('serial-debugger.index') }}" class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-3 text-xs">
            @if($isSuperuser && $selectedSchoolId)
                <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
            @endif

            <div class="sm:w-44">
                <select name="device_id" onchange="this.form.requestSubmit()" class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26] cursor-pointer">
                    <option value="">Semua Unit Kit</option>
                    @foreach($devices as $dev)
                        <option value="{{ $dev->id }}" {{ (string) $selectedDeviceId === (string) $dev->id ? 'selected' : '' }}>
                            {{ $dev->code }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="sm:w-48">
                <select name="direction" onchange="this.form.requestSubmit()" class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26] cursor-pointer">
                    <option value="">Semua Arah (TX &amp; RX)</option>
                    <option value="RX" {{ $selectedDirection === 'RX' ? 'selected' : '' }}>RX (Respon Sensor)</option>
                    <option value="TX" {{ $selectedDirection === 'TX' ? 'selected' : '' }}>TX (Permintaan Master)</option>
                </select>
            </div>

            <div class="sm:w-44">
                <select name="status" onchange="this.form.requestSubmit()" class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26] cursor-pointer">
                    <option value="">Semua Status</option>
                    <option value="OK" {{ $selectedStatus === 'OK' ? 'selected' : '' }}>OK (CRC Valid)</option>
                    <option value="CRC_ERROR" {{ $selectedStatus === 'CRC_ERROR' ? 'selected' : '' }}>CRC Error</option>
                    <option value="TIMEOUT" {{ $selectedStatus === 'TIMEOUT' ? 'selected' : '' }}>Timeout</option>
                    <option value="INVALID_FRAME" {{ $selectedStatus === 'INVALID_FRAME' ? 'selected' : '' }}>Invalid Frame</option>
                </select>
            </div>

            @if($selectedDeviceId || $selectedDirection || $selectedStatus)
                <a href="{{ route('serial-debugger.index', array_filter(['school_id' => $isSuperuser ? $selectedSchoolId : null])) }}" class="px-2.5 py-2 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-100 font-medium text-center">
                    Reset Filter
                </a>
            @endif
        </form>
    </div>

    <!-- Main 2-Column Workspace: Stream (Left) + Register Inspector (Right) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <!-- Left Column: Serial Frame Stream -->
        <div class="lg:col-span-7 rounded-2xl bg-white border border-slate-200/90 shadow-2xs overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">Stream Frame Komunikasi</h2>
                    <p class="text-[11px] text-slate-500">Klik salah satu baris frame untuk membedah isi register di panel inspektor.</p>
                </div>
                <span class="text-[11px] font-semibold text-slate-500 font-tabular">{{ $logs->count() }} Terbaru</span>
            </div>

            @if($logs->isEmpty())
                <div class="p-10 text-center space-y-2">
                    <div class="w-11 h-11 rounded-2xl bg-slate-100 text-slate-400 flex items-center justify-center mx-auto">
                        <i data-lucide="terminal" class="w-5 h-5"></i>
                    </div>
                    <p class="text-sm font-semibold text-slate-800">Belum Ada Frame Komunikasi</p>
                    <p class="text-xs text-slate-500 max-w-sm mx-auto">
                        Tekan tombol <strong>Polling Normal</strong> atau salah satu skenario simulasi di atas untuk mengamati pertukaran frame Modbus RS485 RTU.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto max-h-[560px] overflow-y-auto">
                    <table class="w-full text-left border-collapse">
                        <thead class="bg-slate-50/90 sticky top-0 z-10 border-b border-slate-200 text-[10px] font-semibold uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="py-2.5 px-3">Waktu</th>
                                <th class="py-2.5 px-2">Arah</th>
                                <th class="py-2.5 px-2">Unit</th>
                                <th class="py-2.5 px-2">Status</th>
                                <th class="py-2.5 px-3">Raw Hex Frame</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs">
                            <template x-for="item in logs" :key="item.id">
                                <tr
                                    @click="selectLog(item.id)"
                                    :class="selected && Number(selected.id) === Number(item.id) ? 'bg-emerald-50/70' : 'hover:bg-slate-50/80'"
                                    class="cursor-pointer transition-colors"
                                >
                                    <td class="py-2.5 px-3 font-mono text-[11px] text-slate-600 font-tabular whitespace-nowrap" x-text="item.recorded_at"></td>
                                    <td class="py-2.5 px-2 whitespace-nowrap">
                                        <span
                                            :class="item.direction === 'TX' ? 'bg-slate-100 text-slate-700 border-slate-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200/80'"
                                            class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-mono font-bold border"
                                            x-text="item.direction"
                                        ></span>
                                    </td>
                                    <td class="py-2.5 px-2 font-mono text-[11px] font-semibold text-slate-800 whitespace-nowrap">
                                        <span x-text="item.device_code"></span>
                                        <span
                                            :class="item.provenance === 'hardware' ? 'bg-emerald-50 text-emerald-700' : 'bg-indigo-50 text-indigo-700'"
                                            class="ml-1 px-1.5 py-0.5 rounded text-[9px] font-sans font-semibold"
                                            x-text="item.provenance === 'hardware' ? 'HW' : 'SIM'"
                                        ></span>
                                    </td>
                                    <td class="py-2.5 px-2 whitespace-nowrap">
                                        <span
                                            :class="{
                                                'bg-emerald-50 text-emerald-700 border-emerald-200/80': item.status === 'OK',
                                                'bg-rose-50 text-rose-700 border-rose-200/80': item.status === 'CRC_ERROR' || item.status === 'INVALID_FRAME',
                                                'bg-slate-100 text-slate-600 border-slate-200': item.status === 'TIMEOUT'
                                            }"
                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border font-tabular"
                                            x-text="item.status"
                                        ></span>
                                    </td>
                                    <td class="py-2.5 px-3 font-mono text-[11px] text-slate-700 max-w-[230px] truncate" x-text="item.raw_hex || '— (Tidak ada respon dari Slave)'"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <!-- Right Column: Frame Anatomy & 7-Register Decoder -->
        <div class="lg:col-span-5 rounded-2xl bg-white border border-slate-200/90 shadow-2xs p-5 space-y-4">
            <template x-if="!selected">
                <div class="py-12 text-center space-y-2">
                    <i data-lucide="microscope" class="w-7 h-7 text-slate-300 mx-auto"></i>
                    <p class="text-xs font-medium text-slate-500">Pilih frame dari daftar stream untuk melihat detail register Modbus.</p>
                </div>
            </template>

            <template x-if="selected">
                <div class="space-y-4">
                    <!-- Inspector Header -->
                    <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <span
                                    :class="selected.direction === 'TX' ? 'bg-slate-100 text-slate-700' : 'bg-emerald-50 text-emerald-700'"
                                    class="px-2 py-0.5 rounded text-[11px] font-mono font-bold"
                                    x-text="selected.direction"
                                ></span>
                                <h3 class="text-sm font-bold text-slate-900 font-mono" x-text="selected.device_code"></h3>
                                <span
                                    :class="selected.provenance === 'hardware' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-indigo-50 text-indigo-700 border-indigo-200'"
                                    class="px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                    x-text="selected.provenance === 'hardware' ? 'Hardware' : 'Simulasi'"
                                ></span>
                            </div>
                            <p class="text-[11px] text-slate-500 mt-1 font-tabular">
                                <span x-text="selected.recorded_date"></span> &bull; <span x-text="selected.recorded_at"></span> WIB
                            </p>
                        </div>

                        <span
                            :class="{
                                'bg-emerald-50 text-emerald-700 border-emerald-200': selected.status === 'OK',
                                'bg-rose-50 text-rose-700 border-rose-200': selected.status === 'CRC_ERROR' || selected.status === 'INVALID_FRAME',
                                'bg-slate-100 text-slate-600 border-slate-200': selected.status === 'TIMEOUT'
                            }"
                            class="px-2.5 py-1 rounded-full text-[11px] font-bold border font-tabular"
                            x-text="selected.status"
                        ></span>
                    </div>

                    <!-- Packet Anatomy -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70">
                            <span class="text-[10px] font-semibold text-slate-400 uppercase block">Slave ID</span>
                            <span class="font-mono font-bold text-slate-800 font-tabular" x-text="selected.slave_id"></span>
                        </div>
                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70">
                            <span class="text-[10px] font-semibold text-slate-400 uppercase block">Function</span>
                            <span class="font-mono font-bold text-slate-800 font-tabular" x-text="selected.function_code"></span>
                        </div>
                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70">
                            <span class="text-[10px] font-semibold text-slate-400 uppercase block">CRC Terhitung</span>
                            <span class="font-mono font-bold text-slate-800 font-tabular" x-text="selected.crc_expected || '—'"></span>
                        </div>
                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/70">
                            <span class="text-[10px] font-semibold text-slate-400 uppercase block">CRC Frame</span>
                            <span
                                :class="selected.crc_valid ? 'text-emerald-700' : 'text-rose-700'"
                                class="font-mono font-bold font-tabular"
                                x-text="selected.crc_actual || '—'"
                            ></span>
                        </div>
                    </div>

                    <!-- Raw Hex Frame Box -->
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-semibold text-slate-600">Paket Hex Mentah (Wire Order)</span>
                            <button
                                type="button"
                                x-show="selected.raw_hex"
                                @click="copyHex()"
                                class="text-[11px] font-semibold text-emerald-700 hover:text-emerald-800 cursor-pointer"
                                x-text="copied ? 'Tersalin' : 'Salin Hex'"
                            ></button>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-900 text-slate-100 font-mono text-xs leading-relaxed break-all select-all" x-text="selected.raw_hex || '— (Timeout: tidak ada byte diterima)'"></div>
                    </div>

                    <!-- Diagnostic Notice -->
                    <div
                        x-show="selected.diagnostic"
                        :class="selected.status === 'OK' ? 'bg-slate-50 border-slate-200 text-slate-700' : 'bg-rose-50/70 border-rose-200 text-rose-800'"
                        class="p-3 rounded-xl border text-xs leading-relaxed"
                        x-text="selected.diagnostic"
                    ></div>

                    <!-- 7-in-1 Register Table -->
                    <template x-if="selected.registers && selected.registers.length > 0">
                        <div class="space-y-2">
                            <h4 class="text-xs font-bold text-slate-800">Hasil Dekode 7 Register Sensor</h4>
                            <div class="border border-slate-200 rounded-xl overflow-hidden">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-slate-50 text-[10px] font-semibold text-slate-500 uppercase border-b border-slate-200">
                                        <tr>
                                            <th class="py-2 px-2.5">Reg</th>
                                            <th class="py-2 px-2.5">Parameter</th>
                                            <th class="py-2 px-2.5">Hex</th>
                                            <th class="py-2 px-2.5 text-right">Nilai</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <template x-for="reg in selected.registers" :key="reg.index">
                                            <tr>
                                                <td class="py-2 px-2.5 font-mono text-[11px] text-slate-500 font-tabular" x-text="reg.address"></td>
                                                <td class="py-2 px-2.5 font-medium text-slate-800" x-text="reg.label"></td>
                                                <td class="py-2 px-2.5 font-mono text-[11px] text-slate-600 font-tabular" x-text="reg.raw_hex"></td>
                                                <td class="py-2 px-2.5 text-right font-mono font-bold text-slate-900 font-tabular">
                                                    <span x-text="reg.value"></span>
                                                    <span class="text-[10px] font-sans font-normal text-slate-500 ml-0.5" x-text="reg.unit"></span>
                                                </td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </template>
                </div>
            </template>
        </div>
    </div>
</div>
@endsection
