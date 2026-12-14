{{-- LEVEL 2: DAFTAR ROMBEL / KELAS DALAM JURUSAN TERPILIH --}}
<div class="space-y-6">
    <!-- Department Overview Banner -->
    <div class="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="space-y-1">
            <div class="flex items-center gap-2.5">
                <h2 class="text-lg sm:text-xl font-bold text-slate-900 tracking-tight font-sans">
                    {{ $selectedDepartment->name }} <span class="text-slate-400 font-semibold">({{ $selectedDepartment->code }})</span>
                </h2>
            </div>
            <p class="text-xs text-slate-500 max-w-2xl">
                {{ $selectedDepartment->description ?: 'Pengelolaan rombongan belajar dan alokasi Trainer Kit siswa praktikan pada jurusan ini.' }}
            </p>
        </div>

        <div class="flex items-center gap-2.5 shrink-0 flex-wrap">
            <a
                href="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes']) }}"
                class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs flex items-center gap-1.5 transition-colors border border-slate-200/80 shadow-2xs"
            >
                <i data-lucide="arrow-left" class="w-4 h-4 text-slate-500"></i>
                <span>Kembali ke Daftar Jurusan</span>
            </a>

            <button
                type="button"
                @click="showClassModal = true"
                class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs flex items-center gap-2 transition-colors shadow-2xs cursor-pointer"
            >
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Tambah Kelas di {{ $selectedDepartment->code }}</span>
            </button>
        </div>
    </div>

    <!-- Active Academic Year Banner, Filter Dropdown, & Mode Switcher -->
    <div class="p-3.5 rounded-xl bg-white border border-slate-200/80 shadow-2xs flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-800 flex items-center justify-center font-bold text-xs shrink-0">
                <i data-lucide="calendar" class="w-4 h-4 text-emerald-700"></i>
            </div>
            <div>
                <div class="text-[11px] text-slate-500">Tahun Ajaran Aktif Sekolah</div>
                <div class="text-xs font-bold text-slate-800 font-tabular">
                    {{ $school->schoolSetting->academic_year ?? '2026/2027' }} • Semester {{ $school->schoolSetting->semester ?? 'Ganjil' }}
                    <span class="ml-2 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-600">
                        {{ $departmentClasses ? $departmentClasses->total() : 0 }} Kelas
                    </span>
                </div>
            </div>
        </div>

        <div class="flex items-center gap-3 flex-wrap">
            @if($availableYears->isNotEmpty())
                <div class="flex items-center gap-2">
                    <label for="filter-academic-year" class="text-xs font-semibold text-slate-600">Angkatan:</label>
                    <select
                        id="filter-academic-year"
                        class="px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs font-medium text-slate-700 bg-white focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none"
                        onchange="window.location.href=this.value"
                    >
                        <option value="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'department_id' => $selectedDepartment->id, 'view' => $deptViewMode]) }}" {{ empty($academicYearFilter) ? 'selected' : '' }}>
                            Semua Angkatan
                        </option>
                        @foreach($availableYears as $yr)
                            <option value="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'department_id' => $selectedDepartment->id, 'academic_year' => $yr, 'view' => $deptViewMode]) }}" {{ $academicYearFilter === $yr ? 'selected' : '' }}>
                                {{ $yr }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <!-- View Mode Switcher -->
            <div class="inline-flex p-0.5 rounded-lg bg-slate-100 border border-slate-200/80">
                <a
                    href="{{ request()->fullUrlWithQuery(['view' => 'card', 'per_page' => 12, 'page' => 1]) }}"
                    class="flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-medium transition-colors {{ $deptViewMode === 'card' ? 'bg-white text-slate-900 shadow-2xs font-semibold' : 'text-slate-600 hover:text-slate-900' }}"
                    title="Tampilan Card"
                >
                    <i data-lucide="layout-grid" class="w-3.5 h-3.5"></i>
                    <span>Card</span>
                </a>
                <a
                    href="{{ request()->fullUrlWithQuery(['view' => 'table', 'per_page' => 10, 'page' => 1]) }}"
                    class="flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-medium transition-colors {{ $deptViewMode === 'table' ? 'bg-white text-slate-900 shadow-2xs font-semibold' : 'text-slate-600 hover:text-slate-900' }}"
                    title="Tampilan Tabel"
                >
                    <i data-lucide="table" class="w-3.5 h-3.5"></i>
                    <span>Tabel</span>
                </a>
            </div>
        </div>
    </div>

    @if($deptViewMode === 'card')
        <!-- Classroom Cards Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @forelse($departmentClasses as $cls)
                <div class="rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:shadow-md transition-all flex flex-col justify-between overflow-hidden group">
                    <div class="p-5 space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600 font-tabular mb-1">
                                    {{ $cls->academic_year ?: 'Aktif' }}
                                </span>
                                <h2 class="text-lg font-bold text-slate-900 group-hover:text-[#0c3c26] transition-colors">
                                    {{ $cls->name }}
                                </h2>
                            </div>
                            <div class="flex items-center gap-1">
                                <button
                                    type="button"
                                    @click="openEditClass({{ json_encode($cls) }})"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                                    title="Edit Kelas"
                                >
                                    <i data-lucide="edit-3" class="w-4 h-4"></i>
                                </button>
                                <button
                                    type="button"
                                    @click="$dispatch('open-confirm-modal', {
                                        actionUrl: '{{ route('classes.destroy', $cls->id) }}?redirect_to={{ urlencode(request()->fullUrl()) }}',
                                        method: 'DELETE',
                                        theme: 'danger',
                                        countdown: 5,
                                        title: 'Hapus Kelas',
                                        message: 'Apakah Anda yakin ingin menghapus kelas {{ addslashes($cls->name) }} ({{ $cls->academic_year }})? Menghapus kelas ini akan melepaskan status kelas seluruh siswa dan jadwal praktikum terkait. Data akun siswa dan guru TIDAK akan terhapus, hanya dilepas dari kelas ini.',
                                        confirmText: 'Ya, Hapus Kelas'
                                    })"
                                    class="p-1.5 rounded-lg text-rose-500 hover:text-rose-700 hover:bg-rose-50 transition-colors cursor-pointer"
                                    title="Hapus Kelas"
                                >
                                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Detail Perwalian & Anggota -->
                        <div class="space-y-2 pt-1 border-t border-slate-100 text-xs">
                            <div class="flex items-center justify-between text-slate-600">
                                <span class="text-slate-400 flex items-center gap-1.5">
                                    <i data-lucide="graduation-cap" class="w-3.5 h-3.5 text-indigo-500"></i>
                                    Guru Pembimbing:
                                </span>
                                <span class="font-medium text-slate-800 truncate max-w-[170px]" title="{{ $cls->homeroomTeacher->name ?? 'Belum Ditentukan' }}">
                                    {{ $cls->homeroomTeacher->name ?? 'Belum Ditentukan' }}
                                </span>
                            </div>

                            <div class="flex items-center justify-between text-slate-600">
                                <span class="text-slate-400 flex items-center gap-1.5">
                                    <i data-lucide="users" class="w-3.5 h-3.5 text-emerald-600"></i>
                                    Siswa Terdaftar:
                                </span>
                                <span class="font-tabular font-bold text-slate-800">
                                    {{ $cls->profiles_count }} Siswa
                                </span>
                            </div>

                            <div class="flex items-center justify-between text-slate-600">
                                <span class="text-slate-400 flex items-center gap-1.5">
                                    <i data-lucide="boxes" class="w-3.5 h-3.5 text-blue-500"></i>
                                    Kelompok Praktikum:
                                </span>
                                <span class="font-tabular font-bold text-slate-800">
                                    {{ $cls->groups->count() }} Kelompok
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Footer Card Action: Masuk ke Ruang Kerja Kelas (Level 3 In-Place) -->
                    <div class="p-3.5 bg-slate-50/70 border-t border-slate-100 flex items-center justify-between">
                        <span class="text-[11px] text-slate-400 font-medium">Workspace Ruang Kelas</span>
                        <a
                            href="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'classroom_id' => $cls->id]) }}"
                            class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs transition-colors shadow-2xs"
                        >
                            <span>Masuk Ruang Kelas</span>
                            <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                        </a>
                    </div>
                </div>
            @empty
                <div class="col-span-full py-12 px-6 rounded-2xl bg-white border border-slate-200/80 text-center space-y-3">
                    <div class="w-12 h-12 rounded-2xl bg-slate-100 flex items-center justify-center mx-auto text-slate-500">
                        <i data-lucide="school" class="w-6 h-6"></i>
                    </div>
                    <div class="space-y-1">
                        <h3 class="font-bold text-slate-800 text-sm">Belum ada kelas di jurusan {{ $selectedDepartment->code }}</h3>
                        <p class="text-xs text-slate-500 max-w-sm mx-auto">
                            Buat kelas baru (contoh: X {{ $selectedDepartment->code }} 1) untuk mulai mengelola siswa dan kelompok kerja praktikum.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="showClassModal = true"
                        class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs inline-flex items-center gap-2 transition-colors shadow-2xs cursor-pointer"
                    >
                        <i data-lucide="plus" class="w-4 h-4"></i>
                        <span>Tambah Kelas Pertama</span>
                    </button>
                </div>
            @endforelse
        </div>
    @else
        <!-- Classroom Table View -->
        <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-[10px] font-semibold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                        <tr>
                            <th class="py-3 px-4">Nama Kelas</th>
                            <th class="py-3 px-4">Tahun Ajaran</th>
                            <th class="py-3 px-4">Guru Pembimbing</th>
                            <th class="py-3 px-4 text-center">Siswa</th>
                            <th class="py-3 px-4 text-center">Kelompok</th>
                            <th class="py-3 px-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        @forelse($departmentClasses as $cls)
                            <tr class="hover:bg-slate-50/80 transition-colors">
                                <td class="py-3.5 px-4 font-semibold text-slate-900">
                                    {{ $cls->name }}
                                </td>
                                <td class="py-3.5 px-4 font-mono text-slate-600">
                                    {{ $cls->academic_year ?: '—' }}
                                </td>
                                <td class="py-3.5 px-4 text-slate-800">
                                    {{ $cls->homeroomTeacher->name ?? 'Belum Ditentukan' }}
                                </td>
                                <td class="py-3.5 px-4 text-center font-tabular font-bold text-slate-800">
                                    {{ $cls->profiles_count }}
                                </td>
                                <td class="py-3.5 px-4 text-center font-tabular font-bold text-slate-800">
                                    {{ $cls->groups->count() }}
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <div class="flex items-center justify-center gap-2">
                                        <button
                                            type="button"
                                            @click="openEditClass({{ json_encode($cls) }})"
                                            class="p-1 rounded-md text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                                            title="Edit Kelas"
                                        >
                                            <i data-lucide="edit-3" class="w-4 h-4"></i>
                                        </button>
                                        <button
                                            type="button"
                                            @click="$dispatch('open-confirm-modal', {
                                                actionUrl: '{{ route('classes.destroy', $cls->id) }}?redirect_to={{ urlencode(request()->fullUrl()) }}',
                                                method: 'DELETE',
                                                theme: 'danger',
                                                countdown: 5,
                                                title: 'Hapus Kelas',
                                                message: 'Apakah Anda yakin ingin menghapus kelas {{ addslashes($cls->name) }} ({{ $cls->academic_year }})? Menghapus kelas ini akan melepaskan status kelas seluruh siswa dan jadwal praktikum terkait. Data akun siswa dan guru TIDAK akan terhapus, hanya dilepas dari kelas ini.',
                                                confirmText: 'Ya, Hapus Kelas'
                                            })"
                                            class="p-1 rounded-md text-rose-500 hover:text-rose-700 hover:bg-rose-50 transition-colors cursor-pointer"
                                            title="Hapus Kelas"
                                        >
                                            <i data-lucide="trash-2" class="w-4 h-4"></i>
                                        </button>
                                        <a
                                            href="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'classroom_id' => $cls->id]) }}"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs transition-colors"
                                        >
                                            <span>Masuk Kelas</span>
                                            <i data-lucide="arrow-right" class="w-3 h-3"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-8 text-center text-slate-400 italic">Belum ada kelas terdaftar di jurusan ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if($departmentClasses)
        <x-table-pagination
            :paginator="$departmentClasses"
            :options="$deptViewMode === 'card' ? [12, 24, 48, 96] : [10, 25, 50, 100]"
            class="rounded-xl border border-slate-200/80 shadow-2xs bg-white"
        />
    @endif
</div>
