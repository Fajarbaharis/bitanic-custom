<?php

namespace App\Services\System;

use App\Models\ApplicationSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class PlatformBrandingService
{
    public const CACHE_KEY = 'platform_branding';

    public const DEFAULT_VERSION = 'Versi 2.0 (LMS Edition)';

    public const DEFAULT_COPYRIGHT = '© 2026 Bitanic — PT Makerindo';

    /**
     * Resolve global platform branding configuration with cache and safe fallbacks.
     *
     * @return array{
     *     version: string,
     *     copyright: string,
     *     logo_light_path: string|null,
     *     logo_dark_path: string|null,
     *     logo_light_url: string,
     *     logo_dark_url: string
     * }
     */
    public function get(): array
    {
        $cached = Cache::rememberForever(self::CACHE_KEY, function (): array {
            $version = ApplicationSetting::get('branding_version');
            $copyright = ApplicationSetting::get('branding_copyright');
            $logoLightPath = ApplicationSetting::get('branding_logo_light');
            $logoDarkPath = ApplicationSetting::get('branding_logo_dark');

            return [
                'version' => is_string($version) && trim($version) !== '' ? trim($version) : self::DEFAULT_VERSION,
                'copyright' => is_string($copyright) && trim($copyright) !== '' ? trim($copyright) : self::DEFAULT_COPYRIGHT,
                'logo_light_path' => is_string($logoLightPath) && trim($logoLightPath) !== '' ? trim($logoLightPath) : null,
                'logo_dark_path' => is_string($logoDarkPath) && trim($logoDarkPath) !== '' ? trim($logoDarkPath) : null,
            ];
        });

        $logoLightUrl = ($cached['logo_light_path'] && Storage::disk('public')->exists($cached['logo_light_path']))
            ? asset('storage/'.$cached['logo_light_path'])
            : asset('logo.png');

        $logoDarkUrl = ($cached['logo_dark_path'] && Storage::disk('public')->exists($cached['logo_dark_path']))
            ? asset('storage/'.$cached['logo_dark_path'])
            : asset('logo-dark.png');

        return [
            'version' => $cached['version'],
            'copyright' => $cached['copyright'],
            'logo_light_path' => $cached['logo_light_path'],
            'logo_dark_path' => $cached['logo_dark_path'],
            'logo_light_url' => $logoLightUrl,
            'logo_dark_url' => $logoDarkUrl,
        ];
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
