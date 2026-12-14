<?php

namespace App\Actions\Hardware;

use App\Models\ApplicationSetting;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Hardware\TrainerKitConfigService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UpdateTrainerKitConfigAction
{
    public function __construct(
        protected TrainerKitConfigService $configService
    ) {}

    /**
     * Update the trainer kit hardware, serial defaults, and QR sticker design settings.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function execute(array $data, ?User $actor = null, ?string $ipAddress = null): array
    {
        $actor = $actor ?? Auth::user();

        if (! empty($data['reset_to_default'])) {
            ApplicationSetting::set('trainer_kit_model_name', TrainerKitConfigService::DEFAULT_MODEL_NAME, 'hardware');
            ApplicationSetting::set('trainer_kit_hardware_revision', TrainerKitConfigService::DEFAULT_HARDWARE_REVISION, 'hardware');
            ApplicationSetting::set('trainer_kit_serial_prefix', TrainerKitConfigService::DEFAULT_SERIAL_PREFIX, 'hardware');
            ApplicationSetting::set('trainer_kit_serial_digits', TrainerKitConfigService::DEFAULT_SERIAL_DIGITS, 'hardware');

            ApplicationSetting::set('trainer_kit_sticker_layout', TrainerKitConfigService::DEFAULT_STICKER_LAYOUT, 'hardware');
            ApplicationSetting::set('trainer_kit_sticker_accent_color', TrainerKitConfigService::DEFAULT_STICKER_ACCENT_COLOR, 'hardware');
            ApplicationSetting::set('trainer_kit_sticker_header_title', TrainerKitConfigService::DEFAULT_STICKER_HEADER_TITLE, 'hardware');
            ApplicationSetting::set('trainer_kit_sticker_header_badge', TrainerKitConfigService::DEFAULT_STICKER_HEADER_BADGE, 'hardware');
            ApplicationSetting::set('trainer_kit_sticker_show_specs', TrainerKitConfigService::DEFAULT_STICKER_SHOW_SPECS ? '1' : '0', 'hardware');
            ApplicationSetting::set('trainer_kit_sticker_spec_sensor', TrainerKitConfigService::DEFAULT_STICKER_SPEC_SENSOR, 'hardware');
            ApplicationSetting::set('trainer_kit_sticker_spec_comm', TrainerKitConfigService::DEFAULT_STICKER_SPEC_COMM, 'hardware');
            ApplicationSetting::set('trainer_kit_sticker_spec_actuator', TrainerKitConfigService::DEFAULT_STICKER_SPEC_ACTUATOR, 'hardware');
            ApplicationSetting::set('trainer_kit_sticker_spec_power', TrainerKitConfigService::DEFAULT_STICKER_SPEC_POWER, 'hardware');
            ApplicationSetting::set('trainer_kit_sticker_footer_text', TrainerKitConfigService::DEFAULT_STICKER_FOOTER_TEXT, 'hardware');
            ApplicationSetting::set('trainer_kit_sticker_size', TrainerKitConfigService::DEFAULT_STICKER_SIZE, 'hardware');

            $this->configService->clearCache();

            AuditLog::create([
                'school_id' => null,
                'user_id' => $actor?->id,
                'actor_name' => $actor?->name ?? 'Super Administrator',
                'actor_role' => $actor?->role ?? 'superuser',
                'action' => 'inventory.config_reset',
                'target_type' => 'trainer_kit_config',
                'target_id' => 'global',
                'diff' => [
                    'model_name' => TrainerKitConfigService::DEFAULT_MODEL_NAME,
                    'hardware_revision' => TrainerKitConfigService::DEFAULT_HARDWARE_REVISION,
                    'serial_prefix' => TrainerKitConfigService::DEFAULT_SERIAL_PREFIX,
                    'serial_digits' => TrainerKitConfigService::DEFAULT_SERIAL_DIGITS,
                    'sticker_layout' => TrainerKitConfigService::DEFAULT_STICKER_LAYOUT,
                    'sticker_accent_color' => TrainerKitConfigService::DEFAULT_STICKER_ACCENT_COLOR,
                ],
                'correlation_id' => (string) Str::uuid(),
                'details' => 'Mereset konfigurasi default nomor seri, model, dan desain stiker QR Trainer Kit ke standar pabrik.',
                'ip_address' => $ipAddress,
            ]);

            return $this->configService->get();
        }

        $before = $this->configService->get();

        $modelName = trim((string) ($data['model_name'] ?? $before['model_name']));
        $hardwareRevision = trim((string) ($data['hardware_revision'] ?? $before['hardware_revision']));
        $serialPrefix = (string) ($data['serial_prefix'] ?? $before['serial_prefix']);
        $serialDigits = (int) ($data['serial_digits'] ?? $before['serial_digits']);

        if ($modelName === '') {
            throw ValidationException::withMessages([
                'model_name' => 'Nama model bawaan wajib diisi.',
            ]);
        }

        if ($hardwareRevision === '') {
            throw ValidationException::withMessages([
                'hardware_revision' => 'Revisi hardware bawaan wajib diisi.',
            ]);
        }

        if ($serialPrefix === '') {
            throw ValidationException::withMessages([
                'serial_prefix' => 'Prefiks nomor seri tidak boleh kosong.',
            ]);
        }

        if ($serialDigits < 2 || $serialDigits > 6) {
            throw ValidationException::withMessages([
                'serial_digits' => 'Jumlah digit urutan nomor seri harus antara 2 hingga 6 digit.',
            ]);
        }

        $stickerLayout = (string) ($data['sticker_layout'] ?? $before['sticker_layout']);
        if (! in_array($stickerLayout, ['landscape', 'compact'], true)) {
            $stickerLayout = $before['sticker_layout'];
        }

        $stickerColor = trim((string) ($data['sticker_accent_color'] ?? $before['sticker_accent_color']));
        if (! preg_match('/^#[0-9A-Fa-f]{6}$/', $stickerColor)) {
            throw ValidationException::withMessages([
                'sticker_accent_color' => 'Warna aksen stiker harus berformat hex valid (misal #0c3c26).',
            ]);
        }

        $stickerSize = (string) ($data['sticker_size'] ?? $before['sticker_size']);
        if (! in_array($stickerSize, ['70x45', '85x54', '100x60'], true)) {
            $stickerSize = $before['sticker_size'];
        }

        $stickerTitle = trim((string) ($data['sticker_header_title'] ?? $before['sticker_header_title']));
        if ($stickerTitle === '') {
            $stickerTitle = TrainerKitConfigService::DEFAULT_STICKER_HEADER_TITLE;
        }

        $stickerBadge = array_key_exists('sticker_header_badge', $data)
            ? trim((string) ($data['sticker_header_badge'] ?? ''))
            : $before['sticker_header_badge'];

        $stickerShowSpecs = array_key_exists('sticker_show_specs', $data)
            ? filter_var($data['sticker_show_specs'], FILTER_VALIDATE_BOOLEAN)
            : $before['sticker_show_specs'];

        $stickerSensor = array_key_exists('sticker_spec_sensor', $data)
            ? trim((string) ($data['sticker_spec_sensor'] ?? ''))
            : $before['sticker_spec_sensor'];
        $stickerComm = array_key_exists('sticker_spec_comm', $data)
            ? trim((string) ($data['sticker_spec_comm'] ?? ''))
            : $before['sticker_spec_comm'];
        $stickerActuator = array_key_exists('sticker_spec_actuator', $data)
            ? trim((string) ($data['sticker_spec_actuator'] ?? ''))
            : $before['sticker_spec_actuator'];
        $stickerPower = array_key_exists('sticker_spec_power', $data)
            ? trim((string) ($data['sticker_spec_power'] ?? ''))
            : $before['sticker_spec_power'];
        $stickerFooter = array_key_exists('sticker_footer_text', $data)
            ? trim((string) ($data['sticker_footer_text'] ?? ''))
            : $before['sticker_footer_text'];

        ApplicationSetting::set('trainer_kit_model_name', $modelName, 'hardware');
        ApplicationSetting::set('trainer_kit_hardware_revision', $hardwareRevision, 'hardware');
        ApplicationSetting::set('trainer_kit_serial_prefix', $serialPrefix, 'hardware');
        ApplicationSetting::set('trainer_kit_serial_digits', $serialDigits, 'hardware');

        ApplicationSetting::set('trainer_kit_sticker_layout', $stickerLayout, 'hardware');
        ApplicationSetting::set('trainer_kit_sticker_accent_color', strtolower($stickerColor), 'hardware');
        ApplicationSetting::set('trainer_kit_sticker_header_title', $stickerTitle, 'hardware');
        ApplicationSetting::set('trainer_kit_sticker_header_badge', $stickerBadge, 'hardware');
        ApplicationSetting::set('trainer_kit_sticker_show_specs', $stickerShowSpecs ? '1' : '0', 'hardware');
        ApplicationSetting::set('trainer_kit_sticker_spec_sensor', $stickerSensor, 'hardware');
        ApplicationSetting::set('trainer_kit_sticker_spec_comm', $stickerComm, 'hardware');
        ApplicationSetting::set('trainer_kit_sticker_spec_actuator', $stickerActuator, 'hardware');
        ApplicationSetting::set('trainer_kit_sticker_spec_power', $stickerPower, 'hardware');
        ApplicationSetting::set('trainer_kit_sticker_footer_text', $stickerFooter, 'hardware');
        ApplicationSetting::set('trainer_kit_sticker_size', $stickerSize, 'hardware');

        $this->configService->clearCache();
        $after = $this->configService->get();

        AuditLog::create([
            'school_id' => null,
            'user_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Super Administrator',
            'actor_role' => $actor?->role ?? 'superuser',
            'action' => 'inventory.config_updated',
            'target_type' => 'trainer_kit_config',
            'target_id' => 'global',
            'diff' => [
                'before' => $before,
                'after' => $after,
            ],
            'correlation_id' => (string) Str::uuid(),
            'details' => "Memperbarui konfigurasi nomor seri, model, & stiker QR Trainer Kit: Model='{$modelName}', Rev='{$hardwareRevision}', Layout='{$stickerLayout}', Warna='{$stickerColor}'.",
            'ip_address' => $ipAddress,
        ]);

        return $after;
    }
}
