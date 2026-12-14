<?php

namespace App\Policies;

use App\Models\Classroom;
use App\Models\User;

class ClassroomPolicy
{
    /**
     * Determine whether the user can view any classrooms.
     */
    public function viewAny(User $user): bool
    {
        return $user->isSuperuser() || $user->effectiveSchoolId() !== null;
    }

    /**
     * Determine whether the user can view the classroom.
     */
    public function view(User $user, Classroom $classroom): bool
    {
        if ($user->isSuperuser()) {
            return true;
        }

        if ($user->effectiveSchoolId() === null || (int) $user->effectiveSchoolId() !== (int) $classroom->school_id) {
            return false;
        }

        if ($user->isGuru()) {
            return (int) $classroom->homeroom_teacher_id === (int) $user->id;
        }

        if ($user->isSiswa()) {
            return (int) ($user->profile?->classroom_id ?? 0) === (int) $classroom->id;
        }

        return true;
    }

    /**
     * Determine whether the user can create classrooms.
     */
    public function create(User $user): bool
    {
        if ($user->isSuperuser()) {
            return true;
        }

        return $user->isAdmin() && $user->effectiveSchoolId() !== null;
    }

    /**
     * Determine whether the user can update the classroom.
     */
    public function update(User $user, Classroom $classroom): bool
    {
        if ($user->isSuperuser()) {
            return true;
        }

        return $user->isAdmin()
            && $user->effectiveSchoolId() !== null
            && (int) $user->effectiveSchoolId() === (int) $classroom->school_id;
    }

    /**
     * Determine whether the user can delete the classroom.
     */
    public function delete(User $user, Classroom $classroom): bool
    {
        if ($user->isSuperuser()) {
            return true;
        }

        return $user->isAdmin()
            && $user->effectiveSchoolId() !== null
            && (int) $user->effectiveSchoolId() === (int) $classroom->school_id;
    }
}
