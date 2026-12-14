@php
    $snap = $report->telemetry_snapshot ?? [];
    $hasAnySnapMetric = ($snap['has_telemetry'] ?? null) === true || isset($snap['ph']) || isset($snap['ec']);
    $snapMetrics = [
        ['label' => 'pH', 'value' => $snap['ph'] ?? null, 'dec' => 2, 'unit' => ''],
        ['label' => 'EC', 'value' => $snap['ec'] ?? null, 'dec' => 0, 'unit' => ' µS'],
        ['label' => 'Suhu', 'value' => $snap['temperature'] ?? null, 'dec' => 1, 'unit' => '°C'],
        ['label' => 'Kelembapan', 'value' => $snap['humidity'] ?? ($snap['moisture'] ?? null), 'dec' => 1, 'unit' => '%'],
        ['label' => 'N', 'value' => $snap['nitrogen'] ?? null, 'dec' => 1, 'unit' => ''],
        ['label' => 'P', 'value' => $snap['phosphorus'] ?? null, 'dec' => 1, 'unit' => ''],
        ['label' => 'K', 'value' => $snap['potassium'] ?? null, 'dec' => 1, 'unit' => ''],
    ];
@endphp

<div class="p-4 rounded-xl border border-slate-200 bg-slate-50 space-y-2">
    <div class="flex items-center justify-between text-xs font-bold text-slate-800 flex-wrap gap-2">
        <span class="flex items-center gap-1.5">
            <i data-lucide="cpu" class="w-3.5 h-3.5 text-emerald-600"></i>
            <span>Bukti Telemetri Snapshot (Evidence Ref #{{ $report->evidence_reading_id ?? 'N/A' }})</span>
        </span>
        <span class="text-[11px] font-mono text-slate-500">
            Perangkat: {{ $snap['device_code'] ?? '-' }}
            @if(! empty($snap['provenance']))
                · {{ ucfirst($snap['provenance']) }}
            @endif
        </span>
    </div>

    @if($hasAnySnapMetric)
        <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-2 pt-1">
            @foreach($snapMetrics as $m)
                <div class="p-2 rounded bg-white border border-slate-200 text-center">
                    <span class="text-[10px] text-slate-500 uppercase block">{{ $m['label'] }}</span>
                    <span class="text-xs font-mono font-bold text-slate-800 font-tabular">
                        {{ $m['value'] !== null ? number_format((float) $m['value'], $m['dec']) . $m['unit'] : '—' }}
                    </span>
                </div>
            @endforeach
        </div>
    @else
        <p class="text-xs text-slate-500 italic">
            {{ $snap['message'] ?? 'Belum ada transmisi data telemetri dari Trainer Kit yang terhubung.' }}
        </p>
    @endif
</div>
