<?php

namespace Tests\Feature;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\CropType;
use App\Models\Department;
use App\Models\Device;
use App\Models\Media;
use App\Models\School;
use App\Models\TelemetryReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class IotMonitoringTeacherScheduleGateTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $guruA;

    private User $guruB;

    private Classroom $classA;

    private Classroom $classB;

    private Device $device1;

    private Device $device2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::factory()->create(['status' => 'active']);
        $department = Department::create([
            'school_id' => $this->school->id,
            'code' => 'ATPH',
            'name' => 'Agribisnis Tanaman Pangan dan Hortikultura',
            'is_active' => true,
        ]);

        $this->guruA = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->school->id,
        ]);
        $this->guruB = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->school->id,
        ]);

        $this->classA = Classroom::create([
            'school_id' => $this->school->id,
            'department_id' => $department->id,
            'name' => 'XI ATPH 1',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $this->guruA->id,
        ]);
        $this->classB = Classroom::create([
            'school_id' => $this->school->id,
            'department_id' => $department->id,
            'name' => 'XI ATPH 2',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $this->guruB->id,
        ]);

        $this->device1 = Device::factory()->create([
            'school_id' => $this->school->id,
            'code' => 'BITANIC-TK-01',
            'is_active' => true,
        ]);
        $this->device2 = Device::factory()->create([
            'school_id' => $this->school->id,
            'code' => 'BITANIC-TK-02',
            'is_active' => true,
        ]);
    }

    public function test_guru_without_active_schedule_sees_empty_state_and_cannot_query_devices(): void
    {
        $this->actingAs($this->guruA)
            ->get(route('iot.index'))
            ->assertOk()
            ->assertSee('Tidak Ada Sesi Praktikum Aktif Saat Ini')
            ->assertDontSee('BITANIC-TK-01');

        $this->actingAs($this->guruA)
            ->getJson(route('iot.live'))
            ->assertOk()
            ->assertJson([
                'has_device' => false,
                'blocked_by_schedule' => true,
            ]);

        $this->actingAs($this->guruA)
            ->get(route('iot.index', ['device_id' => $this->device1->id]))
            ->assertOk()
            ->assertSee('Jadwal Praktikum Sudah Habis')
            ->assertDontSee('Streaming Modbus Aktif');

        $this->actingAs($this->guruA)
            ->getJson(route('iot.live', ['device_id' => $this->device1->id]))
            ->assertForbidden();
    }

    public function test_guru_can_only_monitor_device_with_active_schedule_for_own_classroom(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta');

        // Active schedule right now for Guru A on device1
        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'device_id' => $this->device1->id,
            'title' => 'Sesi Aktif Kelas A',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subMinutes(15)->format('H:i:s'),
            'end_time' => $nowWib->copy()->addMinutes(45)->isSameDay($nowWib) ? $nowWib->copy()->addMinutes(45)->format('H:i:s') : '23:59:59',
        ]);

        // Active schedule right now for Guru B on device2
        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classB->id,
            'device_id' => $this->device2->id,
            'title' => 'Sesi Aktif Kelas B',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subMinutes(15)->format('H:i:s'),
            'end_time' => $nowWib->copy()->addMinutes(45)->isSameDay($nowWib) ? $nowWib->copy()->addMinutes(45)->format('H:i:s') : '23:59:59',
        ]);

        $this->actingAs($this->guruA)
            ->get(route('iot.index'))
            ->assertOk()
            ->assertSee('BITANIC-TK-01')
            ->assertDontSee('BITANIC-TK-02');

        $this->actingAs($this->guruA)
            ->getJson(route('iot.live', ['device_id' => $this->device1->id]))
            ->assertOk()
            ->assertJson(['has_device' => true]);

        // Guru A cannot peek at Guru B's active device2
        $this->actingAs($this->guruA)
            ->get(route('iot.index', ['device_id' => $this->device2->id]))
            ->assertOk()
            ->assertSee('Jadwal Praktikum Sudah Habis')
            ->assertDontSee('Streaming Modbus Aktif');

        $this->actingAs($this->guruA)
            ->getJson(route('iot.live', ['device_id' => $this->device2->id]))
            ->assertForbidden();
    }

    public function test_monitoring_renders_trends_threshold_source_and_chart_shortcut(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta');

        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'device_id' => $this->device1->id,
            'title' => 'Sesi Praktikum Tren',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subMinutes(15)->format('H:i:s'),
            'end_time' => $nowWib->copy()->addMinutes(45)->isSameDay($nowWib) ? $nowWib->copy()->addMinutes(45)->format('H:i:s') : '23:59:59',
        ]);

        TelemetryReading::create([
            'device_id' => $this->device1->id,
            'ph' => 6.2,
            'humidity' => 55.0,
            'ec' => 1100,
            'temperature' => 26.0,
            'nitrogen' => 120,
            'phosphorus' => 60,
            'potassium' => 140,
            'provenance' => 'hardware',
            'recorded_at' => now()->subMinutes(5),
        ]);

        TelemetryReading::create([
            'device_id' => $this->device1->id,
            'ph' => 6.6,
            'humidity' => 50.0,
            'ec' => 1100,
            'temperature' => 26.0,
            'nitrogen' => 135,
            'phosphorus' => 60,
            'potassium' => 130,
            'provenance' => 'hardware',
            'recorded_at' => now()->subMinutes(1),
        ]);

        $this->actingAs($this->guruA)
            ->get(route('iot.index', ['device_id' => $this->device1->id]))
            ->assertOk()
            ->assertSee('Acuan:')
            ->assertSee('Tren')
            ->assertSee('▲ +0.4')
            ->assertSee('▼ -5.0%')
            ->assertSee('• Stabil')
            ->assertSee('telemetry-trend-section');

        $this->actingAs($this->guruA)
            ->getJson(route('iot.live', ['device_id' => $this->device1->id]))
            ->assertOk()
            ->assertJsonPath('trends.ph.direction', 'up')
            ->assertJsonPath('trends.ph.label', '▲ +0.4')
            ->assertJsonPath('trends.humidity.direction', 'down')
            ->assertJsonPath('trends.humidity.label', '▼ -5.0%')
            ->assertJsonPath('trends.ec.direction', 'flat')
            ->assertJsonPath('trends.ec.label', '• Stabil');
    }

    public function test_guru_only_sees_telemetry_within_active_schedule_window_while_admin_sees_all(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta');

        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'device_id' => $this->device1->id,
            'title' => 'Sesi Terisolasi',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subMinutes(15)->format('H:i:s'),
            'end_time' => $nowWib->copy()->addMinutes(45)->isSameDay($nowWib) ? $nowWib->copy()->addMinutes(45)->format('H:i:s') : '23:59:59',
        ]);

        // Reading recorded 2 hours ago (before active schedule start_time)
        TelemetryReading::create([
            'device_id' => $this->device1->id,
            'ph' => 5.1,
            'humidity' => 33.0,
            'ec' => 900,
            'temperature' => 24.0,
            'nitrogen' => 50,
            'phosphorus' => 30,
            'potassium' => 90,
            'provenance' => 'hardware',
            'recorded_at' => now()->subHours(2),
        ]);

        $this->actingAs($this->guruA)
            ->getJson(route('iot.live', ['device_id' => $this->device1->id]))
            ->assertOk()
            ->assertJson([
                'has_device' => true,
                'has_telemetry' => false,
            ]);

        $this->actingAs($this->guruA)
            ->get(route('iot.index', ['device_id' => $this->device1->id]))
            ->assertOk()
            ->assertSee('Belum Ada Transmisi Data')
            ->assertDontSee('5.1');

        $adminSekolah = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->school->id,
        ]);

        $this->actingAs($adminSekolah)
            ->getJson(route('iot.live', ['device_id' => $this->device1->id]))
            ->assertOk()
            ->assertJson([
                'has_device' => true,
                'has_telemetry' => true,
            ])
            ->assertJsonPath('telemetry.ph', 5.1);

        // Now record a reading inside the active session window
        TelemetryReading::create([
            'device_id' => $this->device1->id,
            'ph' => 6.7,
            'humidity' => 56.0,
            'ec' => 1350,
            'temperature' => 26.2,
            'nitrogen' => 88,
            'phosphorus' => 45,
            'potassium' => 150,
            'provenance' => 'hardware',
            'recorded_at' => now()->subMinutes(2),
        ]);

        $this->actingAs($this->guruA)
            ->getJson(route('iot.live', ['device_id' => $this->device1->id]))
            ->assertOk()
            ->assertJson([
                'has_device' => true,
                'has_telemetry' => true,
            ])
            ->assertJsonPath('telemetry.ph', 6.7);
    }

    public function test_siswa_can_switch_media_slot_to_evaluate_different_drawer_crop(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta');

        $siswa = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->school->id,
        ]);

        $schedule = ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'device_id' => $this->device1->id,
            'title' => 'Praktikum Laci Siswa',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subMinutes(15)->format('H:i:s'),
            'end_time' => $nowWib->copy()->addMinutes(45)->isSameDay($nowWib) ? $nowWib->copy()->addMinutes(45)->format('H:i:s') : '23:59:59',
        ]);
        $schedule->participants()->create(['user_id' => $siswa->id]);

        $cropA = CropType::create([
            'school_id' => $this->school->id,
            'name' => 'Cabai Rawit Laci 1',
            'ideal_ph_min' => 5.8,
            'ideal_ph_max' => 6.8,
        ]);
        $cropB = CropType::create([
            'school_id' => $this->school->id,
            'name' => 'Tomat Ceri Laci 2',
            'ideal_ph_min' => 6.2,
            'ideal_ph_max' => 7.0,
        ]);

        Media::create([
            'school_id' => $this->school->id,
            'device_id' => $this->device1->id,
            'media_slot' => 1,
            'name' => 'Plot Laci 1',
            'crop_type_id' => $cropA->id,
            'is_active' => true,
        ]);
        Media::create([
            'school_id' => $this->school->id,
            'device_id' => $this->device1->id,
            'media_slot' => 2,
            'name' => 'Plot Laci 2',
            'crop_type_id' => $cropB->id,
            'is_active' => true,
        ]);

        $this->actingAs($siswa)
            ->get(route('iot.index', ['device_id' => $this->device1->id, 'media_slot' => 2]))
            ->assertOk()
            ->assertSee('Laci 1')
            ->assertSee('Laci 2')
            ->assertSee('Laci 3')
            ->assertSee('Tomat Ceri Laci 2')
            ->assertSee('Plot Laci 2')
            ->assertSee('6.2');
    }
}
