<?php

namespace App\Services\Hardware;

use App\Models\ApplicationSetting;
use App\Models\TrainerKitInventory;
use Illuminate\Support\Facades\Cache;

class TrainerKitConfigService
{
    public const DEFAULT_MODEL_NAME = 'Bitanic Trainer Kit V2';

    public const DEFAULT_HARDWARE_REVISION = 'rev2.0';

    public const DEFAULT_SERIAL_PREFIX = 'Bitanic Trainer Kit V2 - ';

    public const DEFAULT_SERIAL_DIGITS = 3;

    public const DEFAULT_STICKER_LAYOUT = 'landscape';

    public const DEFAULT_STICKER_ACCENT_COLOR = '#0c3c26';

    public const DEFAULT_STICKER_HEADER_TITLE = 'BITANIC TRAINER KIT';

    public const DEFAULT_STICKER_HEADER_BADGE = 'ATPH 4.0 · IoT';

    public const DEFAULT_STICKER_SHOW_SPECS = true;

    public const DEFAULT_STICKER_SPEC_SENSOR = '7-in-1 Soil (RS485)';

    public const DEFAULT_STICKER_SPEC_COMM = 'Modbus RTU / IoT';

    public const DEFAULT_STICKER_SPEC_ACTUATOR = '4-Ch Relai Pompa';

    public const DEFAULT_STICKER_SPEC_POWER = '220V AC / 12V DC';

    public const DEFAULT_STICKER_FOOTER_TEXT = 'Scan QR untuk Spesifikasi & Garansi Resmi';

    public const DEFAULT_STICKER_SIZE = '85x54';

    private const CACHE_KEY = 'trainer_kit_config_v2';

    /**
     * Get the active Trainer Kit configuration.
     *
     * @return array{
     *     model_name: string,
     *     hardware_revision: string,
     *     serial_prefix: string,
     *     serial_digits: int,
     *     sticker_layout: string,
     *     sticker_accent_color: string,
     *     sticker_header_title: string,
     *     sticker_header_badge: string,
     *     sticker_show_specs: bool,
     *     sticker_spec_sensor: string,
     *     sticker_spec_comm: string,
     *     sticker_spec_actuator: string,
     *     sticker_spec_power: string,
     *     sticker_footer_text: string,
     *     sticker_size: string
     * }
     */
    public function get(): array
    {
        $defaults = [
            'model_name' => self::DEFAULT_MODEL_NAME,
            'hardware_revision' => self::DEFAULT_HARDWARE_REVISION,
            'serial_prefix' => self::DEFAULT_SERIAL_PREFIX,
            'serial_digits' => self::DEFAULT_SERIAL_DIGITS,
            'sticker_layout' => self::DEFAULT_STICKER_LAYOUT,
            'sticker_accent_color' => self::DEFAULT_STICKER_ACCENT_COLOR,
            'sticker_header_title' => self::DEFAULT_STICKER_HEADER_TITLE,
            'sticker_header_badge' => self::DEFAULT_STICKER_HEADER_BADGE,
            'sticker_show_specs' => self::DEFAULT_STICKER_SHOW_SPECS,
            'sticker_spec_sensor' => self::DEFAULT_STICKER_SPEC_SENSOR,
            'sticker_spec_comm' => self::DEFAULT_STICKER_SPEC_COMM,
            'sticker_spec_actuator' => self::DEFAULT_STICKER_SPEC_ACTUATOR,
            'sticker_spec_power' => self::DEFAULT_STICKER_SPEC_POWER,
            'sticker_footer_text' => self::DEFAULT_STICKER_FOOTER_TEXT,
            'sticker_size' => self::DEFAULT_STICKER_SIZE,
        ];

        $cached = Cache::remember(self::CACHE_KEY, now()->addHours(24), function () {
            $modelName = ApplicationSetting::get('trainer_kit_model_name', self::DEFAULT_MODEL_NAME);
            $hardwareRevision = ApplicationSetting::get('trainer_kit_hardware_revision', self::DEFAULT_HARDWARE_REVISION);
            $serialPrefix = ApplicationSetting::get('trainer_kit_serial_prefix', self::DEFAULT_SERIAL_PREFIX);
            $serialDigits = (int) ApplicationSetting::get('trainer_kit_serial_digits', self::DEFAULT_SERIAL_DIGITS);

            $stickerLayout = ApplicationSetting::get('trainer_kit_sticker_layout', self::DEFAULT_STICKER_LAYOUT);
            $stickerColor = ApplicationSetting::get('trainer_kit_sticker_accent_color', self::DEFAULT_STICKER_ACCENT_COLOR);
            $stickerTitle = ApplicationSetting::get('trainer_kit_sticker_header_title', self::DEFAULT_STICKER_HEADER_TITLE);
            $stickerBadge = ApplicationSetting::get('trainer_kit_sticker_header_badge', self::DEFAULT_STICKER_HEADER_BADGE);
            $stickerShowSpecs = ApplicationSetting::get('trainer_kit_sticker_show_specs', self::DEFAULT_STICKER_SHOW_SPECS ? '1' : '0');
            $stickerSensor = ApplicationSetting::get('trainer_kit_sticker_spec_sensor', self::DEFAULT_STICKER_SPEC_SENSOR);
            $stickerComm = ApplicationSetting::get('trainer_kit_sticker_spec_comm', self::DEFAULT_STICKER_SPEC_COMM);
            $stickerActuator = ApplicationSetting::get('trainer_kit_sticker_spec_actuator', self::DEFAULT_STICKER_SPEC_ACTUATOR);
            $stickerPower = ApplicationSetting::get('trainer_kit_sticker_spec_power', self::DEFAULT_STICKER_SPEC_POWER);
            $stickerFooter = ApplicationSetting::get('trainer_kit_sticker_footer_text', self::DEFAULT_STICKER_FOOTER_TEXT);
            $stickerSize = ApplicationSetting::get('trainer_kit_sticker_size', self::DEFAULT_STICKER_SIZE);

            return [
                'model_name' => is_string($modelName) && trim($modelName) !== '' ? trim($modelName) : self::DEFAULT_MODEL_NAME,
                'hardware_revision' => is_string($hardwareRevision) && trim($hardwareRevision) !== '' ? trim($hardwareRevision) : self::DEFAULT_HARDWARE_REVISION,
                'serial_prefix' => is_string($serialPrefix) && trim($serialPrefix) !== '' ? $serialPrefix : self::DEFAULT_SERIAL_PREFIX,
                'serial_digits' => $serialDigits >= 2 && $serialDigits <= 6 ? $serialDigits : self::DEFAULT_SERIAL_DIGITS,
                'sticker_layout' => in_array($stickerLayout, ['landscape', 'compact'], true) ? $stickerLayout : self::DEFAULT_STICKER_LAYOUT,
                'sticker_accent_color' => is_string($stickerColor) && preg_match('/^#[0-9A-Fa-f]{6}$/', $stickerColor) ? strtolower($stickerColor) : self::DEFAULT_STICKER_ACCENT_COLOR,
                'sticker_header_title' => is_string($stickerTitle) && trim($stickerTitle) !== '' ? trim($stickerTitle) : self::DEFAULT_STICKER_HEADER_TITLE,
                'sticker_header_badge' => is_string($stickerBadge) ? trim($stickerBadge) : self::DEFAULT_STICKER_HEADER_BADGE,
                'sticker_show_specs' => filter_var($stickerShowSpecs, FILTER_VALIDATE_BOOLEAN),
                'sticker_spec_sensor' => is_string($stickerSensor) ? trim($stickerSensor) : self::DEFAULT_STICKER_SPEC_SENSOR,
                'sticker_spec_comm' => is_string($stickerComm) ? trim($stickerComm) : self::DEFAULT_STICKER_SPEC_COMM,
                'sticker_spec_actuator' => is_string($stickerActuator) ? trim($stickerActuator) : self::DEFAULT_STICKER_SPEC_ACTUATOR,
                'sticker_spec_power' => is_string($stickerPower) ? trim($stickerPower) : self::DEFAULT_STICKER_SPEC_POWER,
                'sticker_footer_text' => is_string($stickerFooter) ? trim($stickerFooter) : self::DEFAULT_STICKER_FOOTER_TEXT,
                'sticker_size' => in_array($stickerSize, ['70x45', '85x54', '100x60'], true) ? $stickerSize : self::DEFAULT_STICKER_SIZE,
            ];
        });

        return array_merge($defaults, is_array($cached) ? $cached : []);
    }

