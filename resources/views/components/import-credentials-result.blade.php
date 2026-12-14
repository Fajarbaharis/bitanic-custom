<template x-if="importResult">
    <div class="space-y-3 p-4 rounded-xl bg-emerald-50 border border-emerald-200">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="text-xs">
                <p class="font-bold text-emerald-950" x-text="`Berhasil mengimpor ${importResult.imported_count} akun pengguna.`"></p>
                <p class="text-emerald-800 mt-0.5">Unduh file Excel (.xlsx) di bawah ini sekarang — kredensial awal hanya ditampilkan satu kali.</p>
            </div>
            <a
                :href="importResult.credentials_download_url"
                data-turbo="false"
                class="px-3.5 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs shrink-0 flex items-center gap-1.5 shadow-2xs"
            >
                <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
                <span>Unduh Kredensial (.xlsx)</span>
            </a>
        </div>

        <div class="max-h-48 overflow-y-auto bg-white border border-emerald-200 rounded-lg text-xs divide-y divide-slate-100">
            <template x-for="(cred, cIdx) in (importResult.created_credentials || [])" :key="cIdx">
                <div class="px-3 py-2 flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-800 truncate" x-text="`${cred.classroom || 'Tanpa Kelas'} — ${cred.name}`"></p>
                        <p class="text-[11px] text-slate-500 font-mono truncate" x-text="`${cred.email} • ID: ${cred.identifier_number || '—'}`"></p>
                    </div>
                    <code class="px-2 py-0.5 rounded bg-slate-100 text-slate-900 font-mono font-bold text-xs shrink-0 select-all" x-text="cred.initial_password"></code>
                </div>
            </template>
        </div>
    </div>
</template>
