<?php

namespace App\Services\Academic;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ScheduleContextResolver
{
    public const TIMEZONE = 'Asia/Jakarta';

    /**
     * Get current or provided Carbon instance anchored to Asia/Jakarta (WIB).
     */
    public function nowWib(?Carbon $reference = null): Carbon
    {
        return $reference
            ? $reference->copy()->setTimezone(self::TIMEZONE)
            : Carbon::now(self::TIMEZONE);
    }

    /**
     * Check whether a student belongs to a schedule via explicit participant row
     * or via their assigned classroom (and student group when schedule targets a specific group).
     */
    public function studentMatchesSchedule(User $student, ActivitySchedule $schedule): bool
    {
        if ($schedule->school_id && (! $student->school_id || (int) $schedule->school_id !== (int) $student->school_id)) {
            return false;
        }

        $isDirectParticipant = $schedule->relationLoaded('participants')
            ? $schedule->participants->contains('user_id', $student->id)
            : $schedule->participants()->where('user_id', $student->id)->exists();

        if ($isDirectParticipant) {
            return true;
        }

        $student->loadMissing('profile');
        $profile = $student->profile;
        if (! $profile || ! $profile->classroom_id || ! $schedule->classroom_id) {
            return false;
        }

        if ((int) $schedule->classroom_id !== (int) $profile->classroom_id) {
            return false;
        }

        if ($schedule->student_group_id === null) {
            return true;
        }

        return $profile->student_group_id !== null
            && (int) $schedule->student_group_id === (int) $profile->student_group_id;
    }

    /**
     * Scope an ActivitySchedule query to sessions visible/relevant to a specific student.
     *
     * @param  Builder<ActivitySchedule>  $query
     * @return Builder<ActivitySchedule>
     */
    public function scopeQueryForStudent(Builder $query, User $student): Builder
    {
        $student->loadMissing('profile');
        $profile = $student->profile;

        return $query
            ->when($student->school_id, fn (Builder $q) => $q->where('school_id', $student->school_id))
            ->where(function (Builder $q) use ($student, $profile) {
                $q->whereHas('participants', fn (Builder $pq) => $pq->where('user_id', $student->id));

                if ($profile && $profile->classroom_id) {
                    $q->orWhere(function (Builder $cq) use ($profile) {
                        $cq->where('classroom_id', $profile->classroom_id)
                            ->where(function (Builder $gq) use ($profile) {
                                $gq->whereNull('student_group_id');
                                if ($profile->student_group_id) {
                                    $gq->orWhere('student_group_id', $profile->student_group_id);
                                }
                            });
                    });
                }
            });
    }

    /**
     * Find the currently running practicum session for a specific Trainer Kit device.
     */
    public function findActiveNowForDevice(int $deviceId, ?int $schoolId = null, ?Carbon $reference = null): ?ActivitySchedule
    {
        $nowWib = $this->nowWib($reference);
        $todayStr = $nowWib->toDateString();
        $timeStr = $nowWib->format('H:i:s');

        return ActivitySchedule::with(['classroom', 'studentGroup', 'modulePracticum', 'device', 'participants.user'])
            ->where('device_id', $deviceId)
            ->when($schoolId !== null, fn (Builder $q) => $q->where('school_id', $schoolId))
            ->whereDate('activity_date', $todayStr)
            ->where('start_time', '<=', $timeStr)
            ->where('end_time', '>=', $timeStr)
            ->orderBy('start_time')
            ->first();
    }

    /**
     * Batch-resolve currently running sessions mapped by device_id to avoid N+1 queries.
     *
     * @param  iterable<int, int|string>  $deviceIds
     * @return Collection<int, ActivitySchedule>
     */
    public function findActiveMapForDevices(iterable $deviceIds, ?int $schoolId = null, ?Carbon $reference = null): Collection
    {
        $ids = collect($deviceIds)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        if (empty($ids)) {
            return collect();
        }

        $nowWib = $this->nowWib($reference);
        $todayStr = $nowWib->toDateString();
        $timeStr = $nowWib->format('H:i:s');

        return ActivitySchedule::with(['classroom', 'studentGroup', 'modulePracticum', 'participants.user'])
            ->whereIn('device_id', $ids)
            ->when($schoolId !== null, fn (Builder $q) => $q->where('school_id', $schoolId))
            ->whereDate('activity_date', $todayStr)
            ->where('start_time', '<=', $timeStr)
            ->where('end_time', '>=', $timeStr)
            ->orderBy('start_time')
            ->get()
            ->keyBy('device_id');
    }

