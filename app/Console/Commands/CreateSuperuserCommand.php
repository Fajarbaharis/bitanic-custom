<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateSuperuserCommand extends Command
{
    protected $signature = 'bitanic:create-superuser
                            {--name= : Nama lengkap superuser}
                            {--email= : Alamat email login superuser}';

    protected $description = 'Create a platform superuser account safely without leaving credentials in shell history.';

    public function handle(): int
    {
        $name = trim((string) ($this->option('name') ?: $this->ask('Nama lengkap superuser')));
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Alamat email superuser'))));
        $password = (string) $this->secret('Kata sandi (min. 8 karakter, huruf besar/kecil, angka)');
        $passwordConfirm = (string) $this->secret('Konfirmasi kata sandi');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirm,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->mixedCase()->numbers()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::create([
            'school_id' => null,
            'name' => $name,
            'email' => $email,
            'role' => 'superuser',
            'password' => Hash::make($password),
            'must_change_password' => false,
            'is_active' => true,
        ]);

        AuditLog::create([
            'school_id' => null,
            'user_id' => $user->id,
            'actor_name' => 'CLI Artisan',
            'actor_role' => 'system',
            'action' => 'SUPERUSER_CREATED_CLI',
            'details' => "Akun superuser {$user->email} dibuat melalui command bitanic:create-superuser.",
            'ip_address' => '127.0.0.1',
        ]);

        $this->info("Superuser {$user->email} berhasil dibuat (ID: {$user->id}).");

        return self::SUCCESS;
    }
}
