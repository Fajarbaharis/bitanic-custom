<?php

namespace App\Actions\User;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class UpdateOwnPasswordAction
{
    /**
     * Update the authenticated user's own password.
     */
    public function execute(User $user, string $plainPassword): void
    {
        $user->forceFill([
            'password' => Hash::make($plainPassword),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ])->save();
    }
}
