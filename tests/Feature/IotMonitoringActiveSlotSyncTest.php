<?php

namespace Tests\Feature;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Device;
use App\Models\School;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class IotMonitoringActiveSlotSyncTest extends TestCase
{
    use RefreshDatabase;

    private School $schoolA;

    private School $schoolB;

    private Department $departmentA;

    private Classroom $classA;

    private User $adminSekolah;

    private User $superuser;

    private User $guru;

    private User $siswa;

    private Device $deviceA;

    private Device $deviceB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schoolA = School::factory()->create(['status' => 'active']);
        $this->schoolB = School::factory()->create(['status' => 'active']);

        $this->departmentA = Department::create([
            'school_id' => $this->schoolA->id,
            'code' => 'ATPH',
            'name' => 'Agribisnis Tanaman Pangan dan Hortikultura',
            'is_active' => true,
        ]);

        $this->superuser = User::factory()->create([
            'role' => 'superuser',
            'school_id' => null,
        ]);

        $this->adminSekolah = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->schoolA->id,
        ]);

        $this->guru = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->schoolA->id,
        ]);

        $this->classA = Classroom::create([
            'school_id' => $this->schoolA->id,
            'department_id' => $this->departmentA->id,
            'name' => 'XI ATPH 1',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $this->guru->id,
        ]);

        $this->siswa = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->schoolA->id,
        ]);

        UserProfile::create([
            'user_id' => $this->siswa->id,
            'type' => 'siswa',
            'classroom_id' => $this->classA->id,
        ]);

        $this->deviceA = Device::factory()->create([
            'school_id' => $this->schoolA->id,
            'code' => 'TK-SYNC-01',
            'is_active' => true,
            'active_media_slot' => 1,
        ]);

        $this->deviceB = Device::factory()->create([
            'school_id' => $this->schoolB->id,
            'code' => 'TK-SYNC-02',
            'is_active' => true,
            'active_media_slot' => 1,
        ]);
    }

    public function test_admin_sekolah_can_switch_active_slot_from_monitoring_and_it_syncs_db(): void
    {
        $response = $this->actingAs($this->adminSekolah)
            ->post(route('iot.active-slot'), [
                'device_id' => $this->deviceA->id,
                'media_slot' => 2,
            ]);

        $response->assertRedirect(route('iot.index', [
            'device_id' => $this->deviceA->id,
            'media_slot' => 2,
        ]));

        $this->assertSame(2, (int) $this->deviceA->fresh()->active_media_slot);
    }

    public function test_superuser_can_switch_active_slot_with_explicit_school_id(): void
    {
        $response = $this->actingAs($this->superuser)
            ->post(route('iot.active-slot'), [
                'device_id' => $this->deviceB->id,
                'media_slot' => 3,
                'school_id' => $this->schoolB->id,
            ]);

        $response->assertRedirect(route('iot.index', [
            'device_id' => $this->deviceB->id,
            'media_slot' => 3,
            'school_id' => $this->schoolB->id,
        ]));

        $this->assertSame(3, (int) $this->deviceB->fresh()->active_media_slot);
    }

    public function test_cross_school_idor_attempt_is_rejected_without_mutating_active_slot(): void
    {
        $this->actingAs($this->adminSekolah)
            ->post(route('iot.active-slot'), [
                'device_id' => $this->deviceB->id,
                'media_slot' => 3,
            ])
            ->assertSessionHasErrors('device_id');

        $this->assertSame(1, (int) $this->deviceB->fresh()->active_media_slot);
    }

    public function test_guru_and_siswa_cannot_mutate_active_slot_from_monitoring_even_with_active_schedule(): void
    {
        $this->actingAs($this->guru)
            ->post(route('iot.active-slot'), [
                'device_id' => $this->deviceA->id,
                'media_slot' => 2,
            ])
            ->assertForbidden();

        $this->actingAs($this->siswa)
            ->post(route('iot.active-slot'), [
                'device_id' => $this->deviceA->id,
                'media_slot' => 2,
            ])
            ->assertForbidden();

        $this->assertSame(1, (int) $this->deviceA->fresh()->active_media_slot);

        $nowWib = Carbon::now('Asia/Jakarta');
        ActivitySchedule::create([
            'school_id' => $this->schoolA->id,
            'classroom_id' => $this->classA->id,
            'device_id' => $this->deviceA->id,
            'title' => 'Praktikum Slot Aktif',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subMinutes(15)->format('H:i:s'),
            'end_time' => $nowWib->copy()->addMinutes(45)->isSameDay($nowWib) ? $nowWib->copy()->addMinutes(45)->format('H:i:s') : '23:59:59',
        ]);

        // Even with an active schedule, guru and siswa cannot mutate devices.active_media_slot from /iot-monitoring
        $this->actingAs($this->guru)
            ->post(route('iot.active-slot'), [
                'device_id' => $this->deviceA->id,
                'media_slot' => 2,
            ])
            ->assertForbidden();

        $this->assertSame(1, (int) $this->deviceA->fresh()->active_media_slot);

        $this->actingAs($this->siswa)
            ->post(route('iot.active-slot'), [
                'device_id' => $this->deviceA->id,
                'media_slot' => 3,
            ])
            ->assertForbidden();

        $this->assertSame(1, (int) $this->deviceA->fresh()->active_media_slot);

        // Read-only slot inspection via ?media_slot=2 remains available without mutating active_media_slot
        $this->actingAs($this->guru)
            ->get(route('iot.index', ['device_id' => $this->deviceA->id, 'media_slot' => 2]))
            ->assertOk()
            ->assertDontSee(route('iot.active-slot'));

        $this->actingAs($this->siswa)
            ->get(route('iot.index', ['device_id' => $this->deviceA->id, 'media_slot' => 2]))
            ->assertOk()
            ->assertDontSee(route('iot.active-slot'));

        $this->assertSame(1, (int) $this->deviceA->fresh()->active_media_slot);
    }

    public function test_analytics_slot_filter_remains_strictly_read_only(): void
    {
        $this->actingAs($this->adminSekolah)
            ->get(route('analytics.index', [
                'device_id' => $this->deviceA->id,
                'media_slot' => 3,
            ]))
            ->assertOk();

        $this->assertSame(1, (int) $this->deviceA->fresh()->active_media_slot);
    }

    public function test_monitoring_does_not_leak_readings_from_other_slots_when_selected_slot_is_empty(): void
    {
        TelemetryReading::create([
            'device_id' => $this->deviceA->id,
            'media_slot' => 1,
            'ph' => 6.4,
            'humidity' => 58.0,
            'ec' => 1450.0,
            'temperature' => 26.5,
            'nitrogen' => 120.0,
            'phosphorus' => 45.0,
            'potassium' => 180.0,
            'provenance' => 'hardware',
            'recorded_at' => now()->subSeconds(10),
        ]);

        // Switch active_media_slot to 2 (which has no readings yet)
        $this->deviceA->update(['active_media_slot' => 2]);

        $this->actingAs($this->adminSekolah)
            ->getJson(route('iot.live', [
                'device_id' => $this->deviceA->id,
                'media_slot' => 2,
            ]))
            ->assertOk()
            ->assertJson([
                'has_telemetry' => false,
                'telemetry' => [
                    'ph' => null,
                    'humidity' => null,
                ],
            ]);
    }

    public function test_monitoring_supports_wider_range_with_30_point_downsampling_for_admin_only(): void
    {
        for ($i = 0; $i < 60; $i++) {
            TelemetryReading::create([
                'device_id' => $this->deviceA->id,
                'media_slot' => 1,
                'ph' => 6.2 + ($i % 5) * 0.1,
                'humidity' => 55.0,
                'ec' => 1400.0,
                'temperature' => 26.0,
                'nitrogen' => 100.0,
                'phosphorus' => 45.0,
                'potassium' => 160.0,
                'provenance' => 'hardware',
                'recorded_at' => now()->subMinutes(300 - ($i * 5)),
            ]);
        }

        $res = $this->actingAs($this->adminSekolah)
            ->get(route('iot.index', [
                'device_id' => $this->deviceA->id,
                'range' => '6h',
            ]));

        $res->assertOk()
            ->assertViewHas('chartRange', '6h')
            ->assertViewHas('canSelectChartRange', true)
            ->assertViewHas('chartData', function (array $chartData): bool {
                return count($chartData['ph']['values'] ?? []) === 30;
            });
    }
}
