@extends('layouts.app')

@section('content')
@php
    $weekQueryBase = array_filter([
        'school_id' => !empty($isSuperuser) ? $selectedSchoolId : null,
        'department_id' => $filterDepartmentId ?: null,
        'classroom_id' => $filterClassroomId ?: null,
        'device_id' => $filterDeviceId ?: null,
    ], static fn ($v) => $v !== null && $v !== '');
@endphp

<div
    class="space-y-6"
    x-data="{
        showModal: false,
        modalMode: 'create',
        editingId: null,
        bookingType: 'single',
        restrictPastSchedule: @js(!empty($restrictPastSchedule)),
        classesByDepartment: @js($classesByDepartment),
        classroomDepartmentMap: @js($classroomDepartmentMap),
        groupsByClassroom: @js($groupsByClassroom),
        weekSlots: @js($weekSlotsPayload),
        devicesList: @js($devices->map(fn($d) => ['id' => $d->id, 'code' => $d->code, 'name' => $d->name])->values()),
        moduleDurations: @js($modules->mapWithKeys(fn($m) => [(string) $m->id => (int) ($m->duration_minutes ?? 0)])),
        manualEndTimeEdited: false,
        autoTitleFromModule: '',

        form: {
            title: '',
            activity_date: '{{ $todayDate }}',
            start_time: '',
            end_time: '',
            department_id: '',
            classroom_id: '',
            student_group_id: '',
            device_id: '',
            media_slot: '',
            module_practicum_id: '',
            agenda: ''
        },
        allocations: [
            { student_group_id: '', device_id: '' }
        ],

        get filteredClasses() {
            if (!this.form.department_id) return [];
            return this.classesByDepartment[String(this.form.department_id)] || [];
        },

        get filteredGroups() {
            if (!this.form.department_id || !this.form.classroom_id) return [];
            return this.groupsByClassroom[String(this.form.classroom_id)] || [];
        },

        get formAction() {
            if (this.modalMode === 'edit' && this.editingId) {
                return '/schedules/' + this.editingId;
            }
            return '{{ route('schedules.store') }}';
        },

        slotsByDate: {},
        availabilityLoading: false,

        async fetchDateAvailability(dateStr) {
            if (!dateStr) return;
            this.availabilityLoading = true;
            try {
                const params = new URLSearchParams({ date: dateStr });
                @if(!empty($isSuperuser) && $selectedSchoolId)
                    params.set('school_id', '{{ $selectedSchoolId }}');
                @endif
                const res = await fetch('{{ route('schedules.availability') }}?' + params.toString(), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                if (res.ok) {
                    const data = await res.json();
                    this.slotsByDate = { ...this.slotsByDate, [dateStr]: Array.isArray(data.slots) ? data.slots : [] };
                }
            } catch (_) {
                // Fallback to weekSlots if network request fails
            } finally {
                this.availabilityLoading = false;
            }
        },

        get activeDateSlots() {
            const dateStr = this.form.activity_date;
            if (!dateStr) return [];
            const source = Object.prototype.hasOwnProperty.call(this.slotsByDate, dateStr)
                ? this.slotsByDate[dateStr]
                : this.weekSlots.filter(s => s.date === dateStr);
            return source.filter(s => !(this.modalMode === 'edit' && Number(s.id) === Number(this.editingId)));
        },

        get groupedActiveDateSlots() {
            const map = new Map();
            for (const slot of this.activeDateSlots) {
                const key = [slot.start, slot.end, slot.classroom_id || 'none', slot.classroom_name || slot.title || ''].join('|');
                if (!map.has(key)) {
                    map.set(key, {
                        key,
                        start: slot.start,
                        end: slot.end,
                        classroom_name: slot.classroom_name || slot.title || 'Sesi terjadwal',
                        device_codes: [],
                        hasOverlap: false,
                    });
                }
                const entry = map.get(key);
                if (slot.device_code && !entry.device_codes.includes(slot.device_code)) {
                    entry.device_codes.push(slot.device_code);
                }
                if (this.hasTimeOverlap(slot)) {
                    entry.hasOverlap = true;
                }
            }
            return Array.from(map.values());
        },

        hasTimeOverlap(slot) {
            if (!this.form.activity_date || !this.form.start_time || !this.form.end_time) return false;
            if (this.form.start_time >= this.form.end_time) return false;
            if (this.modalMode === 'edit' && Number(slot.id) === Number(this.editingId)) return false;
            if (slot.date && slot.date !== this.form.activity_date) return false;
            return slot.start < this.form.end_time && slot.end > this.form.start_time;
        },

        getDeviceConflict(deviceId) {
            if (!deviceId) return null;
            return this.activeDateSlots.find(s => Number(s.device_id) === Number(deviceId) && this.hasTimeOverlap(s)) || null;
        },

        isDeviceBusy(deviceId) {
            return Boolean(this.getDeviceConflict(deviceId));
        },

        getClassConflict(classroomId) {
            if (!classroomId) return null;
            return this.activeDateSlots.find(s => {
                if (Number(s.classroom_id) !== Number(classroomId)) return false;
                if (this.modalMode === 'edit' && this.form.student_group_id && s.student_group_id) {
                    return false;
                }
                return true;
            }) || null;
        },

        isClassWholeBusy(classroomId) {
            return Boolean(this.getClassConflict(classroomId));
        },

        onTimeInput(field, event) {
            const raw = (event.target.value || '').replace(/[^\d]/g, '').slice(0, 4);
            const formatted = raw.length >= 3 ? (raw.slice(0, 2) + ':' + raw.slice(2)) : raw;
            this.form[field] = formatted;
            event.target.value = formatted;

            if (field === 'end_time') {
                this.manualEndTimeEdited = formatted !== '';
            } else if (field === 'start_time') {
                this.applyModuleDuration(false);
            }
        },

        getGroupConflict(groupId) {
            if (!groupId) return null;
            return this.activeDateSlots.find(s => Number(s.student_group_id) === Number(groupId) && this.hasTimeOverlap(s)) || null;
        },

        isGroupBusy(groupId) {
            return Boolean(this.getGroupConflict(groupId));
        },

        formatDeviceLabel(dev) {
            const base = dev.code;
            const c = this.getDeviceConflict(dev.id);
            if (!c) return base;
            const who = c.classroom_name ? ' • ' + c.classroom_name : '';
            return base + ' (Terpakai ' + c.start + '–' + c.end + who + ')';
        },

        get modalConflicts() {
            const errs = [];
            const timeRe = /^([01]\d|2[0-3]):[0-5]\d$/;
            if ((this.form.start_time && !timeRe.test(this.form.start_time)) || (this.form.end_time && !timeRe.test(this.form.end_time))) {
                errs.push('Format jam harus 24 jam (HH:MM), misalnya 08:00 atau 13:30.');
                return errs;
            }
            if (this.form.start_time && this.form.end_time && this.form.start_time >= this.form.end_time) {
                errs.push('Jam selesai praktikum harus lebih besar daripada jam mulai.');
                return errs;
            }

            if (this.bookingType === 'single' || this.modalMode === 'edit') {
                if (this.form.device_id) {
                    const dc = this.getDeviceConflict(this.form.device_id);
                    if (dc) {
                        const who = dc.classroom_name ? ' oleh ' + dc.classroom_name : '';
                        errs.push('Unit ' + (dc.device_code || 'Trainer Kit') + ' sudah terpakai' + who + ' pada jam ' + dc.start + '–' + dc.end + '.');
                    }
                }
                if (this.form.classroom_id) {
                    const cc = this.getClassConflict(this.form.classroom_id);
                    if (cc) {
                        errs.push('Kelas ' + (cc.classroom_name || 'terpilih') + ' sudah memiliki jadwal di tanggal ini (' + cc.start + '–' + cc.end + ').');
                    }
                }
                if (this.form.student_group_id) {
                    const gc = this.getGroupConflict(this.form.student_group_id);
                    if (gc) {
                        errs.push('Kelompok ' + (gc.student_group_name || 'terpilih') + ' sudah terjadwal pada jam ' + gc.start + '–' + gc.end + '.');
                    }
                }
            } else if (this.bookingType === 'parallel') {
                const seenDevices = new Set();
                for (const row of this.allocations) {
                    if (row.device_id) {
                        if (seenDevices.has(String(row.device_id))) {
                            errs.push('Ada unit Trainer Kit yang dipilih lebih dari satu kali pada baris paralel.');
                            break;
                        }
                        seenDevices.add(String(row.device_id));
                        const dc = this.getDeviceConflict(row.device_id);
                        if (dc) {
                            const who = dc.classroom_name ? ' oleh ' + dc.classroom_name : '';
                            errs.push('Unit ' + (dc.device_code || 'Trainer Kit') + ' sudah terpakai' + who + ' pada jam ' + dc.start + '–' + dc.end + '.');
                            break;
                        }
                    }
                    if (row.student_group_id) {
                        const gc = this.getGroupConflict(row.student_group_id);
                        if (gc) {
                            errs.push('Kelompok ' + (gc.student_group_name || 'terpilih') + ' sudah terjadwal pada jam ' + gc.start + '–' + gc.end + '.');
                            break;
                        }
                    }
                }
            }

            return errs;
        },

        onDepartmentChange() {
            const validClassIds = this.filteredClasses.map(c => String(c.id));
            if (this.form.classroom_id && !validClassIds.includes(String(this.form.classroom_id))) {
                this.form.classroom_id = '';
            }
            this.form.student_group_id = '';
            if (this.bookingType === 'parallel') {
                this.prefillParallelFromGroups();
            }
        },

        onClassroomChange() {
            const validIds = this.filteredGroups.map(g => String(g.id));
            if (this.form.student_group_id && !validIds.includes(String(this.form.student_group_id))) {
                this.form.student_group_id = '';
            }
            if (this.bookingType === 'parallel') {
                this.prefillParallelFromGroups();
            }
        },

        onSingleGroupChange() {
            const grp = this.filteredGroups.find(g => String(g.id) === String(this.form.student_group_id));
            if (grp && grp.device_id && !this.form.device_id) {
                this.form.device_id = String(grp.device_id);
            }
        },

        applyModuleDuration(force = false) {
            const duration = Number(this.moduleDurations[String(this.form.module_practicum_id)] || 0);
            if (duration <= 0) return;
            if (!force && this.manualEndTimeEdited && this.form.end_time) return;
            if (!/^([01]\d|2[0-3]):[0-5]\d$/.test(this.form.start_time || '')) return;

            const [hh, mm] = this.form.start_time.split(':').map(Number);
            const totalMinutes = Math.min((hh * 60) + mm + duration, (23 * 60) + 59);
            const endH = String(Math.floor(totalMinutes / 60)).padStart(2, '0');
            const endM = String(totalMinutes % 60).padStart(2, '0');
            this.form.end_time = endH + ':' + endM;
        },

        onModuleChange() {
            this.manualEndTimeEdited = false;
            this.applyModuleDuration(true);
        },

        prefillParallelFromGroups() {
            const groups = this.filteredGroups;
            if (groups.length > 0) {
                this.allocations = groups.map(g => ({
                    student_group_id: String(g.id),
                    device_id: g.device_id ? String(g.device_id) : ''
                }));
            } else {
                this.allocations = [{ student_group_id: '', device_id: '' }];
            }
        },

        addAllocationRow() {
            this.allocations.push({ student_group_id: '', device_id: '' });
        },

        removeAllocationRow(idx) {
            if (this.allocations.length > 1) {
                this.allocations.splice(idx, 1);
            }
        },

        openCreateModal(date = '{{ $todayDate }}', presetClassroomId = '', presetDeviceId = '') {
            this.modalMode = 'create';
            this.editingId = null;
            this.bookingType = 'single';
            this.manualEndTimeEdited = false;
            this.autoTitleFromModule = '';
            const clsId = presetClassroomId ? String(presetClassroomId) : '';
            const deptId = clsId ? String(this.classroomDepartmentMap[clsId] || '') : '';
            this.form = {
                title: '',
                activity_date: date || '{{ $todayDate }}',
                start_time: '',
                end_time: '',
                department_id: deptId,
                classroom_id: clsId,
                student_group_id: '',
                device_id: presetDeviceId ? String(presetDeviceId) : '',
                media_slot: '',
                module_practicum_id: '',
                agenda: ''
            };
            this.allocations = [{ student_group_id: '', device_id: '' }];
            this.showModal = true;
            this.fetchDateAvailability(this.form.activity_date);
            this.$nextTick(() => this.syncPickers());
        },

        openEditModal(sched) {
            this.modalMode = 'edit';
            this.editingId = sched.id;
            this.bookingType = 'single';
            this.manualEndTimeEdited = true;
            this.autoTitleFromModule = '';
            const clsId = sched.classroom_id ? String(sched.classroom_id) : '';
            const deptId = clsId ? String(this.classroomDepartmentMap[clsId] || '') : '';
            this.form = {
                title: sched.title || '',
                activity_date: sched.activity_date || '{{ $todayDate }}',
                start_time: sched.start_time || '',
                end_time: sched.end_time || '',
                department_id: deptId,
                classroom_id: clsId,
                student_group_id: sched.student_group_id ? String(sched.student_group_id) : '',
                device_id: sched.device_id ? String(sched.device_id) : '',
                media_slot: sched.media_slot ? String(sched.media_slot) : '',
                module_practicum_id: sched.module_practicum_id ? String(sched.module_practicum_id) : '',
                agenda: sched.agenda || ''
            };
            this.showModal = true;
            this.fetchDateAvailability(this.form.activity_date);
            this.$nextTick(() => this.syncPickers());
        },

        pickers: { date: null, start: null, end: null },

        syncPickers() {
            if (!window.flatpickr) return;
            const locale = window.flatpickrIdLocale || 'default';

            if (this.$refs.activityDateInput) {
                if (!this.pickers.date) {
                    this.pickers.date = window.flatpickr(this.$refs.activityDateInput, {
                        locale,
                        dateFormat: 'Y-m-d',
                        altInput: true,
                        altFormat: 'd/m/Y',
                        altInputClass: 'w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-800 font-tabular focus:ring-2 focus:ring-[#0c3c26]/15 focus:border-[#0c3c26] outline-none bg-white cursor-pointer',
                        allowInput: false,
                        minDate: this.restrictPastSchedule ? '{{ $todayDate }}' : null,
                        onChange: (_, dateStr) => {
                            this.form.activity_date = dateStr;
                            this.fetchDateAvailability(dateStr);
                        }
                    });
                }
                this.pickers.date.setDate(this.form.activity_date || '{{ $todayDate }}', false);
            }
        }
    }"