    /**
     * Find all currently running practicum sessions assigned to classrooms mentored by the given teacher.
     *
     * @return Collection<int, ActivitySchedule>
     */
    public function findActiveSchedulesForTeacher(User $teacher, ?Carbon $reference = null): Collection
    {
        if (! $teacher->school_id) {
            return collect();
        }

        $nowWib = $this->nowWib($reference);
        $todayStr = $nowWib->toDateString();
        $timeStr = $nowWib->format('H:i:s');

        return ActivitySchedule::with(['classroom', 'studentGroup', 'modulePracticum', 'device'])
            ->where('school_id', $teacher->school_id)
            ->whereNotNull('device_id')
            ->whereDate('activity_date', $todayStr)
            ->where('start_time', '<=', $timeStr)
            ->where('end_time', '>=', $timeStr)
            ->whereHas('classroom', fn (Builder $q) => $q->where('homeroom_teacher_id', $teacher->id))
            ->orderBy('start_time')
            ->get();
    }

    /**
     * Find the currently running practicum session for a specific student (with an assigned device).
     */
    public function findActiveNowForStudent(User $student, ?int $moduleId = null, ?Carbon $reference = null): ?ActivitySchedule
    {
        $nowWib = $this->nowWib($reference);
        $todayStr = $nowWib->toDateString();
        $timeStr = $nowWib->format('H:i:s');

        $query = ActivitySchedule::with(['device', 'classroom', 'studentGroup', 'modulePracticum', 'participants.user'])
            ->whereDate('activity_date', $todayStr)
            ->whereNotNull('device_id')
            ->where('start_time', '<=', $timeStr)
            ->where('end_time', '>=', $timeStr);

        $this->scopeQueryForStudent($query, $student);

        if ($moduleId !== null) {
            $matchingModule = (clone $query)
                ->where('module_practicum_id', $moduleId)
                ->orderBy('start_time')
                ->first();

            if ($matchingModule) {
                return $matchingModule;
            }
        }

        return $query->orderBy('start_time')->first();
    }

    /**
     * Find today's next upcoming or currently active schedule for a student (used for default focus).
     */
    public function findBestTodayForStudent(User $student, ?Carbon $reference = null): ?ActivitySchedule
    {
        $nowWib = $this->nowWib($reference);
        $todaySchedules = $this->getTodaySchedulesForUser($student, $student->school_id, $nowWib)
            ->whereNotNull('device_id')
            ->values();

        if ($todaySchedules->isEmpty()) {
            return null;
        }

        return $todaySchedules->first(fn (ActivitySchedule $s) => $this->resolveSessionStatus($s, $nowWib) === 'running')
            ?? $todaySchedules->first(fn (ActivitySchedule $s) => $this->resolveSessionStatus($s, $nowWib) === 'upcoming')
            ?? $todaySchedules->first();
    }

    /**
     * Get today's schedules in Asia/Jakarta (WIB), scoped by user role (student vs school staff).
     *
     * @return Collection<int, ActivitySchedule>
     */
    public function getTodaySchedulesForUser(?User $user, ?int $targetSchoolId = null, ?Carbon $reference = null): Collection
    {
        $nowWib = $this->nowWib($reference);
        $todayStr = $nowWib->toDateString();

        $query = ActivitySchedule::with(['device', 'classroom.homeroomTeacher', 'studentGroup', 'modulePracticum', 'participants.user'])
            ->whereDate('activity_date', $todayStr)
            ->orderBy('start_time');

        if ($user && $user->isSiswa()) {
            $this->scopeQueryForStudent($query, $user);
        } elseif ($targetSchoolId !== null) {
            $query->where('school_id', $targetSchoolId);
        }

        return $query->get()->each(function (ActivitySchedule $schedule) use ($nowWib): void {
            $schedule->setAttribute('session_status', $this->resolveSessionStatus($schedule, $nowWib));
        });
    }

