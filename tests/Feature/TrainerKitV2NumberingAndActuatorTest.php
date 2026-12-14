<?php

namespace Tests\Feature;

use App\Actions\Hardware\RegisterTrainerKitInventoryAction;
use App\Models\Device;
use App\Models\DeviceApiKey;
use App\Models\School;
use App\Models\TelemetryReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrainerKitV2NumberingAndActuatorTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $superuser;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '20100099',
            'name' => 'SMK Pertanian Mandiri',
            'slug' => 'smk-pertanian-mandiri',
            'status' => 'active',
        ]);

        $this->superuser = User::factory()->create([
            'role' => 'superuser',
        ]);

        $this->teacher = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->school->id,
        ]);
    }

    public function test_trainer_kit_inventory_registration_defaults_to_v2_model_and_sequential_numbering(): void
    {
        $action = app(RegisterTrainerKitInventoryAction::class);

        $device1 = $action->execute([
            'serial_number' => 'Bitanic Trainer Kit V2 - 001',
            'school_id' => $this->school->id,
            'name' => 'Meja Praktikum Lab 1',
        ]);

        $this->assertEquals('Bitanic Trainer Kit V2', $device1->model_name);
        $this->assertEquals('rev2.0', $device1->hardware_revision);
        $this->assertEquals('Bitanic Trainer Kit V2 - 001', $device1->serial_number);

        // Access superuser master trainer kit index to assert suggestion format
        $response = $this->actingAs($this->superuser)->get(route('master.trainer-kits.index'));
        $response->assertOk();
        $response->assertSee('Bitanic Trainer Kit V2 - 002');
    }

    public function test_actuator_toggle_supports_four_relays_and_rejects_growlight(): void
    {
        $device = Device::create([
            'school_id' => $this->school->id,
            'code' => 'BITANIC-TK-01',
            'name' => 'Trainer Kit #01',
            'is_active' => true,
            'last_seen_at' => now(),
            'relays_state' => [
                'waterPump' => false,
                'irrigationPump' => false,
                'fertigationValve' => false,
                'mistingFan' => false,
            ],
        ]);

        // 1. Valid actuator toggle: waterPump (Pompa Utama - returns 503 without physical ACK)
        $respWater = $this->actingAs($this->teacher)->postJson('/api/v1/devices/relay/toggle', [
            'device_id' => $device->id,
            'relay_key' => 'waterPump',
            'state' => true,
        ]);
        $respWater->assertStatus(503);
        $this->assertFalse($respWater->json('success'));
        $this->assertEquals('waterPump', $respWater->json('relay_key'));

        // 2. Valid actuator toggle: irrigationPump
        $respPump = $this->actingAs($this->teacher)->postJson('/api/v1/devices/relay/toggle', [
            'device_id' => $device->id,
            'relay_key' => 'irrigationPump',
            'state' => true,
        ]);
        $respPump->assertStatus(503);
        $this->assertFalse($respPump->json('success'));

        // 3. Valid actuator toggle: fertigationValve
        $respFert = $this->actingAs($this->teacher)->postJson('/api/v1/devices/relay/toggle', [
            'device_id' => $device->id,
            'relay_key' => 'fertigationValve',
            'state' => true,
        ]);
        $respFert->assertStatus(503);
        $this->assertFalse($respFert->json('success'));

        // 4. Rejected actuator toggle: growLight (Lampu penerangan ditiadakan)
        $respLight = $this->actingAs($this->teacher)->postJson('/api/v1/devices/relay/toggle', [
            'device_id' => $device->id,
            'relay_key' => 'growLight',
            'state' => true,
        ]);
        $respLight->assertStatus(422);

        // 5. Verify trainer-kits page renders all 4 relay channels and does not render Lampu
        $kitsPage = $this->actingAs($this->teacher)->get('/trainer-kits');
        $kitsPage->assertOk();
        $kitsPage->assertSee('P. Utama');
        $kitsPage->assertSee('Fertigasi');
        $kitsPage->assertSee('Irigasi');
        $kitsPage->assertSee('Misting');
        $kitsPage->assertDontSee('Lampu');
    }

    public function test_telemetry_ingest_records_flow_rate_parameter(): void
    {
        $device = Device::create([
            'school_id' => $this->school->id,
            'code' => 'BITANIC-TK-FLOW',
            'name' => 'Trainer Kit Flow Test',
            'is_active' => true,
        ]);

        $apiKey = DeviceApiKey::create([
            'device_id' => $device->id,
            'key_hash' => hash('sha256', 'test-device-key-flow-rate'),
            'revoked_at' => null,
        ]);

        $payload = [
            'device_id' => 'BITANIC-TK-FLOW',
            'flow_rate' => 3.75,
            'soilrs485' => [
                'Nitrogen' => 80.0,
                'Phosporus' => 45.0,
                'Kalium' => 135.0,
                'Ec' => 1450,
                'Ph' => 6.5,
                'Temperature' => 26.2,
                'Humidity' => 58.0,
            ],
        ];

        $response = $this->withHeader('X-Device-Key', 'test-device-key-flow-rate')
            ->postJson('/api/v1/telemetry/ingest', $payload);

        $response->assertStatus(201);

        $reading = TelemetryReading::where('device_id', $device->id)->latest('recorded_at')->first();
        $this->assertNotNull($reading);
        $this->assertEquals(3.75, (float) $reading->flow_rate);
    }
}
