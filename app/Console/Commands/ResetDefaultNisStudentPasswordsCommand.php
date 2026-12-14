<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Auth\InitialPasswordGenerator;
use App\Services\Excel\ExcelTemplateService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class ResetDefaultNisStudentPasswordsCommand extends Command
{
    protected $signature = 'bitanic:reset-default-nis-passwords
                            {--school_id= : Batasi hanya untuk school_id tertentu}
                            {--roles=siswa,guru,admin_sekolah : Daftar role yang diperiksa (pisahkan koma)}
                            {--dry-run : Hanya hitung dan tampilkan akun terdampak tanpa mengubah database}
                            {--export= : Path output file .xlsx untuk menyimpan kredensial awal baru sekali jalan}';

    protected $description = 'Reset user accounts (siswa, guru, admin_sekolah) whose initial password still equals their NIS/NIP/identifier_number.';

    public function handle(ExcelTemplateService $excelService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $schoolId = $this->option('school_id');
        $exportPath = $this->option('export');

        $rolesOption = trim((string) $this->option('roles'));
        $roles = collect(explode(',', $rolesOption))
            ->map(fn ($role) => trim($role))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($roles)) {
            $roles = ['siswa', 'guru', 'admin_sekolah'];
        }

        $query = User::query()
            ->with(['profile.classroom'])
            ->whereIn('role', $roles)
            ->where('must_change_password', true)
            ->whereHas('profile', fn ($q) => $q->whereNotNull('identifier_number')->where('identifier_number', '!=', ''));

        if ($schoolId !== null && $schoolId !== '') {
            $query->where('school_id', (int) $schoolId);
        }

        $affected = 0;
        $affectedByRole = [];
        $credentials = [];

        $query->chunkById(100, function ($users) use ($dryRun, &$affected, &$affectedByRole, &$credentials) {
            foreach ($users as $user) {
                $identifier = trim((string) ($user->profile?->identifier_number ?? ''));
                if ($identifier === '' || ! Hash::check($identifier, (string) $user->password)) {
                    continue;
                }

                $affected++;
                $affectedByRole[$user->role] = ($affectedByRole[$user->role] ?? 0) + 1;

                if ($dryRun) {
                    continue;
                }

                $newPassword = InitialPasswordGenerator::generate();
                $user->forceFill([
                    'password' => Hash::make($newPassword),
                    'must_change_password' => true,
                ])->save();

                $credentials[] = [
                    'classroom' => $user->profile?->classroom?->name ?? ($user->profile?->class_grade ?? 'Tanpa Kelas'),
                    'name' => $user->name,
                    'email' => $user->email,
                    'identifier_number' => $identifier,
                    'role' => $user->role,
                    'initial_password' => $newPassword,
                ];
            }
        });

        $breakdown = collect($affectedByRole)
            ->map(fn ($count, $role) => "{$role}: {$count}")
            ->implode(', ');
        $breakdownSuffix = $breakdown !== '' ? " ({$breakdown})" : '';

        if ($dryRun) {
            $this->info("[DRY-RUN] Ditemukan {$affected} akun dengan kata sandi awal masih sama dengan NIS/NIP{$breakdownSuffix}.");

            return self::SUCCESS;
        }

        $this->info("Berhasil mereset {$affected} akun ke kata sandi acak baru{$breakdownSuffix}.");

        if (! empty($exportPath) && ! empty($credentials)) {
            $tmpFile = $excelService->generateInitialCredentialsExport($credentials);
            $dir = dirname((string) $exportPath);
            if ($dir !== '' && ! is_dir($dir)) {
                mkdir($dir, 0700, true);
                @chmod($dir, 0700);
            }
            if (! @rename($tmpFile, (string) $exportPath)) {
                copy($tmpFile, (string) $exportPath);
                @unlink($tmpFile);
            }
            @chmod((string) $exportPath, 0600);
            $this->info("Rekap kredensial (.xlsx) disimpan ke: {$exportPath}");
        }

        return self::SUCCESS;
    }
}
