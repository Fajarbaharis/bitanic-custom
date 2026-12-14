@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="{
    showCreateModal: false,
    showEditModal: false,
    showImportModal: false,
    showPendingExportModal: false,
    pendingClassroomId: '',
    pendingTotal: {{ (int) ($pendingActivationTotal ?? 0) }},
    pendingByClass: {{ Js::from($pendingActivationByClass ?? []) }},
    get selectedPendingCount() {
        if (!this.pendingClassroomId) return this.pendingTotal;
        return Number(this.pendingByClass[this.pendingClassroomId] || 0);
    },
    departmentsList: {{ Js::from($departments->map(fn($d) => ['id' => (int) $d->id, 'name' => $d->name, 'code' => $d->code])) }},
    classroomsList: {{ Js::from($classrooms->map(fn($c) => ['id' => (int) $c->id, 'name' => $c->name, 'department_id' => $c->department_id ? (int) $c->department_id : null])) }},
    createDepartmentId: '',
    createClassroomId: '',
    editStudentData: {
        id: null,
        name: '',
        email: '',
        identifier_number: '',
        password: '',
        phone: '',
        department_id: '',
        classroom_id: '',
        is_active: true
    },

    openCreate() {
        this.createDepartmentId = '';
        this.createClassroomId = '';
        this.showCreateModal = true;
    },

    getFilteredClassrooms(deptId) {
        if (!deptId) return [];
        return this.classroomsList.filter(c => String(c.department_id) === String(deptId));
    },

    openEdit(s, p) {
        let deptId = '';
        if (p && p.classroom_id) {
            const cls = this.classroomsList.find(c => String(c.id) === String(p.classroom_id));
            if (cls && cls.department_id) {
                deptId = String(cls.department_id);
            }
        }
        if (!deptId && p && p.department) {
            const dept = this.departmentsList.find(d => d.name === p.department || d.code === p.department);
            if (dept) {
                deptId = String(dept.id);
            }
        }

        this.editStudentData = {
            id: s.id,
            name: s.name,
            email: s.email,
            identifier_number: p ? (p.identifier_number || '') : '',
            password: '',
            phone: p ? (p.phone || '') : '',
            department_id: deptId,
            classroom_id: p && p.classroom_id ? String(p.classroom_id) : '',
            is_active: !!s.is_active
        };
        this.showEditModal = true;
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
    },

    resetPasswordModal: {
        open: false,
        actionUrl: '',
        studentName: '',
        studentEmail: '',
    },

    confirmResetPassword(url, name, email) {
        this.resetPasswordModal.actionUrl = url;
        this.resetPasswordModal.studentName = name;
        this.resetPasswordModal.studentEmail = email;
        this.resetPasswordModal.open = true;
    },

    importFile: null,
    importPreview: null,
    importResult: null,
    importLoading: false,
    importError: null,
    uploadProgress: false,

    async handleFileSelect(e) {
        const file = e.target.files[0];
        if (!file) return;
        this.importFile = file;
        this.importError = null;
        this.importLoading = true;
        this.importPreview = null;
        this.importResult = null;

        const formData = new FormData();
        formData.append('file', file);
        formData.append('default_role', 'siswa');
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
                    default_role: 'siswa',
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
                this.importError = data.message || 'Gagal mengeksekusi impor data.';
                this.uploadProgress = false;
            }
        } catch (err) {
            this.importError = 'Terjadi kesalahan sistem saat mengeksekusi impor.';
            this.uploadProgress = false;
        }
    }
}">
    <!-- Header Section -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            @if(!empty($isSuperuser) && !empty($selectedSchoolId))
                <x-breadcrumb :items="[
                    ['label' => \App\Support\BreadcrumbGroup::for('partnership')],
                    ['label' => 'Sekolah Mitra', 'url' => route('master.schools.index')],
                    ['label' => $schoolName ?: 'Sekolah Mitra', 'url' => route('master.schools.show', $selectedSchoolId)],
                    ['label' => 'Data Siswa'],
                ]" />
            @else
                <x-breadcrumb :items="[
                    ['label' => \App\Support\BreadcrumbGroup::for('users')],
                    ['label' => 'Data Siswa'],
                ]" />
            @endif

            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
                Data Siswa Praktikan
            </h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                Kelola kelas belajar, kelompok kerja laboratorium, dan alokasi unit Trainer Kit siswa
            </p>
        </div>

        <!-- School Scope / Selector & Actions -->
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
                <form method="GET" action="{{ route('master.students.index') }}" class="flex items-center gap-2">
                    @if($search !== '')<input type="hidden" name="q" value="{{ $search }}">@endif
                    @if($currentDepartment)<input type="hidden" name="department_id" value="{{ $currentDepartment }}">@endif
                    @if($currentClass)<input type="hidden" name="classroom_id" value="{{ $currentClass }}">@endif
                    @if($currentStatus)<input type="hidden" name="status" value="{{ $currentStatus }}">@endif
                    <label for="school_id" class="text-xs text-slate-500 font-medium">Sekolah:</label>
                    <select id="school_id" name="school_id" onchange="this.form.requestSubmit()" class="px-2.5 py-1.5 rounded-xl border border-slate-200 bg-white text-xs font-medium text-slate-700 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] shadow-2xs">
                        <option value="">Pilih Sekolah...</option>
                        @foreach($schools as $school)
                            <option value="{{ $school->id }}" {{ (string) $selectedSchoolId === (string) $school->id ? 'selected' : '' }}>{{ $school->name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif

            <button
                type="button"
                @click="showPendingExportModal = true"
                class="px-3.5 py-2 rounded-xl bg-white hover:bg-amber-50 text-slate-700 hover:text-amber-900 font-semibold text-xs flex items-center gap-2 transition-colors border border-slate-200/80 shadow-2xs cursor-pointer"
                title="Reset & unduh kredensial siswa yang belum pernah login per kelas (.xlsx)"
            >
                <i data-lucide="file-spreadsheet" class="w-4 h-4 text-emerald-700"></i>
                <span>Kredensial (.xlsx)</span>
                @if(($pendingActivationTotal ?? 0) > 0)
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">{{ $pendingActivationTotal }}</span>
                @endif
            </button>

            <button
                type="button"
                @click="showImportModal = true"
                class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs flex items-center gap-2 transition-colors border border-slate-200/80 shadow-2xs cursor-pointer"
            >
                <i data-lucide="upload" class="w-4 h-4 text-slate-500"></i>
                <span>Impor Siswa</span>
            </button>

            <button
                type="button"
                @click="openCreate()"
                class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs flex items-center gap-2 transition-colors shadow-2xs cursor-pointer"
            >
                <i data-lucide="user-plus" class="w-4 h-4"></i>
                <span>Tambah Siswa</span>
            </button>
        </div>
    </div>

    <x-one-time-credential-banner />
    <x-validation-errors />

    <!-- Sub-Navigation Tabs -->
    @php
        $masterUserTabQuery = !empty($selectedSchoolId) ? ['school_id' => $selectedSchoolId] : [];
    @endphp
    <div class="flex items-center gap-1.5 border-b border-slate-200 overflow-x-auto pb-1">
        <a
            href="{{ route('master.teachers.index', $masterUserTabQuery) }}"
            class="px-4 py-2 text-xs font-semibold border-b-2 transition-colors whitespace-nowrap border-transparent text-slate-500 hover:text-slate-800"
        >
            Data Guru
        </a>
        <a
            href="{{ route('master.students.index', $masterUserTabQuery) }}"
            class="px-4 py-2 text-xs font-semibold border-b-2 transition-colors whitespace-nowrap border-[#0c3c26] text-[#0c3c26]"
        >
            Data Siswa
        </a>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="bg-white border border-slate-200 rounded-xl p-3">
        <div
            x-data="{
                search: @js($search ?? ''),
                status: @js($currentStatus ?? ''),
                departmentId: @js((string) ($currentDepartment ?? '')),
                classroomId: @js((string) ($currentClass ?? '')),
                classrooms: @js($classrooms->map(fn($c) => ['id' => (int) $c->id, 'name' => $c->name, 'department_id' => $c->department_id ? (int) $c->department_id : null])->values()),
                isTableLoading: false,
                get filteredClassrooms() {
                    if (!this.departmentId) return [];
                    return this.classrooms.filter(c => String(c.department_id) === String(this.departmentId));
                },
                onDepartmentChange() {
                    this.classroomId = '';
                    this.$nextTick(() => this.$refs.studentsFilterForm.requestSubmit());
                }
            }"
            @turbo:submit-start.window="if ($event.detail?.form?.id === 'students-filter-form') isTableLoading = true"
            @turbo:submit-end.window="if ($event.detail?.form?.id === 'students-filter-form') isTableLoading = false"
        >
            <form
                id="students-filter-form"
                x-ref="studentsFilterForm"
                method="GET"
                action="{{ route('master.students.index') }}"
                data-turbo-frame="students_table"
                data-turbo-action="advance"
                class="flex flex-col lg:flex-row gap-3"
            >
                @if(!empty($selectedSchoolId))
                    <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
                @endif

                <div class="relative flex-1">
                    <template x-if="!isTableLoading">
                        <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                    </template>
                    <template x-if="isTableLoading">
                        <svg class="w-4 h-4 text-emerald-600 animate-spin absolute left-3 top-1/2 -translate-y-1/2" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                    </template>
                    <input
                        type="text"
                        name="q"
                        x-model="search"
                        @input.debounce.450ms="$el.form.requestSubmit()"
                        placeholder="Cari nama, NIS/NISN, telepon, email, atau kelompok..."
                        class="w-full pl-9 pr-8 py-2 text-xs bg-slate-50 border border-slate-200 rounded-lg text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
                        aria-label="Cari siswa"
                    >
                    <button
                        type="button"
                        x-show="search.length > 0"
                        x-cloak
                        @click="search = ''; $nextTick(() => $el.form.requestSubmit())"
                        class="absolute right-3 top-1/2 -translate-y-1/2 p-0.5 rounded-full text-slate-400 hover:text-slate-600 hover:bg-slate-200 transition-colors cursor-pointer"
                        title="Bersihkan pencarian"
                        aria-label="Bersihkan pencarian"
                    >
                        <i data-lucide="x" class="w-3.5 h-3.5"></i>
                    </button>
                </div>

                <div class="sm:w-40">
                    <select
                        name="status"
                        x-model="status"
                        @change="$el.form.requestSubmit()"
                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26] cursor-pointer"
                        aria-label="Filter status akun siswa"
                    >
                        <option value="">Semua Status</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Nonaktif</option>
                    </select>
                </div>

                @php
                    $maxDeptCodeLength = max(3, (int) $departments->max(fn ($d) => mb_strlen((string) ($d->code ?? ''))));
                @endphp
                <div class="sm:w-52">
                    <select
                        name="department_id"
                        x-model="departmentId"
                        @change="onDepartmentChange()"
                        class="w-full text-xs font-mono bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26] cursor-pointer"
                        aria-label="Filter jurusan"
                    >
                        <option value="">Semua Jurusan</option>
                        @foreach($departments as $dept)
                            @php
                                $deptCode = (string) ($dept->code ?? '');
                                $padLen = max(0, $maxDeptCodeLength - mb_strlen($deptCode));
                                $paddedCode = $deptCode . str_repeat("\u{00A0}", $padLen);
                            @endphp
                            <option value="{{ $dept->id }}">{{ $paddedCode }} - {{ $dept->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:w-48">
                    <select
                        name="classroom_id"
                        x-model="classroomId"
                        @change="$el.form.requestSubmit()"
                        :disabled="!departmentId"
                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26] cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed disabled:bg-slate-100/70"
                        aria-label="Filter kelas"
                    >
                        <option value="" x-text="!departmentId ? 'Pilih Jurusan Dulu' : 'Semua Kelas'"></option>
                        <template x-for="cls in filteredClassrooms" :key="cls.id">
                            <option :value="String(cls.id)" x-text="cls.name"></option>
                        </template>
                    </select>
                </div>
            </form>
        </div>
    </div>

    <!-- Data Table Container -->
    <turbo-frame id="students_table" target="_top" class="block">
    <div class="rounded-xl border border-slate-200/80 bg-white shadow-2xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[780px] lg:table-fixed text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-200/80 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                        <th class="py-3 px-4 lg:w-[34%] text-left">Nama Siswa &amp; Email</th>
                        <th class="py-3 px-4 lg:w-[13%] text-left">NIS / NISN</th>
                        <th class="py-3 px-4 lg:w-[10%] text-center">Jurusan</th>
                        <th class="py-3 px-4 lg:w-[12%] text-center">Kelas</th>
                        <th class="py-3 px-4 lg:w-[13%] text-left">Kontak</th>
                        <th class="py-3 px-4 lg:w-[10%] text-center">Status</th>
                        <th class="py-3 px-4 lg:w-[8%] text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($students as $student)
                        @php
                            $profile = $student->profile;
                        @endphp
                        <tr class="hover:bg-slate-50/70 transition-colors">
                            <!-- Nama Siswa & Email -->
                            <td class="py-3 px-4 text-left">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-8 h-8 rounded-full bg-slate-100 text-slate-700 font-bold flex items-center justify-center text-xs shrink-0">
                                        {{ strtoupper(substr($student->name, 0, 2)) }}
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <p class="font-semibold text-slate-900 whitespace-nowrap overflow-hidden text-ellipsis" title="{{ $student->name }}">
                                            {{ $student->name }}
                                        </p>
                                        <p class="text-[11px] text-slate-500 font-mono whitespace-nowrap overflow-hidden text-ellipsis" title="{{ $student->email }}">
                                            {{ $student->email }}
                                        </p>
                                    </div>
                                </div>
                            </td>

                            <!-- NIS / NISN -->
                            <td class="py-3 px-4 text-left font-mono text-slate-700 whitespace-nowrap">
                                @if($profile?->identifier_number)
                                    <span class="inline-flex items-center gap-1.5">
                                        <i data-lucide="id-card" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                        <span>{{ $profile->identifier_number }}</span>
                                    </span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>

                            <!-- Jurusan -->
                            <td class="py-3 px-4 text-center">
                                @php
                                    $deptProgram = $profile?->classroom?->departmentProgram;
                                    $matchedDept = $deptProgram ?? ($profile?->department ? $departments->firstWhere('name', $profile->department) : null);
                                    $deptShort = $matchedDept?->code ?: $profile?->department;
                                    $deptFullName = $matchedDept?->name ?? $profile?->department;
                                @endphp
                                @if($deptShort)
                                    <span
                                        class="inline-flex items-center justify-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-medium bg-emerald-50 text-emerald-800 border border-emerald-200/60"
                                        @if($deptFullName) title="{{ $deptFullName }}" @endif
                                    >
                                        <i data-lucide="book-marked" class="w-3 h-3 text-emerald-600"></i>
                                        {{ $deptShort }}
                                    </span>
                                @else
                                    <span class="text-slate-400 italic text-[11px]">Belum Ada Jurusan</span>
                                @endif
                            </td>

                            <!-- Kelas -->
                            <td class="py-3 px-4 text-center">
                                @if($profile?->classroom)
                                    <span class="inline-flex items-center justify-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200">
                                        <i data-lucide="graduation-cap" class="w-3 h-3 text-slate-500"></i>
                                        {{ $profile->classroom->name }}
                                    </span>
                                @else
                                    <span class="text-slate-400 italic text-[11px]">Belum Ada Kelas</span>
                                @endif
                            </td>

                            <!-- Kontak -->
                            <td class="py-3 px-4 text-left font-mono text-slate-600 whitespace-nowrap">
                                @if($profile?->phone)
                                    <span class="inline-flex items-center gap-1.5">
                                        <i data-lucide="phone" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                        <span>{{ $profile->phone }}</span>
                                    </span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>

                            <!-- Status -->
                            <td class="py-3 px-4 text-center">
                                @if($student->is_active)
                                    <span class="inline-flex items-center justify-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200/60">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Aktif
                                    </span>
                                @else
                                    <span class="inline-flex items-center justify-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                        Nonaktif
                                    </span>
                                @endif
                                @if($student->must_change_password)
                                    <div class="mt-1">
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-semibold bg-amber-50 text-amber-700 border border-amber-200/80" title="Siswa belum pernah login pertama kali untuk mengganti password awalnya">Belum Ganti Sandi</span>
                                    </div>
                                @endif
                            </td>

                            <!-- Aksi (Pop-up Modal Trigger) -->
                            <td class="py-3 px-4 text-right">
                                <div class="flex items-center justify-end gap-1">
                                    <!-- Reset Password Button (Opens Confirmation Modal) -->
                                    <button
                                        type="button"
                                        @click="confirmResetPassword('{{ route('master.students.reset-password', $student->id) }}', @js($student->name), @js($student->email))"
                                        class="p-1.5 rounded-lg text-slate-500 hover:text-amber-700 hover:bg-amber-50 transition-colors cursor-pointer"
                                        title="Buat Password Awal Baru"
                                        aria-label="Reset password {{ $student->name }}"
                                    >
                                        <i data-lucide="key-round" class="w-3.5 h-3.5"></i>
                                    </button>

                                    <!-- Edit Button (Opens Edit Modal) -->
                                    <button
                                        type="button"
                                        @click="openEdit({{ json_encode($student) }}, {{ json_encode($profile) }})"
                                        class="p-1.5 rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-100 transition-colors cursor-pointer"
                                        title="Edit Data Siswa"
                                        aria-label="Edit {{ $student->name }}"
                                    >
                                        <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                                    </button>

                                    <!-- Delete Button with 5s Safety Countdown -->
                                    <button
                                        type="button"
                                        @click="confirmDelete('{{ route('master.students.destroy', $student->id) }}', 'Hapus Akun Siswa', '{{ $student->name }} ({{ $student->email }})', 'Menghapus akun siswa ini akan menghapus akses login dan data profil. Riwayat keikutsertaan kelompok akan dibersihkan. Tindakan ini permanen.')"
                                        class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                        title="Hapus Akun"
                                        aria-label="Hapus {{ $student->name }}"
                                    >
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-12 text-center text-slate-400 text-xs">
                                <i data-lucide="users" class="w-8 h-8 text-slate-300 mx-auto mb-2"></i>
                                <p class="font-medium">Tidak ada data siswa yang ditemukan.</p>
                                <p class="text-[11px] text-slate-400 mt-0.5">Klik tombol "+ Tambah Siswa" atau "Impor Siswa" untuk mendaftarkan peserta didik baru.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-table-pagination :paginator="$students" />
    </div>
    </turbo-frame>

    <!-- ============================================================== -->
    <!-- POP-UP MODAL: TAMBAH SISWA BARU                                -->
    <!-- ============================================================== -->
    <div
        x-show="showCreateModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-lg w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Tambah Siswa Baru</h3>
                    <p class="text-xs text-slate-500">Pendaftaran akun peserta didik praktikum di sekolah aktif</p>
                </div>
                <button type="button" @click="showCreateModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('master.students.store') }}" class="space-y-3.5">
                @csrf
                @if($isSuperuser)
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Sekolah Target *</label>
                        <select name="school_id" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                            <option value="">-- Pilih Sekolah --</option>
                            @foreach($schools as $school)
                                <option value="{{ $school->id }}" {{ (string) $selectedSchoolId === (string) $school->id ? 'selected' : '' }}>{{ $school->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
                @endif

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap *</label>
                        <input type="text" name="name" required placeholder="Contoh: Ahmad Rizki" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Email Resmi / Akun *</label>
                        <input type="email" name="email" required placeholder="ahmad@smk.belajar.id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">NIS / NISN <span class="text-rose-500">*</span></label>
                        <input type="text" name="identifier_number" required placeholder="20241001" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor Kontak / WhatsApp</label>
                        <input type="text" name="phone" placeholder="08xxxxxxxxxx" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none font-mono">
                    </div>
                </div>

                <div x-data="{ showPwd: false }">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Password Awal (Opsional)</label>
                    <div class="relative">
                        <input :type="showPwd ? 'text' : 'password'" name="password" minlength="8" autocomplete="new-password" placeholder="Kosongkan untuk generate otomatis oleh sistem" class="w-full pl-3 pr-10 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                        <button type="button" @click="showPwd = !showPwd" class="absolute inset-y-0 right-0 px-3 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer" :aria-label="showPwd ? 'Sembunyikan password' : 'Lihat password'">
                            <i x-show="!showPwd" data-lucide="eye" class="w-3.5 h-3.5"></i>
                            <i x-show="showPwd" x-cloak data-lucide="eye-off" class="w-3.5 h-3.5"></i>
                        </button>
                    </div>
                    <p class="mt-1 text-[11px] text-slate-500">Kosongkan untuk membuat <strong>password acak aman otomatis</strong> (ditampilkan sekali setelah disimpan). Password tidak boleh sama dengan NIS/NISN.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Jurusan / Program Keahlian (Opsional)</label>
                        <select
                            name="department_id"
                            x-model="createDepartmentId"
                            @change="createClassroomId = ''"
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none"
                        >
                            <option value="">-- Pilih Jurusan Terlebih Dahulu --</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}">{{ $dept->name }} ({{ $dept->code }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Kelas Awal (Opsional)</label>
                        <select
                            name="classroom_id"
                            x-model="createClassroomId"
                            :disabled="!createDepartmentId"
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed transition-colors"
                        >
                            <option value="" x-text="!createDepartmentId ? '-- Pilih Jurusan Terlebih Dahulu --' : '-- Tanpa Kelas (Atur Nanti di Manajemen Kelas) --'"></option>
                            <template x-for="cls in getFilteredClassrooms(createDepartmentId)" :key="cls.id">
                                <option :value="cls.id" x-text="cls.name"></option>
                            </template>
                        </select>
                    </div>
                </div>
                <div x-show="createDepartmentId && getFilteredClassrooms(createDepartmentId).length === 0" class="p-2 rounded-lg bg-amber-50 border border-amber-200/60 text-[11px] text-amber-800 flex items-center gap-1.5">
                    <i data-lucide="alert-circle" class="w-3.5 h-3.5 text-amber-600 shrink-0"></i>
                    <span>Belum ada kelas yang terdaftar pada jurusan ini. Siswa tetap dapat didaftarkan tanpa kelas terlebih dahulu.</span>
                </div>


                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
                    <button type="button" @click="showCreateModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold text-xs transition-colors cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs transition-colors shadow-2xs cursor-pointer">
                        Simpan Siswa
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- POP-UP MODAL: EDIT SISWA                                       -->
    <!-- ============================================================== -->
    <div
        x-show="showEditModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-lg w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Edit Data Siswa</h3>
                    <p class="text-xs text-slate-500">Perbarui identitas, jurusan, kelas, dan status akun siswa</p>
                </div>
                <button type="button" @click="showEditModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form method="POST" :action="'{{ url('/master-data/siswa') }}/' + editStudentData.id" class="space-y-3.5">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap *</label>
                        <input type="text" name="name" x-model="editStudentData.name" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Email Resmi *</label>
                        <input type="email" name="email" x-model="editStudentData.email" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">NIS / NISN <span class="text-rose-500">*</span></label>
                        <input type="text" name="identifier_number" x-model="editStudentData.identifier_number" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor Kontak / WhatsApp</label>
                        <input type="text" name="phone" x-model="editStudentData.phone" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none font-mono">
                    </div>
                </div>

                <div x-data="{ showEditPwd: false }">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Password Baru (Opsional)</label>
                    <div class="relative">
                        <input :type="showEditPwd ? 'text' : 'password'" name="password" x-model="editStudentData.password" minlength="8" autocomplete="new-password" placeholder="Kosongkan jika tidak ingin mengubah password" class="w-full pl-3 pr-10 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                        <button type="button" @click="showEditPwd = !showEditPwd" class="absolute inset-y-0 right-0 px-3 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer" :aria-label="showEditPwd ? 'Sembunyikan password' : 'Lihat password'">
                            <i x-show="!showEditPwd" data-lucide="eye" class="w-3.5 h-3.5"></i>
                            <i x-show="showEditPwd" x-cloak data-lucide="eye-off" class="w-3.5 h-3.5"></i>
                        </button>
                    </div>
                    <p class="mt-1 text-[11px] text-slate-500">Biarkan kosong apabila password siswa saat ini tidak perlu diganti.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Jurusan / Program Keahlian (Opsional)</label>
                        <select
                            name="department_id"
                            x-model="editStudentData.department_id"
                            @change="editStudentData.classroom_id = ''"
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none"
                        >
                            <option value="">-- Tanpa Jurusan / Pilih Nanti --</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->id }}">{{ $dept->name }} ({{ $dept->code }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Kelas (Opsional)</label>
                        <select
                            name="classroom_id"
                            x-model="editStudentData.classroom_id"
                            :disabled="!editStudentData.department_id"
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed transition-colors"
                        >
                            <option value="" x-text="!editStudentData.department_id ? '-- Pilih Jurusan Terlebih Dahulu --' : '-- Tanpa Kelas --'"></option>
                            <template x-for="cls in getFilteredClassrooms(editStudentData.department_id)" :key="cls.id">
                                <option :value="String(cls.id)" x-text="cls.name" :selected="String(cls.id) === String(editStudentData.classroom_id)"></option>
                            </template>
                        </select>
                    </div>
                </div>
                <div x-show="editStudentData.department_id && getFilteredClassrooms(editStudentData.department_id).length === 0" class="p-2 rounded-lg bg-amber-50 border border-amber-200/60 text-[11px] text-amber-800 flex items-center gap-1.5">
                    <i data-lucide="alert-circle" class="w-3.5 h-3.5 text-amber-600 shrink-0"></i>
                    <span>Belum ada kelas yang terdaftar pada jurusan ini.</span>
                </div>


                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs font-semibold text-slate-700">Status Akun</p>
                            <p class="text-[11px] text-slate-500" x-text="editStudentData.is_active ? 'Akun aktif dan dapat login.' : 'Akun nonaktif dan tidak dapat login.'"></p>
                        </div>
                        <input type="hidden" name="is_active" :value="editStudentData.is_active ? 1 : 0">
                        <button
                            type="button"
                            role="switch"
                            @click="editStudentData.is_active = !Boolean(editStudentData.is_active)"
                            class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20"
                            :class="Boolean(editStudentData.is_active) ? 'bg-emerald-500' : 'bg-slate-300'"
                            :aria-checked="Boolean(editStudentData.is_active).toString()"
                            aria-label="Ubah status aktif akun siswa"
                        >
                            <span
                                class="inline-block h-4 w-4 rounded-full bg-white shadow-xs transition-transform"
                                :style="Boolean(editStudentData.is_active) ? 'transform: translateX(1.5rem)' : 'transform: translateX(0.25rem)'"
                            ></span>
                        </button>
                    </div>
                </div>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
                    <button type="button" @click="showEditModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold text-xs transition-colors cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs transition-colors shadow-2xs cursor-pointer">
                        Perbarui Data
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- POP-UP MODAL: IMPOR SISWA                                      -->
    <!-- ============================================================== -->
    <div
        x-show="showImportModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-xl w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Impor Data Siswa Massal</h3>
                    <p class="text-xs text-slate-500">Unggah berkas CSV/Excel untuk mendaftarkan siswa sekaligus</p>
                </div>
                <button type="button" @click="showImportModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <div class="space-y-4">
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600 flex items-center justify-between gap-3">
                    <div>
                        <p class="font-semibold text-slate-800">Unduh Format Berkas Standar</p>
                        <p class="text-[11px] text-slate-500 mt-0.5">Format kolom: Nama Lengkap, Email, NIS/NISN, Nomor Telepon</p>
                    </div>
                    <a
                        href="{{ route('users.import.template', ['type' => 'siswa']) }}"
                        class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 text-[#0c3c26] font-semibold text-xs hover:bg-slate-50 transition-colors shrink-0 shadow-2xs flex items-center gap-1.5"
                    >
                        <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 text-[#0c3c26]"></i>
                        <span>Unduh Template Excel (.xlsx)</span>
                    </a>
                </div>

                <div class="border-2 border-dashed border-slate-200 hover:border-[#0c3c26]/50 rounded-xl p-6 text-center cursor-pointer transition-colors relative">
                    <input
                        type="file"
                        accept=".xlsx,.csv,.txt"
                        @change="handleFileSelect($event)"
                        class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
                    >
                    <i data-lucide="file-up" class="w-8 h-8 text-slate-400 mx-auto mb-2"></i>
                    <p class="text-xs font-semibold text-slate-700">Pilih atau Seret berkas Excel (.xlsx) untuk diunggah</p>
                    <p class="text-[11px] text-slate-400 mt-0.5">Format .xlsx didukung penuh (Maks. 5MB)</p>
                </div>

                <!-- Loading State -->
                <div x-show="importLoading" class="p-3 text-center text-xs text-slate-500">
                    <i data-lucide="loader" class="w-4 h-4 animate-spin inline mr-1 text-[#0c3c26]"></i>
                    Menganalisis dan memvalidasi berkas...
                </div>

                <!-- Error Box -->
                <div x-show="importError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700" x-text="importError"></div>

                <!-- Preview Area -->
                <template x-if="importPreview">
                    <div class="space-y-2.5">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-slate-700">Ringkasan Pratinjau:</span>
                            <span class="text-slate-500" x-text="`${importPreview.valid_count ?? importPreview.summary?.valid_count ?? 0} baris valid dari total ${importPreview.total_rows ?? importPreview.summary?.total_rows ?? 0} data`"></span>
                        </div>

                        <div class="max-h-56 overflow-y-auto border border-slate-200 rounded-xl text-xs divide-y divide-slate-100">
                            <template x-for="(row, idx) in importPreview.rows" :key="idx">
                                <div class="p-2.5 flex items-center justify-between gap-3" :class="row.is_valid ? 'bg-white' : 'bg-rose-50/50'">
                                    <div class="min-w-0">
                                        <p class="font-medium text-slate-800 truncate" x-text="row.name || '-'"></p>
                                        <div class="flex items-center gap-2 text-[10px] text-slate-400 font-mono truncate mt-0.5">
                                            <span x-text="row.email"></span>
                                            <span x-show="row.identifier_number" class="text-slate-500">• NIS: <span x-text="row.identifier_number"></span></span>
                                            <span x-show="row.phone" class="text-slate-500">• Telp: <span x-text="row.phone"></span></span>
                                        </div>
                                    </div>
                                    <div class="shrink-0">
                                        <span x-show="row.is_valid" class="text-[10px] px-2 py-0.5 rounded-full font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">Siap Impor</span>
                                        <span x-show="!row.is_valid" class="text-[10px] px-2 py-0.5 rounded-full font-semibold bg-rose-50 text-rose-700 border border-rose-200" x-text="(row.errors || []).join(', ')"></span>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <!-- One-Time Import Credentials Result (.xlsx) -->
                <template x-if="importResult">
                    <div class="space-y-3 p-4 rounded-xl bg-emerald-50 border border-emerald-200">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="text-xs">
                                <p class="font-bold text-emerald-950" x-text="`Berhasil mengimpor ${importResult.imported_count} akun siswa.`"></p>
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
                                        <p class="text-[11px] text-slate-500 font-mono truncate" x-text="`${cred.email} • NIS: ${cred.identifier_number || '—'}`"></p>
                                    </div>
                                    <code class="px-2 py-0.5 rounded bg-slate-100 text-slate-900 font-mono font-bold text-xs shrink-0 select-all" x-text="cred.initial_password"></code>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
                    <template x-if="!importResult">
                        <div class="flex items-center gap-2.5">
                            <button type="button" @click="showImportModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold text-xs transition-colors cursor-pointer">
                                Batal
                            </button>
                            <button
                                type="button"
                                @click="submitImport()"
                                :disabled="!importPreview || (importPreview.valid_count ?? importPreview.summary?.valid_count ?? 0) === 0 || uploadProgress"
                                class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] disabled:opacity-50 text-white font-semibold text-xs transition-colors shadow-2xs flex items-center gap-2 cursor-pointer"
                            >
                                <i x-show="uploadProgress" data-lucide="loader" class="w-3.5 h-3.5 animate-spin"></i>
                                <span x-text="uploadProgress ? 'Menyimpan...' : 'Eksekusi Impor'"></span>
                            </button>
                        </div>
                    </template>
                    <template x-if="importResult">
                        <button type="button" @click="window.location.reload()" class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs transition-colors cursor-pointer">
                            Selesai &amp; Muat Ulang
                        </button>
                    </template>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tetap: Ekspor Kredensial Siswa Belum Aktivasi Per Kelas (.xlsx) -->
    <div
        x-show="showPendingExportModal"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
        @keydown.escape.window="showPendingExportModal = false"
    >
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Ekspor Kredensial Per Kelas (.xlsx)</h3>
                    <p class="text-xs text-slate-500">Khusus siswa yang <strong>Belum Ganti Sandi Awal</strong></p>
                </div>
                <button type="button" @click="showPendingExportModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('master.students.export-pending-credentials') }}" data-turbo="false" @submit="setTimeout(() => showPendingExportModal = false, 400)" class="space-y-4">
                @csrf
                @if(!empty($selectedSchoolId))
                    <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
                @endif

                <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 space-y-1">
                    <p class="font-semibold">Cara Kerja Aman:</p>
                    <p>Sistem akan membuatkan <strong>password acak baru</strong> hanya untuk siswa yang belum pernah login &amp; mengganti password awalnya, lalu mengunduh file Excel (.xlsx) rapi. Siswa yang sudah ganti password tidak akan ter-reset.</p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Pilih Kelas</label>
                    <select
                        name="classroom_id"
                        x-model="pendingClassroomId"
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none"
                    >
                        <option value="">Semua Kelas ({{ (int) ($pendingActivationTotal ?? 0) }} siswa belum ganti sandi)</option>
                        @foreach($classrooms as $cls)
                            @php
                                $clsPending = (int) ($pendingActivationByClass[(string) $cls->id] ?? 0);
                            @endphp
                            <option value="{{ $cls->id }}">{{ $cls->name }} ({{ $clsPending }} siswa belum ganti sandi)</option>
                        @endforeach
                        @if(($pendingActivationByClass['unassigned'] ?? 0) > 0)
                            <option value="unassigned">Tanpa Kelas ({{ (int) $pendingActivationByClass['unassigned'] }} siswa belum ganti sandi)</option>
                        @endif
                    </select>
                </div>

                <div class="text-xs text-slate-600 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 flex items-center justify-between">
                    <span>Siswa yang akan dibuatkan kredensial:</span>
                    <span class="font-bold text-slate-900" x-text="`${selectedPendingCount} siswa`"></span>
                </div>

                <div class="pt-2 border-t border-slate-100 flex items-center justify-end gap-2.5">
                    <button type="button" @click="showPendingExportModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold text-xs cursor-pointer">
                        Batal
                    </button>
                    <button
                        type="submit"
                        :disabled="selectedPendingCount === 0"
                        class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] disabled:opacity-50 text-white font-semibold text-xs flex items-center gap-1.5 shadow-2xs cursor-pointer"
                    >
                        <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>
                        <span>Generate &amp; Unduh (.xlsx)</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Konfirmasi Reset Password Siswa -->
    <div
        x-show="resetPasswordModal.open"
        x-cloak
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
        @keydown.escape.window="resetPasswordModal.open = false"
    >
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                        <i data-lucide="key-round" class="w-4 h-4"></i>
                    </div>
                    <div>
                        <h3 class="font-bold text-slate-900 text-base">Buat Password Awal Baru?</h3>
                        <p class="text-xs text-slate-500">Konfirmasi reset kata sandi siswa</p>
                    </div>
                </div>
                <button type="button" @click="resetPasswordModal.open = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <div class="space-y-2 text-xs text-slate-600">
                <p>Anda akan membuatkan password acak baru untuk siswa:</p>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <p class="font-bold text-slate-900" x-text="resetPasswordModal.studentName"></p>
                    <p class="font-mono text-[11px] text-slate-500" x-text="resetPasswordModal.studentEmail"></p>
                </div>
                <p class="text-amber-800 bg-amber-50 border border-amber-200 rounded-xl p-3">
                    Password lama siswa ini tidak akan bisa digunakan lagi, dan siswa wajib mengganti password saat login berikutnya.
                </p>
            </div>

            <form method="POST" :action="resetPasswordModal.actionUrl" data-turbo="false" class="pt-2 border-t border-slate-100 flex items-center justify-end gap-2.5">
                @csrf
                <button type="button" @click="resetPasswordModal.open = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold text-xs cursor-pointer">
                    Batal
                </button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-semibold text-xs shadow-2xs cursor-pointer">
                    Ya, Buat Password Baru
                </button>
            </form>
        </div>
    </div>

    <!-- Modal Konfirmasi Hapus dengan Countdown 5 Detik -->
    <x-delete-confirm-modal />
</div>
@endsection
