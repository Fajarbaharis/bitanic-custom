<?php

namespace Tests\Feature\IoT;

use App\Models\Device;
use App\Models\School;
use App\Models\SerialDebugLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SerialDebuggerTenancyAndSimulationTest extends TestCase
{
    use RefreshDatabase;

    private School $schoolA;

    private School $schoolB;

    private Device $deviceA;

    private Device $deviceB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schoolA = School::create([
            'name' => 'SMK Pertanian A',
            'slug' => 'smk-pertanian-a',
            'npsn' => '10101010',
            'status' => 'active',
        ]);

        $this->schoolB = School::create([
            'name' => 'SMK Pertanian B',
            'slug' => 'smk-pertanian-b',
            'npsn' => '20202020',
            'status' => 'active',
        ]);

        $this->deviceA = Device::create([
            'school_id' => $this->schoolA->id,
            'code' => 'TK-A-01',
            'name' => 'Meja A 01',
            'is_active' => true,
        ]);

        $this->deviceB = Device::create([
            'school_id' => $this->schoolB->id,
            'code' => 'TK-B-01',
            'name' => 'Meja B 01',
            'is_active' => true,
        ]);
    }

    public function test_rbac_access_matrix_for_serial_debugger(): void
    {
        $this->get('/serial-debugger')->assertRedirect('/login');

        $siswa = User::factory()->create(['role' => 'siswa', 'school_id' => $this->schoolA->id]);
        $this->actingAs($siswa)->get('/serial-debugger')->assertForbidden();

        $guru = User::factory()->create(['role' => 'guru', 'school_id' => $this->schoolA->id]);
        $this->actingAs($guru)->get('/serial-debugger')->assertForbidden();
        $this->actingAs($guru)->post('/serial-debugger/simulate', [
            'device_id' => $this->deviceA->id,
            'scenario' => 'normal',
        ])->assertForbidden();

        $adminSekolah = User::factory()->create(['role' => 'admin_sekolah', 'school_id' => $this->schoolA->id]);
        $this->actingAs($adminSekolah)->get('/serial-debugger')->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin', 'school_id' => $this->schoolA->id]);
        $this->actingAs($admin)->get('/serial-debugger')->assertForbidden();

        $superuser = User::factory()->create(['role' => 'superuser', 'school_id' => null]);
        $this->actingAs($superuser)->get('/serial-debugger')->assertOk()->assertSee('Mode Simulasi Web');
    }

    public function test_simulation_logs_tx_and_rx_without_updating_device_last_seen_at(): void
    {
        $superuser = User::factory()->create(['role' => 'superuser', 'school_id' => null]);

        $this->assertNull($this->deviceA->fresh()->last_seen_at);

        $response = $this->actingAs($superuser)->post('/serial-debugger/simulate', [
            'device_id' => $this->deviceA->id,
            'scenario' => 'normal',
        ]);

        $response->assertRedirect();

        $this->assertNull($this->deviceA->fresh()->last_seen_at);
        $this->assertSame(2, SerialDebugLog::where('device_id', $this->deviceA->id)->count());

        $rxLog = SerialDebugLog::where('device_id', $this->deviceA->id)
            ->where('direction', SerialDebugLog::DIRECTION_RX)
            ->firstOrFail();

        $this->assertSame(SerialDebugLog::PROVENANCE_SIMULATION, $rxLog->provenance);
        $this->assertSame(SerialDebugLog::STATUS_OK, $rxLog->status);
        $this->assertTrue($rxLog->crc_valid);
        $this->assertCount(7, $rxLog->decoded_registers['registers'] ?? []);
    }

    public function test_cross_school_simulation_and_query_fail_closed(): void
    {
        $guruA = User::factory()->create(['role' => 'guru', 'school_id' => $this->schoolA->id]);

        // Non-superuser roles must fail closed (403)
        $this->actingAs($guruA)->post('/serial-debugger/simulate', [
            'device_id' => $this->deviceB->id,
            'scenario' => 'normal',
        ])->assertForbidden();

        $this->actingAs($guruA)->get('/serial-debugger?school_id='.$this->schoolB->id)->assertForbidden();

        // Superuser scoped to schoolA cannot simulate device belonging to schoolB
        $superuser = User::factory()->create(['role' => 'superuser', 'school_id' => null]);
        $this->actingAs($superuser)->post('/serial-debugger/simulate?school_id='.$this->schoolA->id, [
            'device_id' => $this->deviceB->id,
            'scenario' => 'normal',
        ])->assertForbidden();
    }

    public function test_clear_simulation_logs_preserves_hardware_logs(): void
    {
        $superuser = User::factory()->create(['role' => 'superuser', 'school_id' => null]);

        SerialDebugLog::create([
            'school_id' => $this->schoolA->id,
            'device_id' => $this->deviceA->id,
            'device_code' => $this->deviceA->code,
            'direction' => SerialDebugLog::DIRECTION_RX,
            'provenance' => SerialDebugLog::PROVENANCE_HARDWARE,
            'raw_hex' => '01 03 00 00 00 07 04 08',
            'status' => SerialDebugLog::STATUS_OK,
            'recorded_at' => now(),
        ]);

        $this->actingAs($superuser)->post('/serial-debugger/simulate', [
            'device_id' => $this->deviceA->id,
            'scenario' => 'crc_error',
        ])->assertRedirect();

        $this->actingAs($superuser)->delete('/serial-debugger/clear?school_id='.$this->schoolA->id)->assertRedirect();

        $this->assertSame(0, SerialDebugLog::where('school_id', $this->schoolA->id)->where('provenance', SerialDebugLog::PROVENANCE_SIMULATION)->count());
        $this->assertSame(1, SerialDebugLog::where('school_id', $this->schoolA->id)->where('provenance', SerialDebugLog::PROVENANCE_HARDWARE)->count());
    }
}
