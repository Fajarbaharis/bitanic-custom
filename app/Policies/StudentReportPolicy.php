<?php

namespace App\Policies;

use App\Models\StudentReport;
use App\Models\User;

class StudentReportPolicy
{
    /**
     * Determine whether the user can view the student report.
     */
    public function view(User $user, StudentReport $report): bool
    {
        if ($user->isSuperuser()) {
            return true;
        }

        if ($user->id === $report->user_id) {
            return true;
        }

        $reportStudent = $report->user;
        if (! $reportStudent || ! $reportStudent->school_id) {
            return false;
        }

        if ($user->isSiswa()) {
            if (! $report->student_group_id || ! $user->school_id || (int) $user->school_id !== (int) $reportStudent->school_id) {
                return false;
            }

            $user->loadMissing('profile');

            return (int) ($user->profile?->student_group_id ?? 0) === (int) $report->student_group_id;
        }

        if (! ($user->isTeacher() || $user->isAdmin()) || $user->effectiveSchoolId() === null || (int) $user->effectiveSchoolId() !== (int) $reportStudent->school_id) {
            return false;
        }

        if ($user->isGuru()) {
            $reportStudent->loadMissing('profile.classroom');

            return (int) ($reportStudent->profile?->classroom?->homeroom_teacher_id ?? 0) === (int) $user->id;
        }

        return true;
    }

    /**
     * Determine whether the user can grade the student report.
     */
    public function grade(User $user, StudentReport $report): bool
    {
        if ($user->isSuperuser()) {
            return true;
        }

        if (! $user->isTeacher() && ! $user->isAdmin()) {
            return false;
        }

        $reportStudent = $report->user;
        if (! $reportStudent || ! $reportStudent->school_id) {
            return false;
        }

        if ($user->effectiveSchoolId() === null || (int) $user->effectiveSchoolId() !== (int) $reportStudent->school_id) {
            return false;
        }

        if ($user->isGuru()) {
            $reportStudent->loadMissing('profile.classroom');

            return (int) ($reportStudent->profile?->classroom?->homeroom_teacher_id ?? 0) === (int) $user->id;
        }

        return true;
    }

    /**
     * Determine whether the user can request revision for the student report.
     */
    public function requestRevision(User $user, StudentReport $report): bool
    {
        return $this->grade($user, $report);
    }
}
