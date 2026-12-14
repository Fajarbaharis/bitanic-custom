@props([
    'deviceId' => null,
    'relays' => [],
    'canControl' => true,
    'isOnline' => false,
    'simulationMode' => false,
    'irrigationUrl' => null,
])

@php
    $normalizedRelays = [
        'waterPump' => (bool) ($relays['waterPump'] ?? false),
        'irrigationPump' => (bool) ($relays['irrigationPump'] ?? false),
        'fertigationValve' => (bool) ($relays['fertigationValve'] ?? false),
        'mistingFan' => (bool) ($relays['mistingFan'] ?? false),
    ];

    $canClickRelays = (bool) ($canControl && $simulationMode);

    $relayItems = [
        ['key' => 'waterPump', 'label' => 'Pompa Utama', 'desc' => 'Sirkulasi bak penampung air', 'icon' => 'power'],
        ['key' => 'irrigationPump', 'label' => 'Pompa Irigasi', 'desc' => 'Aliran air ke media tanam', 'icon' => 'droplets'],
        ['key' => 'fertigationValve', 'label' => 'Katup Nutrisi (Fertigasi)', 'desc' => 'Pencampuran pupuk cair AB Mix', 'icon' => 'flask-conical'],
        ['key' => 'mistingFan', 'label' => 'Pengabut & Kipas', 'desc' => 'Penurun suhu & kelembapan udara', 'icon' => 'wind'],
    ];

    if (! $canControl) {
        $badgeText = 'Mode Monitor';
        $badgeClass = 'bg-slate-100 text-slate-600 border-slate-200';
    } elseif ($simulationMode) {
        $badgeText = 'Mode Simulasi';
        $badgeClass = 'bg-indigo-50 text-indigo-700 border-indigo-200';
    } elseif ($isOnline) {
        $badgeText = 'Baca Saja';
        $badgeClass = 'bg-amber-50 text-amber-800 border-amber-200';
    } else {
        $badgeText = 'Terkunci · Offline';
        $badgeClass = 'bg-slate-100 text-slate-600 border-slate-200';
    }
@endphp

<div
    class="p-5 rounded-xl bg-white border border-slate-200 space-y-4 flex flex-col justify-between"
    x-data="{
        relays: {{ json_encode($normalizedRelays) }},
        canClick: {{ $canClickRelays ? 'true' : 'false' }},
        loadingKey: null,
        feedbackMessage: '',
        feedbackType: 'info',
        toggleRelay(key) {
            if (!this.canClick || this.loadingKey) return;
            this.loadingKey = key;
            this.feedbackMessage = '';
            const targetState = !this.relays[key];

            fetch('/api/v1/devices/relay/toggle', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]') ? document.querySelector('meta[name=csrf-token]').content : ''
                },
                body: JSON.stringify({
                    device_id: {{ $deviceId ? (int) $deviceId : 'null' }},
                    relay_key: key,
                    state: targetState
                })
            })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok || !data.success || (data.hardware_ack !== true && data.is_simulation !== true)) {
                    throw new Error(data.message || 'Perangkat belum terhubung untuk kendali langsung.');
                }
                this.relays[key] = data.state === true;
                this.feedbackType = 'success';
                this.feedbackMessage = data.message || 'Status simulasi diperbarui.';
            })
            .catch((error) => {
                const msg = error.message || 'Perintah gagal diproses. Status tidak berubah.';
                this.feedbackType = 'warning';
                this.feedbackMessage = msg;
                window.notify?.('warning', msg);
            })
            .finally(() => {
                this.loadingKey = null;
            });
        }
    }"
