<?php

namespace App\Actions\Schedule;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\ModulePracticum;
use App\Models\StudentGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateScheduleAction
{
    /**
     * Update an existing practicum schedule while enforcing time-overlap and school-tenancy invariants.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function execute(ActivitySchedule $schedule, array $data, ?User $actor = null): ActivitySchedule
    {
        $deviceId = ! empty($data['device_id']) ? (int) $data['device_id'] : null;
        $classroomId = ! empty($data['classroom_id']) ? (int) $data['classroom_id'] : null;
        $studentGroupId = ! empty($data['student_group_id']) ? (int) $data['student_group_id'] : null;
        $modulePracticumId = ! empty($data['module_practicum_id']) ? (int) $data['module_practicum_id'] : null;
        $date = $data['activity_date'];
        $startTime = $data['start_time'];
        $endTime = $data['end_time'];

        if ($startTime >= $endTime) {
            throw ValidationException::withMessages([
                'end_time' => 'Jam selesai praktikum harus lebih besar daripada jam mulai.',
            ]);
        }

        return DB::transaction(function () use (
            $schedule,
            $data,
            $actor,
            $deviceId,
            $classroomId,
            $studentGroupId,
            $modulePracticumId,
            $date,
            $startTime,
            $endTime
        ): ActivitySchedule {
            /** @var ActivitySchedule $lockedSchedule */
            $lockedSchedule = ActivitySchedule::whereKey($schedule->id)->lockForUpdate()->firstOrFail();

            $targetSchoolId = $lockedSchedule->school_id;
            $actorSchoolId = $actor?->effectiveSchoolId();

            if ($deviceId) {
                $device = Device::whereKey($deviceId)->lockForUpdate()->firstOrFail();
                if ($actor && ! $actor->isSuperuser() && (! $actorSchoolId || (int) $device->school_id !== (int) $actorSchoolId)) {
                    throw ValidationException::withMessages([
                        'device_id' => 'Unit Trainer Kit tersebut bukan milik sekolah Anda.',
                    ]);
                }
                if ($targetSchoolId && (int) $device->school_id !== (int) $targetSchoolId) {
                    throw ValidationException::withMessages([
                        'device_id' => 'Unit Trainer Kit harus berada pada sekolah yang sama dengan jadwal.',
                    ]);
                }
            }

            if ($actor && $actor->isGuru() && ! $classroomId) {
                throw ValidationException::withMessages([
                    'classroom_id' => 'Guru pembimbing wajib memilih kelas bimbingan untuk jadwal praktikum.',
                ]);
            }

            if ($classroomId) {
                $classroom = Classroom::whereKey($classroomId)->lockForUpdate()->firstOrFail();
                if ($actor && ! $actor->isSuperuser() && (! $actorSchoolId || (int) $classroom->school_id !== (int) $actorSchoolId)) {
                    throw ValidationException::withMessages([
                        'classroom_id' => 'Kelas tersebut bukan milik sekolah Anda.',
                    ]);
                }
                if ($targetSchoolId && (int) $classroom->school_id !== (int) $targetSchoolId) {
                    throw ValidationException::withMessages([
                        'classroom_id' => 'Kelas harus berada pada sekolah yang sama dengan jadwal.',
                    ]);
                }
                if ($actor && $actor->isGuru() && (int) $classroom->homeroom_teacher_id !== (int) $actor->id) {
                    throw ValidationException::withMessages([
                        'classroom_id' => 'Anda hanya dapat menjadwalkan kelas yang ditugaskan kepada Anda.',
                    ]);
                }
            }

            if ($studentGroupId) {
                $studentGroup = StudentGroup::whereKey($studentGroupId)->lockForUpdate()->firstOrFail();
                if ($actor && ! $actor->isSuperuser() && (! $actorSchoolId || (int) $studentGroup->school_id !== (int) $actorSchoolId)) {
                    throw ValidationException::withMessages([
                        'student_group_id' => 'Kelompok siswa tersebut bukan milik sekolah Anda.',
                    ]);
                }
                if ($classroomId && $studentGroup->classroom_id && (int) $studentGroup->classroom_id !== (int) $classroomId) {
                    throw ValidationException::withMessages([
                        'student_group_id' => 'Kelompok praktikum tidak terdaftar dalam kelas yang dipilih.',
                    ]);
                }
            }

            if ($modulePracticumId) {
                $selectedModule = ModulePracticum::whereKey($modulePracticumId)->firstOrFail();
                if ($selectedModule->isCustom() && $targetSchoolId && (int) $selectedModule->school_id !== (int) $targetSchoolId) {
                    throw ValidationException::withMessages([
                        'module_practicum_id' => 'Modul praktikum kustom yang dipilih bukan milik sekolah ini.',
                    ]);
                }
            }

            $timeOverlap = static function ($query) use ($startTime, $endTime): void {
                $query->where('start_time', '<', $endTime)
                    ->where('end_time', '>', $startTime);
            };

            if ($deviceId) {
                $hasKitConflict = ActivitySchedule::where('id', '!=', $lockedSchedule->id)
                    ->where('device_id', $deviceId)
                    ->whereDate('activity_date', $date)
                    ->where($timeOverlap)
                    ->exists();

                if ($hasKitConflict) {
                    throw ValidationException::withMessages([
                        'device_id' => 'Unit Trainer Kit tersebut telah dialokasikan untuk sesi lain pada rentang jam tersebut.',
                    ]);
                }
            }

            if ($classroomId) {
                $classConflictQuery = ActivitySchedule::where('id', '!=', $lockedSchedule->id)
                    ->where('classroom_id', $classroomId)
                    ->whereDate('activity_date', $date)
                    ->where($timeOverlap);

                if ($studentGroupId) {
                    $classConflictQuery->whereNull('student_group_id');
                }

                if ($classConflictQuery->exists()) {
                    throw ValidationException::withMessages([
                        'classroom_id' => 'Kelas tersebut sudah memiliki jadwal penuh pada rentang jam tersebut.',
                    ]);
                }
            }

            if ($studentGroupId) {
                $hasGroupConflict = ActivitySchedule::where('id', '!=', $lockedSchedule->id)
                    ->where('student_group_id', $studentGroupId)
                    ->whereDate('activity_date', $date)
                    ->where($timeOverlap)
                    ->exists();

                if ($hasGroupConflict) {
                    throw ValidationException::withMessages([
                        'student_group_id' => 'Kelompok siswa tersebut telah memiliki jadwal lain pada rentang jam tersebut.',
                    ]);
                }
            }

            $lockedSchedule->update([
                'classroom_id' => $classroomId,
                'student_group_id' => $studentGroupId,
                'device_id' => $deviceId,
                'media_slot' => ($deviceId && ! empty($data['media_slot'])) ? (int) $data['media_slot'] : null,
                'module_practicum_id' => $modulePracticumId,
                'title' => $data['title'],
                'activity_date' => $date,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'agenda' => $data['agenda'] ?? null,
            ]);

            return $lockedSchedule->fresh();
        });
    }
}
