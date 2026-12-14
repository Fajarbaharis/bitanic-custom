@if(session('new_student_credential'))
    @php
        $cred = session('new_student_credential');
    @endphp
    <div
        x-data="{ copied: false }"
        class="bg-emerald-50 border border-emerald-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
    >
        <div class="space-y-1 text-xs">
            <p class="font-bold text-emerald-950 flex items-center gap-1.5">
                <i data-lucide="key-round" class="w-4 h-4 text-emerald-700"></i>
                <span>{{ $cred['title'] ?? 'Kredensial Awal Siswa (Sekali Lihat — Segera Catat/Bagikan)' }}</span>
            </p>
            <p class="text-emerald-900">
                <span class="font-semibold">{{ $cred['name'] }}</span>
                • Email: <span class="font-mono">{{ $cred['email'] }}</span>
                • {{ $cred['identifier_label'] ?? 'NIS' }}: <span class="font-mono">{{ $cred['identifier_number'] ?? '—' }}</span>
            </p>
            <p class="text-emerald-950">
                Password Awal:
                <code class="px-2 py-0.5 rounded bg-white border border-emerald-300 font-mono font-bold text-sm select-all">{{ $cred['password'] }}</code>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if(!empty($cred['download_url']))
                <a
                    href="{{ $cred['download_url'] }}"
                    data-turbo="false"
                    class="px-3.5 py-2 rounded-lg bg-white hover:bg-emerald-100 text-[#0c3c26] border border-emerald-300 font-semibold text-xs flex items-center gap-1.5 shadow-2xs"
                >
                    <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>
                    <span>Unduh (.xlsx)</span>
                </a>
            @endif
            <button
                type="button"
                @click="navigator.clipboard.writeText(@js('Email: '.$cred['email'].' | Password Awal: '.$cred['password'])); copied = true; setTimeout(() => copied = false, 2500)"
                class="px-3.5 py-2 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs flex items-center gap-1.5 cursor-pointer"
            >
                <i data-lucide="copy" class="w-3.5 h-3.5"></i>
                <span x-text="copied ? 'Tersalin!' : 'Salin Kredensial'"></span>
            </button>
        </div>
    </div>
@endif
