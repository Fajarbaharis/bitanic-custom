@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="{
    currentTab: '{{ $activeTab ?? 'classes' }}',
    showClassModal: false,
    showEditClassModal: false,
    showDepartmentModal: false,
    showEditDepartmentModal: false,
    showGroupModal: false,
    showEditGroupModal: false,
    showAcademicModal: false,
    showAllocateModal: false,
    showImportModal: false,
    selectedClassId: null,
    selectedClassName: '',
    selectedClassGroups: [],
    allocateData: {
        student_id: '',
        student_group_id: '',
        assigned_kit_id: ''
    },
    editClassData: { id: null, name: '', department_id: '', department: '', academic_year: '', homeroom_teacher_id: '', description: '' },
    editDepartmentData: { id: null, code: '', name: '', description: '', is_active: true },
    editGroupData: { id: null, name: '', device_id: '', leader_id: '', notes: '' },
    importFile: null,
    importPreview: null,
    importResult: null,
    importLoading: false,
    importError: null,
    uploadProgress: false,

    openDepartmentModal() {
        this.showDepartmentModal = true;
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
    },

    openGroupModal(classId, className) {
        this.selectedClassId = classId;
        this.selectedClassName = className;
        this.showGroupModal = true;
    },

    openEditGroup(grp) {
        this.editGroupData = {
            id: grp.id,
            name: grp.name,
            device_id: grp.device_id || '',
            leader_id: grp.leader_id || '',
            notes: grp.notes || ''
        };
        this.showEditGroupModal = true;
    },

    openAllocateModal(classId, className, groups, preselectedStudentId = '') {
        this.selectedClassId = classId;
        this.selectedClassName = className;
        this.selectedClassGroups = groups || [];
        this.allocateData = {
            student_id: preselectedStudentId ? String(preselectedStudentId) : '',
            student_group_id: '',
            assigned_kit_id: ''
        };
        this.showAllocateModal = true;
    },

    openEditClass(cls) {
        this.editClassData = {
            id: cls.id,
            name: cls.name,
            department_id: cls.department_id || '',
            department: cls.department || '',
            academic_year: cls.academic_year || '',
            homeroom_teacher_id: cls.homeroom_teacher_id || '',
            description: cls.description || ''
        };
        this.showEditClassModal = true;
    },

    async handleFileSelect(e) {
        const file = e.target.files[0];
        if (!file) return;
        this.importFile = file;
        this.importError = null;
        this.importLoading = true;
        this.importPreview = null;

        const formData = new FormData();
        formData.append('file', file);
        formData.append('_token', '{{ csrf_token() }}');
        @if($selectedSchoolId)
        formData.append('school_id', '{{ $selectedSchoolId }}');
        @endif

        try {
            const res = await fetch('{{ route('users.import.preview') }}', {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: formData
            });
            const data = await res.json();
            if (!res.ok) {
                this.importError = data.message || Object.values(data.errors || {})[0]?.[0] || 'Gagal memproses berkas.';
            } else {
                this.importPreview = data;
            }
        } catch (err) {
            this.importError = 'Terjadi kesalahan jaringan saat mengunggah berkas.';
        } finally {
            this.importLoading = false;
        }
    },

    async submitImport() {
        if (!this.importPreview || !this.importPreview.rows) return;
        const validRows = this.importPreview.rows.filter(r => r.is_valid);
        if (validRows.length === 0) return;

        this.uploadProgress = true;
        try {
            const res = await fetch('{{ route('users.import.execute') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    rows: validRows,
                    @if($selectedSchoolId)
                    school_id: '{{ $selectedSchoolId }}'
                    @endif
                })
            });
            const data = await res.json();
            if (res.ok) {
                this.uploadProgress = false;
                if (data.credentials_download_url) {
                    this.importResult = data;
                    this.importPreview = null;
                } else {
                    window.notifyAfterReload?.('success', data.message || `Berhasil mengimpor ${validRows.length} data pengguna.`);
                    window.location.reload();
                }
            } else {
                this.importError = data.message || 'Gagal melakukan eksekusi import.';
                this.uploadProgress = false;
            }
        } catch (err) {
            this.importError = 'Terjadi kesalahan saat memproses data.';
            this.uploadProgress = false;
        }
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
                    ['label' => 'Manajemen Kelas'],
                ]" />
            @else
                <x-breadcrumb :items="[
                    ['label' => \App\Support\BreadcrumbGroup::for('classes')],
                    ['label' => 'Manajemen Kelas'],
                ]" />
            @endif

            <div class="flex items-center gap-2">
                <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
                    Kelas &amp; Rombongan Belajar
                </h1>
                <span class="sr-only">Manajemen Kelas &amp; Alokasi Praktikum</span>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                Pengelolaan rombongan belajar, kelompok kerja laboratorium, alokasi siswa, dan konfigurasi tahun ajaran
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

            @if(!empty($selectedSchoolId) && !empty($schoolName))
                <span class="text-xs text-emerald-800 font-semibold bg-emerald-50 px-3 py-1.5 rounded-xl border border-emerald-200/80 shadow-2xs flex items-center gap-1.5">
                    <i data-lucide="building-2" class="w-3.5 h-3.5 text-emerald-600"></i>
                    <span>{{ $schoolName }}</span>
                </span>
            @endif

            @if(!empty($isSuperuser) && $schools->isNotEmpty())
                <form method="GET" action="{{ route('classes.index') }}" class="flex items-center gap-2">
                    @if(!empty($academicYearFilter))
                        <input type="hidden" name="academic_year" value="{{ $academicYearFilter }}">
                    @endif
                    <label for="school_id" class="text-xs text-slate-500 font-medium">Sekolah:</label>
                    <select id="school_id" name="school_id" onchange="this.form.requestSubmit()" class="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] shadow-2xs">
                        @foreach($schools as $school)
                            <option value="{{ $school->id }}" {{ (string) $selectedSchoolId === (string) $school->id ? 'selected' : '' }}>{{ $school->name }}</option>
                        @endforeach
                    </select>
                </form>
            @elseif(!empty($schoolName))
                <span class="text-xs text-slate-500 font-medium bg-white px-3 py-1.5 rounded-xl border border-slate-200/80 shadow-2xs">
                    {{ $schoolName }}
                </span>
            @endif

            <button
                type="button"
                @click="showAcademicModal = true"
                class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs flex items-center gap-2 transition-colors border border-slate-200/80 shadow-2xs"
            >
                <i data-lucide="calendar" class="w-4 h-4 text-slate-500"></i>
                <span>Tahun Ajaran</span>
            </button>
            <button
                type="button"
                @click="showImportModal = true"
                class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs flex items-center gap-2 transition-colors border border-slate-200/80 shadow-2xs"
            >
                <i data-lucide="upload" class="w-4 h-4 text-slate-500"></i>
                <span>Impor Akun</span>
            </button>
            <button
                type="button"
                @click="showClassModal = true"
                class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs flex items-center gap-2 transition-colors shadow-2xs"
            >
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Tambah Kelas</span>
            </button>
        </div>
    </div>

    <!-- Navigation Tabs: Kelas vs Program Keahlian / Jurusan -->
    <div class="flex items-center gap-2 border-b border-slate-200">
        <button
            type="button"
            @click="currentTab = 'classes'"
            :class="currentTab === 'classes' ? 'border-[#0c3c26] text-[#0c3c26] font-semibold' : 'border-transparent text-slate-500 hover:text-slate-700 font-medium'"
            class="px-4 py-2.5 text-xs sm:text-sm border-b-2 transition-colors flex items-center gap-2 cursor-pointer"
        >
            <i data-lucide="school" class="w-4 h-4"></i>
            <span>Rombongan Belajar (Kelas)</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-100 text-slate-600 font-tabular">{{ $classrooms->total() }}</span>
        </button>
        <button
            type="button"
            @click="currentTab = 'departments'"
            :class="currentTab === 'departments' ? 'border-[#0c3c26] text-[#0c3c26] font-semibold' : 'border-transparent text-slate-500 hover:text-slate-700 font-medium'"
            class="px-4 py-2.5 text-xs sm:text-sm border-b-2 transition-colors flex items-center gap-2 cursor-pointer"
        >
            <i data-lucide="book-open" class="w-4 h-4"></i>
            <span>Program Keahlian / Jurusan</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] bg-emerald-50 text-emerald-700 font-tabular">{{ $departments->count() }}</span>
        </button>
    </div>

    <!-- TAB 1: MANAJEMEN KELAS -->
    <div x-show="currentTab === 'classes'" class="space-y-6">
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
                    href="{{ route('classes.index', array_filter(['school_id' => $selectedSchoolId])) }}"
                    class="px-2.5 py-1 rounded-lg text-xs font-semibold transition-colors {{ empty($academicYearFilter) ? 'bg-[#0c3c26] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                >
                    Semua
                </a>
                @foreach($availableYears as $yr)
                    <a
                        href="{{ route('classes.index', array_filter(['school_id' => $selectedSchoolId, 'academic_year' => $yr])) }}"
                        class="px-2.5 py-1 rounded-lg text-xs font-semibold font-tabular transition-colors {{ $academicYearFilter === $yr ? 'bg-[#0c3c26] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}"
                    >
                        {{ $yr }}
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    <x-one-time-credential-banner />
    <x-validation-errors />

    @if(!empty($unassignedStudentsCount) && $unassignedStudentsCount > 0)
        <div class="p-3.5 rounded-xl bg-blue-50 border border-blue-200 text-xs text-blue-900 flex items-center justify-between gap-3 flex-wrap">
            <div class="flex items-center gap-2.5">
                <i data-lucide="info" class="w-4 h-4 text-blue-600 shrink-0"></i>
                <span>Terdapat <strong class="font-tabular font-bold">{{ $unassignedStudentsCount }}</strong> siswa di sekolah ini yang belum dialokasikan ke kelas mana pun.</span>
            </div>
            <span class="text-[11px] text-blue-700 font-medium">Gunakan tombol "Alokasi Siswa" pada kelas tujuan untuk memasukkan siswa ke dalam kelas.</span>
        </div>
    @endif

    <!-- Classroom & Groups Grid -->
    <turbo-frame id="classrooms_table" target="_top" class="block">
    <div class="space-y-4">
        @forelse ($classrooms as $classroom)
            @php
                $classroomStudents = $classroom->profiles;
                $unassignedInClass = $classroomStudents->whereNull('student_group_id');
            @endphp
            <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
                <!-- Class Header -->
                <div class="p-4 sm:p-5 border-b border-slate-100 bg-slate-50/40 flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div class="space-y-1.5">
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <span class="px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200/60 font-tabular">
                                {{ $classroom->academic_year }}
                            </span>
                            <h2 class="text-base font-bold text-slate-900">{{ $classroom->name }}</h2>
                            @if ($classroom->department)
                                <span class="text-xs text-slate-400">•</span>
                                <span class="text-xs text-slate-500">{{ $classroom->department }}</span>
                            @endif
                        </div>
                        <div class="text-xs text-slate-500 flex items-center gap-2.5 flex-wrap">
                            <span>Wali: <strong class="font-medium text-slate-700">{{ $classroom->homeroomTeacher->name ?? 'Belum Ditentukan' }}</strong></span>
                            <span class="text-slate-300">•</span>
                            <span><strong class="font-medium font-tabular text-slate-700">{{ $classroom->groups->count() }}</strong> Kelompok</span>
                            <span class="text-slate-300">•</span>
                            <span><strong class="font-medium font-tabular text-slate-700">{{ $classroom->profiles_count ?? $classroomStudents->count() }}</strong> Siswa Terdaftar</span>
                            @if ($unassignedInClass->isNotEmpty())
                                <span class="text-slate-300">•</span>
                                <span class="inline-flex items-center gap-1 text-amber-700 font-semibold bg-amber-50 px-2 py-0.5 rounded-md border border-amber-200/60 text-[11px]">
                                    <i data-lucide="alert-circle" class="w-3 h-3 text-amber-600"></i>
                                    <strong class="font-tabular">{{ $unassignedInClass->count() }}</strong> Siswa Belum Masuk Kelompok
                                </span>
                            @endif
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <button
                            type="button"
                            @click="openAllocateModal({{ $classroom->id }}, '{{ addslashes($classroom->name) }}', {{ json_encode($classroom->groups) }})"
                            class="px-3 py-1.5 rounded-lg border border-slate-200/80 bg-white hover:bg-slate-50 text-slate-700 text-xs font-medium flex items-center gap-1.5 transition-colors shadow-2xs"
                        >
                            <i data-lucide="user-check" class="w-3.5 h-3.5 text-slate-500"></i>
                            <span>Alokasi Siswa</span>
                        </button>
                        <button
                            type="button"
                            @click="openGroupModal({{ $classroom->id }}, '{{ addslashes($classroom->name) }}')"
                            class="px-3 py-1.5 rounded-lg border border-slate-200/80 bg-white hover:bg-slate-50 text-slate-700 text-xs font-medium flex items-center gap-1.5 transition-colors shadow-2xs"
                        >
                            <i data-lucide="plus" class="w-3.5 h-3.5 text-slate-500"></i>
                            <span>Tambah Kelompok</span>
                        </button>
                        <button
                            type="button"
                            @click="openEditClass({{ json_encode($classroom) }})"
                            class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition-colors"
                            title="Edit Kelas"
                        >
                            <i data-lucide="pencil" class="w-4 h-4"></i>
                        </button>
                        <button
                            type="button"
                            @click="$dispatch('open-confirm-modal', {
                                actionUrl: '{{ route('classes.destroy', $classroom->id) }}',
                                method: 'DELETE',
                                theme: 'danger',
                                title: 'Hapus Kelas',
                                message: 'Apakah Anda yakin ingin menghapus kelas {{ addslashes($classroom->name) }}? Semua kelompok kerja di dalam kelas ini akan ikut terhapus.',
                                confirmText: 'Hapus Kelas',
                                countdown: 5
                            })"
                            class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors"
                            title="Hapus Kelas"
                        >
                            <i data-lucide="trash-2" class="w-4 h-4"></i>
                        </button>
                    </div>
                </div>

                <!-- Groups List inside Class -->
                <div class="p-4 sm:p-5">
                    @if ($classroom->groups->isEmpty())
                        <div class="py-6 px-4 rounded-lg border border-dashed border-slate-200 text-center text-xs text-slate-500">
                            Belum ada kelompok kerja di kelas ini. Klik <span class="font-medium text-slate-700">Tambah Kelompok</span> untuk membuat kelompok praktikum.
                        </div>
                    @else
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                            @foreach ($classroom->groups as $group)
                                @php
                                    $groupMembers = $group->profiles;
                                @endphp
                                <div class="p-3.5 rounded-xl border border-slate-200/80 bg-slate-50/30 hover:bg-white hover:border-slate-300 transition-colors space-y-3 flex flex-col justify-between">
                                    <div class="space-y-2">
                                        <div class="flex items-start justify-between gap-2">
                                            <div>
                                                <div class="font-semibold text-sm text-slate-800">{{ $group->name }}</div>
                                                <div class="text-[11px] text-slate-500 font-tabular">{{ $groupMembers->count() }} Anggota</div>
                                            </div>
                                            <div class="flex items-center gap-1 shrink-0">
                                                <button
                                                    type="button"
                                                    @click="openEditGroup({{ json_encode($group) }})"
                                                    class="p-1 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors"
                                                    title="Edit Kelompok"
                                                >
                                                    <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="$dispatch('open-confirm-modal', {
                                                        actionUrl: '{{ route('groups.destroy', $group->id) }}',
                                                        method: 'DELETE',
                                                        theme: 'warning',
                                                        title: 'Hapus Kelompok Kerja',
                                                        message: 'Hapus kelompok {{ addslashes($group->name) }}? Anggota kelompok akan otomatis dilepaskan dan tetap berada di kelas ini.',
                                                        confirmText: 'Hapus Kelompok',
                                                        countdown: 0
                                                    })"
                                                    class="p-1 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors"
                                                    title="Hapus Kelompok"
                                                >
                                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                                </button>
                                            </div>
                                        </div>

                                        @if($group->leader)
                                            <div class="text-[11px] text-slate-600 flex items-center gap-1">
                                                <i data-lucide="crown" class="w-3 h-3 text-amber-500"></i>
                                                <span>Ketua: <strong class="font-medium text-slate-800">{{ $group->leader->name }}</strong></span>
                                            </div>
                                        @endif

                                        @if ($group->notes)
                                            <p class="text-[11px] text-slate-500 line-clamp-2 leading-relaxed bg-white/60 p-2 rounded-lg border border-slate-100">{{ $group->notes }}</p>
                                        @endif
                                    </div>

                                    <!-- Group Members List -->
                                    <div class="pt-2.5 border-t border-slate-200/60 space-y-1.5">
                                        <div class="text-[11px] font-semibold text-slate-700 flex items-center justify-between">
                                            <span>Daftar Anggota</span>
                                            <span class="font-tabular text-[10px] text-slate-400">{{ $groupMembers->count() }} Siswa</span>
                                        </div>

                                        @if ($groupMembers->isEmpty())
                                            <div class="py-2 text-center text-[11px] text-slate-400 italic bg-white/50 rounded-lg border border-slate-100">
                                                Belum ada siswa di kelompok ini.
                                            </div>
                                        @else
                                            <div class="space-y-1 max-h-36 overflow-y-auto pr-0.5">
                                                @foreach ($groupMembers as $memberProfile)
                                                    @if ($memberProfile->user)
                                                        <div class="flex items-center justify-between gap-1.5 py-1 px-1.5 rounded-lg bg-white border border-slate-100 hover:border-slate-200 text-xs">
                                                            <div class="flex items-center gap-1.5 min-w-0">
                                                                <div class="w-5 h-5 rounded-full bg-slate-100 text-slate-700 text-[10px] font-bold flex items-center justify-center shrink-0">
                                                                    {{ strtoupper(substr($memberProfile->user->name, 0, 1)) }}
                                                                </div>
                                                                <div class="truncate text-[11px] font-medium text-slate-800">
                                                                    {{ $memberProfile->user->name }}
                                                                </div>
                                                                @if ($group->leader_id === $memberProfile->user_id)
                                                                    <span class="px-1 py-0.2 rounded bg-amber-50 text-amber-700 text-[9px] font-semibold">Ketua</span>
                                                                @endif
                                                            </div>
                                                            <button
                                                                type="button"
                                                                @click="$dispatch('open-confirm-modal', {
                                                                    actionUrl: '{{ route('students.unassign-group', $memberProfile->user_id) }}',
                                                                    method: 'POST',
                                                                    theme: 'warning',
                                                                    title: 'Keluarkan Siswa dari Kelompok',
                                                                    message: 'Keluarkan {{ addslashes($memberProfile->user->name) }} dari kelompok {{ addslashes($group->name) }}? Siswa akan tetap berada di kelas ini.',
                                                                    confirmText: 'Keluarkan',
                                                                    countdown: 0
                                                                })"
                                                                class="text-slate-300 hover:text-rose-600 p-0.5 transition-colors cursor-pointer"
                                                                title="Keluarkan dari kelompok"
                                                            >
                                                                <i data-lucide="user-minus" class="w-3.5 h-3.5"></i>
                                                            </button>
                                                        </div>
                                                    @endif
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <!-- Siswa di Kelas Belum Memiliki Kelompok -->
                    @if ($unassignedInClass->isNotEmpty())
                        <div class="mt-4 pt-4 border-t border-slate-100 bg-amber-50/20 -mx-4 -mb-4 sm:-mx-5 sm:-mb-5 p-4 sm:p-5 rounded-b-xl">
                            <div class="flex items-center justify-between gap-2 mb-3">
                                <div class="flex items-center gap-2">
                                    <div class="w-6 h-6 rounded-md bg-amber-100 text-amber-800 flex items-center justify-center font-bold text-xs">
                                        <i data-lucide="user-x" class="w-3.5 h-3.5 text-amber-700"></i>
                                    </div>
                                    <div>
                                        <h4 class="text-xs font-bold text-slate-800">Siswa Belum Memiliki Kelompok ({{ $unassignedInClass->count() }})</h4>
                                        <p class="text-[11px] text-slate-500">Siswa di kelas {{ $classroom->name }} ini belum dialokasikan ke kelompok praktikum</p>
                                    </div>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-2.5">
                                @foreach ($unassignedInClass as $unassigned)
                                    @if ($unassigned->user)
                                        <div class="p-2.5 rounded-xl border border-amber-200/80 bg-white shadow-2xs flex items-center justify-between gap-2">
                                            <div class="min-w-0">
                                                <div class="text-xs font-semibold text-slate-800 truncate">{{ $unassigned->user->name }}</div>
                                                <div class="text-[10px] text-slate-400 font-mono truncate">{{ $unassigned->identifier_number ?: $unassigned->user->email }}</div>
                                            </div>
                                            <button
                                                type="button"
                                                @click="openAllocateModal({{ $classroom->id }}, '{{ addslashes($classroom->name) }}', {{ json_encode($classroom->groups) }}, {{ $unassigned->user_id }})"
                                                class="shrink-0 px-2.5 py-1 rounded-lg bg-[#0c3c26] hover:bg-[#082819] text-white text-[11px] font-semibold transition-colors shadow-2xs"
                                                title="Masukkan ke Kelompok"
                                            >
                                                + Kelompok
                                            </button>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @empty
            <div class="py-12 px-6 rounded-xl bg-white border border-slate-200/80 shadow-2xs text-center space-y-3">
                <div class="w-10 h-10 rounded-xl bg-slate-100 flex items-center justify-center mx-auto text-slate-500">
                    <i data-lucide="users" class="w-5 h-5"></i>
                </div>
                <div class="space-y-1">
                    <h3 class="font-semibold text-slate-800 text-sm">Belum ada kelas</h3>
                    <p class="text-xs text-slate-500 max-w-sm mx-auto">
                        Tambahkan kelas untuk mulai mengatur kelompok dan peserta praktikum.
                    </p>
                </div>
                <button
                    type="button"
                    @click="showClassModal = true"
                    class="px-3.5 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs inline-flex items-center gap-1.5 transition-colors shadow-2xs"
                >
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    <span>Tambah Kelas</span>
                </button>
            </div>
        @endforelse

        <x-table-pagination :paginator="$classrooms" class="rounded-xl border border-slate-200 mt-4" />
    </div>
    </turbo-frame>
    </div>
    <!-- END TAB 1 -->

    <!-- TAB 2: PROGRAM KEAHLIAN / JURUSAN -->
    <div x-show="currentTab === 'departments'" x-cloak class="space-y-6">
        <!-- Department Header & Actions -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 rounded-xl bg-white border border-slate-200/80 shadow-2xs">
            <div>
                <h3 class="text-sm sm:text-base font-bold text-slate-900">Master Program Keahlian / Jurusan</h3>
                <p class="text-xs text-slate-500 mt-0.5">Kelola data program keahlian vokasi sebagai rujukan baku kelas dan kompetensi</p>
            </div>
            <button
                type="button"
                @click="showDepartmentModal = true"
                class="px-3.5 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs flex items-center gap-2 transition-colors shadow-2xs self-start sm:self-auto cursor-pointer"
            >
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Tambah Program Keahlian</span>
            </button>
        </div>

        <!-- Department Table -->
        <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-200/80 bg-slate-50/80 text-slate-500 font-semibold uppercase tracking-wider text-[11px]">
                            <th class="py-3 px-4">Kode Jurusan</th>
                            <th class="py-3 px-4">Nama Program Keahlian</th>
                            <th class="py-3 px-4">Deskripsi</th>
                            <th class="py-3 px-4 text-center">Jumlah Kelas</th>
                            <th class="py-3 px-4 text-center">Status</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($departments as $dept)
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="py-3.5 px-4 font-mono font-bold text-slate-900">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200/60">
                                        {{ $dept->code }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 font-semibold text-slate-900">
                                    {{ $dept->name }}
                                </td>
                                <td class="py-3.5 px-4 text-slate-500 max-w-xs truncate">
                                    {{ $dept->description ?: '—' }}
                                </td>
                                <td class="py-3.5 px-4 text-center font-tabular font-medium text-slate-700">
                                    {{ $dept->classrooms()->count() }} Kelas
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    @if($dept->is_active)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200/60">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            Aktif
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                            Nonaktif
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <button
                                            type="button"
                                            @click="openEditDepartment({{ json_encode($dept) }})"
                                            class="p-1.5 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition-colors cursor-pointer"
                                            title="Edit Program Keahlian"
                                        >
                                            <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                        </button>
                                        @if($dept->classrooms()->count() === 0)
                                            <button
                                                type="button"
                                                @click="$dispatch('open-confirm-modal', {
                                                    actionUrl: '{{ route('classes.departments.destroy', $dept->id) }}',
                                                    method: 'DELETE',
                                                    theme: 'danger',
                                                    title: 'Hapus Program Keahlian',
                                                    message: 'Hapus program keahlian {{ addslashes($dept->name) }} ({{ $dept->code }})? Tindakan ini tidak dapat dibatalkan.',
                                                    confirmText: 'Hapus Jurusan',
                                                    countdown: 5
                                                })"
                                                class="p-1.5 rounded-lg text-rose-500 hover:text-rose-700 hover:bg-rose-50 transition-colors cursor-pointer"
                                                title="Hapus Program Keahlian"
                                            >
                                                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-8 text-center text-slate-400">
                                    Belum ada data program keahlian terdaftar.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <!-- END TAB 2 -->

    <!-- Modal: Tambah Kelas -->
    <div
        x-show="showClassModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between">
                <h3 class="font-bold text-slate-900 text-base">Tambah Kelas Baru</h3>
                <button type="button" @click="showClassModal = false" class="text-slate-400 hover:text-slate-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('classes.store') }}" class="space-y-3.5">
                @csrf
                <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Kelas *</label>
                    <input type="text" name="name" required placeholder="Contoh: XII ATPH 1" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Program Keahlian / Jurusan *</label>
                    <select name="department_id" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                        @foreach ($departments as $dept)
                            <option value="{{ $dept->id }}">{{ $dept->code }} - {{ $dept->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Tahun Ajaran *</label>
                    <input type="text" name="academic_year" value="{{ $setting->academic_year ?? '2026/2027' }}" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none font-tabular">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Guru Pembimbing</label>
                    <select name="homeroom_teacher_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                        <option value="">-- Pilih Guru --</option>
                        @foreach ($teachers as $teacher)
                            @php($guidedCount = $teacher->relationLoaded('homeroomClassrooms') ? $teacher->homeroomClassrooms->count() : 0)
                            <option value="{{ $teacher->id }}">
                                {{ $teacher->name }} ({{ $teacher->email }})@if ($guidedCount > 0) — Membimbing {{ $guidedCount }} kelas @endif
                            </option>
                        @endforeach
                    </select>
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
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Kelas *</label>
                    <input type="text" name="name" x-model="editClassData.name" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Program Keahlian / Jurusan *</label>
                    <select name="department_id" x-model="editClassData.department_id" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                        @foreach ($departments as $dept)
                            <option value="{{ $dept->id }}">{{ $dept->code }} - {{ $dept->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Tahun Ajaran *</label>
                    <input type="text" name="academic_year" x-model="editClassData.academic_year" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none font-tabular">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Guru Pembimbing</label>
                    <select name="homeroom_teacher_id" x-model="editClassData.homeroom_teacher_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                        <option value="">-- Pilih Guru --</option>
                        @foreach ($teachers as $teacher)
                            @php($guidedCount = $teacher->relationLoaded('homeroomClassrooms') ? $teacher->homeroomClassrooms->count() : 0)
                            <option value="{{ $teacher->id }}">
                                {{ $teacher->name }} ({{ $teacher->email }})@if ($guidedCount > 0) — Membimbing {{ $guidedCount }} kelas @endif
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="showEditClassModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs">Perbarui Kelas</button>
                </div>
            </form>
        </div>
    </div>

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

    <!-- Modal: Tambah Kelompok -->
    <div
        x-show="showGroupModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Tambah Kelompok Kerja</h3>
                    <p class="text-xs text-slate-500">Kelas: <span class="font-semibold text-slate-800" x-text="selectedClassName"></span></p>
                </div>
                <button type="button" @click="showGroupModal = false" class="text-slate-400 hover:text-slate-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form :action="'{{ url('/classes') }}/' + selectedClassId + '/groups'" method="POST" class="space-y-3.5">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Kelompok *</label>
                    <input type="text" name="name" required placeholder="Contoh: Kelompok 1 (Bedengan A)" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Ketua Kelompok (Siswa)</label>
                    <select name="leader_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                        <option value="">-- Pilih Ketua --</option>
                        @foreach ($students as $stu)
                            <option value="{{ $stu->id }}">{{ $stu->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan / Komoditas Praktikum</label>
                    <textarea name="notes" rows="2" placeholder="Contoh: Budidaya tomat hidroponik substrat" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none"></textarea>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="showGroupModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs">Simpan Kelompok</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Edit Kelompok -->
    <div
        x-show="showEditGroupModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Edit Kelompok Kerja</h3>
                    <p class="text-xs text-slate-500">Perbarui konfigurasi kelompok praktikum</p>
                </div>
                <button type="button" @click="showEditGroupModal = false" class="text-slate-400 hover:text-slate-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form :action="'{{ url('/groups') }}/' + editGroupData.id" method="POST" class="space-y-3.5">
                @csrf
                @method('PUT')
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Kelompok *</label>
                    <input type="text" name="name" x-model="editGroupData.name" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Ketua Kelompok (Siswa)</label>
                    <select name="leader_id" x-model="editGroupData.leader_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                        <option value="">-- Pilih Ketua --</option>
                        @foreach ($students as $stu)
                            <option value="{{ $stu->id }}">{{ $stu->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan / Komoditas Praktikum</label>
                    <textarea name="notes" x-model="editGroupData.notes" rows="2" placeholder="Contoh: Budidaya tomat hidroponik substrat" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none"></textarea>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="showEditGroupModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Alokasi Siswa ke Kelas & Kelompok -->
    <div
        x-show="showAllocateModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Alokasi Siswa</h3>
                    <p class="text-xs text-slate-500">Kelas Target: <span class="font-semibold text-slate-800" x-text="selectedClassName"></span></p>
                </div>
                <button type="button" @click="showAllocateModal = false" class="text-slate-400 hover:text-slate-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form :action="'{{ url('/students') }}/' + allocateData.student_id + '/allocation'" method="POST" class="space-y-3.5">
                @csrf
                <input type="hidden" name="classroom_id" :value="selectedClassId">

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Pilih Siswa *</label>
                    <select name="student_id" x-model="allocateData.student_id" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                        <option value="">-- Pilih Siswa --</option>
                        @foreach ($students as $stu)
                            <option value="{{ $stu->id }}">{{ $stu->name }} ({{ $stu->profile?->class_grade ?? 'Belum ada kelas' }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kelompok Praktikum</label>
                    <select name="student_group_id" x-model="allocateData.student_group_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                        <option value="">-- Tanpa Kelompok --</option>
                        <template x-for="grp in selectedClassGroups" :key="grp.id">
                            <option :value="grp.id" x-text="grp.name"></option>
                        </template>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Alokasi Unit Trainer Kit</label>
                    <select name="assigned_kit_id" x-model="allocateData.assigned_kit_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none font-mono">
                        <option value="">-- Gunakan Unit Default Kelompok --</option>
                        @foreach ($devices as $device)
                            <option value="{{ $device->code }}">{{ $device->code }} - {{ $device->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="showAllocateModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                    <button type="submit" :disabled="!allocateData.student_id" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] disabled:opacity-50 transition-colors shadow-2xs">Simpan Alokasi</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Konfigurasi Tahun Ajaran & Semester Sekolah -->
    <div
        x-show="showAcademicModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Konfigurasi Tahun Ajaran</h3>
                    <p class="text-xs text-slate-500">Atur kalender akademik dan semester aktif institusi</p>
                </div>
                <button type="button" @click="showAcademicModal = false" class="text-slate-400 hover:text-slate-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('classes.academic-year.update') }}" class="space-y-3.5">
                @csrf
                @if($isSuperuser)
                    <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
                @endif

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Tahun Ajaran Aktif *</label>
                    <input type="text" name="academic_year" value="{{ $setting->academic_year ?? '2026/2027' }}" required placeholder="Contoh: 2026/2027" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none font-tabular">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Semester Aktif *</label>
                    <select name="semester" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                        <option value="Ganjil" {{ ($setting->semester ?? 'Ganjil') === 'Ganjil' ? 'selected' : '' }}>Semester Ganjil</option>
                        <option value="Genap" {{ ($setting->semester ?? '') === 'Genap' ? 'selected' : '' }}>Semester Genap</option>
                    </select>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="showAcademicModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs">Simpan Konfigurasi</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Bulk Import CSV/XLSX -->
    <div
        x-show="showImportModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-3xl w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200 max-h-[90vh] flex flex-col">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Bulk Import Akun Pengguna</h3>
                    <p class="text-xs text-slate-500">Unggah berkas CSV atau XLSX dengan kolom: nama, email, role (siswa/guru), nisn/nip (opsional), kelas, kelompok, kit.</p>
                </div>
                <button type="button" @click="showImportModal = false" class="text-slate-400 hover:text-slate-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <div class="space-y-4 flex-1 overflow-y-auto pr-1">
                <!-- File Input -->
                <div class="p-4 rounded-xl border-2 border-dashed border-slate-200 hover:border-slate-400 bg-slate-50/40 text-center transition-colors">
                    <input type="file" accept=".csv, .xlsx" @change="handleFileSelect" class="block w-full text-xs text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200 cursor-pointer">
                    <p class="text-[11px] text-slate-400 mt-2">Maksimal 10MB (.csv atau .xlsx). Pratinjau validasi data akan langsung ditampilkan.</p>
                </div>

                <!-- Loading State -->
                <div x-show="importLoading" class="p-8 text-center space-y-2">
                    <div class="w-6 h-6 border-2 border-[#0c3c26] border-t-transparent rounded-full animate-spin mx-auto"></div>
                    <p class="text-xs text-slate-500">Menganalisis dan memvalidasi baris data...</p>
                </div>

                <!-- Error Alert -->
                <div x-show="importError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-800 flex items-center gap-2">
                    <i data-lucide="alert-triangle" class="w-4 h-4 text-rose-600 shrink-0"></i>
                    <span x-text="importError"></span>
                </div>

                <!-- Preview Table -->
                <div x-show="importPreview" class="space-y-3">
                    <div class="flex items-center justify-between text-xs flex-wrap gap-2">
                        <div class="flex items-center gap-2">
                            <span class="font-medium text-slate-700">Total: <span class="font-tabular font-semibold" x-text="importPreview?.total_rows"></span></span>
                            <span class="text-slate-300">|</span>
                            <span class="text-emerald-700 font-medium">Valid: <span class="font-tabular font-semibold" x-text="importPreview?.valid_count"></span></span>
                            <span class="text-slate-300">|</span>
                            <span class="text-rose-700 font-medium">Tidak Valid: <span class="font-tabular font-semibold" x-text="importPreview?.invalid_count"></span></span>
                        </div>
                        <div class="text-[11px] text-slate-500 flex items-center gap-1.5">
                            <i data-lucide="shield-check" class="w-3.5 h-3.5 text-slate-400"></i>
                            Proteksi sandi unik &amp; wajib ganti saat login pertama
                        </div>
                    </div>

                    <div class="border border-slate-200/80 rounded-xl overflow-hidden max-h-60 overflow-y-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 font-medium sticky top-0">
                                <tr>
                                    <th class="p-2.5">#</th>
                                    <th class="p-2.5">Nama</th>
                                    <th class="p-2.5">Email</th>
                                    <th class="p-2.5">Role</th>
                                    <th class="p-2.5">Status</th>
                                    <th class="p-2.5">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="r in (importPreview?.rows || [])" :key="r.row_index">
                                    <tr :class="r.is_valid ? 'hover:bg-slate-50/60' : 'bg-rose-50/30'">
                                        <td class="p-2.5 font-tabular text-[11px] text-slate-400" x-text="r.row_index"></td>
                                        <td class="p-2.5 font-medium text-slate-800" x-text="r.name"></td>
                                        <td class="p-2.5 font-mono text-[11px] text-slate-600" x-text="r.email"></td>
                                        <td class="p-2.5">
                                            <span class="px-2 py-0.5 rounded text-[10px] font-medium uppercase font-tabular" :class="r.role === 'siswa' ? 'bg-slate-100 text-slate-700' : 'bg-slate-200 text-slate-800'" x-text="r.role"></span>
                                        </td>
                                        <td class="p-2.5">
                                            <span x-show="r.is_valid" class="text-emerald-700 font-medium text-[11px]">Valid</span>
                                            <span x-show="!r.is_valid" class="text-rose-700 font-medium text-[11px]">Error</span>
                                        </td>
                                        <td class="p-2.5 text-[11px] text-rose-600" x-text="r.errors?.join(', ') || '-'"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <x-import-credentials-result />

            <!-- Footer Actions -->
            <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2 shrink-0">
                <template x-if="!importResult">
                    <div class="flex items-center gap-2">
                        <button type="button" @click="showImportModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Tutup</button>
                        <button
                            type="button"
                            x-show="importPreview && importPreview.valid_count > 0"
                            :disabled="uploadProgress"
                            @click="submitImport"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] disabled:opacity-50 inline-flex items-center gap-2 transition-colors shadow-2xs"
                        >
                            <span x-show="!uploadProgress">Impor <span x-text="importPreview?.valid_count"></span> Akun Valid</span>
                            <span x-show="uploadProgress">Memproses...</span>
                        </button>
                    </div>
                </template>
                <template x-if="importResult">
                    <button type="button" @click="window.location.reload()" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] cursor-pointer">
                        Selesai &amp; Muat Ulang
                    </button>
                </template>
            </div>
        </div>
    </div>
</div>
@endsection
