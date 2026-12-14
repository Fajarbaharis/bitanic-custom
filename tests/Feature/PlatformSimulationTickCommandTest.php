<?php

namespace Tests\Feature;

use App\Models\ApplicationSetting;
use App\Models\Device;
use App\Models\School;
use App\Models\TelemetryReading;
use App\Services\System\PlatformSimulationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PlatformSimulationTickCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_tick_simulation_command_does_nothing_when_simulation_mode_is_disabled(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        Device::factory()->create(['school_id' => $school->id, 'is_active' => true]);

        ApplicationSetting::set('platform_simulation_mode', false, 'iot');
        Cache::forget(PlatformSimulationService::CACHE_KEY);

        $this->artisan('bitanic:tick-simulation')
            ->assertExitCode(0);

        $this->assertSame(0, TelemetryReading::where('provenance', 'simulation')->count());
    }

    public function test_tick_simulation_command_seeds_all_active_devices_without_forging_heartbeat(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $activeA = Device::factory()->create([
            'school_id' => $school->id,
            'is_active' => true,
            'last_seen_at' => null,
        ]);
        $activeB = Device::factory()->create([
            'school_id' => $school->id,
            'is_active' => true,
            'last_seen_at' => null,
        ]);
        $inactive = Device::factory()->create([
            'school_id' => $school->id,
            'is_active' => false,
            'last_seen_at' => null,
        ]);

        ApplicationSetting::set('platform_simulation_mode', true, 'iot');
        Cache::forever(PlatformSimulationService::CACHE_KEY, true);

        $this->artisan('bitanic:tick-simulation')
            ->assertExitCode(0);

        $this->assertSame(1, TelemetryReading::where('device_id', $activeA->id)->where('provenance', 'simulation')->count());
        $this->assertSame(1, TelemetryReading::where('device_id', $activeB->id)->where('provenance', 'simulation')->count());
        $this->assertSame(0, TelemetryReading::where('device_id', $inactive->id)->count());

        $this->assertNull($activeA->fresh()->last_seen_at);
        $this->assertNull($activeB->fresh()->last_seen_at);
    }
}