>
    {{-- Header --}}
    <div class="flex items-center justify-between gap-2">
        <div>
            <h4 class="text-sm font-bold text-slate-900">Kontrol Pompa &amp; Aktuator</h4>
            <p class="text-[11px] text-slate-500 mt-0.5">4 saluran kendali peralatan kebun</p>
        </div>
        <span class="text-[11px] px-2.5 py-0.5 rounded-full border font-semibold shrink-0 {{ $badgeClass }}">
            {{ $badgeText }}
        </span>
    </div>

    {{-- Feedback Inline --}}
    <div
        x-cloak
        x-show="feedbackMessage"
        :class="feedbackType === 'success' ? 'bg-indigo-50 border-indigo-200 text-indigo-900' : 'bg-amber-50 border-amber-200 text-amber-900'"
        class="p-2.5 rounded-lg border text-xs flex items-center justify-between gap-2"
    >
        <span x-text="feedbackMessage"></span>
        <button type="button" @click="feedbackMessage = ''" class="opacity-60 hover:opacity-100 text-xs font-bold shrink-0 cursor-pointer">✕</button>
    </div>

    {{-- Daftar 4 Aktuator --}}
    <div class="space-y-2">
        @foreach($relayItems as $item)
            @php $key = $item['key']; @endphp
            @if($canClickRelays)
                <button
                    type="button"
                    data-relay-clickable="true"
                    @click="toggleRelay('{{ $key }}')"
                    :disabled="loadingKey !== null"
                    class="w-full text-left flex items-center justify-between gap-3 p-3 rounded-xl border border-slate-200/80 bg-slate-50/70 hover:bg-slate-100/80 transition-colors cursor-pointer disabled:opacity-60"
                >
                    <div class="min-w-0">
                        <div class="text-xs font-semibold text-slate-800">{{ $item['label'] }}</div>
                        <div class="text-[11px] text-slate-500 truncate">{{ $item['desc'] }}</div>
                    </div>
                    <div class="flex items-center gap-2.5 shrink-0">
                        <span
                            class="text-[11px] font-mono font-bold"
                            :class="relays['{{ $key }}'] ? 'text-emerald-700' : 'text-slate-400'"
                            x-text="relays['{{ $key }}'] ? 'NYALA' : 'MATI'"
                        >{{ $normalizedRelays[$key] ? 'NYALA' : 'MATI' }}</span>
                        <div
                            class="w-9 h-5 rounded-full transition-colors relative flex items-center p-0.5"
                            :class="relays['{{ $key }}'] ? 'bg-emerald-600' : 'bg-slate-300'"
                        >
                            <div
                                class="w-4 h-4 rounded-full bg-white shadow-2xs transition-transform transform"
                                :class="relays['{{ $key }}'] ? 'translate-x-4' : 'translate-x-0'"
                            ></div>
                        </div>
                    </div>
                </button>
            @else
                <div class="flex items-center justify-between gap-3 p-3 rounded-xl border border-slate-100 bg-slate-50/60">
                    <div class="min-w-0">
                        <div class="text-xs font-semibold text-slate-700">{{ $item['label'] }}</div>
                        <div class="text-[11px] text-slate-400 truncate">{{ $item['desc'] }}</div>
                    </div>
                    <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[11px] font-mono font-semibold text-slate-500 shrink-0">
                        {{ $normalizedRelays[$key] ? 'NYALA' : 'MATI' }}
                    </span>
                </div>
            @endif
        @endforeach
    </div>

    {{-- Catatan Jujur untuk Pengguna Awam --}}
    <div class="pt-3 border-t border-slate-100 text-[11px] text-slate-500 space-y-2 leading-relaxed">
        @if(! $canControl)
            <p>Mode baca saja (pengaturan pompa hanya tersedia untuk guru pengampu).</p>
        @elseif($simulationMode)
            <p class="text-indigo-700">
                Mode Simulasi aktif: sakelar di atas mengubah kondisi simulasi tanpa menggerakkan alat fisik.
            </p>
        @else
            <p>
                Kontrol langsung terkunci karena perangkat fisik belum terhubung untuk kendali dua arah. Untuk latihan tanpa alat, aktifkan Mode Simulasi di Pengaturan Superuser.
            </p>
        @endif

        @if($irrigationUrl)
            <a href="{{ $irrigationUrl }}" class="inline-flex items-center gap-1 font-semibold text-emerald-700 hover:text-emerald-800 hover:underline">
                <span>Buka Jadwal Irigasi Otomatis</span>
                <span>&rarr;</span>
            </a>
        @endif
    </div>
</div>
