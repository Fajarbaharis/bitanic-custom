{{-- LEVEL 1: KATALOG PROGRAM KEAHLIAN / JURUSAN --}}
<div class="space-y-6">
    <!-- Toolbar & Mode Switcher -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-xl bg-white border border-slate-200/80 shadow-2xs">
        <div class="flex items-center gap-2">
            <span class="text-xs font-semibold text-slate-700">Daftar Jurusan / Program Keahlian</span>
            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-600 font-tabular">
                {{ $departments->total() }} Data
            </span>
        </div>

        <div class="flex items-center gap-3">
            <!-- View Mode Switcher -->
            <div class="inline-flex p-0.5 rounded-lg bg-slate-100 border border-slate-200/80">
                <button
                    type="button"
                    @click="deptViewMode = 'card'"
                    :class="deptViewMode === 'card' ? 'bg-white text-slate-900 shadow-2xs font-semibold' : 'text-slate-600 hover:text-slate-900'"
                    class="flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-medium transition-colors cursor-pointer"
                    title="Tampilan Card"
                >
                    <i data-lucide="layout-grid" class="w-3.5 h-3.5"></i>
                    <span>Card</span>
                </button>
                <button
                    type="button"
                    @click="deptViewMode = 'table'"
                    :class="deptViewMode === 'table' ? 'bg-white text-slate-900 shadow-2xs font-semibold' : 'text-slate-600 hover:text-slate-900'"
                    class="flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-medium transition-colors cursor-pointer"
                    title="Tampilan Tabel"
                >
                    <i data-lucide="table" class="w-3.5 h-3.5"></i>
                    <span>Tabel</span>
                </button>
            </div>

            <!-- Tombol Tambah Program Keahlian -->
            <button
                type="button"
                @click="showDepartmentModal = true"
                class="px-3.5 py-1.5 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs flex items-center gap-1.5 transition-colors shadow-2xs cursor-pointer"
            >
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Tambah Program Keahlian</span>
            </button>
        </div>
    </div>

    <!-- Mode Card View -->
    <div x-show="deptViewMode === 'card'" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        @forelse($departments as $dept)
            <div class="rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:shadow-md transition-all flex flex-col justify-between overflow-hidden group">
                <div class="p-5 space-y-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="space-y-1">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg text-xs font-mono font-bold bg-emerald-50 text-emerald-800 border border-emerald-200/60">
                                {{ $dept->code }}
                            </span>
                            <h2 class="text-base font-bold text-slate-900 group-hover:text-[#0c3c26] transition-colors leading-snug">
                                {{ $dept->name }}
                            </h2>
                        </div>
                        <div class="flex items-center gap-1 shrink-0">
                            <button
                                type="button"
                                @click="openEditDepartment({{ json_encode($dept) }})"
                                class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                                title="Edit Jurusan"
                            >
                                <i data-lucide="edit-3" class="w-4 h-4"></i>
                            </button>
                            <button
                                type="button"
                                @click="$dispatch('open-confirm-modal', {
                                    actionUrl: '{{ route('classes.departments.destroy', $dept->id) }}?redirect_to={{ urlencode(route('master.schools.show', ['school' => $school->id, 'tab' => 'departments'], false)) }}',
                                    method: 'DELETE',
                                    theme: 'danger',
                                    countdown: 5,
                                    title: 'Hapus Program Keahlian / Jurusan',
                                    message: 'Apakah Anda yakin ingin menghapus program keahlian {{ addslashes($dept->name) }} ({{ $dept->code }})? Seluruh {{ $dept->classrooms_count }} kelas di bawah jurusan ini akan otomatis terhapus. Data guru dan siswa tidak akan dihapus, hanya dilepaskan status kelas dan jurusannya.',
                                    confirmText: 'Ya, Hapus Jurusan'
                                })"
                                class="p-1.5 rounded-lg text-rose-500 hover:text-rose-700 hover:bg-rose-50 transition-colors cursor-pointer"
                                title="Hapus Jurusan"
                            >
                                <i data-lucide="trash-2" class="w-4 h-4"></i>
                            </button>
                        </div>
                    </div>

                    <p class="text-xs text-slate-500 line-clamp-2 leading-relaxed">
                        {{ $dept->description ?: 'Program keahlian terpadu vokasi pertanian presisi dan laboratorium agronomi IoT.' }}
                    </p>

                    <!-- Stat Pill -->
                    <div class="pt-2 flex items-center gap-4 text-xs text-slate-600">
                        <div class="flex items-center gap-1.5">
                            <i data-lucide="school" class="w-4 h-4 text-slate-400"></i>
                            <span><strong class="font-tabular font-bold text-slate-800">{{ $dept->classrooms_count }}</strong> Kelas</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <i data-lucide="users" class="w-4 h-4 text-slate-400"></i>
                            <span><strong class="font-tabular font-bold text-slate-800">{{ $dept->students_count ?? 0 }}</strong> Siswa</span>
                        </div>
                    </div>
                </div>

                <!-- Footer Card Action: Masuk ke Daftar Kelas Jurusan Ini (In-Place) -->
                <div class="p-3.5 bg-slate-50/70 border-t border-slate-100 flex items-center justify-between">
                    <span class="text-[11px] text-slate-400 font-medium">Buka kelas dalam hub</span>
                    <a
                        href="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'department_id' => $dept->id]) }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs transition-colors shadow-2xs"
                    >
                        <span>Kelola Kelas</span>
                        <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                    </a>
                </div>
            </div>
        @empty
            <div class="col-span-full py-12 px-6 rounded-2xl bg-white border border-slate-200/80 text-center space-y-3">
                <div class="w-12 h-12 rounded-2xl bg-slate-100 flex items-center justify-center mx-auto text-slate-500">
                    <i data-lucide="book-open" class="w-6 h-6"></i>
                </div>
                <div class="space-y-1">
                    <h3 class="font-bold text-slate-800 text-sm">Belum ada Program Keahlian / Jurusan</h3>
                    <p class="text-xs text-slate-500 max-w-sm mx-auto">
                        Mulai dengan menambahkan program keahlian pertama sekolah untuk membuka rombongan belajar.
                    </p>
                </div>
                <button
                    type="button"
                    @click="showDepartmentModal = true"
                    class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs inline-flex items-center gap-1.5 transition-colors shadow-2xs cursor-pointer"
                >
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    <span>Tambah Program Keahlian</span>
                </button>
            </div>
        @endforelse
    </div>

    <!-- Mode Table View -->
    <div x-show="deptViewMode === 'table'" class="bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-[10px] font-semibold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="py-3 px-4">Kode &amp; Jurusan</th>
                        <th class="py-3 px-4">Deskripsi / Ruang Lingkup</th>
                        <th class="py-3 px-4 text-center">Kelas</th>
                        <th class="py-3 px-4 text-center">Total Siswa</th>
                        <th class="py-3 px-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($departments as $dept)
                        <tr class="hover:bg-slate-50/80 transition-colors">
                            <td class="py-3.5 px-4">
                                <div class="flex items-center gap-2">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-mono font-bold bg-emerald-50 text-emerald-800 border border-emerald-200/60">
                                        {{ $dept->code }}
                                    </span>
                                    <span class="font-semibold text-slate-900">{{ $dept->name }}</span>
                                </div>
                            </td>
                            <td class="py-3.5 px-4 text-slate-500 max-w-xs truncate">
                                {{ $dept->description ?: '—' }}
                            </td>
                            <td class="py-3.5 px-4 text-center font-tabular font-bold text-slate-800">
                                {{ $dept->classrooms_count }}
                            </td>
                            <td class="py-3.5 px-4 text-center font-tabular font-bold text-slate-800">
                                {{ $dept->students_count ?? 0 }}
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <div class="flex items-center justify-center gap-2">
                                    <button
                                        type="button"
                                        @click="openEditDepartment({{ json_encode($dept) }})"
                                        class="p-1 rounded-md text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors"
                                        title="Edit Jurusan"
                                    >
                                        <i data-lucide="edit-3" class="w-4 h-4"></i>
                                    </button>
                                    <button
                                        type="button"
                                        @click="$dispatch('open-confirm-modal', {
                                            actionUrl: '{{ route('classes.departments.destroy', $dept->id) }}?redirect_to={{ urlencode(route('master.schools.show', ['school' => $school->id, 'tab' => 'departments'], false)) }}',
                                            method: 'DELETE',
                                            theme: 'danger',
                                            countdown: 5,
                                            title: 'Hapus Program Keahlian / Jurusan',
                                            message: 'Apakah Anda yakin ingin menghapus program keahlian {{ addslashes($dept->name) }} ({{ $dept->code }})? Seluruh {{ $dept->classrooms_count }} kelas di bawah jurusan ini akan otomatis terhapus. Data guru dan siswa tidak akan dihapus, hanya dilepaskan status kelas dan jurusannya.',
                                            confirmText: 'Ya, Hapus Jurusan'
                                        })"
                                        class="p-1 rounded-md text-rose-500 hover:text-rose-700 hover:bg-rose-50 transition-colors"
                                        title="Hapus Jurusan"
                                    >
                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                    </button>
                                    <a
                                        href="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'department_id' => $dept->id]) }}"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs transition-colors"
                                    >
                                        <span>Kelola Kelas</span>
                                        <i data-lucide="arrow-right" class="w-3 h-3"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-8 text-center text-slate-400 italic">Belum ada jurusan yang terdaftar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($departments->hasPages() || $departments->total() > 0)
        <x-table-pagination
            :paginator="$departments"
            page-name="departments_page"
            per-page-name="departments_per_page"
            class="rounded-xl border border-slate-200/80 shadow-2xs bg-white"
        />
    @endif
</div>
