<?php

namespace App\Actions\User;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateOwnProfileAction
{
    /**
     * Update the authenticated user's own account identity and profile contact details.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(User $user, array $data): User
    {
        return DB::transaction(function () use ($user, $data): User {
            $user->forceFill([
                'name' => trim((string) $data['name']),
                'email' => strtolower(trim((string) $data['email'])),
            ])->save();

            $profileType = $user->role === User::ROLE_SISWA ? 'siswa' : 'guru';

            $profile = $user->profile()->firstOrCreate(
                ['user_id' => $user->id],
                ['type' => $profileType]
            );

            $profile->forceFill([
                'phone' => isset($data['phone']) && trim((string) $data['phone']) !== ''
                    ? trim((string) $data['phone'])
                    : null,
            ])->save();

            return $user->fresh(['school', 'profile']);
        });
    }
}