    /**
     * Get today & upcoming schedules in Asia/Jakarta (WIB) ordered chronologically.
     *
     * @return Collection<int, ActivitySchedule>
     */
    public function getUpcomingSchedulesForUser(?User $user, ?int $targetSchoolId = null, int $limit = 4, ?Carbon $reference = null): Collection
    {
        $nowWib = $this->nowWib($reference);
        $todayStr = $nowWib->toDateString();

        $query = ActivitySchedule::with(['device', 'classroom.homeroomTeacher', 'studentGroup', 'modulePracticum', 'participants.user'])
            ->whereDate('activity_date', '>=', $todayStr)
            ->orderBy('activity_date')
            ->orderBy('start_time');

        if ($user && $user->isSiswa()) {
            $this->scopeQueryForStudent($query, $user);
        } elseif ($targetSchoolId !== null) {
            $query->where('school_id', $targetSchoolId);
        }

        return $query->take($limit)->get()->each(function (ActivitySchedule $schedule) use ($nowWib): void {
            $schedule->setAttribute('session_status', $this->resolveSessionStatus($schedule, $nowWib));
        });
    }

    /**
     * Get schedules for a specific classroom within the current Monday–Sunday WIB week.
     *
     * @return Collection<int, ActivitySchedule>
     */
    public function getClassroomWeekSchedules(Classroom $classroom, ?Carbon $reference = null): Collection
    {
        $nowWib = $this->nowWib($reference);
        $weekStart = $nowWib->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
        $weekEnd = $nowWib->copy()->endOfWeek(Carbon::SUNDAY)->toDateString();

        return ActivitySchedule::with(['device', 'studentGroup', 'modulePracticum', 'participants.user'])
            ->where('school_id', $classroom->school_id)
            ->where('classroom_id', $classroom->id)
            ->whereBetween('activity_date', [$weekStart, $weekEnd])
            ->orderBy('activity_date')
            ->orderBy('start_time')
            ->get()
            ->each(function (ActivitySchedule $schedule) use ($nowWib): void {
                $schedule->setAttribute('session_status', $this->resolveSessionStatus($schedule, $nowWib));
            });
    }

    /**
     * Determine whether a schedule is currently running, upcoming, or finished relative to WIB now.
     */
    public function resolveSessionStatus(ActivitySchedule $schedule, ?Carbon $reference = null): string
    {
        $nowWib = $this->nowWib($reference);
        $todayStr = $nowWib->toDateString();
        $dateStr = $schedule->activity_date?->format('Y-m-d');

        if (! $dateStr) {
            return 'upcoming';
        }

        if ($dateStr < $todayStr) {
            return 'finished';
        }

        if ($dateStr > $todayStr) {
            return 'upcoming';
        }

        $timeNow = $nowWib->format('H:i:s');
        $startTime = $this->normalizeTime($schedule->start_time);
        $endTime = $this->normalizeTime($schedule->end_time);

        if ($startTime && $endTime) {
            if ($timeNow >= $startTime && $timeNow <= $endTime) {
                return 'running';
            }

            if ($timeNow > $endTime) {
                return 'finished';
            }
        }

        return 'upcoming';
    }

    /**
     * Resolve schedule session window in UTC for TelemetryReading comparisons.
     *
     * @return array{start: Carbon, end: Carbon}|null
     */
    public function resolveSessionWindowUtc(ActivitySchedule $schedule): ?array
    {
        if (! $schedule->activity_date || ! $schedule->start_time || ! $schedule->end_time) {
            return null;
        }

        $dateStr = $schedule->activity_date->format('Y-m-d');
        $startTime = $this->normalizeTime($schedule->start_time);
        $endTime = $this->normalizeTime($schedule->end_time, endBoundary: true);

        if (! $startTime || ! $endTime) {
            return null;
        }

        try {
            $startUtc = Carbon::createFromFormat('Y-m-d H:i:s', "{$dateStr} {$startTime}", self::TIMEZONE)->setTimezone('UTC');
            $endUtc = Carbon::createFromFormat('Y-m-d H:i:s', "{$dateStr} {$endTime}", self::TIMEZONE)->setTimezone('UTC');

            return ['start' => $startUtc, 'end' => $endUtc];
        } catch (\Throwable) {
            return null;
        }
    }

    protected function normalizeTime(?string $time, bool $endBoundary = false): ?string
    {
        if (! is_string($time) || $time === '') {
            return null;
        }

        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $time)) {
            return $time;
        }

        if (preg_match('/^\d{2}:\d{2}$/', $time)) {
            return $endBoundary ? "{$time}:59" : "{$time}:00";
        }

        return null;
    }
}
