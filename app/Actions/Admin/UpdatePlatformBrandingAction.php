<?php

namespace App\Actions\Admin;

use App\Models\ApplicationSetting;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\System\PlatformBrandingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class UpdatePlatformBrandingAction
{
    public function __construct(
        private readonly PlatformBrandingService $brandingService,
    ) {}

    /**
     * Persist platform branding, version, and copyright settings.
     *
     * @param  array{
     *     app_version: string,
     *     app_copyright: string,
     *     reset_logo_light?: bool,
     *     reset_logo_dark?: bool
     * }  $data
     */
    public function execute(
        array $data,
        User $actor,
        ?UploadedFile $logoLight = null,
        ?UploadedFile $logoDark = null,
        string $ipAddress = '127.0.0.1',
    ): void {
        DB::transaction(function () use ($data, $actor, $logoLight, $logoDark, $ipAddress): void {
            ApplicationSetting::set('branding_version', trim($data['app_version']), 'branding');
            ApplicationSetting::set('branding_copyright', trim($data['app_copyright']), 'branding');

            $this->syncLogo(
                settingKey: 'branding_logo_light',
                file: $logoLight,
                resetRequested: (bool) ($data['reset_logo_light'] ?? false),
            );

            $this->syncLogo(
                settingKey: 'branding_logo_dark',
                file: $logoDark,
                resetRequested: (bool) ($data['reset_logo_dark'] ?? false),
            );

            AuditLog::create([
                'school_id' => $actor->school_id,
                'user_id' => $actor->id,
                'actor_name' => $actor->name,
                'actor_role' => $actor->role,
                'action' => 'Pembaruan Branding Platform',
                'details' => sprintf(
                    'Memperbarui identitas platform (versi: "%s", copyright: "%s").',
                    trim($data['app_version']),
                    trim($data['app_copyright']),
                ),
                'ip_address' => $ipAddress,
            ]);
        });

        $this->brandingService->clearCache();
    }

    private function syncLogo(string $settingKey, ?UploadedFile $file, bool $resetRequested): void
    {
        $existingPath = ApplicationSetting::get($settingKey);

        if ($file !== null) {
            $newPath = $file->store('branding', 'public');
            ApplicationSetting::set($settingKey, $newPath, 'branding');

            if (is_string($existingPath) && $existingPath !== '' && $existingPath !== $newPath) {
                Storage::disk('public')->delete($existingPath);
            }

            return;
        }

        if ($resetRequested && is_string($existingPath) && $existingPath !== '') {
            Storage::disk('public')->delete($existingPath);
            ApplicationSetting::set($settingKey, null, 'branding');
        }
    }
}