>
    <!-- Header & School Switcher -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div class="space-y-1">
            <x-breadcrumb :items="[
                ['label' => \App\Support\BreadcrumbGroup::for('academic')],
                ['label' => 'Jadwal Praktikum'],
            ]" />
            <h1 class="text-2xl font-bold text-slate-900 tracking-tight font-sans">
                Jadwal Praktikum
            </h1>
            <p class="text-xs text-slate-500">
                Pengaturan sesi pembelajaran dan penggunaan Trainer Kit
            </p>
        </div>

        <div class="flex items-center gap-3 shrink-0 flex-wrap">
            @if(!empty($isSuperuser) && $schools->isNotEmpty())
                <form method="GET" action="{{ route('schedules.index') }}" class="flex items-center gap-2">
                    <input type="hidden" name="week" value="{{ $weekStart->toDateString() }}">
                    <label for="school_id" class="text-xs font-semibold text-slate-600">Sekolah:</label>
                    <select
                        id="school_id"
                        name="school_id"
                        onchange="this.form.requestSubmit()"
                        class="px-3 py-1.5 rounded-xl border border-slate-300 bg-white text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500 shadow-2xs cursor-pointer"
                    >
                        <option value="">Semua Sekolah</option>
                        @foreach($schools as $school)
                            <option value="{{ $school->id }}" {{ (string) $selectedSchoolId === (string) $school->id ? 'selected' : '' }}>
                                {{ $school->name }}
                            </option>
                        @endforeach
                    </select>
                </form>
            @endif

            @if($canManageSchedules)
                @php
                    $defaultCreateDate = $isCurrentWeek ? $todayDate : $weekStart->toDateString();
                    if (!empty($restrictPastSchedule) && $defaultCreateDate < $todayDate) {
                        $defaultCreateDate = $todayDate;
                    }
                @endphp
                <button
                    type="button"
                    @click="openCreateModal('{{ $defaultCreateDate }}')"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#092e1d] text-white text-xs font-semibold shadow-2xs transition-colors cursor-pointer"
                >
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    <span>Tambah Jadwal</span>
                </button>
            @endif
        </div>
    </div>

    <x-validation-errors title="Gagal Menyimpan Jadwal:" />

    @include('pages.schedules.partials._weekly-board', [
        'boardRoute' => route('schedules.index'),
        'boardDepartments' => $departments,
        'boardClassrooms' => $boardClassrooms,
        'filterDepartmentId' => $filterDepartmentId,
        'restrictPastSchedule' => $restrictPastSchedule,
        'isGuru' => $isGuru ?? false,
        'ownedClassroomIds' => $ownedClassroomIds ?? [],
        'boardBaseParams' => array_filter([
            'school_id' => !empty($isSuperuser) && !empty($selectedSchoolId) ? $selectedSchoolId : null,
        ]),
    ])


    <!-- Modal: Tambah / Edit Jadwal Praktikum -->
    @if($canManageSchedules)
        <div
            x-show="showModal"
            x-cloak
            class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/50 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
        >
            <div
                class="bg-white rounded-2xl border border-slate-200 shadow-xl w-full max-w-4xl max-h-[calc(100vh-2rem)] flex flex-col overflow-hidden"
            >
                <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between bg-slate-50/70 shrink-0">
                    <div>
                        <h3 class="text-base font-bold text-slate-900" x-text="modalMode === 'edit' ? 'Edit Jadwal Praktikum' : 'Tambah Jadwal Praktikum'"></h3>
                        <p class="text-[11px] text-slate-500">Atur waktu sesi di panel kiri, lalu lengkapi peserta, materi, dan Unit Trainer Kit di panel kanan.</p>
                    </div>
                    <button type="button" @click="showModal = false" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>

                <form method="POST" :action="formAction" class="p-5 space-y-4 overflow-y-auto flex-1 min-h-0">
                    @csrf
                    <template x-if="modalMode === 'edit'">
                        <input type="hidden" name="_method" value="PUT">
                    </template>
                    <input type="hidden" name="week" value="{{ $weekStart->toDateString() }}">
                    @if(!empty($isSuperuser) && $selectedSchoolId)
                        <input type="hidden" name="school_id" value="{{ $selectedSchoolId }}">
                    @endif

                    <!-- Split-Screen Body: Kiri (Waktu & Slot Terisi) | Kanan (Peserta, Materi & Alat) -->
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                        <!-- PANEL KIRI: Tanggal, Jam, & Daftar Slot Terisi -->
                        <div class="lg:col-span-5 space-y-3.5 lg:pr-4 lg:border-r lg:border-slate-100">
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal <span class="text-rose-500">*</span></label>
                                <input
                                    type="text"
                                    name="activity_date"
                                    x-ref="activityDateInput"
                                    x-model="form.activity_date"
                                    placeholder="dd/mm/yyyy"
                                    required
                                    class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-800 font-tabular focus:ring-2 focus:ring-[#0c3c26]/15 focus:border-[#0c3c26] outline-none bg-white cursor-pointer"
                                />
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Jam Mulai (WIB) <span class="text-rose-500">*</span></label>
                                    <input
                                        type="text"
                                        name="start_time"
                                        x-model="form.start_time"
                                        @input="onTimeInput('start_time', $event)"
                                        maxlength="5"
                                        inputmode="numeric"
                                        pattern="([01]\d|2[0-3]):[0-5]\d"
                                        placeholder="--:--"
                                        required
                                        class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-800 font-tabular focus:ring-2 focus:ring-[#0c3c26]/15 focus:border-[#0c3c26] outline-none bg-white cursor-text"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Jam Selesai (WIB) <span class="text-rose-500">*</span></label>
                                    <input
                                        type="text"
                                        name="end_time"
                                        x-model="form.end_time"
                                        @input="onTimeInput('end_time', $event)"
                                        maxlength="5"
                                        inputmode="numeric"
                                        pattern="([01]\d|2[0-3]):[0-5]\d"
                                        placeholder="--:--"
                                        required
                                        class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-800 font-tabular focus:ring-2 focus:ring-[#0c3c26]/15 focus:border-[#0c3c26] outline-none bg-white cursor-text"
                                    />
                                </div>
                            </div>

                            <!-- Panel Daftar Slot Terisi di Tanggal Terpilih (Per Kelas) -->
                            <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 p-3 space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-semibold text-slate-700">Jadwal Terisi</span>
                                    <span class="text-[10px] text-slate-400">Merah = bentrok</span>
                                </div>

                                <template x-if="availabilityLoading">
                                    <p class="text-[11px] text-slate-400 italic py-2">Memeriksa jadwal...</p>
                                </template>

                                <template x-if="!availabilityLoading && groupedActiveDateSlots.length === 0">
                                    <p class="text-[11px] text-slate-500 py-1">
                                        Belum ada sesi di tanggal ini. Semua kelas dan unit Trainer Kit tersedia.
                                    </p>
                                </template>

                                <template x-if="!availabilityLoading && groupedActiveDateSlots.length > 0">
                                    <div class="space-y-1.5 max-h-60 overflow-y-auto pr-0.5">
                                        <template x-for="entry in groupedActiveDateSlots" :key="entry.key">
                                            <div
                                                :class="entry.hasOverlap ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-white border-slate-200/80 text-slate-700'"
                                                class="px-2.5 py-2 rounded-lg border text-[11px] space-y-1.5"
                                            >
                                                <div class="flex items-center justify-between gap-2">
                                                    <span class="font-bold font-tabular" x-text="entry.start + ' – ' + entry.end"></span>
                                                    <span class="text-[11px] font-semibold truncate" x-text="entry.classroom_name"></span>
                                                </div>
                                                <template x-if="entry.device_codes.length > 0">
                                                    <div class="flex items-center flex-wrap gap-1">
                                                        <template x-for="code in entry.device_codes" :key="code">
                                                            <span
                                                                :class="entry.hasOverlap ? 'text-rose-700' : 'text-slate-500'"
                                                                class="font-mono font-semibold text-[10px] leading-none"
                                                                x-text="code"
                                                            ></span>
                                                        </template>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- PANEL KANAN: Peserta, Materi, Alat, & Catatan -->
                        <div class="lg:col-span-7 space-y-3.5">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">
                                        Jurusan / Program Keahlian @if($departments->isNotEmpty())<span class="text-rose-500">*</span>@endif
                                    </label>
                                    <select
                                        x-model="form.department_id"
                                        @change="onDepartmentChange()"
                                        @if($departments->isNotEmpty()) required @endif
                                        class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-800 bg-white focus:ring-2 focus:ring-[#0c3c26]/15 focus:border-[#0c3c26] outline-none cursor-pointer"
                                    >
                                        <option value="">— Pilih Jurusan Terlebih Dahulu —</option>
                                        @foreach($departments as $dept)
                                            <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                                        @endforeach
                                        @if(!empty($classesByDepartment['unassigned']) && $classesByDepartment['unassigned']->isNotEmpty())
                                            <option value="unassigned">Kelas Umum (Tanpa Jurusan)</option>
                                        @endif
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Kelas <span class="text-rose-500">*</span></label>
                                    <select
                                        name="classroom_id"
                                        x-model="form.classroom_id"
                                        @change="onClassroomChange()"
                                        :disabled="!form.department_id"
                                        required
                                        class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-800 bg-white focus:ring-2 focus:ring-[#0c3c26]/15 focus:border-[#0c3c26] outline-none cursor-pointer disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed"
                                    >
                                        <option value="" x-text="form.department_id ? '— Pilih Kelas —' : '— Pilih Jurusan Terlebih Dahulu —'"></option>
                                        <template x-for="cls in filteredClasses" :key="cls.id">
                                            <option
                                                :value="cls.id"
                                                :selected="String(cls.id) === String(form.classroom_id)"
                                                :disabled="isClassWholeBusy(cls.id) && String(cls.id) !== String(form.classroom_id)"
                                                x-text="(() => { const cc = getClassConflict(cls.id); return cls.name + (cc ? ' (Terjadwal ' + cc.start + '–' + cc.end + ')' : ''); })()"
                                            ></option>
                                        </template>
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Judul Sesi Praktikum <span class="text-rose-500">*</span></label>
                                <input
                                    type="text"
                                    name="title"
                                    x-model="form.title"
                                    required
                                    placeholder="Misal: Praktikum 1 — Pengamatan Sensor pH"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-800 focus:ring-2 focus:ring-[#0c3c26]/15 focus:border-[#0c3c26] outline-none"
                                />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Modul Praktikum <span class="text-slate-400 font-normal">(Opsional)</span></label>
                                <select
                                    name="module_practicum_id"
                                    x-model="form.module_practicum_id"
                                    @change="onModuleChange()"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-800 bg-white focus:ring-2 focus:ring-[#0c3c26]/15 focus:border-[#0c3c26] outline-none cursor-pointer"
                                >
                                    <option value="">— Tanpa Modul Khusus —</option>
                                    @foreach($modules as $mod)
                                        <option value="{{ $mod->id }}">
                                            Modul {{ $mod->meeting_number }}: {{ $mod->title }}@if($mod->duration_minutes) ({{ $mod->duration_minutes }} mnt)@endif
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Mode Switcher & Alokasi Alat -->
                            <div class="space-y-2.5 pt-1">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-xs font-semibold text-slate-700">Alokasi Kelompok &amp; Trainer Kit</span>

                                    <template x-if="modalMode === 'create'">
                                        <div class="flex items-center gap-1 p-1 rounded-xl bg-slate-100 border border-slate-200/80">
                                            <button
                                                type="button"
                                                @click="bookingType = 'single'"
                                                :class="bookingType === 'single' ? 'bg-white text-slate-900 shadow-2xs font-bold' : 'text-slate-600 font-medium'"
                                                class="px-2.5 py-1 rounded-lg text-[11px] transition-colors cursor-pointer"
                                            >
                                                1 Sesi (1 Alat)
                                            </button>
                                            <button
                                                type="button"
                                                @click="bookingType = 'parallel'; prefillParallelFromGroups()"
                                                :class="bookingType === 'parallel' ? 'bg-white text-slate-900 shadow-2xs font-bold' : 'text-slate-600 font-medium'"
                                                class="px-2.5 py-1 rounded-lg text-[11px] transition-colors cursor-pointer"
                                            >
                                                Paralel (Multi-Alat)
                                            </button>
                                        </div>
                                    </template>
                                </div>

                                <!-- Mode 1: Sesi Tunggal (atau Edit) -->
                                <template x-if="bookingType === 'single' || modalMode === 'edit'">
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-[11px] font-medium text-slate-500 mb-1">Kelompok Siswa (Opsional)</label>
                                            <select
                                                name="student_group_id"
                                                x-model="form.student_group_id"
                                                @change="onSingleGroupChange()"
                                                :disabled="!form.department_id || !form.classroom_id"
                                                class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-800 bg-white focus:ring-2 focus:ring-[#0c3c26]/15 focus:border-[#0c3c26] outline-none cursor-pointer disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed"
                                            >
                                                <option value="" x-text="(!form.department_id || !form.classroom_id) ? '— Pilih Jurusan & Kelas dulu —' : '— Seluruh Kelas —'"></option>
                                                <template x-for="grp in filteredGroups" :key="grp.id">
                                                    <option
                                                        :value="grp.id"
                                                        :selected="String(grp.id) === String(form.student_group_id)"
                                                        :disabled="isGroupBusy(grp.id) && String(grp.id) !== String(form.student_group_id)"
                                                        x-text="(() => { const gc = getGroupConflict(grp.id); return grp.name + (gc ? ' (Terjadwal ' + gc.start + '–' + gc.end + ')' : ''); })()"
                                                    ></option>
                                                </template>
                                            </select>
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-medium text-slate-500 mb-1">Unit Trainer Kit</label>
                                            <select
                                                name="device_id"
                                                x-model="form.device_id"
                                                class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-800 bg-white focus:ring-2 focus:ring-[#0c3c26]/15 focus:border-[#0c3c26] outline-none cursor-pointer"
                                            >
                                                <option value="">— Tanpa Unit Kit —</option>
                                                <template x-for="dev in devicesList" :key="dev.id">
                                                    <option
                                                        :value="dev.id"
                                                        :selected="String(dev.id) === String(form.device_id)"
                                                        :disabled="isDeviceBusy(dev.id) && String(dev.id) !== String(form.device_id)"
                                                        x-text="formatDeviceLabel(dev)"
                                                    ></option>
                                                </template>
                                            </select>
                                        </div>
                                    </div>
                                </template>

                                <!-- Mode 2: Alokasi Paralel Multi-Kelompok / Multi-Alat -->
                                <template x-if="bookingType === 'parallel' && modalMode === 'create'">
                                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
                                        <div class="flex items-center justify-between gap-2">
                                            <p class="text-[11px] text-slate-500">Setiap baris tersimpan sebagai slot paralel di jam yang sama dengan alat berbeda.</p>
                                            <button
                                                type="button"
                                                @click="addAllocationRow()"
                                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 text-[11px] font-semibold text-slate-700 cursor-pointer shrink-0"
                                            >
                                                <i data-lucide="plus" class="w-3 h-3"></i>
                                                <span>Tambah Baris</span>
                                            </button>
                                        </div>

                                        <div class="space-y-2 max-h-44 overflow-y-auto pr-0.5">
                                            <template x-for="(row, idx) in allocations" :key="idx">
                                                <div class="grid grid-cols-1 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_auto] gap-2 items-center">
                                                    <select
                                                        :name="'allocations[' + idx + '][student_group_id]'"
                                                        x-model="row.student_group_id"
                                                        :disabled="!form.department_id || !form.classroom_id"
                                                        class="w-full min-w-0 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-xs text-slate-800 focus:ring-2 focus:ring-[#0c3c26]/15 focus:border-[#0c3c26] outline-none disabled:bg-slate-100 disabled:text-slate-400 disabled:cursor-not-allowed"
                                                    >
                                                        <option value="" x-text="(!form.department_id || !form.classroom_id) ? 'Pilih Jurusan & Kelas dulu' : 'Seluruh Kelas / Bebas'"></option>
                                                        <template x-for="grp in filteredGroups" :key="grp.id">
                                                            <option
                                                                :value="grp.id"
                                                                :selected="String(grp.id) === String(row.student_group_id)"
                                                                :disabled="isGroupBusy(grp.id) && String(grp.id) !== String(row.student_group_id)"
                                                                x-text="(() => { const gc = getGroupConflict(grp.id); return grp.name + (gc ? ' (Terjadwal ' + gc.start + '–' + gc.end + ')' : ''); })()"
                                                            ></option>
                                                        </template>
                                                    </select>

                                                    <select
                                                        :name="'allocations[' + idx + '][device_id]'"
                                                        x-model="row.device_id"
                                                        required
                                                        class="w-full min-w-0 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-xs text-slate-800 focus:ring-2 focus:ring-[#0c3c26]/15 focus:border-[#0c3c26] outline-none"
                                                    >
                                                        <option value="">Pilih Unit Trainer Kit...</option>
                                                        <template x-for="dev in devicesList" :key="dev.id">
                                                            <option
                                                                :value="dev.id"
                                                                :selected="String(dev.id) === String(row.device_id)"
                                                                :disabled="isDeviceBusy(dev.id) && String(dev.id) !== String(row.device_id)"
                                                                x-text="formatDeviceLabel(dev)"
                                                            ></option>
                                                        </template>
                                                    </select>

                                                    <button
                                                        type="button"
                                                        @click="removeAllocationRow(idx)"
                                                        x-show="allocations.length > 1"
                                                        class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 cursor-pointer justify-self-end"
                                                        title="Hapus baris"
                                                    >
                                                        <i data-lucide="x" class="w-3.5 h-3.5"></i>
                                                    </button>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-1">Agenda / Catatan Praktikum <span class="text-slate-400 font-normal">(Opsional)</span></label>
                                <textarea
                                    name="agenda"
                                    x-model="form.agenda"
                                    rows="2"
                                    placeholder="Catatan teknis persiapan alat, bahan tanam, atau pembagian tugas..."
                                    class="w-full px-3 py-2 rounded-xl border border-slate-200 text-xs text-slate-800 focus:ring-2 focus:ring-[#0c3c26]/15 focus:border-[#0c3c26] outline-none"
                                ></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Real-Time Conflict Warning Banner -->
                    <div
                        x-show="modalConflicts.length > 0"
                        x-cloak
                        class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1"
                    >
                        <div class="font-bold flex items-center gap-1.5">
                            <i data-lucide="alert-triangle" class="w-4 h-4 text-rose-600 shrink-0"></i>
                            <span>Jadwal Bentrok — Tidak Dapat Disimpan</span>
                        </div>
                        <ul class="list-disc pl-5 space-y-0.5 text-[11px] text-rose-700">
                            <template x-for="(msg, i) in modalConflicts" :key="i">
                                <li x-text="msg"></li>
                            </template>
                        </ul>
                    </div>

                    <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2.5">
                        <button
                            type="button"
                            @click="showModal = false"
                            class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="modalConflicts.length > 0"
                            class="px-5 py-2 rounded-xl bg-[#0c3c26] hover:bg-[#092e1d] text-white text-xs font-semibold shadow-2xs cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                            x-text="modalMode === 'edit' ? 'Simpan Perubahan' : 'Simpan Jadwal'"
                        ></button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection
