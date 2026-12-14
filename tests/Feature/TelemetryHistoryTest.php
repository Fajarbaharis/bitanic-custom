<?php

namespace Tests\Feature;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\ScheduleParticipant;
use App\Models\School;
use App\Models\TelemetryReading;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TelemetryHistoryTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::query()->where('status', 'active')->orderBy('id')->first() ?? School::create([
            'npsn' => '30300001',
            'name' => 'SMK Negeri 1 Pertanian Merdeka',
            'slug' => 'smk-negeri-1-pertanian-merdeka',
            'status' => 'active',
        ]);
        $this->school->update(['status' => 'active']);

        $this->student = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->school->id,
        ]);
    }

    private function scheduleStudentOnDevice(Device $device, ?Carbon $dateWib = null): ActivitySchedule
    {
        $dateWib ??= now('Asia/Jakarta');
        $classroom = Classroom::firstOrCreate([
            'school_id' => $this->school->id,
            'name' => 'XI ATPH 1',
        ], [
            'academic_year' => '2026/2027',
        ]);

        $schedule = ActivitySchedule::create([
            'school_id' => $this->school->id,
            'device_id' => $device->id,
            'classroom_id' => $classroom->id,
            'title' => 'Praktikum Lapangan',
            'activity_date' => $dateWib->toDateString(),
            'start_time' => '00:00:00',
            'end_time' => '23:59:59',
            'status' => 'scheduled',
        ]);

        ScheduleParticipant::create([
            'activity_schedule_id' => $schedule->id,
            'user_id' => $this->student->id,
        ]);

        return $schedule;
    }

    public function test_history_page_renders_successfully_with_anomaly_hub_and_table(): void
    {
        $device = Device::create([
            'school_id' => $this->school->id,
            'code' => 'KIT-01',
            'name' => 'Meja Praktik 1',
            'connection_type' => 'wifi',
            'is_active' => true,
        ]);
        $this->scheduleStudentOnDevice($device);

        // Reading with critical low pH (anomaly, hardware provenance, fresh recorded_at)
        TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'hardware',
            'ph' => 4.8,
            'ec' => 1400.0,
            'humidity' => 60.0,
            'temperature' => 26.0,
            'nitrogen' => 50.0,
            'phosphorus' => 30.0,
            'potassium' => 120.0,
            'raw_payload' => ['sample' => 'test'],
            'threshold_flags' => ['PH_LOW'],
            'recorded_at' => now()->subMinutes(2),
        ]);

        $response = $this->actingAs($this->student)->get(route('telemetry.history'));

        $response->assertStatus(200);
        $response->assertSee('Riwayat Telemetri');
        $response->assertSee('Arsip pengukuran sensor dan penelusuran deviasi');
        $response->assertSee('Peringatan Deviasi Aktif');
        $response->assertSee('Tingkat Keasaman Masam');
        $response->assertSee('kapur dolomit');
        $response->assertSee('KIT-01');
    }

    public function test_history_filters_by_device_and_anomaly_status(): void
    {
        $deviceA = Device::create([
            'school_id' => $this->school->id,
            'code' => 'KIT-01',
            'name' => 'Meja Praktik 1',
            'connection_type' => 'wifi',
            'is_active' => true,
        ]);
        $this->scheduleStudentOnDevice($deviceA);

        $deviceB = Device::create([
            'school_id' => $this->school->id,
            'code' => 'KIT-02',
            'name' => 'Meja Praktik 2',
            'connection_type' => 'wifi',
            'is_active' => true,
        ]);
        $this->scheduleStudentOnDevice($deviceB);

        // Device A: Normal reading
        TelemetryReading::create([
            'device_id' => $deviceA->id,
            'provenance' => 'hardware',
            'ph' => 6.5,
            'ec' => 1500.0,
            'humidity' => 65.0,
            'temperature' => 25.0,
            'nitrogen' => 60.0,
            'phosphorus' => 35.0,
            'potassium' => 130.0,
            'raw_payload' => ['sample' => 'normal'],
            'threshold_flags' => [],
            'recorded_at' => now()->subHours(2),
        ]);

        // Device B: Anomaly reading
        TelemetryReading::create([
            'device_id' => $deviceB->id,
            'provenance' => 'hardware',
            'ph' => 4.2,
            'ec' => 2800.0,
            'humidity' => 35.0,
            'temperature' => 36.0,
            'nitrogen' => 10.0,
            'phosphorus' => 5.0,
            'potassium' => 20.0,
            'raw_payload' => ['sample' => 'anomaly'],
            'threshold_flags' => ['PH_LOW', 'EC_HIGH'],
            'recorded_at' => now()->subHour(),
        ]);

        // Filter only anomaly
        $responseAnomaly = $this->actingAs($this->student)->get(route('telemetry.history', ['status' => 'anomaly']));
        $responseAnomaly->assertStatus(200);
        $responseAnomaly->assertSee('KIT-02');

        // Filter only device A
        $responseDevA = $this->actingAs($this->student)->get(route('telemetry.history', ['device_id' => $deviceA->id]));
        $responseDevA->assertStatus(200);
        $responseDevA->assertSee('KIT-01');
    }

    public function test_history_filters_by_provenance(): void
    {
        $device = Device::create([
            'school_id' => $this->school->id,
            'code' => 'KIT-PROV',
            'name' => 'Meja Praktik Provenance',
            'connection_type' => 'wifi',
            'is_active' => true,
        ]);

        TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'hardware',
            'ph' => 6.5,
            'ec' => 1200.0,
            'humidity' => 60.0,
            'temperature' => 25.0,
            'nitrogen' => 50.0,
            'phosphorus' => 30.0,
            'potassium' => 120.0,
            'recorded_at' => now()->subHours(3),
        ]);

        TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'simulation',
            'ph' => 6.2,
            'ec' => 1100.0,
            'humidity' => 58.0,
            'temperature' => 24.5,
            'nitrogen' => 48.0,
            'phosphorus' => 28.0,
            'potassium' => 115.0,
            'recorded_at' => now()->subHours(1),
        ]);

        $resHardware = $this->actingAs($this->student)->get(route('telemetry.history', ['provenance' => 'hardware']));
        $resHardware->assertOk();
        $resHardware->assertSee('Hardware');

        $resSim = $this->actingAs($this->student)->get(route('telemetry.history', ['provenance' => 'simulation']));
        $resSim->assertOk();
        $resSim->assertSee('Simulasi');
    }

    public function test_export_csv_streams_valid_csv_file(): void
    {
        $device = Device::create([
            'school_id' => $this->school->id,
            'code' => 'KIT-01',
            'name' => 'Meja Praktik 1',
            'connection_type' => 'wifi',
            'is_active' => true,
        ]);
        $this->scheduleStudentOnDevice($device);

        TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'hardware',
            'ph' => 6.2,
            'ec' => 1300.0,
            'humidity' => 68.0,
            'temperature' => 24.0,
            'nitrogen' => 55.0,
            'phosphorus' => 28.0,
            'potassium' => 115.0,
            'flow_rate' => 2.5,
            'raw_payload' => ['sample' => 'test'],
            'recorded_at' => now(),
        ]);

        $response = $this->actingAs($this->student)->get(route('telemetry.history.export'));

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('attachment; filename="bitanic-telemetry-', (string) $response->headers->get('Content-Disposition'));

        $content = $response->streamedContent();
        $this->assertStringContainsString('Waktu Pengukuran (WIB)', $content);
        $this->assertStringContainsString('pH Tanah', $content);
        $this->assertStringContainsString('Debit Air (L/min)', $content);
        $this->assertStringContainsString('Asal Data', $content);
        $this->assertStringContainsString('Status Kondisi', $content);
        $this->assertStringContainsString('KIT-01', $content);
        $this->assertStringContainsString('6.20', $content);
        $this->assertStringContainsString('2.5', $content);
    }

    public function test_history_supports_quick_range_and_realtime_auto_submit_filters(): void
    {
        $device = Device::create([
            'school_id' => $this->school->id,
            'code' => 'KIT-RNG',
            'name' => 'Meja Praktik Range',
            'connection_type' => 'wifi',
            'is_active' => true,
        ]);
        $this->scheduleStudentOnDevice($device);

        // Recent reading (within 24h)
        TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'hardware',
            'ph' => 6.4,
            'ec' => 1400.0,
            'humidity' => 55.0,
            'temperature' => 25.0,
            'nitrogen' => 60.0,
            'phosphorus' => 35.0,
            'potassium' => 140.0,
            'recorded_at' => now()->subHours(2),
        ]);

        // Older reading (5 days ago)
        TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'hardware',
            'ph' => 6.8,
            'ec' => 1500.0,
            'humidity' => 58.0,
            'temperature' => 26.0,
            'nitrogen' => 65.0,
            'phosphorus' => 38.0,
            'potassium' => 145.0,
            'recorded_at' => now()->subDays(5),
        ]);

        $response = $this->actingAs($this->student)->get(route('telemetry.history', [
            'device_id' => $device->id,
            'range' => '24h',
        ]));

        $response->assertStatus(200);
        $response->assertSee('24 Jam Terakhir (WIB)');
        $response->assertSee('6,4');
        $response->assertDontSee('6,8');
        $response->assertSee('onchange="this.form.requestSubmit()"', false);
        $response->assertDontSee('Tambah 10 Data Simulasi');
        $response->assertDontSee('Export CSV');
    }
}
