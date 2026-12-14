<?php

namespace App\Actions\Schedule;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\ModulePracticum;
use App\Models\StudentGroup;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateBatchScheduleAction
{
    /**
     * Create multiple parallel practicum schedule allocations for the same time slot
     * (e.g., 1 class split across multiple groups & Trainer Kits concurrently).
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array{device_id?: int|string|null, student_group_id?: int|string|null}>  $allocations
     * @return Collection<int, ActivitySchedule>
     *
     * @throws ValidationException
     */
    public function execute(array $data, array $allocations, ?User $creator = null): Collection
    {
        $classroomId = ! empty($data['classroom_id']) ? (int) $data['classroom_id'] : null;
        $modulePracticumId = ! empty($data['module_practicum_id']) ? (int) $data['module_practicum_id'] : null;
        $date = $data['activity_date'];
        $startTime = $data['start_time'];
        $endTime = $data['end_time'];

        if ($startTime >= $endTime) {
            throw ValidationException::withMessages([
                'end_time' => 'Jam selesai praktikum harus lebih besar daripada jam mulai.',
            ]);
        }

        $normalized = collect($allocations)
            ->map(static fn (array $item): array => [
                'device_id' => ! empty($item['device_id']) ? (int) $item['device_id'] : null,
                'student_group_id' => ! empty($item['student_group_id']) ? (int) $item['student_group_id'] : null,
            ])
            ->filter(static fn (array $item): bool => $item['device_id'] !== null)
            ->values();

        if ($normalized->isEmpty()) {
            throw ValidationException::withMessages([
                'allocations' => 'Pilih minimal satu pasangan Unit Trainer Kit untuk alokasi paralel.',
            ]);
        }

        $deviceIds = $normalized->pluck('device_id')->all();
        if (count($deviceIds) !== count(array_unique($deviceIds))) {
            throw ValidationException::withMessages([
                'allocations' => 'Unit Trainer Kit yang sama tidak boleh dipilih dua kali pada jam yang sama.',
            ]);
        }

        $groupIds = $normalized->pluck('student_group_id')->filter()->all();
        if (count($groupIds) !== count(array_unique($groupIds))) {
            throw ValidationException::withMessages([
                'allocations' => 'Kelompok siswa yang sama tidak boleh dialokasikan ke dua unit kit pada jam yang sama.',
            ]);
        }

        return DB::transaction(function () use (
            $data,
            $normalized,
            $creator,
            $classroomId,
            $modulePracticumId,
            $date,
            $startTime,
            $endTime
        ): Collection {
            $creatorSchoolId = $creator?->effectiveSchoolId();

            if ($creator && $creator->isGuru() && ! $classroomId) {
                throw ValidationException::withMessages([
                    'classroom_id' => 'Guru pembimbing wajib memilih kelas bimbingan untuk jadwal praktikum.',
                ]);
            }

            $classroom = null;
            if ($classroomId) {
                $classroom = Classroom::whereKey($classroomId)->lockForUpdate()->firstOrFail();
                if ($creator && ! $creator->isSuperuser() && (! $creatorSchoolId || (int) $classroom->school_id !== (int) $creatorSchoolId)) {
                    throw ValidationException::withMessages([
                        'classroom_id' => 'Kelas tersebut bukan milik sekolah Anda.',
                    ]);
                }

                if ($creator && $creator->isGuru() && (int) $classroom->homeroom_teacher_id !== (int) $creator->id) {
                    throw ValidationException::withMessages([
                        'classroom_id' => 'Anda hanya dapat menjadwalkan kelas yang ditugaskan kepada Anda.',
                    ]);
                }
            }

            $timeOverlap = static function ($query) use ($startTime, $endTime): void {
                $query->where('start_time', '<', $endTime)
                    ->where('end_time', '>', $startTime);
            };

            $resolvedSchoolId = $data['school_id']
                ?? $creatorSchoolId
                ?? $classroom?->school_id;

            // Validate whole-class collision if classroom is set
            if ($classroomId) {
                $hasWholeClassConflict = ActivitySchedule::where('classroom_id', $classroomId)
                    ->whereNull('student_group_id')
                    ->whereDate('activity_date', $date)
                    ->where($timeOverlap)
                    ->exists();

                if ($hasWholeClassConflict) {
                    throw ValidationException::withMessages([
                        'classroom_id' => 'Kelas tersebut sudah memiliki jadwal penuh pada rentang jam tersebut.',
                    ]);
                }
            }

            if ($modulePracticumId) {
                $selectedModule = ModulePracticum::whereKey($modulePracticumId)->firstOrFail();
                if ($selectedModule->isCustom() && $resolvedSchoolId && (int) $selectedModule->school_id !== (int) $resolvedSchoolId) {
                    throw ValidationException::withMessages([
                        'module_practicum_id' => 'Modul praktikum kustom yang dipilih bukan milik sekolah ini.',
                    ]);
                }
            }

            $created = collect();

            foreach ($normalized as $slot) {
                $device = Device::whereKey($slot['device_id'])->lockForUpdate()->firstOrFail();
                if ($creator && ! $creator->isSuperuser() && (! $creatorSchoolId || (int) $device->school_id !== (int) $creatorSchoolId)) {
                    throw ValidationException::withMessages([
                        'allocations' => "Unit {$device->code} bukan milik sekolah Anda.",
                    ]);
                }

                $slotSchoolId = $resolvedSchoolId ?? $device->school_id;

                $hasKitConflict = ActivitySchedule::where('device_id', $device->id)
                    ->whereDate('activity_date', $date)
                    ->where($timeOverlap)
                    ->exists();

                if ($hasKitConflict) {
                    throw ValidationException::withMessages([
                        'allocations' => "Unit {$device->code} sudah terjadwal pada tanggal & rentang jam tersebut.",
                    ]);
                }

                $groupId = $slot['student_group_id'];
                if ($groupId) {
                    $group = StudentGroup::whereKey($groupId)->lockForUpdate()->firstOrFail();
                    if ($creator && ! $creator->isSuperuser() && (! $creatorSchoolId || (int) $group->school_id !== (int) $creatorSchoolId)) {
                        throw ValidationException::withMessages([
                            'allocations' => "Kelompok {$group->name} bukan milik sekolah Anda.",
                        ]);
                    }
                    if ($classroomId && $group->classroom_id && (int) $group->classroom_id !== (int) $classroomId) {
                        throw ValidationException::withMessages([
                            'allocations' => "Kelompok {$group->name} tidak terdaftar di kelas yang dipilih.",
                        ]);
                    }

                    $hasGroupConflict = ActivitySchedule::where('student_group_id', $groupId)
                        ->whereDate('activity_date', $date)
                        ->where($timeOverlap)
                        ->exists();

                    if ($hasGroupConflict) {
                        throw ValidationException::withMessages([
                            'allocations' => "Kelompok {$group->name} sudah memiliki jadwal pada rentang jam tersebut.",
                        ]);
                    }
                }

                $schedule = ActivitySchedule::create([
                    'school_id' => $slotSchoolId,
                    'classroom_id' => $classroomId,
                    'student_group_id' => $groupId,
                    'device_id' => $device->id,
                    'module_practicum_id' => $modulePracticumId,
                    'title' => $data['title'],
                    'activity_date' => $date,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                    'agenda' => $data['agenda'] ?? null,
                ]);

                if ($creator) {
                    $schedule->participants()->create([
                        'user_id' => $creator->id,
                        'role' => ($creator->isGuru() || $creator->isSuperuser() || $creator->isAdmin()) ? 'guru' : 'siswa',
                    ]);
                }

                $created->push($schedule);
            }

            return $created;
        });
    }
}
