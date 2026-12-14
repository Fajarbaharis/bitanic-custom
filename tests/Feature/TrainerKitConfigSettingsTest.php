<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\TrainerKitInventory;
use App\Models\User;
use App\Services\Hardware\TrainerKitConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrainerKitConfigSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_superuser_cannot_update_trainer_kit_config(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin', 'school_id' => $school->id]);
        $guru = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $siswa = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);

        foreach ([$admin, $guru, $siswa] as $actor) {
            $this->actingAs($actor)
                ->post(route('master.trainer-kits.settings.update'), [
                    'model_name' => 'Hacked Model',
                    'hardware_revision' => 'rev9.9',
                    'serial_prefix' => 'HACK-',
                    'serial_digits' => 4,
                ])
                ->assertStatus(403);
        }
    }

    public function test_superuser_can_update_trainer_kit_config_and_subsequent_registrations_follow_it(): void
    {
        $superuser = User::factory()->create(['role' => 'superuser', 'school_id' => null]);

        $response = $this->actingAs($superuser)
            ->post(route('master.trainer-kits.settings.update'), [
                'model_name' => 'Bitanic Trainer Kit V3 Pro',
                'hardware_revision' => 'rev3.1',
                'serial_prefix' => 'BTK-V3-',
                'serial_digits' => 4,
            ]);

        $response->assertRedirect(route('master.trainer-kits.index'));
        $response->assertSessionHas('status');

        $config = app(TrainerKitConfigService::class)->get();
        $this->assertSame('Bitanic Trainer Kit V3 Pro', $config['model_name']);
        $this->assertSame('rev3.1', $config['hardware_revision']);
        $this->assertSame('BTK-V3-', $config['serial_prefix']);
        $this->assertSame(4, $config['serial_digits']);

        // Check index view renders suggested serial
        $indexResponse = $this->actingAs($superuser)->get(route('master.trainer-kits.index'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('BTK-V3-0001');
        $indexResponse->assertSee('Bitanic Trainer Kit V3 Pro');
        $indexResponse->assertSee('Pengaturan Format');

        // Store single unit with empty inputs, should follow config defaults
        $storeResponse = $this->actingAs($superuser)
            ->post(route('master.trainer-kits.store'), []);

        $storeResponse->assertRedirect(route('master.trainer-kits.index', ['tab' => 'pending_registration']));

        $inventory = TrainerKitInventory::where('serial_number', 'BTK-V3-0001')->first();
        $this->assertNotNull($inventory);
        $this->assertSame('Bitanic Trainer Kit V3 Pro', $inventory->model_name);
        $this->assertSame('rev3.1', $inventory->hardware_revision);

        // Next suggestion should increment to 0002
        $nextSerial = app(TrainerKitConfigService::class)->suggestNextSerialNumber();
        $this->assertSame('BTK-V3-0002', $nextSerial);
    }

    public function test_superuser_can_update_and_reset_qr_sticker_design_settings(): void
    {
        $superuser = User::factory()->create(['role' => 'superuser', 'school_id' => null]);

        // Invalid hex color should fail validation
        $this->actingAs($superuser)
            ->post(route('master.trainer-kits.settings.update'), [
                'sticker_accent_color' => 'not-a-hex',
            ])
            ->assertSessionHasErrors('sticker_accent_color');

        // Valid sticker design settings persist
        $this->actingAs($superuser)
            ->post(route('master.trainer-kits.settings.update'), [
                'model_name' => 'Bitanic Trainer Kit V2',
                'hardware_revision' => 'rev2.0',
                'serial_prefix' => 'Bitanic Trainer Kit V2 - ',
                'serial_digits' => 3,
                'sticker_layout' => 'compact',
                'sticker_accent_color' => '#047857',
                'sticker_header_title' => 'SMK AGRONOMI KIT',
                'sticker_header_badge' => 'ATPH 4.0',
                'sticker_show_specs' => true,
                'sticker_spec_sensor' => '7-in-1 Soil RS485',
                'sticker_spec_comm' => 'Modbus RTU',
                'sticker_spec_actuator' => '4 Relai Pompa',
                'sticker_spec_power' => '12V DC',
                'sticker_footer_text' => 'Scan QR Resmi',
                'sticker_size' => '70x45',
            ])
            ->assertRedirect(route('master.trainer-kits.index'))
            ->assertSessionHas('status');

        $config = app(TrainerKitConfigService::class)->get();
        $this->assertSame('compact', $config['sticker_layout']);
        $this->assertSame('#047857', $config['sticker_accent_color']);
        $this->assertSame('SMK AGRONOMI KIT', $config['sticker_header_title']);
        $this->assertSame('70x45', $config['sticker_size']);
        $this->assertTrue($config['sticker_show_specs']);

        $this->actingAs($superuser)
            ->get(route('master.trainer-kits.index'))
            ->assertOk()
            ->assertSee('Desain Stiker QR')
            ->assertSee('SMK AGRONOMI KIT');

        // Reset restores defaults
        $this->actingAs($superuser)
            ->post(route('master.trainer-kits.settings.update'), [
                'reset_to_default' => true,
            ])
            ->assertRedirect(route('master.trainer-kits.index'));

        $resetConfig = app(TrainerKitConfigService::class)->get();
        $this->assertSame(TrainerKitConfigService::DEFAULT_STICKER_LAYOUT, $resetConfig['sticker_layout']);
        $this->assertSame(TrainerKitConfigService::DEFAULT_STICKER_ACCENT_COLOR, $resetConfig['sticker_accent_color']);
    }
}
