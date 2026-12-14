<?php

namespace App\Http\Controllers\Auth;

use App\Actions\User\UpdateOwnPasswordAction;
use App\Actions\User\UpdateOwnProfileAction;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $user->load([
            'school',
            'profile.classroom',
            'profile.studentGroup',
            'homeroomClassrooms',
        ]);

        $roleSummary = $this->buildRoleSummary($user);

        return view('pages.profile.edit', [
            'user' => $user,
            'profile' => $user->profile,
            'roleSummary' => $roleSummary,
        ]);
    }

    public function update(Request $request, UpdateOwnProfileAction $action): RedirectResponse
    {
        $user = $request->user();
        $emailChanged = strtolower(trim((string) $request->input('email', ''))) !== strtolower((string) $user->email);

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:50'],
        ];

        if ($emailChanged) {
            $rules['current_password'] = ['required', 'current_password'];
        }

        $validated = $request->validate($rules, [
            'current_password.required' => 'Kata sandi saat ini wajib diisi untuk mengubah alamat email login.',
            'current_password.current_password' => 'Kata sandi saat ini tidak cocok.',
        ]);

        $action->execute($user, $validated);

        return redirect()
            ->route('profile.edit')
            ->with('success', 'Profil dan informasi kontak Anda berhasil diperbarui.');
    }

    public function updatePassword(Request $request, UpdateOwnPasswordAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->mixedCase()->numbers()],
        ]);

        $action->execute($request->user(), $validated['password']);

        return redirect()
            ->route('profile.edit')
            ->with('success', 'Kata sandi Anda berhasil diperbarui.');
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRoleSummary(User $user): array
    {
        if (in_array($user->role, [User::ROLE_SUPERUSER, User::ROLE_ADMIN], true)) {
            return [
                'type' => 'superuser',
                'role_label' => 'Administrator Pusat',
                'schools_active' => School::where('status', 'active')->count(),
                'schools_total' => School::count(),
                'devices_total' => Device::count(),
            ];
        }

        if (in_array($user->role, [User::ROLE_ADMIN_SEKOLAH, User::ROLE_SUPER_ADMIN_SEKOLAH], true)) {
            $schoolId = $user->effectiveSchoolId();
            $license = $schoolId ? SchoolLicense::where('school_id', $schoolId)->first() : null;

            return [
                'type' => 'school_admin',
                'role_label' => $user->role === User::ROLE_SUPER_ADMIN_SEKOLAH ? 'Super Admin Sekolah' : 'Admin Sekolah',
                'teachers_count' => $schoolId ? User::where('school_id', $schoolId)->where('role', User::ROLE_GURU)->count() : 0,
                'students_count' => $schoolId ? User::where('school_id', $schoolId)->where('role', User::ROLE_SISWA)->count() : 0,
                'devices_count' => $schoolId ? Device::where('school_id', $schoolId)->count() : 0,
                'license_status' => $license?->status,
                'license_expires_at' => $license?->expiration_date?->locale('id')->isoFormat('D MMM YYYY'),
            ];
        }

        if ($user->role === User::ROLE_GURU) {
            return [
                'type' => 'guru',
                'role_label' => 'Guru Pengampu',
            ];
        }

        return [
            'type' => 'siswa',
            'role_label' => 'Siswa Praktikum',
        ];
    }
}
