<?php

namespace App\Policies;

use App\Models\CropType;
use App\Models\User;

class CropTypePolicy
{
    /**
     * Determine whether the user can view the list of crop types.
     */
    public function viewAny(User $user): bool
    {
        return $user->isSuperuser() || $user->isAdmin() || $user->isTeacher() || $user->isStudent();
    }

    /**
     * Determine whether the user can create a crop type.
     */
    public function create(User $user): bool
    {
        if ($user->isSuperuser()) {
            return true;
        }

        if ($user->isAdmin() && ! empty($user->effectiveSchoolId())) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can update the crop type.
     */
    public function update(User $user, CropType $cropType): bool
    {
        if ($user->isSuperuser()) {
            return true;
        }

        // Global templates cannot be edited by school users
        if ($cropType->is_global || empty($cropType->school_id)) {
            return false;
        }

        // School admins can only edit items belonging to their own school (guru is read-only)
        if ($user->isAdmin() && ! empty($user->effectiveSchoolId())) {
            return (int) $user->effectiveSchoolId() === (int) $cropType->school_id;
        }

        return false;
    }

    /**
     * Determine whether the user can delete the crop type.
     */
    public function delete(User $user, CropType $cropType): bool
    {
        if ($user->isSuperuser()) {
            return true;
        }

        // Global templates cannot be deleted by school users
        if ($cropType->is_global || empty($cropType->school_id)) {
            return false;
        }

        // School admins can only delete items belonging to their own school (guru is read-only)
        if ($user->isAdmin() && ! empty($user->effectiveSchoolId())) {
            return (int) $user->effectiveSchoolId() === (int) $cropType->school_id;
        }

        return false;
    }
}
