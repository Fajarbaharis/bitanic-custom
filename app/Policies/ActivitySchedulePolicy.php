<?php

namespace App\Policies;

use App\Models\ActivitySchedule;
use App\Models\User;

class ActivitySchedulePolicy
{
    /**
     * Determine whether the user can view schedules.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can manage (create, update, delete) schedules.
     */
    public function manage(User $user, ?ActivitySchedule $schedule = null): bool
    {
        if ($user->isSuperuser()) {
            return true;
        }

        if (! $user->isTeacher() && ! $user->isAdmin()) {
            return false;
        }

        if (! $user->effectiveSchoolId()) {
            return false;
        }

        if ($schedule !== null) {
            if ((int) $user->effectiveSchoolId() !== (int) $schedule->school_id) {
                return false;
            }

            if ($user->isGuru()) {
                return $schedule->classroom !== null
                    && (int) $schedule->classroom->homeroom_teacher_id === (int) $user->id;
            }

            return true;
        }

        return true;
    }
}
