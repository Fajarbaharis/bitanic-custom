{{-- LEVEL 3: RUANG KERJA KELAS (CLASS WORKSPACE) --}}
<div class="space-y-6">
    <!-- Class Hero & Homeroom Card -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <!-- Card 1: Informasi Guru Pembimbing -->
        <div class="md:col-span-2 p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 rounded-2xl bg-indigo-50 border border-indigo-100 flex items-center justify-center shrink-0">
                    <i data-lucide="graduation-cap" class="w-6 h-6 text-indigo-600"></i>
                </div>
                <div>
                    <div class="text-[11px] font-semibold text-indigo-600 uppercase tracking-wider">Guru Pembimbing</div>
                    @if($selectedClassroom->homeroomTeacher)
                        <div class="text-base font-bold text-slate-900 mt-0.5">{{ $selectedClassroom->homeroomTeacher->name }}</div>
                        <div class="text-xs text-slate-500 font-mono mt-0.5">{{ $selectedClassroom->homeroomTeacher->email }}</div>
                    @else
                        <div class="text-sm font-semibold text-slate-400 mt-0.5 italic">Belum ada guru pembimbing yang ditugaskan</div>
                        <div class="text-[11px] text-slate-400 mt-0.5">Tetapkan guru pembimbing untuk mendampingi kelas ini.</div>
                    @endif
                </div>
            </div>

            <div class="flex items-center gap-2 shrink-0 flex-wrap">
                <a
                    href="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'department_id' => $selectedDepartment?->id ?? $selectedClassroom->department_id]) }}"
                    class="px-3 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 font-semibold text-xs flex items-center gap-1.5 transition-colors border border-slate-200/80 shadow-2xs"
                >
                    <i data-lucide="arrow-left" class="w-3.5 h-3.5 text-slate-500"></i>
                    <span>Kembali ke Daftar Kelas</span>
                </a>

                <button
                    type="button"
                    @click="showHomeroomModal = true"
                    class="px-3.5 py-2 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-semibold flex items-center gap-1.5 transition-colors border border-indigo-200/60 cursor-pointer"
                >
                    <i data-lucide="user-check" class="w-3.5 h-3.5"></i>
                    <span>{{ $selectedClassroom->homeroomTeacher ? 'Ganti Guru Pembimbing' : 'Tetapkan Guru Pembimbing' }}</span>
                </button>
            </div>
        </div>

        <!-- Card 2: Metrik Singkat Kelas -->
        <div class="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-2xs flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Kapasitas Kelas</span>
                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-emerald-50 text-emerald-800 border border-emerald-200/60">
                    {{ $selectedClassroom->departmentProgram?->code ?? 'ATPH' }}
                </span>
            </div>
            <div class="py-2">
                <div class="text-2xl font-bold text-slate-900 font-tabular">
                    {{ $selectedClassroom->profiles->count() }} <span class="text-xs font-normal text-slate-500">Siswa Terdaftar</span>
                </div>
                <div class="text-xs text-slate-500 mt-0.5">
                    Terbagi dalam <strong class="font-tabular text-slate-800">{{ $selectedClassroom->groups->count() }}</strong> kelompok kerja lab
                </div>
            </div>
            <div class="text-[11px] text-slate-400 border-t border-slate-100 pt-2 font-tabular">
                Tahun Ajaran: {{ $selectedClassroom->academic_year }}
            </div>
        </div>
    </div>

    <!-- Workspace Sub-tabs Navigation -->
    <div class="border-b border-slate-200">
        <nav class="flex space-x-4" aria-label="Tabs Ruang Kelas">
            <button
                type="button"
                @click="classWorkspaceTab = 'students'"
                :class="classWorkspaceTab === 'students' ? 'border-[#0c3c26] text-[#0c3c26] font-bold' : 'border-transparent text-slate-500 hover:text-slate-700 font-medium'"
                class="whitespace-nowrap py-3 px-1 border-b-2 text-xs sm:text-sm flex items-center gap-2 transition-colors cursor-pointer"
            >
                <i data-lucide="users" class="w-4 h-4"></i>
                <span>Siswa Praktikan di Kelas</span>
                <span class="px-2 py-0.5 text-xs rounded-full bg-slate-100 text-slate-600 font-tabular">
                    {{ $selectedClassroom->profiles->count() }}
                </span>
            </button>

            <button
                type="button"
                @click="classWorkspaceTab = 'groups'"
                :class="classWorkspaceTab === 'groups' ? 'border-[#0c3c26] text-[#0c3c26] font-bold' : 'border-transparent text-slate-500 hover:text-slate-700 font-medium'"
                class="whitespace-nowrap py-3 px-1 border-b-2 text-xs sm:text-sm flex items-center gap-2 transition-colors cursor-pointer"
            >
                <i data-lucide="boxes" class="w-4 h-4"></i>
                <span>Kelompok Praktikum</span>
                <span class="px-2 py-0.5 text-xs rounded-full bg-slate-100 text-slate-600 font-tabular">
                    {{ $selectedClassroom->groups->count() }}
                </span>
            </button>
        </nav>
    </div>

    <!-- SUB-TAB 1: SISWA PRAKTIKAN -->
    <div x-show="classWorkspaceTab === 'students'" class="space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-xl bg-white border border-slate-200/80 shadow-2xs">
            <div>
                <h3 class="text-xs font-semibold text-slate-800">Daftar Anggota Siswa (Kelas)</h3>
                <p class="text-[11px] text-slate-500">Siswa yang terdaftar aktif dalam kelas {{ $selectedClassroom->name }}.</p>
            </div>
            <button
                type="button"
                @click="showAddStudentModal = true"
                class="px-3.5 py-1.5 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs inline-flex items-center gap-1.5 transition-colors shadow-2xs cursor-pointer"
            >
                <i data-lucide="user-plus" class="w-4 h-4"></i>
                <span>+ Tambah Siswa ke Kelas Ini</span>
            </button>
        </div>

        <!-- Filter & Pencarian Siswa di Kelas (Realtime) -->
        <div
            class="bg-white border border-slate-200 rounded-xl p-3"
            x-data="{
                search: @js($studentQ ?? ''),
                status: @js($studentStatus ?? ''),
                groupId: @js((string) ($studentGroupFilter ?? '')),
                isTableLoading: false
            }"
            @turbo:submit-start.window="if ($event.detail?.form?.id === 'hub-classroom-students-filter-form') isTableLoading = true"
            @turbo:submit-end.window="if ($event.detail?.form?.id === 'hub-classroom-students-filter-form') isTableLoading = false"
        >
            <form
                id="hub-classroom-students-filter-form"
                method="GET"
                action="{{ route('master.schools.show', $school->id) }}"
                data-turbo-frame="hub_classroom_students_table"
                data-turbo-action="advance"
                class="flex flex-col sm:flex-row sm:items-center gap-3"
            >
                <input type="hidden" name="tab" value="classes">
                <input type="hidden" name="classroom_id" value="{{ $selectedClassroom->id }}">
                <input type="hidden" name="class_tab" value="students">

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
                        name="student_q"
                        x-model="search"
                        @input.debounce.450ms="$el.form.requestSubmit()"
                        placeholder="Cari nama siswa, NIS, atau email..."
                        class="w-full text-xs bg-slate-50 border border-slate-200 rounded-lg pl-9 pr-8 py-2 text-slate-800 placeholder-slate-400 focus:bg-white focus:outline-hidden focus:ring-1 focus:ring-[#0c3c26]"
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
                        name="student_status"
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
                        @foreach($selectedClassroom->groups as $grp)
                            <option value="{{ $grp->id }}">{{ $grp->name }}</option>
                        @endforeach
                    </select>
                </div>
            </form>
        </div>

        <turbo-frame id="hub_classroom_students_table" target="_top" class="block space-y-4">

        <!-- Floating / Sticky Action Bar saat Siswa Dipilih via Checkbox -->
        <div
            x-show="tableSelectedStudentIds.length > 0"
            x-cloak
            class="p-3 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-900 flex flex-wrap items-center justify-between gap-3 shadow-xs"
        >
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center justify-center min-w-6 h-6 px-1.5 rounded-full bg-[#0c3c26] text-white text-xs font-bold font-tabular" x-text="tableSelectedStudentIds.length"></span>
                <span class="text-xs font-semibold text-slate-800">Siswa dipilih dari tabel</span>
            </div>

            <form
                :action="'{{ url('/classes/' . $selectedClassroom->id . '/groups') }}/' + tableTargetGroupId + '/bulk-allocate'"
                method="POST"
                class="flex items-center gap-2 flex-wrap"
            >
                @csrf
                <input type="hidden" name="redirect_to" value="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'classroom_id' => $selectedClassroom->id, 'class_tab' => 'students']) }}">
                <template x-for="id in tableSelectedStudentIds" :key="id">
                    <input type="hidden" name="student_ids[]" :value="id">
                </template>

                <div class="flex items-center gap-1.5">
                    <label for="hubTargetGroupSelect" class="text-xs font-medium text-slate-600 shrink-0">Pindahkan ke:</label>
                    <select
                        id="hubTargetGroupSelect"
                        x-model="tableTargetGroupId"
                        required
                        class="text-xs bg-white border border-emerald-300 rounded-xl px-3 py-1.5 text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#0c3c26]/20 cursor-pointer font-medium"
                    >
                        <option value="">-- Pilih Kelompok Tujuan --</option>
                        @foreach($selectedClassroom->groups as $grp)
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
                            <th class="py-3 px-3 w-10 text-center">
                                <input
                                    type="checkbox"
                                    @click="toggleTableSelectAll({{ json_encode($classroomStudents ? $classroomStudents->pluck('user_id')->all() : []) }})"
                                    :checked="{{ json_encode($classroomStudents ? $classroomStudents->pluck('user_id')->all() : []) }}.length > 0 && {{ json_encode($classroomStudents ? $classroomStudents->pluck('user_id')->all() : []) }}.every(id => tableSelectedStudentIds.includes(id))"
                                    class="w-4 h-4 rounded border-slate-300 text-[#0c3c26] focus:ring-[#0c3c26]/20 cursor-pointer align-middle"
                                    title="Pilih semua siswa di halaman ini"
                                >
                            </th>
                            <th class="py-3 px-4 w-12 text-center">No</th>
                            <th class="py-3 px-4">Nama Siswa</th>
                            <th class="py-3 px-4">NISN / NIS</th>
                            <th class="py-3 px-4">Kontak (WA)</th>
                            <th class="py-3 px-4">Kelompok Praktikum</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($classroomStudents as $idx => $profile)
                            @php
                                $studentUser = $profile->user;
                                $group = $profile->studentGroup;
                            @endphp
                            <tr class="hover:bg-slate-50/70 transition-colors">
                                <td class="py-3 px-3 text-center">
                                    @if($studentUser)
                                        <input
                                            type="checkbox"
                                            :value="{{ $studentUser->id }}"
                                            x-model="tableSelectedStudentIds"
                                            class="w-4 h-4 rounded border-slate-300 text-[#0c3c26] focus:ring-[#0c3c26]/20 cursor-pointer align-middle"
                                        >
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-center text-slate-400 font-tabular">
                                    {{ $classroomStudents->firstItem() + $idx }}
                                </td>
                                <td class="py-3 px-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-8 h-8 rounded-full bg-emerald-100 text-[#0c3c26] font-bold flex items-center justify-center text-xs shrink-0">
                                            {{ strtoupper(substr($studentUser?->name ?? 'S', 0, 2)) }}
                                        </div>
                                        <div class="min-w-0">
                                            <p class="font-semibold text-slate-900 truncate">{{ $studentUser?->name ?? '—' }}</p>
                                            <p class="text-[11px] text-slate-500 font-mono truncate">{{ $studentUser?->email ?? '—' }}</p>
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
                                    @if($group)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md text-[11px] font-medium bg-blue-50 text-blue-700 border border-blue-200/60">
                                            <i data-lucide="boxes" class="w-3 h-3 text-blue-500"></i>
                                            {{ $group->name }}
                                        </span>
                                    @else
                                        <span class="text-slate-400 italic text-[11px]">Belum masuk kelompok</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4">
                                    @if($studentUser?->is_active)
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
                                <td class="py-3 px-4 text-right">
                                    @if($studentUser)
                                        <div class="flex items-center justify-end gap-1.5">
                                            <button
                                                type="button"
                                                @click="openEditStudent(
                                                    {{ \Illuminate\Support\Js::from(['id' => $studentUser->id, 'name' => $studentUser->name, 'email' => $studentUser->email, 'is_active' => (bool) $studentUser->is_active]) }},
                                                    {{ \Illuminate\Support\Js::from(['identifier_number' => $profile->identifier_number, 'phone' => $profile->phone, 'classroom_id' => $profile->classroom_id, 'student_group_id' => $profile->student_group_id, 'assigned_kit_id' => $profile->assigned_kit_id, 'classroom' => ['department_id' => $selectedClassroom->department_id]]) }}
                                                )"
                                                class="p-1.5 rounded-lg text-slate-400 hover:text-[#0c3c26] hover:bg-emerald-50 transition-colors cursor-pointer"
                                                title="Edit Siswa"
                                            >
                                                <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                            </button>
                                            <button
                                                type="button"
                                                @click="$dispatch('open-confirm-modal', {
                                                    actionUrl: '{{ route('classes.students.remove', ['classroom' => $selectedClassroom->id, 'student' => $studentUser->id]) }}?redirect_to={{ urlencode(route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'classroom_id' => $selectedClassroom->id, 'class_tab' => 'students'], false)) }}',
                                                    method: 'DELETE',
                                                    theme: 'warning',
                                                    countdown: 0,
                                                    title: 'Keluarkan Siswa dari Kelas',
                                                    badge: 'Pelepasan Anggota',
                                                    itemName: '{{ $studentUser->name }} ({{ $selectedClassroom->name }})',
                                                    itemDetails: 'Siswa akan dikeluarkan dari rombel kelas ini. Akun siswa TETAP AMAN dan tidak terhapus dari sekolah.',
                                                    confirmText: 'Ya, Keluarkan Siswa'
                                                })"
                                                class="p-1.5 rounded-lg text-rose-500 hover:text-rose-700 hover:bg-rose-50 transition-colors cursor-pointer"
                                                title="Keluarkan dari kelas"
                                            >
                                                <i data-lucide="user-minus" class="w-3.5 h-3.5"></i>
                                            </button>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-12 text-center text-slate-400">
                                    <i data-lucide="users" class="w-8 h-8 mx-auto text-slate-300 mb-2"></i>
                                    @if(!empty($studentQ) || !empty($studentStatus) || !empty($studentGroupFilter))
                                        <p class="font-medium text-slate-600">Tidak ada siswa yang cocok</p>
                                        <p class="text-[11px] text-slate-400 mt-0.5">Coba ubah kata kunci pencarian atau filter.</p>
                                    @else
                                        <p class="font-medium text-slate-600">Belum ada siswa di kelas {{ $selectedClassroom->name }}</p>
                                        <p class="text-[11px] text-slate-400 mt-0.5">Klik tombol "+ Tambah Siswa ke Kelas Ini" di atas untuk mendaftarkan siswa pertama.</p>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($classroomStudents)
                <x-table-pagination :paginator="$classroomStudents" />
            @endif
        </div>
        </turbo-frame>
    </div>

    <!-- SUB-TAB 2: KELOMPOK PRAKTIKUM -->
    <div x-show="classWorkspaceTab === 'groups'" x-cloak class="space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 rounded-xl bg-white border border-slate-200/80 shadow-2xs">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Kelompok Kerja Laboratorium</h3>
                <p class="text-xs text-slate-500 mt-0.5">Bagi siswa kelas {{ $selectedClassroom->name }} ke dalam kelompok kerja praktikum (alokasi Unit Trainer Kit diatur di Jadwal Praktikum).</p>
            </div>
            <button
                type="button"
                @click="showGroupModal = true"
                class="px-3.5 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs flex items-center gap-1.5 transition-colors shadow-2xs self-start sm:self-auto cursor-pointer"
            >
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Tambah Kelompok Praktikum</span>
            </button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
            @forelse($selectedClassroom->groups as $group)
                @php
                    $groupMembers = $group->profiles
                        ->filter(fn ($p) => $p->user !== null)
                        ->map(fn ($p) => ['id' => $p->user_id, 'name' => $p->user->name])
                        ->values();
                @endphp
                <div class="rounded-2xl bg-white border border-slate-200/80 shadow-2xs p-4 sm:p-5 space-y-4 flex flex-col justify-between">
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <h4 class="font-bold text-slate-900 text-sm sm:text-base truncate">{{ $group->name }}</h4>
                            </div>
                            <div class="flex items-center gap-1 shrink-0">
                                <button
                                    type="button"
                                    @click="openEditGroup({{ json_encode($group) }})"
                                    class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                                    title="Edit Kelompok"
                                >
                                    <i data-lucide="edit-3" class="w-4 h-4"></i>
                                </button>
                                <button
                                    type="button"
                                    @click="$dispatch('open-confirm-modal', {
                                        actionUrl: '{{ route('groups.destroy', $group) }}?redirect_to={{ urlencode(route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'classroom_id' => $selectedClassroom->id, 'class_tab' => 'groups'], false)) }}',
                                        method: 'DELETE',
                                        theme: 'warning',
                                        countdown: 0,
                                        title: 'Hapus Kelompok Praktikum',
                                        badge: 'Pembubaran Kelompok',
                                        itemName: '{{ $group->name }}',
                                        itemDetails: '{{ $group->schedules_count > 0 ? "Kelompok ini terhubung ke {$group->schedules_count} jadwal; jadwal akan dilepaskan dari kelompok. " : "" }}Seluruh siswa anggota kelompok akan otomatis dilepaskan dan tetap berada di dalam kelas ini.',
                                        confirmText: 'Ya, Hapus Kelompok'
                                    })"
                                    class="p-1.5 rounded-lg text-rose-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
                                    title="Hapus Kelompok"
                                >
                                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Ringkasan Ketua & Anggota Kelompok -->
                        <div class="space-y-2 pt-2 border-t border-slate-100">
                            <div class="flex items-center justify-between gap-2 text-xs py-1.5 px-2.5 rounded-lg bg-slate-50 border border-slate-100">
                                <span class="text-slate-500 font-medium shrink-0">Ketua</span>
                                @if($group->leader)
                                    <span class="font-semibold text-slate-800 truncate">{{ $group->leader->name }}</span>
                                @else
                                    <span class="text-slate-400 italic">Belum dipilih</span>
                                @endif
                            </div>

                            <button
                                type="button"
                                @click="openMembersModal({{ $group->id }}, @js($group->name), {{ $group->leader_id ?: 'null' }}, @js($groupMembers))"
                                class="w-full flex items-center justify-between gap-2 text-xs py-1.5 px-2.5 rounded-lg bg-white hover:bg-slate-50 border border-slate-200/80 text-slate-700 transition-colors cursor-pointer"
                            >
                                <span class="font-medium flex items-center gap-1.5">
                                    <i data-lucide="users" class="w-3.5 h-3.5 text-slate-400"></i>
                                    <span>Anggota ({{ $group->profiles->count() }} Siswa)</span>
                                </span>
                                <span class="text-[11px] font-semibold text-emerald-700">Lihat</span>
                            </button>
                        </div>
                    </div>

                    <div class="space-y-2 pt-1">
                        <button
                            type="button"
                            @click="openLeaderModal({{ $group->id }}, @js($group->name), {{ $group->leader_id ?: 'null' }}, @js($groupMembers))"
                            @disabled($groupMembers->isEmpty())
                            class="w-full py-2 px-3 rounded-xl text-xs font-semibold border transition-colors text-center flex items-center justify-center gap-1.5 shadow-2xs {{ $groupMembers->isEmpty() ? 'bg-slate-50 text-slate-400 border-slate-200 cursor-not-allowed' : 'text-amber-800 bg-amber-50 hover:bg-amber-100 border-amber-200/80 cursor-pointer' }}"
                            title="{{ $groupMembers->isEmpty() ? 'Tambahkan anggota terlebih dahulu untuk memilih ketua' : 'Pilih atau ganti ketua dari anggota kelompok ini' }}"
                        >
                            <i data-lucide="crown" class="w-3.5 h-3.5"></i>
                            <span>{{ $group->leader_id ? 'Ganti Ketua Kelompok' : 'Pilih Ketua Kelompok' }}</span>
                        </button>

                        <button
                            type="button"
                            @click="openAllocateModal('{{ $group->id }}', '{{ $group->name }}')"
                            class="w-full py-2.5 px-3 rounded-xl text-xs font-semibold text-[#0c3c26] bg-emerald-50 hover:bg-emerald-100 border border-emerald-200/80 transition-colors text-center flex items-center justify-center gap-1.5 cursor-pointer shadow-2xs"
                        >
                            <i data-lucide="check-square" class="w-4 h-4 text-emerald-700"></i>
                            <span>Tambah Anggota</span>
                        </button>
                    </div>
                </div>
            @empty
                <div class="col-span-full py-12 px-6 rounded-2xl bg-white border border-slate-200/80 text-center space-y-3">
                    <div class="w-12 h-12 rounded-2xl bg-slate-100 flex items-center justify-center mx-auto text-slate-500">
                        <i data-lucide="boxes" class="w-6 h-6"></i>
                    </div>
                    <div class="space-y-1">
                        <h4 class="font-bold text-slate-800 text-sm">Belum Ada Kelompok Praktikum</h4>
                        <p class="text-xs text-slate-500 max-w-sm mx-auto">
                            Buat regu praktikum untuk membagi siswa ke stasiun Trainer Kit RS485 yang tersedia di sekolah ini.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="showGroupModal = true"
                        class="px-4 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#082819] text-white font-semibold text-xs inline-flex items-center gap-1.5 transition-colors shadow-2xs cursor-pointer"
                    >
                        <i data-lucide="plus" class="w-4 h-4"></i>
                        <span>Buat Kelompok Pertama</span>
                    </button>
                </div>
            @endforelse
        </div>
    </div>
</div>
