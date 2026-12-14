<?php

namespace App\Policies;

use App\Models\ModulePracticum;
use App\Models\User;

class ModulePracticumPolicy
{
    /**
     * Determine whether the user can view any modules.
     */
    public function viewAny(?User $user): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the specific module.
     */
    public function view(?User $user, ModulePracticum $module): bool
    {
        // Global / Core curriculum can be viewed by anyone (including guests)
        if ($module->isGlobal()) {
            return true;
        }

        // Custom school module requires authentication
        if (! $user) {
            return false;
        }

        // Superuser can view any school module
        if ($user->isSuperuser()) {
            return true;
        }

        // Must belong to the same school
        return $user->effectiveSchoolId() && (int) $user->effectiveSchoolId() === (int) $module->school_id;
    }

    /**
     * Determine whether the user can create modules.
     */
    public function create(User $user): bool
    {
        if ($user->isSuperuser()) {
            return true;
        }

        // School admins can create custom modules for their school (guru is read-only)
        return $user->isAdmin() && (bool) $user->effectiveSchoolId();
    }

    /**
     * Determine whether the user can update the module.
     */
    public function update(User $user, ModulePracticum $module): bool
    {
        // Superuser can update anything
        if ($user->isSuperuser()) {
            return true;
        }

        // Admins cannot mutate core/global modules directly
        if ($module->isGlobal()) {
            return false;
        }

        // For school custom modules, must be admin of that school (guru is read-only)
        return $user->isAdmin()
            && $user->effectiveSchoolId()
            && (int) $user->effectiveSchoolId() === (int) $module->school_id;
    }

    /**
     * Determine whether the user can delete the module.
     */
    public function delete(User $user, ModulePracticum $module): bool
    {
        if ($user->isSuperuser()) {
            return true;
        }

        // Cannot delete core/global module
        if ($module->isGlobal()) {
            return false;
        }

        return $user->isAdmin()
            && $user->effectiveSchoolId()
            && (int) $user->effectiveSchoolId() === (int) $module->school_id;
    }

    /**
     * Determine whether the user can clone the module into a custom school module.
     */
    public function clone(User $user, ModulePracticum $module): bool
    {
        if ($user->isSuperuser()) {
            return true;
        }

        return $user->isAdmin() && (bool) $user->effectiveSchoolId();
    }
}
