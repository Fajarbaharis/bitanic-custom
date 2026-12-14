@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="{
    activeTab: (new URLSearchParams(window.location.search)).get('tab') || '{{ request()->query('tab', 'students') }}',
    showAddStudentModal: false,
    showEditStudentModal: false,
    showHomeroomModal: false,
    showGroupModal: false,
    showEditGroupModal: false,
    showLeaderModal: false,
    showMembersModal: false,
    showAllocateStudentModal: false,
    addStudentMode: 'new',
    selectedExistingStudentId: '',
    editGroupData: { id: null, name: '', device_id: '', leader_id: '', notes: '' },
    leaderGroupData: { id: null, name: '', leader_id: '', members: [] },
    membersGroupData: { id: null, name: '', leader_id: null, members: [] },
    targetGroup: { id: null, name: '' },
    selectedStudentIds: [],
    modalSearch: '',
    modalFilter: 'unassigned',
    studentsPool: @js($allClassStudents ?? $allStudentsInClass ?? []),
    editStudentData: {
        id: null,
        name: '',
        email: '',
        identifier_number: '',
        phone: '',
        department_id: '',
        classroom_id: '',
        student_group_id: '',
        assigned_kit_id: '',
        is_active: true
    },
    tableSelectedStudentIds: [],
    tableTargetGroupId: '',

    toggleTableSelectAll(pageIds) {
        const allSelected = pageIds.length > 0 && pageIds.every(id => this.tableSelectedStudentIds.includes(id));
        if (allSelected) {
            this.tableSelectedStudentIds = this.tableSelectedStudentIds.filter(id => !pageIds.includes(id));
        } else {
            this.tableSelectedStudentIds = Array.from(new Set([...this.tableSelectedStudentIds, ...pageIds]));
        }
    },

    switchTab(tab) {
        this.activeTab = tab;
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tab);
        window.history.replaceState({}, '', url.toString());
    },

    openAllocateModal(groupId, groupName) {
        this.targetGroup = { id: groupId, name: groupName };
        this.selectedStudentIds = [];
        this.modalSearch = '';
        this.modalFilter = 'unassigned';
        this.showAllocateStudentModal = true;
    },

    get filteredPoolStudents() {
        const q = (this.modalSearch || '').toLowerCase().trim();
        return this.studentsPool.filter(s => {
            const matchesSearch = !q || (s.name && s.name.toLowerCase().includes(q)) || (s.identifier_number && s.identifier_number.toLowerCase().includes(q)) || (s.email && s.email.toLowerCase().includes(q));
            if (!matchesSearch) return false;

            if (this.modalFilter === 'unassigned') {
                return !s.student_group_id;
            }
            return true;
        });
    },

    toggleSelectAll() {
        const visible = this.filteredPoolStudents;
        const visibleIds = visible.map(s => Number(s.id));
        const selectedIds = this.selectedStudentIds.map(id => Number(id));
        const allSelected = visibleIds.length > 0 && visibleIds.every(id => selectedIds.includes(id));

        if (allSelected) {
            this.selectedStudentIds = selectedIds.filter(id => !visibleIds.includes(id));
        } else {
            this.selectedStudentIds = Array.from(new Set([...selectedIds, ...visibleIds]));
        }
    },

    openEditStudent(student, profile) {
        this.editStudentData = {
            id: student.id,
            name: student.name || '',
            email: student.email || '',
            identifier_number: profile?.identifier_number || '',
            phone: profile?.phone || '',
            department_id: profile?.classroom?.department_id ? String(profile.classroom.department_id) : '',
            classroom_id: profile?.classroom_id ? String(profile.classroom_id) : '{{ $classroom->id }}',
            student_group_id: profile?.student_group_id ? String(profile.student_group_id) : '',
            assigned_kit_id: profile?.assigned_kit_id || '',
            is_active: !!student.is_active
        };
        this.showEditStudentModal = true;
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

    openLeaderModal(grpId, grpName, currentLeaderId, members) {
        this.leaderGroupData = {
            id: grpId,
            name: grpName,
            leader_id: currentLeaderId ? String(currentLeaderId) : '',
            members: members || []
        };
        this.showLeaderModal = true;
    },

    openMembersModal(grpId, grpName, currentLeaderId, members) {
        this.membersGroupData = {
            id: grpId,
            name: grpName,
            leader_id: currentLeaderId ? Number(currentLeaderId) : null,
            members: members || []
        };
        this.showMembersModal = true;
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

    <!-- Page Header (Level 3 Hierarki: Ruang Kerja Kelas) -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            @php
                $workspaceBreadcrumb = !empty($isSuperuser) && $classroom->school_id
                    ? [
                        ['label' => \App\Support\BreadcrumbGroup::for('partnership')],
                        ['label' => 'Sekolah Mitra', 'url' => route('master.schools.index')],
                        ['label' => 'Hub Sekolah', 'url' => route('master.schools.show', ['school' => $classroom->school_id, 'tab' => 'classes'])],
                    ]
                    : [
                        ['label' => \App\Support\BreadcrumbGroup::for('classes')],
                        ['label' => 'Jurusan', 'url' => route('classes.index')],
                    ];

                if ($department) {
                    $workspaceBreadcrumb[] = [
                        'label' => $department->code,
                        'url' => route('classes.index', array_filter([
                            'school_id' => !empty($isSuperuser) ? $classroom->school_id : null,
                            'department_id' => $department->id,
                        ])),
                    ];
                }

                $workspaceBreadcrumb[] = ['label' => $classroom->name];
            @endphp
            <x-breadcrumb :items="$workspaceBreadcrumb" />

            <div class="flex items-center gap-3">
                <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight font-sans">
                    Kelas: {{ $classroom->name }}
                </h1>
            </div>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                Tahun Ajaran <span class="font-tabular font-semibold text-slate-700">{{ $classroom->academic_year }}</span> • Ruang kendali perwalian, anggota siswa, dan kelompok kerja laboratorium
            </p>
        </div>

        <!-- Action Toolbar -->
        <div class="flex items-center gap-2.5 shrink-0 flex-wrap">
            @if(empty($isSiswa))
                <a
                    href="{{ !empty($isGuru) ? route('classes.index') : ($department ? route('classes.index', array_filter(['school_id' => !empty($isSuperuser) ? $classroom->school_id : null, 'department_id' => $department->id])) : (!empty($isSuperuser) ? route('master.schools.show', ['school' => $classroom->school_id, 'tab' => 'classes']) : route('classes.index'))) }}"
                    class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs flex items-center gap-1.5 transition-colors border border-slate-200/80 shadow-2xs"
                >
                    <i data-lucide="arrow-left" class="w-4 h-4 text-slate-500"></i>
                    <span>{{ !empty($isGuru) ? 'Kembali ke Kelas Saya' : ($department ? 'Kembali ke Daftar Kelas' : (!empty($isSuperuser) ? 'Kembali ke Hub Sekolah' : 'Kembali ke Katalog Jurusan')) }}</span>
                </a>
            @endif

            @if(!empty($isSuperuser))
                <button
                    type="button"
                    @click="confirmDelete('{{ route('classes.destroy', $classroom->id) }}', 'Hapus Kelas', '{{ $classroom->name }} ({{ $classroom->academic_year }})', 'Menghapus kelas ini akan melepaskan status kelas seluruh siswa dan jadwal praktikum terkait. Data akun siswa dan guru TIDAK akan terhapus, hanya dilepas dari kelas ini.')"
                    class="px-3.5 py-2 rounded-xl bg-white hover:bg-rose-50 text-rose-600 font-semibold text-xs flex items-center gap-1.5 transition-colors border border-rose-200/80 shadow-2xs cursor-pointer"
                    title="Hapus Kelas"
                >
                    <i data-lucide="trash-2" class="w-4 h-4 text-rose-500"></i>
                    <span>Hapus Kelas</span>
                </button>
            @endif

            @if($canManageMasterClass ?? true)
                <button
                    type="button"
                    @click="showAddStudentModal = true"
                    class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs flex items-center gap-2 transition-colors shadow-2xs cursor-pointer"
                >
                    <i data-lucide="user-plus" class="w-4 h-4"></i>
                    <span>+ Tambah Siswa ke Kelas Ini</span>
                </button>
            @endif
        </div>
    </div>

    <x-one-time-credential-banner />
    <x-validation-errors />

    <!-- Class Hero & Homeroom Card -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <!-- Card 1: Informasi Guru Pembimbing -->
        <div class="md:col-span-2 p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <div class="w-13 h-13 rounded-2xl bg-indigo-50 border border-indigo-100 flex items-center justify-center shrink-0">
                    <i data-lucide="graduation-cap" class="w-7 h-7 text-indigo-600"></i>
                </div>
                <div>
                    <div class="text-[11px] font-semibold text-indigo-600 uppercase tracking-wider">Guru Pembimbing</div>
                    <div class="text-base font-bold text-slate-900 mt-0.5">
                        {{ $classroom->homeroomTeacher->name ?? 'Belum Ditentukan' }}
                    </div>
                    <div class="text-xs text-slate-500 font-mono mt-0.5">
                        {{ $classroom->homeroomTeacher->email ?? 'Belum ada guru yang ditugaskan sebagai guru pembimbing kelas ini' }}
                    </div>
                </div>
            </div>

            @if($canManageMasterClass ?? true)
                <button
                    type="button"
                    @click="showHomeroomModal = true"
                    class="px-3.5 py-2 rounded-xl bg-slate-50 hover:bg-slate-100 text-slate-700 font-semibold text-xs transition-colors border border-slate-200/80 shrink-0 self-start sm:self-auto cursor-pointer"
                >
                    <i data-lucide="user-check" class="w-4 h-4 inline mr-1 text-slate-500"></i>
                    {{ $classroom->homeroomTeacher ? 'Ganti Guru Pembimbing' : 'Tetapkan Guru Pembimbing' }}
                </button>
            @endif
        </div>

        <!-- Card 2: Statistik Ringkas Anggota -->
        <div class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex items-center justify-around">
            <div class="text-center">
                <span class="text-[11px] font-medium text-slate-400 block uppercase tracking-wider">Total Siswa</span>
                <span class="text-2xl font-bold text-slate-900 font-tabular">{{ $students->total() }}</span>
            </div>
            <div class="h-10 w-px bg-slate-200"></div>
            <div class="text-center">
                <span class="text-[11px] font-medium text-slate-400 block uppercase tracking-wider">Kelompok Lab</span>
                <span class="text-2xl font-bold text-slate-900 font-tabular">{{ $classroom->groups->count() }}</span>
            </div>
        </div>
    </div>

    <!-- Sub-navigation Tabs: Siswa vs Kelompok Praktikum -->
    <div class="flex items-center gap-2 border-b border-slate-200">
        <button
            type="button"
            @click="switchTab('students')"
            :class="activeTab === 'students' ? 'border-[#0c3c26] text-[#0c3c26] font-semibold' : 'border-transparent text-slate-500 hover:text-slate-700 font-medium'"
            class="px-4 py-2.5 text-xs sm:text-sm border-b-2 transition-colors flex items-center gap-2 cursor-pointer"
        >
            <i data-lucide="users" class="w-4 h-4"></i>
            <span>Daftar Siswa Kelas {{ $classroom->name }}</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] bg-emerald-50 text-emerald-800 font-tabular">{{ $students->total() }}</span>
        </button>

        <button
            type="button"
            @click="switchTab('groups')"
            :class="activeTab === 'groups' ? 'border-[#0c3c26] text-[#0c3c26] font-semibold' : 'border-transparent text-slate-500 hover:text-slate-700 font-medium'"
            class="px-4 py-2.5 text-xs sm:text-sm border-b-2 transition-colors flex items-center gap-2 cursor-pointer"
        >
            <i data-lucide="boxes" class="w-4 h-4"></i>
            <span>Kelompok Praktikum</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-100 text-slate-600 font-tabular">{{ $classroom->groups->count() }}</span>
        </button>

        <button
            type="button"
            @click="switchTab('schedules')"
            :class="activeTab === 'schedules' ? 'border-[#0c3c26] text-[#0c3c26] font-semibold' : 'border-transparent text-slate-500 hover:text-slate-700 font-medium'"
            class="px-4 py-2.5 text-xs sm:text-sm border-b-2 transition-colors flex items-center gap-2 cursor-pointer"
        >
            <i data-lucide="calendar-days" class="w-4 h-4"></i>
            <span>Jadwal Pekan Ini</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] bg-slate-100 text-slate-600 font-tabular">{{ ($classroomWeekSchedules ?? collect())->count() }}</span>
        </button>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 1: ANGGOTA SISWA                                           -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'students'" class="space-y-4">
        <div class="bg-white border border-slate-200 rounded-xl p-3">
            <div
                x-data="{
                    search: @js($search ?? ''),
                    status: @js($currentStatus ?? ''),
                    groupId: @js((string) ($currentGroup ?? '')),
                    isTableLoading: false
                }"
                @turbo:submit-start.window="if ($event.detail?.form?.id === 'classroom-students-filter-form') isTableLoading = true"
                @turbo:submit-end.window="if ($event.detail?.form?.id === 'classroom-students-filter-form') isTableLoading = false"
            >
                <form
                    id="classroom-students-filter-form"
                    method="GET"
                    action="{{ route('classes.show', $classroom->id) }}"
                    data-turbo-frame="classroom_students_table"
                    data-turbo-action="advance"
                    class="flex flex-col sm:flex-row gap-3"
                >
                    <input type="hidden" name="tab" value="students">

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
                            aria-label="Cari siswa kelas"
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

                    <div class="sm:w-48">
                        <select
                            name="student_group_id"
                            x-model="groupId"
                            @change="$el.form.requestSubmit()"
                            class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-slate-700 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26] cursor-pointer"
                            aria-label="Filter kelompok praktikum"
                        >
                            <option value="">Semua Kelompok</option>
                            <option value="unassigned">Belum Masuk Kelompok</option>
                            @foreach($classroom->groups as $grp)
                                <option value="{{ $grp->id }}">{{ $grp->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </form>
            </div>
        </div>

        <turbo-frame id="classroom_students_table" target="_top" class="block">
            <!-- Floating / Sticky Action Bar saat Siswa Dipilih via Checkbox -->
            <div
                x-show="tableSelectedStudentIds.length > 0"
                x-cloak
                class="p-3 mb-3 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-900 flex flex-wrap items-center justify-between gap-3 shadow-xs"
            >
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center justify-center min-w-6 h-6 px-1.5 rounded-full bg-[#0c3c26] text-white text-xs font-bold font-tabular" x-text="tableSelectedStudentIds.length"></span>
                    <span class="text-xs font-semibold text-slate-800">Siswa dipilih dari tabel</span>
                </div>

                <form
                    :action="'{{ url('/classes/' . $classroom->id . '/groups') }}/' + tableTargetGroupId + '/bulk-allocate'"
                    method="POST"
                    class="flex items-center gap-2 flex-wrap"
                >
                    @csrf
                    <input type="hidden" name="redirect_to" value="{{ request()->fullUrlWithQuery(['tab' => 'students']) }}">
                    <template x-for="id in tableSelectedStudentIds" :key="id">
                        <input type="hidden" name="student_ids[]" :value="id">
                    </template>

                    <div class="flex items-center gap-1.5">
                        <label for="tableTargetGroupSelect" class="text-xs font-medium text-slate-600 shrink-0">Pindahkan ke:</label>
                        <select
                            id="tableTargetGroupSelect"
                            x-model="tableTargetGroupId"
                            required
                            class="text-xs bg-white border border-emerald-300 rounded-xl px-3 py-1.5 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 cursor-pointer font-medium"
                        >
                            <option value="">-- Pilih Kelompok Tujuan --</option>
                            @foreach($classroom->groups as $grp)
                                <option value="{{ $grp->id }}">{{ $grp->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <button
                        type="submit"
                        :disabled="!tableTargetGroupId"
                        class="px-3.5 py-1.5 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer flex items-center gap-1.5"
                    >
                        <i data-lucide="check" class="w-3.5 h-3.5"></i>
                        <span>Terapkan</span>
                    </button>

                    <button
                        type="button"
                        @click="tableSelectedStudentIds = []"
                        class="px-2.5 py-1.5 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-200/60 transition-colors cursor-pointer"
                    >
                        Batal
                    </button>
                </form>
            </div>

            <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="border-b border-slate-200/80 bg-slate-50/80 text-slate-500 font-semibold uppercase tracking-wider text-[11px]">
                                @if(empty($isSiswa))
                                    <th class="py-3 px-3 w-10 text-center">
                                        <input
                                            type="checkbox"
                                            @click="toggleTableSelectAll({{ json_encode($students->pluck('user_id')->all()) }})"
                                            :checked="{{ json_encode($students->pluck('user_id')->all()) }}.length > 0 && {{ json_encode($students->pluck('user_id')->all()) }}.every(id => tableSelectedStudentIds.includes(id))"
                                            class="w-4 h-4 rounded border-slate-300 text-[#0c3c26] focus:ring-[#0c3c26]/20 cursor-pointer align-middle"
                                            title="Pilih semua siswa di halaman ini"
                                        >
                                    </th>
                                @endif
                                <th class="py-3 px-4 w-12 text-center">No</th>
                                <th class="py-3 px-4">Nama Siswa</th>
                                <th class="py-3 px-4">NISN / NIS</th>
                                <th class="py-3 px-4">Kontak (WA)</th>
                                <th class="py-3 px-4">Kelompok Praktikum</th>
                                <th class="py-3 px-4">Status</th>
                                @if($canManageMasterClass ?? true)
                                    <th class="py-3 px-4 text-right">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($students as $idx => $profile)
                                @php
                                    $student = $profile->user;
                                @endphp
                                <tr class="hover:bg-slate-50/70 transition-colors">
                                    @if(empty($isSiswa))
                                        <td class="py-3 px-3 text-center">
                                            @if($student)
                                                <input
                                                    type="checkbox"
                                                    :value="{{ $student->id }}"
                                                    x-model="tableSelectedStudentIds"
                                                    class="w-4 h-4 rounded border-slate-300 text-[#0c3c26] focus:ring-[#0c3c26]/20 cursor-pointer align-middle"
                                                >
                                            @endif
                                        </td>
                                    @endif
                                    <td class="py-3 px-4 text-center text-slate-400 font-tabular">
                                        {{ $students->firstItem() + $idx }}
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-full bg-emerald-100 text-[#0c3c26] font-bold flex items-center justify-center text-xs shrink-0">
                                                {{ strtoupper(substr($student?->name ?? 'S', 0, 2)) }}
                                            </div>
                                            <div class="min-w-0">
                                                <p class="font-semibold text-slate-900 truncate">{{ $student?->name ?? '—' }}</p>
                                                <p class="text-[11px] text-slate-500 font-mono truncate">{{ $student?->email ?? '—' }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-3 px-4 font-mono text-slate-700">
                                        {{ $profile->identifier_number ?: '—' }}
                                    </td>
                                    <td class="py-3 px-4 font-mono text-slate-600">
                                        {{ $profile->phone ?: '—' }}
                                    </td>
                                    <td class="py-3 px-4">
                                        @if($profile->studentGroup)
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md text-[11px] font-medium bg-blue-50 text-blue-700 border border-blue-200/60">
                                                <i data-lucide="boxes" class="w-3 h-3 text-blue-500"></i>
                                                {{ $profile->studentGroup->name }}
                                            </span>
                                        @else
                                            <span class="text-slate-400 italic text-[11px]">Belum masuk kelompok</span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-4">
                                        @if($student?->is_active)
                                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200/60">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                Aktif
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                                <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                                Nonaktif
                                            </span>
                                        @endif
                                    </td>
                                    @if($canManageMasterClass ?? true)
                                        <td class="py-3 px-4 text-right">
                                            @if($student)
                                                <div class="flex items-center justify-end gap-1.5">
                                                    <button
                                                        type="button"
                                                        @click="openEditStudent(
                                                            {{ \Illuminate\Support\Js::from(['id' => $student->id, 'name' => $student->name, 'email' => $student->email, 'is_active' => (bool) $student->is_active]) }},
                                                            {{ \Illuminate\Support\Js::from(['identifier_number' => $profile->identifier_number, 'phone' => $profile->phone, 'classroom_id' => $profile->classroom_id, 'student_group_id' => $profile->student_group_id, 'assigned_kit_id' => $profile->assigned_kit_id, 'classroom' => ['department_id' => $classroom->department_id]]) }}
                                                        )"
                                                        class="p-1.5 rounded-lg text-slate-400 hover:text-[#0c3c26] hover:bg-emerald-50 transition-colors cursor-pointer"
                                                        title="Edit Siswa"
                                                    >
                                                        <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                                    </button>
                                                    @if(empty($isSiswa))
                                                        <button
                                                            type="button"
                                                            @click="$dispatch('open-confirm-modal', {
                                                                actionUrl: '{{ route('classes.students.remove', [$classroom->id, $student->id]) }}',
                                                                method: 'DELETE',
                                                                theme: 'warning',
                                                                countdown: 0,
                                                                title: 'Keluarkan Siswa dari Kelas',
                                                                badge: 'Pelepasan Anggota',
                                                                itemName: '{{ $student->name }} ({{ $classroom->name }})',
                                                                itemDetails: 'Siswa akan dikeluarkan dari rombel kelas ini. Akun siswa TETAP AMAN dan tidak terhapus dari sekolah.',
                                                                confirmText: 'Ya, Keluarkan Siswa'
                                                            })"
                                                            class="p-1.5 rounded-lg text-rose-500 hover:text-rose-700 hover:bg-rose-50 transition-colors cursor-pointer"
                                                            title="Keluarkan dari kelas"
                                                        >
                                                            <i data-lucide="user-minus" class="w-3.5 h-3.5"></i>
                                                        </button>
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ ($canManageMasterClass ?? true) ? 8 : (empty($isSiswa) ? 7 : 6) }}" class="py-12 text-center text-slate-400">
                                         <i data-lucide="users" class="w-8 h-8 mx-auto text-slate-300 mb-2"></i>
                                         @if(!empty($search) || !empty($currentStatus) || !empty($currentGroup))
                                             <p class="font-medium text-slate-600">Tidak ada siswa yang cocok</p>
                                             <p class="text-[11px] text-slate-400 mt-0.5">Coba ubah kata kunci pencarian atau filter.</p>
                                         @else
                                             <p class="font-medium text-slate-600">Belum ada siswa di kelas {{ $classroom->name }}</p>
                                             <p class="text-[11px] text-slate-400 mt-0.5">
                                                 {{ ($canManageMasterClass ?? true)
                                                     ? 'Klik tombol "+ Tambah Siswa ke Kelas Ini" di atas untuk mendaftarkan siswa pertama.'
                                                     : 'Admin sekolah belum menambahkan siswa ke kelas ini.' }}
                                             </p>
                                         @endif
                                     </td>
                                 </tr>
                             @endforelse
                        </tbody>
                    </table>
                </div>

                <x-table-pagination :paginator="$students" />
            </div>
        </turbo-frame>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 2: KELOMPOK PRAKTIKUM & TRAINER KIT                        -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'groups'" x-cloak class="space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 rounded-xl bg-white border border-slate-200/80 shadow-2xs">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Kelompok Kerja Laboratorium</h3>
                <p class="text-xs text-slate-500 mt-0.5">Bagi siswa kelas {{ $classroom->name }} ke dalam kelompok kerja praktikum (alokasi Unit Trainer Kit diatur di Jadwal Praktikum).</p>
            </div>
            @if($canManageGroups ?? true)
                <button
                    type="button"
                    @click="showGroupModal = true"
                    class="px-3.5 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs flex items-center gap-1.5 transition-colors shadow-2xs self-start sm:self-auto cursor-pointer"
                >
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    <span>Tambah Kelompok Praktikum</span>
                </button>
            @endif
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
            @forelse($classroom->groups as $grp)
                @php
                    $groupMembers = $grp->profiles
                        ->filter(fn ($p) => $p->user !== null)
                        ->map(fn ($p) => ['id' => $p->user_id, 'name' => $p->user->name])
                        ->values();
                @endphp
                <div class="rounded-2xl bg-white border border-slate-200/80 shadow-2xs p-4 sm:p-5 space-y-4 flex flex-col justify-between">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h4 class="font-bold text-slate-900 text-sm sm:text-base truncate">{{ $grp->name }}</h4>
                            </div>
                            @if($canManageGroups ?? true)
                                <div class="flex items-center gap-1 shrink-0">
                                    <button
                                        type="button"
                                        @click="openEditGroup({{ json_encode($grp) }})"
                                        class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                                        title="Edit Kelompok"
                                    >
                                        <i data-lucide="edit-3" class="w-4 h-4"></i>
                                    </button>
                                    <button
                                        type="button"
                                        @click="$dispatch('open-confirm-modal', {
                                            actionUrl: '{{ route('groups.destroy', $grp->id) }}',
                                            method: 'DELETE',
                                            theme: 'warning',
                                            countdown: 0,
                                            title: 'Hapus Kelompok Praktikum',
                                            badge: 'Pembubaran Kelompok',
                                            itemName: '{{ $grp->name }}',
                                            itemDetails: '{{ $grp->schedules_count > 0 ? "Kelompok ini terhubung ke {$grp->schedules_count} jadwal; jadwal akan dilepaskan dari kelompok. " : "" }}Seluruh siswa anggota kelompok akan otomatis dilepaskan dan tetap berada di dalam kelas ini.',
                                            confirmText: 'Ya, Hapus Kelompok'
                                        })"
                                        class="p-1.5 rounded-lg text-rose-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                        title="Hapus Kelompok"
                                    >
                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                    </button>
                                </div>
                            @endif
                        </div>

                        <!-- Ringkasan Ketua & Anggota Kelompok -->
                        <div class="space-y-2 pt-2 border-t border-slate-100">
                            <div class="flex items-center justify-between gap-2 text-xs py-1.5 px-2.5 rounded-lg bg-slate-50 border border-slate-100">
                                <span class="text-slate-500 font-medium shrink-0">Ketua</span>
                                @if($grp->leader)
                                    <span class="font-semibold text-slate-800 truncate">{{ $grp->leader->name }}</span>
                                @else
                                    <span class="text-slate-400 italic">Belum dipilih</span>
                                @endif
                            </div>

                            <button
                                type="button"
                                @click="openMembersModal({{ $grp->id }}, @js($grp->name), {{ $grp->leader_id ?: 'null' }}, @js($groupMembers))"
                                class="w-full flex items-center justify-between gap-2 text-xs py-1.5 px-2.5 rounded-lg bg-white hover:bg-slate-50 border border-slate-200/80 text-slate-700 transition-colors cursor-pointer"
                            >
                                <span class="font-medium flex items-center gap-1.5">
                                    <i data-lucide="users" class="w-3.5 h-3.5 text-slate-400"></i>
                                    <span>Anggota ({{ $grp->profiles->count() }} Siswa)</span>
                                </span>
                                <span class="text-[11px] font-semibold text-emerald-700">Lihat</span>
                            </button>
                        </div>
                    </div>

                    @if($canManageGroups ?? true)
                        <div class="space-y-2 pt-1">
                            <button
                                type="button"
                                @click="openLeaderModal({{ $grp->id }}, @js($grp->name), {{ $grp->leader_id ?: 'null' }}, @js($groupMembers))"
                                @disabled($groupMembers->isEmpty())
                                class="w-full py-2 px-3 rounded-xl text-xs font-semibold border transition-colors text-center flex items-center justify-center gap-1.5 shadow-2xs {{ $groupMembers->isEmpty() ? 'bg-slate-50 text-slate-400 border-slate-200 cursor-not-allowed' : 'text-amber-800 bg-amber-50 hover:bg-amber-100 border-amber-200/80 cursor-pointer' }}"
                                title="{{ $groupMembers->isEmpty() ? 'Tambahkan anggota terlebih dahulu untuk memilih ketua' : 'Pilih atau ganti ketua dari anggota kelompok ini' }}"
                            >
                                <i data-lucide="crown" class="w-3.5 h-3.5"></i>
                                <span>{{ $grp->leader_id ? 'Ganti Ketua Kelompok' : 'Pilih Ketua Kelompok' }}</span>
                            </button>

                            <button
                                type="button"
                                @click="openAllocateModal({{ $grp->id }}, '{{ $grp->name }}')"
                                class="w-full py-2.5 px-3 rounded-xl text-xs font-semibold text-[#0c3c26] bg-emerald-50 hover:bg-emerald-100 border border-emerald-200/80 transition-colors text-center flex items-center justify-center gap-1.5 cursor-pointer shadow-2xs"
                            >
                                <i data-lucide="check-square" class="w-4 h-4 text-emerald-700"></i>
                                <span>Tambah Anggota</span>
                            </button>
                        </div>
                    @endif
                </div>
            @empty
                <div class="col-span-full py-12 px-6 rounded-2xl bg-white border border-slate-200/80 text-center space-y-3">
                    <div class="w-12 h-12 rounded-2xl bg-slate-100 flex items-center justify-center mx-auto text-slate-500">
                        <i data-lucide="boxes" class="w-6 h-6"></i>
                    </div>
                    <div class="space-y-1">
                        <h3 class="font-bold text-slate-800 text-sm">Belum ada kelompok praktikum</h3>
                        <p class="text-xs text-slate-500 max-w-sm mx-auto">
                            {{ ($canManageGroups ?? true)
                                ? 'Buat kelompok praktikum (contoh: Kelompok 1, Kelompok 2) untuk mengalokasikan Unit Trainer Kit.'
                                : 'Guru atau Admin Sekolah belum membentuk kelompok praktikum untuk kelas ini.' }}
                        </p>
                    </div>
                    @if($canManageGroups ?? true)
                        <button
                            type="button"
                            @click="showGroupModal = true"
                            class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs inline-flex items-center gap-1.5 transition-colors shadow-2xs"
                        >
                            <i data-lucide="plus" class="w-4 h-4"></i>
                            <span>Tambah Kelompok Praktikum</span>
                        </button>
                    @endif
                </div>
            @endforelse
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- TAB 3: JADWAL PRAKTIKUM KELAS PEKAN INI                        -->
    <!-- ============================================================== -->
    <div x-show="activeTab === 'schedules'" x-cloak class="space-y-4">
        <div class="p-4 sm:p-5 rounded-2xl bg-white border border-slate-200/90 shadow-xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-3.5">
                <div>
                    <h2 class="text-sm font-bold text-slate-900">
                        Jadwal Praktikum Kelas {{ $classroom->name }} — Pekan Ini
                    </h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Alokasi penggunaan laboratorium &amp; Unit Trainer Kit untuk kelas ini (Senin–Minggu WIB).
                    </p>
                </div>
                <a
                    href="{{ route('schedules.index', ['classroom_id' => $classroom->id]) }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white text-xs font-semibold transition-colors shadow-2xs shrink-0"
                >
                    <i data-lucide="calendar-range" class="w-3.5 h-3.5"></i>
                    <span>Kelola di Kalender Lengkap</span>
                    <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                </a>
            </div>

            @if(($classroomWeekSchedules ?? collect())->isNotEmpty())
                <div class="overflow-x-auto border border-slate-200/80 rounded-xl">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-50/80 text-slate-600 font-semibold">
                                <th class="py-2.5 px-3 whitespace-nowrap">Hari &amp; Tanggal</th>
                                <th class="py-2.5 px-3 whitespace-nowrap">Jam (WIB)</th>
                                <th class="py-2.5 px-3">Agenda &amp; Modul</th>
                                <th class="py-2.5 px-3 whitespace-nowrap">Sasaran</th>
                                <th class="py-2.5 px-3 whitespace-nowrap">Unit Trainer Kit</th>
                                <th class="py-2.5 px-3 whitespace-nowrap">Pengampu</th>
                                <th class="py-2.5 px-3 text-right whitespace-nowrap">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($classroomWeekSchedules as $sched)
                                @php
                                    $sStatus = $sched->getAttribute('session_status') ?? 'upcoming';
                                @endphp
                                <tr class="hover:bg-slate-50/60 transition-colors">
                                    <td class="py-3 px-3 whitespace-nowrap font-medium text-slate-800">
                                        {{ $sched->activity_date ? $sched->activity_date->locale('id')->translatedFormat('l, d/m/Y') : '—' }}
                                    </td>
                                    <td class="py-3 px-3 whitespace-nowrap font-tabular font-semibold text-slate-800">
                                        {{ substr($sched->start_time ?? '', 0, 5) }}–{{ substr($sched->end_time ?? '', 0, 5) }}
                                    </td>
                                    <td class="py-3 px-3">
                                        <div class="font-semibold text-slate-900">{{ $sched->title }}</div>
                                        @if($sched->modulePracticum)
                                            <a href="{{ route('modules.show', $sched->modulePracticum->id) }}" class="text-[11px] text-emerald-700 hover:underline inline-flex items-center gap-1 mt-0.5">
                                                <span>Modul #{{ $sched->modulePracticum->meeting_number }}: {{ $sched->modulePracticum->title }}</span>
                                            </a>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3 whitespace-nowrap">
                                        @if($sched->studentGroup)
                                            <span class="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-800 border border-indigo-200 text-[11px] font-medium">
                                                {{ $sched->studentGroup->name }}
                                            </span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200 text-[11px] font-medium">
                                                Seluruh Kelas
                                            </span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3 whitespace-nowrap">
                                        @if($sched->device)
                                            <a
                                                href="{{ route('iot.index', array_filter(['device_id' => $sched->device->id, 'media_slot' => $sched->media_slot])) }}"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-100 hover:bg-emerald-50 text-slate-800 hover:text-emerald-800 border border-slate-200 font-mono text-[11px] font-semibold transition-colors"
                                            >
                                                <span>{{ $sched->device->code }}@if($sched->media_slot) · M{{ $sched->media_slot }}@endif</span>
                                                <i data-lucide="arrow-up-right" class="w-3 h-3"></i>
                                            </a>
                                        @else
                                            <span class="text-slate-400 italic text-[11px]">Tanpa Unit Kit</span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3 whitespace-nowrap text-slate-600">
                                        {{ $sched->lead_teacher?->name ?? '—' }}
                                    </td>
                                    <td class="py-3 px-3 whitespace-nowrap text-right">
                                        @if($sStatus === 'running')
                                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-semibold">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>Berlangsung
                                            </span>
                                        @elseif($sStatus === 'finished')
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 border border-slate-200 text-[10px] font-medium">
                                                Selesai
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-medium">
                                                Akan Datang
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="py-10 text-center space-y-2.5 border border-dashed border-slate-200 rounded-xl bg-slate-50/40">
                    <div class="w-11 h-11 rounded-2xl bg-white border border-slate-200 text-slate-400 flex items-center justify-center mx-auto">
                        <i data-lucide="calendar-x" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-slate-800">Belum Ada Jadwal Praktikum Pekan Ini</h3>
                        <p class="text-xs text-slate-500 mt-0.5 max-w-md mx-auto">
                            Belum ada sesi praktikum terjadwal untuk kelas {{ $classroom->name }} pada pekan berjalan. Tambahkan jadwal melalui menu Kalender Praktikum.
                        </p>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: TAMBAH SISWA KE KELAS (BARU ATAU ALOKASI DARI SEKOLAH)   -->
    <!-- ============================================================== -->
    <div
        x-show="showAddStudentModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Tambah Siswa ke Kelas</h3>
                    <p class="text-xs text-slate-500">Target kelas: <strong>{{ $classroom->name }}</strong></p>
                </div>
                <button type="button" @click="showAddStudentModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <!-- Segmented Control: Pilihan Mode Tambah -->
            <div class="flex rounded-xl bg-slate-100 p-1 text-xs font-semibold">
                <button
                    type="button"
                    @click="addStudentMode = 'new'"
                    class="flex-1 py-1.5 px-3 rounded-lg transition-colors cursor-pointer text-center"
                    :class="addStudentMode === 'new' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500 hover:text-slate-800'"
                >
                    + Buat Akun Baru
                </button>
                <button
                    type="button"
                    @click="addStudentMode = 'existing'"
                    class="flex-1 py-1.5 px-3 rounded-lg transition-colors cursor-pointer text-center"
                    :class="addStudentMode === 'existing' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500 hover:text-slate-800'"
                >
                    Pilih Siswa Sekolah
                    @if(isset($unassignedStudents) && $unassignedStudents->isNotEmpty())
                        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] bg-emerald-100 text-[#0c3c26]">{{ $unassignedStudents->count() }}</span>
                    @endif
                </button>
            </div>

            <!-- Form Opsi 1: Pendaftaran Akun Siswa Baru -->
            <div x-show="addStudentMode === 'new'">
                <form method="POST" action="{{ route('classes.students.storeDirect', $classroom->id) }}" class="space-y-3.5">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap Siswa *</label>
                        <input type="text" name="name" required placeholder="Contoh: Muhammad Rizki" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Alamat Email *</label>
                        <input type="email" name="email" required placeholder="rizki@siswa.smk.id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none font-mono">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">NISN / NIS</label>
                            <input type="text" name="identifier_number" placeholder="00xxxxxxxx" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none font-mono">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor Kontak (WA)</label>
                            <input type="text" name="phone" placeholder="08xxxxxxxxxx" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none font-mono">
                        </div>
                    </div>

                    <div class="pt-2 flex items-center justify-end gap-2">
                        <button type="button" @click="showAddStudentModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100 cursor-pointer">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs cursor-pointer">Daftarkan & Masukkan ke Kelas</button>
                    </div>
                </form>
            </div>

            <!-- Form Opsi 2: Alokasi Siswa Terdaftar (Belum Masuk Kelas) -->
            <div x-show="addStudentMode === 'existing'" x-cloak>
                <form :action="'{{ url('/students') }}/' + selectedExistingStudentId + '/allocation'" method="POST" class="space-y-3.5">
                    @csrf
                    <input type="hidden" name="classroom_id" value="{{ $classroom->id }}">

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Pilih Siswa (Belum Memiliki Kelas) *</label>
                        @if(isset($unassignedStudents) && $unassignedStudents->isNotEmpty())
                            <select x-model="selectedExistingStudentId" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                                <option value="">-- Pilih Siswa Sekolah --</option>
                                @foreach ($unassignedStudents as $unassigned)
                                    <option value="{{ $unassigned->id }}">{{ $unassigned->name }} (NIS: {{ $unassigned->profile?->identifier_number ?: '—' }} • {{ $unassigned->email }})</option>
                                @endforeach
                            </select>
                            <p class="text-[11px] text-slate-400 mt-1.5">Siswa yang dipilih akan otomatis dimasukkan ke dalam rombel kelas <strong>{{ $classroom->name }}</strong>.</p>
                        @else
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/60 text-slate-500 text-xs text-center space-y-1">
                                <p class="font-semibold text-slate-700">Semua siswa sudah memiliki kelas</p>
                                <p class="text-[11px] text-slate-400">Tidak ada siswa aktif yang berstatus belum memiliki kelas di sekolah ini. Gunakan tab <strong>Buat Akun Baru</strong> jika ingin mendaftarkan siswa baru.</p>
                            </div>
                        @endif
                    </div>

                    <div class="pt-2 flex items-center justify-end gap-2">
                        <button type="button" @click="showAddStudentModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100 cursor-pointer">Batal</button>
                        <button type="submit" :disabled="!selectedExistingStudentId" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs disabled:opacity-50 cursor-pointer">Alokasikan ke Kelas Ini</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: TETAPKAN / GANTI GURU PEMBIMBING                         -->
    <!-- ============================================================== -->
    <div
        x-show="showHomeroomModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Penetapan Guru Pembimbing</h3>
                    <p class="text-xs text-slate-500">Pilih guru pembimbing untuk kelas <strong>{{ $classroom->name }}</strong></p>
                </div>
                <button type="button" @click="showHomeroomModal = false" class="text-slate-400 hover:text-slate-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('classes.homeroom.update', $classroom->id) }}" class="space-y-3.5">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Pilih Guru Pembimbing *</label>
                    <select name="homeroom_teacher_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                        <option value="">-- Kosongkan Guru Pembimbing --</option>
                        @foreach ($teachers as $teacher)
                            @php($guidedCount = $teacher->relationLoaded('homeroomClassrooms') ? $teacher->homeroomClassrooms->count() : 0)
                            <option value="{{ $teacher->id }}" {{ (string) $classroom->homeroom_teacher_id === (string) $teacher->id ? 'selected' : '' }}>
                                {{ $teacher->name }}@if ($guidedCount > 0) — Membimbing {{ $guidedCount }} kelas @endif
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="showHomeroomModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: TAMBAH KELOMPOK PRAKTIKUM                                -->
    <!-- ============================================================== -->
    <div
        x-show="showGroupModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between">
                <h3 class="font-bold text-slate-900 text-base">Tambah Kelompok Praktikum</h3>
                <button type="button" @click="showGroupModal = false" class="text-slate-400 hover:text-slate-600">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('classes.groups.store', $classroom->id) }}" class="space-y-3.5">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Kelompok *</label>
                    <input type="text" name="name" required placeholder="Contoh: Kelompok 1 (Bedengan A)" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan</label>
                    <textarea name="notes" rows="2" placeholder="Komoditas fokus, bedengan, dll..." class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none resize-none"></textarea>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="showGroupModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs">Simpan Kelompok</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: EDIT KELOMPOK PRAKTIKUM                                  -->
    <!-- ============================================================== -->
    <div
        x-show="showEditGroupModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between">
                <h3 class="font-bold text-slate-900 text-base">Edit Kelompok Praktikum</h3>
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
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan</label>
                    <textarea name="notes" x-model="editGroupData.notes" rows="2" placeholder="Komoditas fokus, bedengan, dll..." class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none resize-none"></textarea>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="showEditGroupModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Pilih Ketua Kelompok (Hanya Anggota Kelompok) -->
    <div x-show="showLeaderModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-200 space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-base font-bold text-slate-900">Pilih Ketua Kelompok</h3>
                    <p class="text-xs text-slate-500 mt-0.5" x-text="'Kelompok: ' + leaderGroupData.name"></p>
                </div>
                <button type="button" @click="showLeaderModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
            </div>
            <form :action="'{{ url('/groups') }}/' + leaderGroupData.id + '/leader'" method="POST" class="space-y-4">
                @csrf
                @method('PATCH')
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Ketua Kelompok (Anggota Aktif)</label>
                    <select name="leader_id" x-model="leaderGroupData.leader_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                        <option value="">-- Tanpa Ketua --</option>
                        <template x-for="member in leaderGroupData.members" :key="member.id">
                            <option :value="String(member.id)" x-text="member.name"></option>
                        </template>
                    </select>
                    <p class="text-[11px] text-slate-400 mt-1">Hanya siswa yang sudah tergabung di kelompok ini yang dapat dipilih sebagai ketua.</p>
                </div>

                <div class="pt-1 flex items-center justify-end gap-2">
                    <button type="button" @click="showLeaderModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100 cursor-pointer">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs cursor-pointer">Simpan Ketua</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Daftar Anggota Kelompok -->
    <div x-show="showMembersModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-slate-200 space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-base font-bold text-slate-900">Anggota Kelompok</h3>
                    <p class="text-xs text-slate-500 mt-0.5" x-text="membersGroupData.name + ' (' + membersGroupData.members.length + ' Siswa)'"></p>
                </div>
                <button type="button" @click="showMembersModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
            </div>

            <div class="max-h-72 overflow-y-auto space-y-1.5 pr-1">
                <template x-if="membersGroupData.members.length === 0">
                    <p class="text-xs text-slate-400 italic py-4 text-center">Belum ada anggota di kelompok ini.</p>
                </template>
                <template x-for="member in membersGroupData.members" :key="member.id">
                    <div class="flex items-center justify-between gap-2 text-xs py-2 px-3 rounded-xl bg-slate-50 border border-slate-100">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="font-medium text-slate-800 truncate" x-text="member.name"></span>
                            <template x-if="membersGroupData.leader_id === member.id">
                                <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-semibold shrink-0">Ketua</span>
                            </template>
                        </div>
                        @if(empty($isSiswa))
                            <button
                                type="button"
                                @click="showMembersModal = false; $dispatch('open-confirm-modal', {
                                    actionUrl: '{{ url('/students') }}/' + member.id + '/unassign-group?redirect_to={{ urlencode(route('classes.show', array_filter(['classroom' => $classroom->id, 'tab' => 'groups', 'school_id' => !empty($isSuperuser) ? $classroom->school_id : null]))) }}',
                                    method: 'POST',
                                    theme: 'warning',
                                    countdown: 0,
                                    title: 'Keluarkan Siswa dari Kelompok',
                                    badge: 'Pelepasan Anggota',
                                    itemName: member.name + ' (' + membersGroupData.name + ')',
                                    itemDetails: 'Siswa akan dikeluarkan dari kelompok kerja ini dan statusnya menjadi belum teralokasi ke kelompok manapun di kelas.',
                                    confirmText: 'Ya, Lepas dari Kelompok'
                                })"
                                class="text-slate-400 hover:text-rose-600 text-xs px-1.5 py-0.5 rounded hover:bg-rose-50 cursor-pointer shrink-0"
                                title="Keluarkan dari kelompok"
                            >×</button>
                        @endif
                    </div>
                </template>
            </div>

            <div class="pt-1 flex items-center justify-end">
                <button type="button" @click="showMembersModal = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: MASUKKAN SISWA KE KELOMPOK (BULK CHECKBOX ALLOCATION)    -->
    <!-- ============================================================== -->
    <div
        x-show="showAllocateStudentModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-lg w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Alokasikan Siswa ke Kelompok</h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Target Kelompok: <strong class="text-[#0c3c26]" x-text="targetGroup.name"></strong> • Kelas {{ $classroom->name }}
                    </p>
                </div>
                <button type="button" @click="showAllocateStudentModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <!-- Filter Cepat & Pencarian Siswa -->
            <div class="space-y-2.5">
                <div class="flex items-center gap-2">
                    <div class="relative flex-1">
                        <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                        <input
                            type="text"
                            x-model="modalSearch"
                            placeholder="Cari nama, NIS, atau email siswa..."
                            class="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none"
                        >
                    </div>

                    <div class="flex rounded-xl bg-slate-100 p-0.5 text-xs font-semibold shrink-0">
                        <button
                            type="button"
                            @click="modalFilter = 'unassigned'"
                            :class="modalFilter === 'unassigned' ? 'bg-white text-emerald-800 shadow-2xs' : 'text-slate-500 hover:text-slate-800'"
                            class="py-1.5 px-2.5 rounded-lg transition-colors cursor-pointer"
                        >
                            Belum Berkelompok
                        </button>
                        <button
                            type="button"
                            @click="modalFilter = 'all'"
                            :class="modalFilter === 'all' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500 hover:text-slate-800'"
                            class="py-1.5 px-2.5 rounded-lg transition-colors cursor-pointer"
                        >
                            Semua Siswa
                        </button>
                    </div>
                </div>

                <div class="flex items-center justify-between text-xs px-1">
                    <button
                        type="button"
                        @click="toggleSelectAll()"
                        class="text-[#0c3c26] hover:underline font-semibold flex items-center gap-1 cursor-pointer"
                    >
                        <i data-lucide="check-square" class="w-3.5 h-3.5"></i>
                        <span x-text="filteredPoolStudents.length > 0 && filteredPoolStudents.every(s => selectedStudentIds.map(Number).includes(Number(s.id))) ? 'Batalkan Semua' : 'Pilih Semua (' + filteredPoolStudents.length + ')'"></span>
                    </button>
                    <span class="text-slate-400">
                        <strong class="text-slate-800" x-text="selectedStudentIds.length"></strong> siswa dipilih
                    </span>
                </div>
            </div>

            <form :action="'{{ url('/classes/' . $classroom->id . '/groups') }}/' + targetGroup.id + '/bulk-allocate'" method="POST" class="space-y-4">
                @csrf
                <input type="hidden" name="redirect_to" value="{{ route('classes.show', array_filter(['classroom' => $classroom->id, 'tab' => 'groups', 'school_id' => !empty($isSuperuser) ? $classroom->school_id : null])) }}">

                <!-- List Siswa Checkbox -->
                <div class="max-h-64 overflow-y-auto divide-y divide-slate-100 border border-slate-200 rounded-xl bg-slate-50/50">
                    <template x-for="stu in filteredPoolStudents" :key="stu.id">
                        <label class="flex items-center gap-3 p-3 hover:bg-white transition-colors cursor-pointer select-none">
                            <input
                                type="checkbox"
                                name="student_ids[]"
                                :value="stu.id"
                                x-model.number="selectedStudentIds"
                                class="w-4 h-4 rounded border-slate-300 text-[#0c3c26] focus:ring-[#0c3c26]/20 cursor-pointer"
                            >
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="text-xs font-bold text-slate-800 truncate" x-text="stu.name"></span>
                                    <template x-if="stu.student_group_id">
                                        <span
                                            :class="stu.student_group_id == targetGroup.id ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-700 border-amber-200'"
                                            class="px-1.5 py-0.5 rounded text-[10px] font-medium border shrink-0"
                                            x-text="stu.student_group_id == targetGroup.id ? 'Anggota Kelompok Ini' : 'Kelompok: ' + (stu.group_name || 'Lain')"
                                        ></span>
                                    </template>
                                    <template x-if="!stu.student_group_id">
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-medium bg-slate-100 text-slate-600 border border-slate-200 shrink-0">
                                            Belum Ada Kelompok
                                        </span>
                                    </template>
                                </div>
                                <div class="text-[11px] text-slate-400 mt-0.5 truncate" x-text="stu.identifier_number ? 'NIS: ' + stu.identifier_number : 'NIS belum tercatat'"></div>
                            </div>
                        </label>
                    </template>

                    <div x-show="filteredPoolStudents.length === 0" class="py-8 text-center text-slate-400 space-y-1">
                        <i data-lucide="user-x" class="w-6 h-6 mx-auto text-slate-300"></i>
                        <p class="text-xs font-medium text-slate-600">Tidak ada siswa yang sesuai</p>
                        <p class="text-[11px] text-slate-400">Semua siswa mungkin sudah memiliki kelompok atau tidak cocok dengan filter pencarian.</p>
                    </div>
                </div>

                <div class="pt-2 flex items-center justify-between border-t border-slate-100">
                    <span class="text-xs text-slate-500">
                        Total terpilih: <strong class="text-slate-800 font-tabular" x-text="selectedStudentIds.length"></strong>
                    </span>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="showAllocateStudentModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100 cursor-pointer">Batal</button>
                        <button
                            type="submit"
                            :disabled="selectedStudentIds.length === 0"
                            class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer flex items-center gap-1.5"
                        >
                            <i data-lucide="user-plus" class="w-3.5 h-3.5"></i>
                            <span>Masukkan <span x-text="selectedStudentIds.length || ''"></span> Siswa Terpilih</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- ============================================================== -->
    <!-- MODAL: EDIT DATA SISWA                                         -->
    <!-- ============================================================== -->
    <div
        x-show="showEditStudentModal"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
    >
        <div class="bg-white rounded-2xl max-w-lg w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="font-bold text-slate-900 text-base">Edit Data Siswa</h3>
                    <p class="text-xs text-slate-500">Perbarui identitas dan status akun siswa</p>
                </div>
                <button type="button" @click="showEditStudentModal = false" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <form :action="'{{ url('/master-data/siswa') }}/' + editStudentData.id" method="POST" class="space-y-3.5">
                @csrf
                @method('PUT')
                <input type="hidden" name="redirect_to" value="{{ request()->fullUrlWithQuery(['tab' => 'students']) }}">
                <input type="hidden" name="department_id" :value="editStudentData.department_id">
                <input type="hidden" name="classroom_id" :value="editStudentData.classroom_id">
                <input type="hidden" name="student_group_id" :value="editStudentData.student_group_id">
                <input type="hidden" name="assigned_kit_id" :value="editStudentData.assigned_kit_id">

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap *</label>
                        <input type="text" name="name" x-model="editStudentData.name" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Alamat Email *</label>
                        <input type="email" name="email" x-model="editStudentData.email" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">NISN / NIS</label>
                        <input type="text" name="identifier_number" x-model="editStudentData.identifier_number" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Nomor Kontak (WA)</label>
                        <input type="text" name="phone" x-model="editStudentData.phone" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                    </div>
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
                    <button type="button" @click="showEditStudentModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-50 font-semibold text-xs transition-colors cursor-pointer">
                        Batal
                    </button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs transition-colors shadow-2xs cursor-pointer">
                        Perbarui Data
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Konfirmasi Hapus dengan Countdown 5 Detik -->
    <x-delete-confirm-modal />
</div>
@endsection
