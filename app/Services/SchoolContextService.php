<?php

namespace App\Services;

use App\Models\School;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class SchoolContextService
{
    public const SESSION_KEY = 'active_school_id';

    /**
     * Resolve the effective school ID for the given user.
     */
    public function getActiveSchoolId(?User $user): ?int
    {
        if (! $user) {
            return null;
        }

        if (! $user->isSuperSchoolAdmin()) {
            return $user->school_id !== null ? (int) $user->school_id : null;
        }

        $sessionSchoolId = session(self::SESSION_KEY);
        if ($sessionSchoolId) {
            $activeId = School::query()
                ->where('id', (int) $sessionSchoolId)
                ->where('status', 'active')
                ->whereHas('license')
                ->value('id');

            if ($activeId) {
                return (int) $activeId;
            }
        }

        if ($user->last_active_school_id !== null) {
            $lastActiveId = School::query()
                ->where('id', (int) $user->last_active_school_id)
                ->where('status', 'active')
                ->whereHas('license')
                ->value('id');

            if ($lastActiveId) {
                session([self::SESSION_KEY => (int) $lastActiveId]);

                return (int) $lastActiveId;
            }
        }

        if ($user->school_id !== null) {
            $assignedActiveId = School::query()
                ->where('id', (int) $user->school_id)
                ->where('status', 'active')
                ->whereHas('license')
                ->value('id');

            if ($assignedActiveId) {
                session([self::SESSION_KEY => (int) $assignedActiveId]);

                return (int) $assignedActiveId;
            }
        }

        $firstActiveId = School::query()
            ->where('status', 'active')
            ->whereHas('license')
            ->orderBy('name')
            ->value('id');

        if ($firstActiveId) {
            session([self::SESSION_KEY => (int) $firstActiveId]);

            return (int) $firstActiveId;
        }

        return null;
    }

    /**
     * Resolve the effective School model for the given user.
     */
    public function getActiveSchool(?User $user): ?School
    {
        $schoolId = $this->getActiveSchoolId($user);
        if (! $schoolId) {
            return null;
        }

        return School::query()->find($schoolId);
    }

    /**
     * Switch the active school context for a super_admin_sekolah user.
     *
     * @throws ValidationException
     */
    public function switchSchool(User $user, int $schoolId): School
    {
        abort_unless($user->isSuperSchoolAdmin(), 403);

        $school = School::query()
            ->where('id', $schoolId)
            ->where('status', 'active')
            ->whereHas('license')
            ->first();

        if (! $school) {
            throw ValidationException::withMessages([
                'school_id' => 'Sekolah yang dipilih tidak ditemukan, tidak aktif, atau belum memiliki lisensi.',
            ]);
        }

        session([self::SESSION_KEY => (int) $school->id]);
        $user->forceFill(['last_active_school_id' => (int) $school->id])->save();

        return $school;
    }

    /**
     * List all active licensed schools available for switching.
     *
     * @return Collection<int, School>
     */
    public function getAvailableSchools(): Collection
    {
        return School::query()
            ->select(['id', 'name', 'npsn', 'status'])
            ->where('status', 'active')
            ->whereHas('license')
            ->orderBy('name')
            ->get();
    }
}
