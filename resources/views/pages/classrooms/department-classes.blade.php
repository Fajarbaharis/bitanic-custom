@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="{
    showClassModal: false,
    showEditClassModal: false,
    editClassData: { id: null, name: '', department_id: '{{ $department?->id }}', academic_year: '', homeroom_teacher_id: '', description: '' },

    openEditClass(cls) {
        this.editClassData = {
            id: cls.id,
            name: cls.name,
            department_id: cls.department_id || '{{ $department?->id }}',
            academic_year: cls.academic_year || '',
            homeroom_teacher_id: cls.homeroom_teacher_id || '',
            description: cls.description || ''
        };
        this.showEditClassModal = true;
    },

    deleteModal: {
        open: false,
        title: '',
        itemName: '',
        itemDetails: '',
        actionUrl: '',
        countdown: 5,
        timer: null,
        startTimer() {
            this.countdown = 5;
            if (this.timer) clearInterval(this.timer);
            this.timer = setInterval(() => {
                if (this.countdown > 0) {
                    this.countdown--;
                } else {
                    clearInterval(this.timer);
                    this.timer = null;
                }
            }, 1000);
        },
        close() {
            this.open = false;
            if (this.timer) clearInterval(this.timer);
            this.timer = null;
        }
    },

    confirmDelete(url, title, name, details) {
        this.deleteModal.actionUrl = url;
        this.deleteModal.title = title;
        this.deleteModal.itemName = name;
        this.deleteModal.itemDetails = details;
        this.deleteModal.open = true;
        this.deleteModal.startTimer();
    }
}">

    <!-- Page Header (Level 2 Hierarki) -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            @if(!empty($isSuperuser) && !empty($selectedSchoolId))
                <x-breadcrumb :items="[
                    ['label' => \App\Support\BreadcrumbGroup::for('partnership')],
                    ['label' => 'Sekolah Mitra', 'url' => route('master.schools.index')],
                    ['label' => 'Hub Sekolah', 'url' => route('master.schools.show', ['school' => $selectedSchoolId, 'tab' => 'classes'])],
                    ['label' => 'Jurusan', 'url' => route('classes.index', array_filter(['school_id' => $selectedSchoolId]))],
                    ['label' => $department?->code ?? 'Kelas'],
                ]" />
            @elseif($department)
                <x-breadcrumb :items="[
                    ['label' => \App\Support\BreadcrumbGroup::for('classes')],
                    ['label' => 'Jurusan', 'url' => route('classes.index')],
                    ['label' => $department->code],
                ]" />
            @else
                <x-breadcrumb :items="[
                    ['label' => \App\Support\BreadcrumbGroup::for('classes')],
                    ['label' => 'Kelas Saya'],
                ]" />
            @endif
            <div class="flex items-center gap-2.5">
                <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
                    @if($department)
                        {{ $department->name }} <span class="text-slate-400 font-semibold">({{ $department->code }})</span>
                    @else
                        Kelas Saya
                    @endif
                </h1>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                {{ !empty($isGuru)
                    ? 'Pilih kelas bimbingan Anda untuk mengatur pembagian kelompok dan ketua kelompok praktikum'
                    : 'Pilih kelas untuk masuk ke ruang kelas kerja (kelola guru pembimbing, tambah siswa langsung, dan kelompok praktikum)' }}
            </p>
        </div>

        <!-- Action Toolbar -->
        <div class="flex items-center gap-2.5 shrink-0 flex-wrap">
            @if(!empty($isSuperuser) && !empty($selectedSchoolId))
                <a
                    href="{{ route('master.schools.show', ['school' => $selectedSchoolId, 'tab' => 'classes']) }}"
                    class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs flex items-center gap-2 transition-colors border border-slate-200/80 shadow-2xs"
                >
                    <i data-lucide="chevron-left" class="w-4 h-4 text-slate-500"></i>
                    <span>Kembali ke Hub Sekolah</span>
                </a>
            @elseif($department)
                <a
                    href="{{ route('classes.index') }}"
                    class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs flex items-center gap-2 transition-colors border border-slate-200/80 shadow-2xs"
                >
                    <i data-lucide="chevron-left" class="w-4 h-4 text-slate-500"></i>
                    <span>Kembali ke Katalog Jurusan</span>
                </a>
            @endif

            @if(!empty($isSuperuser) && $department)
                <button
                    type="button"
                    @click="confirmDelete('{{ route('classes.departments.destroy', $department->id) }}', 'Hapus Program Keahlian / Jurusan', '{{ addslashes($department->name) }} ({{ $department->code }})', 'Seluruh {{ $classrooms->total() }} kelas di bawah jurusan ini akan otomatis terhapus. Data guru dan siswa tidak akan dihapus, hanya dilepaskan status kelas dan jurusannya.')"
                    class="px-3.5 py-2 rounded-xl bg-white hover:bg-rose-50 text-rose-600 font-semibold text-xs flex items-center gap-1.5 transition-colors border border-rose-200/80 shadow-2xs cursor-pointer"
                    title="Hapus Jurusan {{ $department->code }}"
                >
                    <i data-lucide="trash-2" class="w-4 h-4 text-rose-500"></i>
                    <span>Hapus Jurusan {{ $department->code }}</span>
                </button>
            @endif

            @if(($canManageMasterClass ?? true) && $department)
                <button
                    type="button"
                    @click="showClassModal = true"
                    class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs flex items-center gap-2 transition-colors shadow-2xs cursor-pointer"
                >
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    <span>Tambah Kelas di {{ $department->code }}</span>
                </button>
            @endif
        </div>
    </div>

    <!-- Active Academic Year Banner & Filter -->
    <div class="p-3.5 rounded-xl bg-white border border-slate-200/80 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-800 flex items-center justify-center font-bold text-xs">
                <i data-lucide="calendar" class="w-4 h-4 text-emerald-700"></i>
            </div>
            <div>
                <div class="text-[11px] text-slate-500">Tahun Ajaran Aktif Sekolah</div>
                <div class="text-xs font-bold text-slate-800 font-tabular">
                    {{ $setting->academic_year ?? '2026/2027' }} • Semester {{ $setting->semester ?? 'Ganjil' }}
                </div>
            </div>
        </div>

        @if($availableYears->isNotEmpty())
            <div class="flex items-center gap-1.5 flex-wrap">
                <span class="text-[11px] text-slate-400 font-medium mr-1">Filter Angkatan:</span>
                <a
                    href="{{ route('classes.index', array_filter(['department_id' => $department?->id, 'school_id' => $selectedSchoolId, 'view' => $viewMode])) }}"
                    class="px-2.5 py-1 rounded-lg text-xs font-semibold transition-colors {{ empty($academicYearFilter) ? 'bg-[#0c3c26] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    Semua
                </a>
                @foreach($availableYears as $yr)
                    <a
                        href="{{ route('classes.index', array_filter(['department_id' => $department?->id, 'school_id' => $selectedSchoolId, 'academic_year' => $yr, 'view' => $viewMode])) }}"
                        class="px-2.5 py-1 rounded-lg text-xs font-semibold font-tabular transition-colors {{ $academicYearFilter === $yr ? 'bg-[#0c3c26] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                    >
                        {{ $yr }}
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    <!-- Toolbar & Mode Switcher -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-xl bg-white border border-slate-200/80 shadow-2xs">
        <div class="flex items-center gap-2">
            <span class="text-xs font-semibold text-slate-700">
                {{ $department ? 'Rombongan Belajar Jurusan ' . $department->code : 'Daftar Kelas Bimbingan' }}
            </span>
            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-600 font-tabular">
                {{ $classrooms->total() }} Kelas
            </span>
        </div>

        <div class="flex items-center gap-2">
            <!-- View Mode Switcher -->
            <div class="inline-flex p-0.5 rounded-lg bg-slate-100 border border-slate-200/80">
                <a
                    href="{{ request()->fullUrlWithQuery(['view' => 'card', 'per_page' => 12, 'page' => 1]) }}"
                    class="flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-medium transition-colors {{ $viewMode === 'card' ? 'bg-white text-slate-900 shadow-2xs font-semibold' : 'text-slate-600 hover:text-slate-900' }}"
                    title="Tampilan Card (12 per halaman)"
                >
                    <i data-lucide="layout-grid" class="w-3.5 h-3.5"></i>
                    <span>Card</span>
                </a>
                <a
                    href="{{ request()->fullUrlWithQuery(['view' => 'table', 'per_page' => 10, 'page' => 1]) }}"
                    class="flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-medium transition-colors {{ $viewMode === 'table' ? 'bg-white text-slate-900 shadow-2xs font-semibold' : 'text-slate-600 hover:text-slate-900' }}"
                    title="Tampilan Tabel (10 per halaman)"
                >
                    <i data-lucide="table" class="w-3.5 h-3.5"></i>
                    <span>Tabel</span>
                </a>
            </div>
        </div>
    </div>

    <x-validation-errors />

    @if($viewMode === 'card')
        <!-- Classroom Cards Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @forelse($classrooms as $cls)
                <div class="rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:shadow-md transition-all flex flex-col justify-between overflow-hidden group">
                    <div class="p-5 space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-bold text-slate-900 group-hover:text-[#0c3c26] transition-colors">
                                    {{ $cls->name }}
                                </h2>
                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600 font-tabular mt-1">
                                    {{ $cls->academic_year ?: 'Aktif' }}
                                </span>
                            </div>
                            @if($canManageMasterClass ?? true)
                                <div class="flex items-center gap-1 shrink-0">
                                    <button
                                        type="button"
                                        @click="openEditClass({{ json_encode($cls) }})"
                                        class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                                        title="Edit Kelas"
                                    >
                                        <i data-lucide="edit-3" class="w-4 h-4"></i>
                                    </button>
                                    @if(!empty($isSuperuser))
                                        <button
                                            type="button"
                                            @click="confirmDelete('{{ route('classes.destroy', $cls->id) }}', 'Hapus Kelas', '{{ $cls->name }} ({{ $cls->academic_year }})', 'Menghapus kelas ini akan melepaskan status kelas seluruh siswa dan jadwal praktikum terkait. Data akun siswa dan guru TIDAK akan terhapus, hanya dilepas dari kelas ini.')"
                                            class="p-1.5 rounded-lg text-rose-500 hover:text-rose-700 hover:bg-rose-50 transition-colors cursor-pointer"
                                            title="Hapus Kelas"
                                        >
                                            <i data-lucide="trash-2" class="w-4 h-4"></i>
                                        </button>
                                    @endif
                                </div>
                            @endif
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

                    <!-- Footer Card Action: Masuk ke Ruang Kerja Kelas (Level 3) -->
                    <div class="p-3.5 bg-slate-50/70 border-t border-slate-100 flex items-center justify-between">
                        <span class="text-[11px] text-slate-400 font-medium">Workspace Kelas</span>
                        <a
                            href="{{ route('classes.show', $cls->id) }}"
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
                        <h3 class="font-bold text-slate-800 text-sm">
                            {{ $department ? 'Belum ada kelas di jurusan ' . $department->code : 'Belum ada kelas bimbingan' }}
                        </h3>
                        <p class="text-xs text-slate-500 max-w-sm mx-auto">
                            {{ !empty($isGuru)
                                ? 'Admin sekolah belum menugaskan kelas bimbingan kepada Anda.'
                                : 'Buat kelas baru (contoh: X ' . ($department?->code ?? 'ATPH') . ' 1) untuk mulai mengelola siswa dan kelompok kerja praktikum.' }}
                        </p>
                    </div>
                    @if(($canManageMasterClass ?? true) && $department)
                        <button
                            type="button"
                            @click="showClassModal = true"
                            class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs inline-flex items-center gap-1.5 transition-colors shadow-2xs"
                        >
                            <i data-lucide="plus" class="w-4 h-4"></i>
                            <span>Tambah Kelas di {{ $department->code }}</span>
                        </button>
                    @endif
                </div>
            @endforelse
        </div>

        @if($classrooms->hasPages())
            <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden mt-4">
                <x-table-pagination :paginator="$classrooms" :options="[12, 24, 48]" />
            </div>
        @endif
    @else
        <!-- Classroom Table View -->
        <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-200/80 bg-slate-50/80 text-slate-500 font-semibold uppercase tracking-wider text-[11px]">
                            <th class="py-3 px-4 w-12 text-center">No</th>
                            <th class="py-3 px-4">Nama Kelas</th>
                            <th class="py-3 px-4">Tahun Ajaran</th>
                            <th class="py-3 px-4">Guru Pembimbing</th>
                            <th class="py-3 px-4 text-center">Siswa Terdaftar</th>
                            <th class="py-3 px-4 text-center">Kelompok Praktikum</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($classrooms as $idx => $cls)
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="py-3 px-4 text-center text-slate-400 font-tabular">
                                    {{ $classrooms->firstItem() + $idx }}
                                </td>
                                <td class="py-3 px-4">
                                    <div class="font-semibold text-slate-900">{{ $cls->name }}</div>
                                    @if($cls->description)
                                        <div class="text-[11px] text-slate-400 truncate max-w-xs">{{ $cls->description }}</div>
                                    @endif
                                </td>
                                <td class="py-3 px-4">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700 font-tabular">
                                        {{ $cls->academic_year ?: 'Aktif' }}
                                    </span>
                                </td>
                                <td class="py-3 px-4">
                                    @if($cls->homeroomTeacher)
                                        <div class="flex items-center gap-1.5">
                                            <i data-lucide="graduation-cap" class="w-3.5 h-3.5 text-indigo-500"></i>
                                            <span class="font-medium text-slate-800">{{ $cls->homeroomTeacher->name }}</span>
                                        </div>
                                    @else
                                        <span class="text-slate-400 italic text-[11px]">Belum Ditentukan</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-center font-tabular font-bold text-slate-800">
                                    {{ $cls->profiles_count }} Siswa
                                </td>
                                <td class="py-3 px-4 text-center font-tabular font-bold text-slate-800">
                                    {{ $cls->groups->count() }} Kelompok
                                </td>
                                <td class="py-3 px-4 text-right">
                                    <div class="flex items-center justify-end gap-1.5">
                                        @if($canManageMasterClass ?? true)
                                            <button
                                                type="button"
                                                @click="openEditClass({{ json_encode($cls) }})"
                                                class="p-1.5 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition-colors cursor-pointer"
                                                title="Edit Kelas"
                                            >
                                                <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                            </button>
                                            @if(!empty($isSuperuser))
                                                <button
                                                    type="button"
                                                    @click="confirmDelete('{{ route('classes.destroy', $cls->id) }}', 'Hapus Kelas', '{{ $cls->name }} ({{ $cls->academic_year }})', 'Menghapus kelas ini akan melepaskan status kelas seluruh siswa dan jadwal praktikum terkait. Data akun siswa dan guru TIDAK akan terhapus, hanya dilepas dari kelas ini.')"
                                                    class="p-1.5 rounded-lg text-rose-500 hover:text-rose-700 hover:bg-rose-50 transition-colors cursor-pointer"
                                                    title="Hapus Kelas"
                                                >
                                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                                </button>
                                            @endif
                                        @endif
                                        <a
                                            href="{{ route('classes.show', $cls->id) }}"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white font-medium text-xs transition-colors"
                                        >
                                            <span>Masuk Kelas</span>
                                            <i data-lucide="arrow-right" class="w-3 h-3"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-12 text-center text-slate-400">
                                    <i data-lucide="school" class="w-8 h-8 mx-auto text-slate-300 mb-2"></i>
                                    <p class="font-medium text-slate-600">
                                        {{ $department ? 'Belum ada kelas di jurusan ' . $department->code : 'Belum ada kelas bimbingan' }}
                                    </p>
                                    <p class="text-[11px] text-slate-400 mt-0.5">
                                        {{ !empty($isGuru) ? 'Admin sekolah belum menugaskan kelas bimbingan kepada Anda.' : 'Buat kelas baru untuk mulai mengelola siswa dan kelompok kerja praktikum.' }}
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <x-table-pagination :paginator="$classrooms" />
        </div>
    @endif

    @if(($canManageMasterClass ?? true) && $department)
    <!-- Modal: Tambah Kelas Baru (Terkunci ke Jurusan ini) -->
    <div
        x-show="showClassModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Tambah Kelas Baru</h3>
                    <p class="text-xs text-slate-500">Program Keahlian: [{{ $department->code }}] {{ $department->name }}</p>
                </div>
                <button type="button" @click="showClassModal = false" class="text-slate-400 hover:text-slate-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('classes.store') }}" class="space-y-3.5">
                @csrf
                <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
                <input type="hidden" name="department_id" value="{{ $department->id }}">

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Kelas *</label>
                    <input type="text" name="name" required placeholder="Contoh: X {{ $department->code }} 1" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Tahun Ajaran *</label>
                    <input type="text" name="academic_year" value="{{ $setting->academic_year ?? '2026/2027' }}" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none font-tabular">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Guru Pembimbing (Opsional)</label>
                    <select name="homeroom_teacher_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                        <option value="">-- Tetapkan Nanti di Ruang Kelas --</option>
                        @foreach ($teachers as $teacher)
                            @php($guidedCount = $teacher->relationLoaded('homeroomClassrooms') ? $teacher->homeroomClassrooms->count() : 0)
                            <option value="{{ $teacher->id }}">
                                {{ $teacher->name }}@if ($guidedCount > 0) (Membimbing {{ $guidedCount }} kelas) @endif
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan / Deskripsi Kelas</label>
                    <textarea name="description" rows="2" placeholder="Keterangan singkat kelas..." class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none resize-none"></textarea>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="showClassModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs">Simpan Kelas</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Edit Kelas -->
    <div
        x-show="showEditClassModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between">
                <h3 class="font-bold text-slate-900 text-base">Edit Kelas</h3>
                <button type="button" @click="showEditClassModal = false" class="text-slate-400 hover:text-slate-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form :action="'{{ url('/classes') }}/' + editClassData.id" method="POST" class="space-y-3.5">
                @csrf
                @method('PUT')
                <input type="hidden" name="department_id" :value="editClassData.department_id">

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Kelas *</label>
                    <input type="text" name="name" x-model="editClassData.name" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Tahun Ajaran *</label>
                    <input type="text" name="academic_year" x-model="editClassData.academic_year" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none font-tabular">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Guru Pembimbing</label>
                    <select name="homeroom_teacher_id" x-model="editClassData.homeroom_teacher_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                        <option value="">-- Belum Ditentukan --</option>
                        @foreach ($teachers as $teacher)
                            @php($guidedCount = $teacher->relationLoaded('homeroomClassrooms') ? $teacher->homeroomClassrooms->count() : 0)
                            <option value="{{ $teacher->id }}">
                                {{ $teacher->name }}@if ($guidedCount > 0) — Membimbing {{ $guidedCount }} kelas @endif
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan / Deskripsi Kelas</label>
                    <textarea name="description" x-model="editClassData.description" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none resize-none"></textarea>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="showEditClassModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs">Perbarui Kelas</button>
                </div>
            </form>
        </div>
    </div>
    @endif

    <!-- Modal Konfirmasi Hapus dengan Countdown 5 Detik -->
    <x-delete-confirm-modal />
</div>
@endsection