    /**
     * Clear the configuration cache.
     */
    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Suggest the next sequential serial number based on the active prefix & digits.
     */
    public function suggestNextSerialNumber(?string $prefix = null, ?int $digits = null): string
    {
        $config = $this->get();
        $activePrefix = $prefix !== null ? $prefix : $config['serial_prefix'];
        $activeDigits = $digits !== null ? $digits : $config['serial_digits'];

        $escapedPrefix = str_replace(['%', '_'], ['\\%', '\\_'], $activePrefix);

        $latestMatchingSerial = TrainerKitInventory::query()
            ->where('serial_number', 'LIKE', $escapedPrefix.'%')
            ->orderByDesc('id')
            ->value('serial_number');

        $nextSeq = 1;
        if ($latestMatchingSerial) {
            $suffix = substr($latestMatchingSerial, strlen($activePrefix));
            if (preg_match('/^(\d+)/', $suffix, $matches)) {
                $nextSeq = (int) $matches[1] + 1;
            }
        }

        // Safe sequence collision prevention
        do {
            $format = sprintf('%%s%%0%dd', $activeDigits);
            $candidate = sprintf($format, $activePrefix, $nextSeq);
            $exists = TrainerKitInventory::where('serial_number', $candidate)->exists();
            if ($exists) {
                $nextSeq++;
            }
        } while ($exists);

        return $candidate;
    }

    /**
     * Generate a collision-free random serial number keeping the prefix intact and only randomizing the numeric sequence.
     */
    public function generateRandomSerialNumber(?string $prefix = null, ?int $digits = null): string
    {
        $config = $this->get();
        $activePrefix = $prefix !== null ? $prefix : $config['serial_prefix'];
        $activeDigits = $digits !== null ? $digits : $config['serial_digits'];

        $min = 1;
        $max = (int) pow(10, $activeDigits) - 1;
        $format = sprintf('%%s%%0%dd', $activeDigits);

        // Try random candidates within range
        for ($attempts = 0; $attempts < 50; $attempts++) {
            $randSeq = random_int($min, $max);
            $candidate = sprintf($format, $activePrefix, $randSeq);
            if (! TrainerKitInventory::where('serial_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        // If high collision in range, fallback to sequential suggestion
        return $this->suggestNextSerialNumber($activePrefix, $activeDigits);
    }
}
