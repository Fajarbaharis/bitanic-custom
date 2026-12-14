{{-- MODALS UNTUK KELAS, GURU PEMBIMBING, SISWA, & KELOMPOK DI HUB SEKOLAH --}}

{{-- 1. Modal: Tambah Kelas Baru --}}
@if(!empty($selectedDepartment))
<div
    x-show="showClassModal"
    x-cloak
    class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
>
    <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
        <div class="flex items-center justify-between">
            <div>
                <h3 class="font-bold text-slate-900 text-base">Tambah Kelas Baru</h3>
                <p class="text-xs text-slate-500">Program Keahlian: [{{ $selectedDepartment->code }}] {{ $selectedDepartment->name }}</p>
            </div>
            <button type="button" @click="showClassModal = false" class="text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('classes.store') }}" class="space-y-3.5">
            @csrf
            <input type="hidden" name="school_id" value="{{ $school->id }}">
            <input type="hidden" name="department_id" value="{{ $selectedDepartment->id }}">
            <input type="hidden" name="redirect_to" value="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'department_id' => $selectedDepartment->id]) }}">

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Kelas *</label>
                <input type="text" name="name" required placeholder="Contoh: X {{ $selectedDepartment->code }} 1" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Tahun Ajaran *</label>
                <input type="text" name="academic_year" value="{{ $school->schoolSetting->academic_year ?? '2026/2027' }}" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none font-tabular">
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
@endif

{{-- 2. Modal: Edit Kelas --}}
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
            <input type="hidden" name="redirect_to" value="{{ !empty($selectedDepartment) ? route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'department_id' => $selectedDepartment->id]) : route('master.schools.show', ['school' => $school->id, 'tab' => 'classes']) }}">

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

@if(!empty($selectedClassroom))
{{-- 3. Modal: Tetapkan / Ganti Guru Pembimbing --}}
<div
    x-show="showHomeroomModal"
    x-cloak
    class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
>
    <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
        <div class="flex items-center justify-between">
            <h3 class="font-bold text-slate-900 text-base">Tetapkan Guru Pembimbing</h3>
            <button type="button" @click="showHomeroomModal = false" class="text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('classes.homeroom.update', $selectedClassroom->id) }}" class="space-y-4">
            @csrf
            <input type="hidden" name="redirect_to" value="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'classroom_id' => $selectedClassroom->id]) }}">

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1.5">Pilih Guru Pembimbing</label>
                <select name="homeroom_teacher_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                    <option value="">-- Kosongkan (Belum Ada Guru Pembimbing) --</option>
                    @foreach($teachers as $tch)
                        @php($guidedCount = $tch->relationLoaded('homeroomClassrooms') ? $tch->homeroomClassrooms->count() : 0)
                        <option value="{{ $tch->id }}" {{ (string) $selectedClassroom->homeroom_teacher_id === (string) $tch->id ? 'selected' : '' }}>
                            {{ $tch->name }}@if ($guidedCount > 0) — Membimbing {{ $guidedCount }} kelas @endif
                        </option>
                    @endforeach
                </select>
                <p class="text-[11px] text-slate-400 mt-1">Satu guru pembimbing dapat membimbing beberapa kelas sekaligus.</p>
            </div>

            <div class="pt-2 flex items-center justify-end gap-2">
                <button type="button" @click="showHomeroomModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs">Simpan Guru Pembimbing</button>
            </div>
        </form>
    </div>
</div>

{{-- 4. Modal: Tambah Siswa Baru Langsung ke Kelas --}}
<div
    x-show="showAddStudentModal"
    x-cloak
    class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
>
    <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
        <div class="flex items-center justify-between">
            <div>
                <h3 class="font-bold text-slate-900 text-base">Tambah Siswa ke Kelas</h3>
                <p class="text-xs text-slate-500">Kelas: {{ $selectedClassroom->name }}</p>
            </div>
            <button type="button" @click="showAddStudentModal = false" class="text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('classes.students.storeDirect', $selectedClassroom->id) }}" class="space-y-3">
            @csrf
            <input type="hidden" name="redirect_to" value="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'classroom_id' => $selectedClassroom->id]) }}">

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap Siswa *</label>
                <input type="text" name="name" required placeholder="Contoh: Muhammad Rizky" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Email Login *</label>
                <input type="email" name="email" required placeholder="rizky@siswa.sekolah.sch.id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">NIS / NISN</label>
                    <input type="text" name="identifier_number" placeholder="202601001" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">No. WhatsApp</label>
                    <input type="text" name="phone" placeholder="08123456789" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-mono focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                </div>
            </div>

            <p class="text-[11px] text-slate-400">Password akun siswa default akan diset sesuai nomor identitas / random dan wajib diubah saat login pertama.</p>

            <div class="pt-2 flex items-center justify-end gap-2">
                <button type="button" @click="showAddStudentModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs">Simpan Siswa</button>
            </div>
        </form>
    </div>
