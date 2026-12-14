@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="{
    showDepartmentModal: false,
    showEditDepartmentModal: false,
    editDepartmentData: { id: null, code: '', name: '', description: '', is_active: true },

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
            if (this.timer) {
                clearInterval(this.timer);
                this.timer = null;
            }
        }
    },

    confirmDelete(url, title, itemName, itemDetails) {
        this.deleteModal.actionUrl = url;
        this.deleteModal.title = title || 'Konfirmasi Penghapusan Kritis';
        this.deleteModal.itemName = itemName;
        this.deleteModal.itemDetails = itemDetails;
        this.deleteModal.open = true;
        this.deleteModal.startTimer();
    },

    openEditDepartment(dept) {
        this.editDepartmentData = {
            id: dept.id,
            code: dept.code,
            name: dept.name,
            description: dept.description || '',
            is_active: Boolean(dept.is_active)
        };
        this.showEditDepartmentModal = true;
    }
}">

    <!-- Page Header (Unboxed, Bitanic Standard) -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            @if(!empty($isSuperuser) && !empty($selectedSchoolId))
                <x-breadcrumb :items="[
                    ['label' => \App\Support\BreadcrumbGroup::for('partnership')],
                    ['label' => 'Sekolah Mitra', 'url' => route('master.schools.index')],
                    ['label' => $schoolName ?: 'Sekolah Mitra', 'url' => route('master.schools.show', $selectedSchoolId)],
                    ['label' => 'Jurusan'],
                ]" />
            @else
                <x-breadcrumb :items="[
                    ['label' => \App\Support\BreadcrumbGroup::for('classes')],
                    ['label' => 'Jurusan'],
                ]" />
            @endif

            <div class="flex items-center gap-2">
                <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
                    {{ !empty($isGuru) ? 'Kelas Saya' : 'Manajemen Kelas' }}
                </h1>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                {{ !empty($isGuru)
                    ? 'Daftar program keahlian dan kelas bimbingan yang ditugaskan kepada Anda untuk pembagian kelompok praktikum'
                    : 'Pilih program keahlian vokasi untuk mengelola rombongan belajar, alokasi siswa, dan guru pembimbing' }}
            </p>
        </div>

        <!-- Action Toolbar -->
        <div class="flex items-center gap-2.5 shrink-0 flex-wrap">
            @if(!empty($isSuperuser) && !empty($selectedSchoolId))
                <!-- Tombol Kembali ke Workspace Hub Sekolah (Khusus Superuser) -->
                <a
                    href="{{ route('master.schools.show', $selectedSchoolId) }}"
                    class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs flex items-center gap-1.5 transition-colors border border-slate-200/80 shadow-2xs"
                    title="Kembali ke Workspace Hub {{ $schoolName }}"
                >
                    <i data-lucide="arrow-left" class="w-4 h-4 text-slate-500"></i>
                    <span>Kembali ke Hub</span>
                </a>
            @endif


            @if(!empty($isSuperuser) && $schools->isNotEmpty())
                <form method="GET" action="{{ route('classes.index') }}" class="flex items-center gap-2">
                    <label for="school_id" class="text-xs text-slate-500 font-medium">Sekolah:</label>
                    <select id="school_id" name="school_id" onchange="this.form.requestSubmit()" class="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] shadow-2xs">
                        @foreach($schools as $school)
                            <option value="{{ $school->id }}" {{ (string) $selectedSchoolId === (string) $school->id ? 'selected' : '' }}>{{ $school->name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif

            @if($canManageMasterClass ?? true)
                <button
                    type="button"
                    @click="showDepartmentModal = true"
                    class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs flex items-center gap-2 transition-colors shadow-2xs cursor-pointer"
                >
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    <span>Tambah Program Keahlian</span>
                </button>
            @endif
        </div>
    </div>

    <x-validation-errors />

    <!-- Toolbar & Mode Switcher -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-xl bg-white border border-slate-200/80 shadow-2xs">
        <div class="flex items-center gap-2">
            <span class="text-xs font-semibold text-slate-700">Daftar Jurusan / Program Keahlian</span>
            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-600 font-tabular">
                {{ $departments->total() }} Data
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

    @if($viewMode === 'card')
        <!-- Department Cards Grid (Level 1 Hierarki) -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
            @forelse($departments as $dept)
                <div class="rounded-2xl bg-white border border-slate-200/80 shadow-2xs hover:shadow-md transition-all flex flex-col justify-between overflow-hidden group">
                    <div class="p-5 space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="space-y-1">
                                <h2 class="text-base font-bold text-slate-900 group-hover:text-[#0c3c26] transition-colors leading-snug">
                                    {{ $dept->name }} <span class="text-slate-400 font-semibold">({{ $dept->code }})</span>
                                </h2>
                            </div>
                            @if($canManageMasterClass ?? true)
                                <div class="flex items-center gap-1 shrink-0">
                                    <button
                                        type="button"
                                        @click="openEditDepartment({{ json_encode($dept) }})"
                                        class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                                        title="Edit Jurusan"
                                    >
                                        <i data-lucide="edit-3" class="w-4 h-4"></i>
                                    </button>
                                    @if(!empty($isSuperuser))
                                        <button
                                            type="button"
                                            @click="confirmDelete('{{ route('classes.departments.destroy', $dept->id) }}', 'Hapus Program Keahlian / Jurusan', '{{ addslashes($dept->name) }} ({{ $dept->code }})', 'Seluruh {{ $dept->classrooms_count }} kelas di bawah jurusan ini akan otomatis terhapus. Data guru dan siswa tidak akan dihapus, hanya dilepaskan status kelas dan jurusannya.')"
                                            class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                            title="Hapus Jurusan (Khusus Superuser)"
                                        >
                                            <i data-lucide="trash-2" class="w-4 h-4"></i>
                                        </button>
                                    @endif
                                </div>
                            @endif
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

                    <!-- Footer Card Action: Masuk ke Daftar Kelas Jurusan Ini -->
                    <div class="p-3.5 bg-slate-50/70 border-t border-slate-100 flex items-center justify-between">
                        <span class="text-[11px] text-slate-400 font-medium">Klik untuk kelola kelas</span>
                        <a
                            href="{{ route('classes.index', array_filter(['department_id' => $dept->id, 'school_id' => $selectedSchoolId, 'view' => $viewMode])) }}"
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
                        <h3 class="font-bold text-slate-800 text-sm">
                            {{ !empty($isGuru) ? 'Belum ada kelas bimbingan' : 'Belum ada Program Keahlian / Jurusan' }}
                        </h3>
                        <p class="text-xs text-slate-500 max-w-sm mx-auto">
                            {{ !empty($isGuru)
                                ? 'Admin sekolah belum menugaskan kelas bimbingan kepada Anda.'
                                : 'Mulai dengan menambahkan program keahlian pertama sekolah Anda untuk membuka rombongan belajar.' }}
                        </p>
                    </div>
                    @if($canManageMasterClass ?? true)
                        <button
                            type="button"
                            @click="showDepartmentModal = true"
                            class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs inline-flex items-center gap-1.5 transition-colors shadow-2xs"
                        >
                            <i data-lucide="plus" class="w-4 h-4"></i>
                            <span>Tambah Program Keahlian</span>
                        </button>
                    @endif
                </div>
            @endforelse
        </div>

        @if($departments->hasPages())
            <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
                <x-table-pagination :paginator="$departments" :options="[12, 24, 48]" />
            </div>
        @endif
    @else
        <!-- Department Table View -->
        <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-200/80 bg-slate-50/80 text-slate-500 font-semibold uppercase tracking-wider text-[11px]">
                            <th class="py-3 px-4 w-12 text-center">No</th>
                            <th class="py-3 px-4">Program Keahlian / Jurusan</th>
                            <th class="py-3 px-4">Deskripsi / Ruang Lingkup</th>
                            <th class="py-3 px-4 text-center">Total Kelas</th>
                            <th class="py-3 px-4 text-center">Total Siswa</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($departments as $idx => $dept)
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="py-3 px-4 text-center text-slate-400 font-tabular">
                                    {{ $departments->firstItem() + $idx }}
                                </td>
                                <td class="py-3 px-4 font-semibold text-slate-900">
                                    {{ $dept->name }} <span class="text-slate-400 font-semibold">({{ $dept->code }})</span>
                                </td>
                                <td class="py-3 px-4 text-slate-500 max-w-xs truncate">
                                    {{ $dept->description ?: '—' }}
                                </td>
                                <td class="py-3 px-4 text-center font-tabular font-bold text-slate-800">
                                    {{ $dept->classrooms_count }}
                                </td>
                                <td class="py-3 px-4 text-center font-tabular font-bold text-slate-800">
                                    {{ $dept->students_count ?? 0 }}
                                </td>
                                <td class="py-3 px-4 text-right">
                                    <div class="flex items-center justify-end gap-1.5">
                                        @if($canManageMasterClass ?? true)
                                            <button
                                                type="button"
                                                @click="openEditDepartment({{ json_encode($dept) }})"
                                                class="p-1.5 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition-colors cursor-pointer"
                                                title="Edit Jurusan"
                                            >
                                                <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                            </button>
                                            @if(!empty($isSuperuser))
                                                <button
                                                    type="button"
                                                    @click="confirmDelete('{{ route('classes.departments.destroy', $dept->id) }}', 'Hapus Program Keahlian / Jurusan', '{{ addslashes($dept->name) }} ({{ $dept->code }})', 'Seluruh {{ $dept->classrooms_count }} kelas di bawah jurusan ini akan otomatis terhapus. Data guru dan siswa tidak akan dihapus, hanya dilepaskan status kelas dan jurusannya.')"
                                                    class="p-1.5 rounded-lg text-slate-500 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                                    title="Hapus Jurusan (Khusus Superuser)"
                                                >
                                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                                </button>
                                            @endif
                                        @endif
                                        <a
                                            href="{{ route('classes.index', array_filter(['department_id' => $dept->id, 'school_id' => $selectedSchoolId, 'view' => $viewMode])) }}"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white font-medium text-xs transition-colors"
                                        >
                                            <span>{{ !empty($isGuru) ? 'Lihat Kelas' : 'Kelola Kelas' }}</span>
                                            <i data-lucide="arrow-right" class="w-3 h-3"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-12 text-center text-slate-400">
                                    <i data-lucide="book-open" class="w-8 h-8 mx-auto text-slate-300 mb-2"></i>
                                    <p class="font-medium text-slate-600">Belum ada Program Keahlian / Jurusan</p>
                                    <p class="text-[11px] text-slate-400 mt-0.5">Mulai dengan menambahkan program keahlian pertama sekolah Anda.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <x-table-pagination :paginator="$departments" />
        </div>
    @endif

    @if(isset($unassignedClassrooms) && $unassignedClassrooms->isNotEmpty())
        <div class="bg-white border border-slate-200/90 rounded-2xl p-5 shadow-xs">
            <div class="flex items-center justify-between mb-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-800">Kelas Terdaftar</h2>
                    <p class="text-xs text-slate-500">Daftar rombongan belajar aktif pada sekolah ini.</p>
                </div>
                <span class="text-xs px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 font-semibold font-tabular">
                    {{ $unassignedClassrooms->count() }} Kelas
                </span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach($unassignedClassrooms as $cls)
                    <a href="{{ route('classes.show', $cls->id) }}" class="flex items-center justify-between p-3 rounded-xl border border-slate-200/80 hover:border-emerald-300 hover:bg-emerald-50/30 transition-colors group">
                        <div class="flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center font-bold text-xs">
                                {{ substr($cls->name, 0, 2) }}
                            </div>
                            <div>
                                <span class="text-xs font-bold text-slate-800 group-hover:text-emerald-700 transition-colors">{{ $cls->name }}</span>
                                <p class="text-[11px] text-slate-400">T.A. {{ $cls->academic_year ?? '2026/2027' }}</p>
                            </div>
                        </div>
                        <i data-lucide="chevron-right" class="w-4 h-4 text-slate-400 group-hover:text-emerald-600 transition-colors"></i>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Modal: Tambah Program Keahlian / Jurusan -->
    <div
        x-show="showDepartmentModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between">
                <h3 class="font-bold text-slate-900 text-base">Tambah Program Keahlian</h3>
                <button type="button" @click="showDepartmentModal = false" class="text-slate-400 hover:text-slate-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('classes.departments.store') }}" class="space-y-3.5">
                @csrf
                <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kode Jurusan *</label>
                    <input type="text" name="code" required placeholder="Contoh: ATPH, ATP, APHP" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none uppercase font-mono">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Program Keahlian *</label>
                    <input type="text" name="name" required placeholder="Contoh: Agribisnis Tanaman Pangan & Hortikultura" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Deskripsi / Ruang Lingkup</label>
                    <textarea name="description" rows="3" placeholder="Keterangan singkat fokus kurikulum atau laboratorium..." class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none resize-none"></textarea>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="showDepartmentModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs">Simpan Jurusan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Edit Program Keahlian / Jurusan -->
    <div
        x-show="showEditDepartmentModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between">
                <h3 class="font-bold text-slate-900 text-base">Edit Program Keahlian</h3>
                <button type="button" @click="showEditDepartmentModal = false" class="text-slate-400 hover:text-slate-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form :action="'{{ url('/classes/departments') }}/' + editDepartmentData.id" method="POST" class="space-y-3.5">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kode Jurusan *</label>
                    <input type="text" name="code" x-model="editDepartmentData.code" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none uppercase font-mono">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Program Keahlian *</label>
                    <input type="text" name="name" x-model="editDepartmentData.name" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Deskripsi / Ruang Lingkup</label>
                    <textarea name="description" x-model="editDepartmentData.description" rows="3" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none resize-none"></textarea>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="showEditDepartmentModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs">Perbarui Jurusan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Konfirmasi Hapus dengan Countdown 5 Detik -->
    <x-delete-confirm-modal />
</div>
@endsection
