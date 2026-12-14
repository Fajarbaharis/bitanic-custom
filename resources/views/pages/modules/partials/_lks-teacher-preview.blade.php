@php
    $schema = $module->worksheet_schema ?? [];
    $columns = $schema['columns'] ?? [];
    $hasCalculations = (bool) ($schema['has_calculations'] ?? false);
    $safetyList = $module->safety_checklist ?? [];
    $guide = $teacherGuide ?? [];
    $prepChecklist = $guide['prep_checklist'] ?? [];
    $targetNotes = $guide['target_notes'] ?? '';
    $answerKeys = $guide['answer_keys'] ?? [];
@endphp

<div class="space-y-6">
    {{-- Banner Pratinjau Guru --}}
    <div class="p-5 rounded-2xl bg-white border border-slate-200 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="space-y-1">
            <div class="flex items-center gap-2 flex-wrap">
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200">
                    Pratinjau Format LKS (Khusus Pengajar)
                </span>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $module->isGroupMode() ? 'bg-indigo-50 text-indigo-800 border border-indigo-200' : 'bg-slate-100 text-slate-700 border border-slate-200' }}">
                    Mode Pengumpulan: {{ $module->isGroupMode() ? 'Kelompok (Ketua)' : 'Individu' }}
                </span>
            </div>
            <p class="text-xs text-slate-600">
                Pengumpulan LKS hanya tersedia untuk akun siswa. Halaman ini menampilkan format lembar kerja yang diterima siswa beserta panduan dan kunci acuan guru.
            </p>
        </div>

        <a
            href="{{ route('reports.index', ['module_id' => $module->id]) }}"
            class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold shadow-2xs transition-colors shrink-0"
        >
            <i data-lucide="file-check" class="w-4 h-4"></i>
            <span>Periksa Laporan Masuk</span>
        </a>
    </div>

    {{-- Panduan & Kunci Acuan Guru (Eksklusif Pengajar) --}}
    @if(! empty($prepChecklist) || $targetNotes !== '' || ! empty($answerKeys))
        <div class="p-5 rounded-2xl bg-emerald-50/40 border border-emerald-200/80 space-y-4">
            <div class="flex items-center gap-2 border-b border-emerald-200/60 pb-3">
                <i data-lucide="key-round" class="w-4 h-4 text-emerald-700"></i>
                <div>
                    <h4 class="text-sm font-bold text-emerald-950">Panduan Persiapan &amp; Kunci Acuan Guru</h4>
                    <p class="text-[11px] text-emerald-800/80">Konten ini hanya terlihat oleh Guru/Admin dan tersembunyi dari siswa.</p>
                </div>
            </div>

            @if(! empty($prepChecklist))
                <div class="space-y-1.5">
                    <div class="text-xs font-semibold text-emerald-950">Inspeksi Persiapan Lab Sebelum Kelas:</div>
                    <ul class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-xs text-slate-700">
                        @foreach($prepChecklist as $prep)
                            <li class="flex items-start gap-2 p-2 rounded-lg bg-white border border-emerald-200/70">
                                <i data-lucide="check-square" class="w-3.5 h-3.5 text-emerald-600 shrink-0 mt-0.5"></i>
                                <span>{{ $prep }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($targetNotes !== '')
                <div class="p-3 rounded-xl bg-white border border-emerald-200/70 text-xs text-slate-700 space-y-1">
                    <div class="font-bold text-emerald-950">Catatan Target &amp; Fokus Koreksi Guru:</div>
                    <p class="leading-relaxed">{{ $targetNotes }}</p>
                </div>
            @endif
        </div>
    @endif

    {{-- Pratinjau Struktur LKS yang Dikerjakan Siswa --}}
    <div class="p-6 rounded-2xl bg-white border border-slate-200 shadow-2xs space-y-5">
        <h4 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-3">Struktur Lembar Kerja Siswa (LKS)</h4>

        @if(! empty($safetyList))
            <div class="space-y-2">
                <div class="text-xs font-semibold text-slate-800">Bagian D — Checklist K3 Wajib Sebelum Praktik ({{ count($safetyList) }} item)</div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    @foreach($safetyList as $item)
                        <div class="flex items-start gap-2 p-2.5 rounded-lg bg-slate-50 border border-slate-200/70 text-xs text-slate-700">
                            <span class="w-4 h-4 rounded border border-slate-300 bg-white shrink-0 mt-0.5"></span>
                            <span>{{ $item }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if(! empty($columns))
            <div class="space-y-2">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <div class="text-xs font-semibold text-slate-800">{{ $schema['log_title'] ?? 'Bagian F — Tabel Log Hasil Praktikum' }}</div>
                    <span class="text-[11px] font-tabular text-slate-500">
                        Min. {{ $schema['min_rows'] ?? 0 }} baris
                        @if(! empty($schema['supports_snapshot_pull']))
                            · Mendukung tarik data sensor Kit otomatis
                        @endif
                    </span>
                </div>
                <div class="overflow-x-auto border border-slate-200 rounded-xl">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-600 text-[11px]">
                            <tr>
                                @foreach($columns as $col)
                                    <th class="py-2 px-3 font-semibold border-b border-slate-200">{{ $col['label'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                @foreach($columns as $col)
                                    <td class="py-2.5 px-3 text-[11px] text-slate-400 italic">{{ $col['placeholder'] ?? 'Diisi siswa' }}</td>
                                @endforeach
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if($hasCalculations)
            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/70 text-xs text-slate-600">
                <span class="font-semibold text-slate-800">Bagian H (Tabel Perhitungan):</span>
                {{ $schema['calculation_hint'] ?? 'Siswa mengisi Parameter, Rumus/Substitusi, dan Hasil + Satuan.' }}
            </div>
        @endif

        <div class="space-y-2.5">
            <div class="text-xs font-semibold text-slate-800">Bagian G — Pertanyaan Analisis &amp; Acuan Jawaban</div>
            @foreach($module->lks_questions ?? [] as $q)
                @php
                    $qId = $q['id'] ?? '';
                    $keyText = $answerKeys[$qId] ?? null;
                @endphp
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-2">
                    <div class="text-xs font-semibold text-slate-900">{{ $loop->iteration }}. {{ $q['question'] }}</div>
                    @if($keyText)
                        <div class="p-2.5 rounded-lg bg-emerald-50/70 border border-emerald-200/70 text-xs text-emerald-950">
                            <span class="font-bold">Acuan Kunci Guru:</span> {{ $keyText }}
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs text-slate-600">
            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/70">
                <span class="font-semibold text-slate-800 block mb-1">Bagian I — Kesimpulan Terstruktur:</span>
                Temuan Utama, Keterbatasan Alat/Data, dan Rencana Tindak Lanjut.
            </div>
            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/70">
                <span class="font-semibold text-slate-800 block mb-1">Bagian J — Bukti &amp; Lampiran:</span>
                {{ $schema['evidence_prompt'] ?? 'Foto dokumentasi (maks 2 file) atau tautan presentasi/laporan.' }}
            </div>
        </div>
    </div>
</div>
