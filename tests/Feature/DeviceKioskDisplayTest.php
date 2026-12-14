<?php

namespace Tests\Feature;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\CropType;
use App\Models\Device;
use App\Models\Media;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\SoilType;
use App\Models\TelemetryReading;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeviceKioskDisplayTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private Device $device;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::factory()->create(['status' => 'active']);
        $this->token = Str::random(32);
        $this->device = Device::factory()->create([
            'school_id' => $this->school->id,
            'code' => 'TK-KIOSK-01',
            'is_active' => true,
            'active_media_slot' => 1,
            'kiosk_token' => $this->token,
        ]);
    }

    private function configureAndUnlockKiosk(string $pin = '2580'): void
    {
        SchoolSetting::updateOrCreate(
            ['school_id' => $this->school->id],
            [
                'school_name' => $this->school->name,
                'kiosk_pin_hash' => Hash::make($pin),
            ]
        );

        $this->post(route('display.kiosk.drawers.unlock', ['device' => $this->device->code, 'token' => $this->token]), [
            'pin' => $pin,
        ])->assertRedirect(route('display.kiosk', ['device' => $this->device->code, 'token' => $this->token]));
    }

    public function test_kiosk_requires_valid_token_and_shows_pin_lock_on_boot(): void
    {
        $this->get(route('display.kiosk', ['device' => $this->device->code]))
            ->assertForbidden();

        $this->get(route('display.kiosk', ['device' => $this->device->code, 'token' => 'wrong-token']))
            ->assertForbidden();

        // Locked on boot: shows PIN lock screen and blocks telemetry polling
        $this->get(route('display.kiosk', ['device' => $this->device->code, 'token' => $this->token]))
            ->assertOk()
            ->assertSee('TK-KIOSK-01')
            ->assertSee('PIN Kiosk Belum Diatur');

        $this->getJson(route('display.kiosk.telemetry', ['device' => $this->device->code, 'token' => $this->token]))
            ->assertForbidden();

        // Once unlocked with PIN, monitor renders 7 gauges without mutation forms
        $this->configureAndUnlockKiosk();

        $this->get(route('display.kiosk', ['device' => $this->device->code, 'token' => $this->token]))
            ->assertOk()
            ->assertSee('TK-KIOSK-01')
            ->assertSee('pH Tanah')
            ->assertSee('Kelembapan Tanah')
            ->assertSee('EC Tanah')
            ->assertSee('Suhu Tanah')
            ->assertSee('Nitrogen (N)')
            ->assertSee('Fosfor (P)')
            ->assertSee('Kalium (K)')
            ->assertDontSee('<form', false);
    }

    public function test_kiosk_filters_readings_to_last_24_hours_and_exposes_thresholds(): void
    {
        $this->configureAndUnlockKiosk();

        TelemetryReading::create([
            'device_id' => $this->device->id,
            'media_slot' => 1,
            'ph' => 5.0,
            'humidity' => 30.0,
            'provenance' => 'hardware',
            'recorded_at' => now()->subHours(26),
        ]);

        $fresh = TelemetryReading::create([
            'device_id' => $this->device->id,
            'media_slot' => 1,
            'ph' => 6.5,
            'humidity' => 55.0,
            'ec' => 1400.0,
            'temperature' => 26.0,
            'nitrogen' => 90.0,
            'phosphorus' => 45.0,
            'potassium' => 160.0,
            'provenance' => 'hardware',
            'recorded_at' => now()->subMinutes(10),
        ]);

        $res = $this->getJson(route('display.kiosk.telemetry', [
            'device' => $this->device->code,
            'token' => $this->token,
        ]));

        $res->assertOk()
            ->assertJsonPath('latest.id', $fresh->id)
            ->assertJsonStructure([
                'thresholds' => ['ph', 'moisture', 'ec', 'temperature', 'nitrogen', 'phosphorus', 'potassium'],
                'evaluations' => ['ph', 'moisture', 'ec', 'temperature', 'nitrogen', 'phosphorus', 'potassium'],
            ]);

        $this->assertCount(1, $res->json('readings'));
    }

    public function test_kiosk_telemetry_maps_all_seven_sensor_columns_and_isolates_active_slot(): void
    {
        $this->configureAndUnlockKiosk();

        $r1 = TelemetryReading::create([
            'device_id' => $this->device->id,
            'media_slot' => 1,
            'ph' => 6.2,
            'humidity' => 54.5,
            'ec' => 1520.0,
            'temperature' => 25.8,
            'nitrogen' => 98.0,
            'phosphorus' => 42.0,
            'potassium' => 165.0,
            'provenance' => 'hardware',
            'recorded_at' => now()->subSeconds(20),
        ]);

        $r2 = TelemetryReading::create([
            'device_id' => $this->device->id,
            'media_slot' => 2,
            'ph' => 5.4,
            'humidity' => 68.0,
            'ec' => 900.0,
            'temperature' => 24.1,
            'nitrogen' => 70.0,
            'phosphorus' => 30.0,
            'potassium' => 110.0,
            'provenance' => 'hardware',
            'recorded_at' => now()->subSeconds(10),
        ]);

        $res = $this->getJson(route('display.kiosk.telemetry', [
            'device' => $this->device->code,
            'token' => $this->token,
        ]));

        $res->assertOk()
            ->assertJson([
                'has_new' => true,
                'active_media_slot' => 1,
                'latest' => [
                    'id' => $r1->id,
                    'ph' => 6.2,
                    'moisture' => 54.5,
                    'ec' => 1520.0,
                    'temperature' => 25.8,
                    'n' => 98.0,
                    'p' => 42.0,
                    'k' => 165.0,
                ],
            ]);

        $this->assertCount(1, $res->json('readings'));

        $this->device->update(['active_media_slot' => 2]);

        $res2 = $this->getJson(route('display.kiosk.telemetry', [
            'device' => $this->device->code,
            'token' => $this->token,
            'after_id' => $r1->id,
            'client_slot' => 1,
        ]));

        $res2->assertOk()
            ->assertJson([
                'has_new' => true,
                'slot_changed' => true,
                'active_media_slot' => 2,
                'latest' => [
                    'id' => $r2->id,
                    'ph' => 5.4,
                    'moisture' => 68.0,
                    'n' => 70.0,
                ],
            ]);
    }

    public function test_kiosk_drawers_requires_valid_token_and_blocks_mutations_when_locked(): void
    {
        $this->get(route('display.kiosk.drawers', ['device' => $this->device->code]))
            ->assertForbidden();

        $this->get(route('display.kiosk.drawers', ['device' => $this->device->code, 'token' => $this->token]))
            ->assertOk()
            ->assertSee('Mode Kiosk Terkunci')
            ->assertSee('PIN Kiosk Belum Diatur');

        $this->post(route('display.kiosk.drawers.activate-slot', ['device' => $this->device->code, 'token' => $this->token]), [
            'media_slot' => 2,
        ])->assertForbidden();
    }

    public function test_kiosk_pin_unlock_allows_assign_activate_and_harvest_and_lock_re_locks(): void
    {
        SchoolSetting::create([
            'school_id' => $this->school->id,
            'school_name' => $this->school->name,
            'kiosk_pin_hash' => Hash::make('2580'),
        ]);

        $soil = SoilType::create([
            'school_id' => $this->school->id,
            'name' => 'Andosol',
        ]);

        $crop = CropType::create([
            'school_id' => $this->school->id,
            'name' => 'Cabai Rawit',
            'category' => 'Hortikultura',
        ]);

        // Wrong PIN fails validation
        $this->post(route('display.kiosk.drawers.unlock', ['device' => $this->device->code, 'token' => $this->token]), [
            'pin' => '9999',
        ])->assertSessionHasErrors('pin');

        // Correct PIN unlocks this device for the day
        $this->post(route('display.kiosk.drawers.unlock', ['device' => $this->device->code, 'token' => $this->token]), [
            'pin' => '2580',
            'redirect_to' => 'drawers',
        ])->assertRedirect(route('display.kiosk.drawers', ['device' => $this->device->code, 'token' => $this->token]));

        $otherDevice = Device::factory()->create([
            'school_id' => $this->school->id,
            'code' => 'TK-KIOSK-02',
            'is_active' => true,
            'kiosk_token' => Str::random(32),
        ]);

        $this->post(route('display.kiosk.drawers.activate-slot', ['device' => $otherDevice->code, 'token' => $otherDevice->kiosk_token]), [
            'media_slot' => 2,
        ])->assertForbidden();

        // Assign media to Laci 2
        $this->post(route('display.kiosk.drawers.assign', ['device' => $this->device->code, 'token' => $this->token]), [
            'media_slot' => 2,
            'name' => 'Plot Cabai Kiosk',
            'crop_type_id' => $crop->id,
            'soil_type_id' => $soil->id,
        ])->assertRedirect();

        $media = Media::where('device_id', $this->device->id)->where('media_slot', 2)->active()->first();
        $this->assertNotNull($media);
        $this->assertSame('Plot Cabai Kiosk', $media->name);

        // Activate probe on Laci 2
        $this->post(route('display.kiosk.drawers.activate-slot', ['device' => $this->device->code, 'token' => $this->token]), [
            'media_slot' => 2,
        ])->assertRedirect();
        $this->assertSame(2, (int) $this->device->fresh()->active_media_slot);

        // Harvest Laci 2
        $this->post(route('display.kiosk.drawers.harvest', ['device' => $this->device->code, 'token' => $this->token]), [
            'media_id' => $media->id,
        ])->assertRedirect();
        $this->assertSame('harvested', $media->fresh()->status);

        // Manual lock re-locks kiosk monitor
        $this->post(route('display.kiosk.drawers.lock', ['device' => $this->device->code, 'token' => $this->token]))
            ->assertRedirect(route('display.kiosk', ['device' => $this->device->code, 'token' => $this->token]));

        $this->getJson(route('display.kiosk.telemetry', ['device' => $this->device->code, 'token' => $this->token]))
            ->assertForbidden();
    }

    public function test_kiosk_isolates_telemetry_to_active_schedule_window_and_falls_back_to_drawer(): void
    {
        $this->device->update(['active_media_slot' => 1]);
        $this->configureAndUnlockKiosk();

        $nowWib = now('Asia/Jakarta');
        $sessionStartWib = $nowWib->copy()->subMinutes(15)->isSameDay($nowWib)
            ? $nowWib->copy()->subMinutes(15)
            : $nowWib->copy()->startOfDay();
        $sessionEndWib = $nowWib->copy()->addMinutes(45)->isSameDay($nowWib)
            ? $nowWib->copy()->addMinutes(45)
            : $nowWib->copy()->endOfDay();

        $beforeSessionReading = TelemetryReading::create([
            'device_id' => $this->device->id,
            'media_slot' => 1,
            'ph' => 5.10,
            'humidity' => 33.0,
            'ec' => 900,
            'temperature' => 24.0,
            'nitrogen' => 40,
            'phosphorus' => 20,
            'potassium' => 70,
            'provenance' => 'hardware',
            'recorded_at' => $sessionStartWib->copy()->subMinutes(30)->setTimezone('UTC'),
        ]);

        $inSessionReading = TelemetryReading::create([
            'device_id' => $this->device->id,
            'media_slot' => 1,
            'ph' => 6.65,
            'humidity' => 58.5,
            'ec' => 1750,
            'temperature' => 26.5,
            'nitrogen' => 95,
            'phosphorus' => 45,
            'potassium' => 150,
            'provenance' => 'hardware',
            'recorded_at' => $nowWib->copy()->subMinutes(5)->setTimezone('UTC'),
        ]);

        $classroom = Classroom::create([
            'school_id' => $this->school->id,
            'name' => 'XI ATPH 1',
            'academic_year' => '2026/2027',
        ]);

        $schedule = ActivitySchedule::create([
            'school_id' => $this->school->id,
            'device_id' => $this->device->id,
            'classroom_id' => $classroom->id,
            'title' => 'Praktikum Nutrisi Hidroponik',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $sessionStartWib->format('H:i:s'),
            'end_time' => $sessionEndWib->format('H:i:s'),
            'status' => 'scheduled',
        ]);

        // With active schedule, only in-session reading is returned (before-session reading is excluded)
        $response = $this->getJson(route('display.kiosk.telemetry', [
            'device' => $this->device->code,
            'token' => $this->token,
            'client_schedule_id' => '',
        ]))->assertOk();

        $response->assertJsonPath('schedule_changed', true);
        $response->assertJsonPath('active_schedule_id', $schedule->id);
        $ids = collect($response->json('readings'))->pluck('id')->all();
        $this->assertContains($inSessionReading->id, $ids);
        $this->assertNotContains($beforeSessionReading->id, $ids);

        // Once schedule ends / is removed, kiosk falls back to 24h drawer focus (both readings visible)
        $schedule->delete();

        $fallbackResponse = $this->getJson(route('display.kiosk.telemetry', [
            'device' => $this->device->code,
            'token' => $this->token,
            'client_schedule_id' => $schedule->id,
        ]))->assertOk();

        $fallbackResponse->assertJsonPath('schedule_changed', true);
        $fallbackResponse->assertJsonPath('active_schedule_id', null);
        $fallbackIds = collect($fallbackResponse->json('readings'))->pluck('id')->all();
        $this->assertContains($beforeSessionReading->id, $fallbackIds);
        $this->assertContains($inSessionReading->id, $fallbackIds);
    }
}
