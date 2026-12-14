<?php

namespace Tests\Feature;

use App\Models\ApplicationSetting;
use App\Models\School;
use App\Models\User;
use App\Services\System\PlatformBrandingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PlatformBrandingSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_superuser_cannot_update_platform_branding(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin', 'school_id' => $school->id]);
        $guru = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $siswa = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);

        foreach ([$admin, $guru, $siswa] as $actor) {
            $this->actingAs($actor)
                ->post(route('settings.branding.update'), [
                    'app_version' => 'v9.9.9',
                    'app_copyright' => '© Hijack',
                ])
                ->assertStatus(403);
        }
    }

    public function test_superuser_can_update_version_copyright_and_logos_and_login_renders_them(): void
    {
        Storage::fake('public');

        $superuser = User::factory()->create(['role' => 'superuser', 'school_id' => null]);

        $logoLight = UploadedFile::fake()->image('logo-light.png', 400, 120);
        $logoDark = UploadedFile::fake()->image('logo-dark.png', 400, 120);

        $response = $this->actingAs($superuser)
            ->post(route('settings.branding.update'), [
                'app_version' => 'v2.5.0-ATPH',
                'app_copyright' => '© 2026 Bitanic Test Org',
                'logo_light' => $logoLight,
                'logo_dark' => $logoDark,
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $branding = app(PlatformBrandingService::class)->get();

        $this->assertSame('v2.5.0-ATPH', $branding['version']);
        $this->assertSame('© 2026 Bitanic Test Org', $branding['copyright']);
        $this->assertNotNull($branding['logo_light_path']);
        $this->assertNotNull($branding['logo_dark_path']);
        Storage::disk('public')->assertExists($branding['logo_light_path']);
        Storage::disk('public')->assertExists($branding['logo_dark_path']);

        auth()->logout();

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('v2.5.0-ATPH')
            ->assertSee('© 2026 Bitanic Test Org')
            ->assertSee($branding['logo_light_url'], false)
            ->assertSee($branding['logo_dark_url'], false);

        // Reset logos back to defaults
        $oldLightPath = $branding['logo_light_path'];
        $this->actingAs($superuser)
            ->post(route('settings.branding.update'), [
                'app_version' => 'v2.5.1-ATPH',
                'app_copyright' => '© 2026 Bitanic Test Org',
                'reset_logo_light' => '1',
            ])
            ->assertRedirect();

        Storage::disk('public')->assertMissing($oldLightPath);
        $this->assertNull(ApplicationSetting::get('branding_logo_light'));
    }
}