</div>

{{-- 5. Modal: Buat Kelompok Praktikum Baru --}}
<div
    x-show="showGroupModal"
    x-cloak
    class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4"
>
    <div class="bg-white rounded-2xl max-w-md w-full p-5 sm:p-6 space-y-4 shadow-xl border border-slate-200">
        <div class="flex items-center justify-between">
            <h3 class="font-bold text-slate-900 text-base">Buat Kelompok Praktikum Baru</h3>
            <button type="button" @click="showGroupModal = false" class="text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('classes.groups.store', $selectedClassroom->id) }}" class="space-y-3.5">
            @csrf
            <input type="hidden" name="redirect_to" value="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'classroom_id' => $selectedClassroom->id]) }}">

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Kelompok *</label>
                <input type="text" name="name" required placeholder="Contoh: Kelompok 1 - Hidroponik NFT" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Ketua Kelompok (Dari Siswa Kelas Ini)</label>
                <select name="leader_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                    <option value="">-- Belum Ditentukan --</option>
                    @foreach($allClassStudents as $stu)
                        <option value="{{ $stu->id }}">{{ $stu->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Kelompok</label>
                <textarea name="notes" rows="2" placeholder="Fokus percobaan / catatan praktikum..." class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none resize-none"></textarea>
            </div>

            <div class="pt-2 flex items-center justify-end gap-2">
                <button type="button" @click="showGroupModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs">Simpan Kelompok</button>
            </div>
        </form>
    </div>
</div>

{{-- 6. Modal: Edit Kelompok Praktikum --}}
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
            <input type="hidden" name="redirect_to" value="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'classroom_id' => $selectedClassroom->id]) }}">

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Kelompok *</label>
                <input type="text" name="name" x-model="editGroupData.name" required class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Ketua Kelompok</label>
                <select name="leader_id" x-model="editGroupData.leader_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none">
                    <option value="">-- Belum Ditentukan --</option>
                    @foreach($allClassStudents as $stu)
                        <option value="{{ $stu->id }}">{{ $stu->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Catatan Kelompok</label>
                <textarea name="notes" x-model="editGroupData.notes" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs focus:ring-2 focus:ring-[#0c3c26]/20 focus:border-[#0c3c26] focus:outline-none resize-none"></textarea>
            </div>

            <div class="pt-2 flex items-center justify-end gap-2">
                <button type="button" @click="showEditGroupModal = false" class="px-3.5 py-2 rounded-xl text-xs font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-xs font-semibold text-white bg-[#0c3c26] hover:bg-[#082819] transition-colors shadow-2xs">Perbarui Kelompok</button>
            </div>
        </form>
    </div>
</div>

{{-- 7. Modal: Alokasikan Siswa ke Kelompok (Multi-Select Checkbox) --}}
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
                    Target Kelompok: <strong class="text-[#0c3c26]" x-text="targetGroup.name"></strong> • Kelas {{ $selectedClassroom->name }}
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

        <form :action="'{{ url('/classes/' . $selectedClassroom->id . '/groups') }}/' + targetGroup.id + '/bulk-allocate'" method="POST" class="space-y-4">
            @csrf
            <input type="hidden" name="redirect_to" value="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'classroom_id' => $selectedClassroom->id, 'class_tab' => 'groups']) }}">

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

{{-- 8. Modal: Pilih Ketua Kelompok (Hanya Anggota Kelompok) --}}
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
            <input type="hidden" name="redirect_to" value="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'classroom_id' => $selectedClassroom->id, 'class_tab' => 'groups'], false) }}">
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

{{-- 9. Modal: Daftar Anggota Kelompok --}}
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
                    <form method="POST" :action="'{{ url('/students') }}/' + member.id + '/unassign-group'" class="shrink-0">
                        @csrf
                        <input type="hidden" name="redirect_to" value="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'classroom_id' => $selectedClassroom->id, 'class_tab' => 'groups'], false) }}">
                        <button type="submit" class="text-slate-400 hover:text-rose-600 text-xs px-1.5 py-0.5 rounded hover:bg-rose-50 cursor-pointer" title="Keluarkan dari kelompok">×</button>
                    </form>
                </div>
            </template>
        </div>

        <div class="pt-1 flex items-center justify-end">
            <button type="button" @click="showMembersModal = false" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 transition-colors cursor-pointer">Tutup</button>
        </div>
    </div>
</div>

{{-- 10. Modal: Edit Data Siswa --}}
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
            <input type="hidden" name="school_id" value="{{ $school->id }}">
            <input type="hidden" name="redirect_to" value="{{ route('master.schools.show', ['school' => $school->id, 'tab' => 'classes', 'classroom_id' => $selectedClassroom->id, 'class_tab' => 'students'], false) }}">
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
@endif
