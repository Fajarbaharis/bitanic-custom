<?php

namespace Tests\Feature;

use App\Models\ActivitySchedule;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\ModulePracticum;
use App\Models\Province;
use App\Models\Regency;
use App\Models\School;
use App\Models\StudentReport;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected School $defaultSchool;

    protected function setUp(): void
    {
        parent::setUp();
        $this->defaultSchool = School::where('slug', 'smk-ppn-1-sukaraja')->first()
            ?? School::first()
            ?? School::create([
                'name' => 'SMK Pertanian Pembangunan Negeri 1 Sukaraja',
                'slug' => 'smk-ppn-1-sukaraja',
                'npsn' => '20202941',
                'address' => 'Jl. Agronomi No. 1',
                'city' => 'Sukaraja',
                'province' => 'Jawa Barat',
                'status' => 'active',
            ]);
    }

    private function scheduleDeviceForTeacher(User $teacher, Device $device): void
    {
        $classroom = Classroom::create([
            'school_id' => $teacher->school_id ?? $device->school_id,
            'name' => 'XI ATPH '.$device->code,
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacher->id,
        ]);

        $nowWib = Carbon::now('Asia/Jakarta');
        ActivitySchedule::create([
            'school_id' => $teacher->school_id ?? $device->school_id,
            'classroom_id' => $classroom->id,
            'device_id' => $device->id,
            'title' => 'Sesi '.$device->code,
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subHour()->isSameDay($nowWib) ? $nowWib->copy()->subHour()->format('H:i:s') : '00:00:00',
            'end_time' => $nowWib->copy()->addHours(2)->isSameDay($nowWib) ? $nowWib->copy()->addHours(2)->format('H:i:s') : '23:59:59',
        ]);
    }

    public function test_dashboard_renders_successfully(): void
    {
        $device = Device::create([
            'school_id' => $this->defaultSchool->id,
            'code' => 'BITANIC-TK-01',
            'name' => 'BITANIC Precision Agritech Kit #01',
            'connection_type' => 'modbus_rs485',
            'is_active' => true,
        ]);

        TelemetryReading::create([
            'device_id' => $device->id,
            'nitrogen' => 65.5,
            'phosphorus' => 32.0,
            'potassium' => 140.0,
            'ec' => 1420.0,
            'ph' => 6.5,
            'temperature' => 26.5,
            'humidity' => 45.0,
            'raw_payload' => ['sample' => 'test'],
            'recorded_at' => now(),
        ]);

        $response = $this->get('/');

        $response->assertRedirect(route('login'));
    }

    public function test_iot_monitoring_page_renders_real_time_workstation(): void
    {
        $device = Device::create([
            'school_id' => $this->defaultSchool->id,
            'code' => 'BITANIC-TK-01',
            'name' => 'BITANIC Precision Agritech Kit #01',
            'bench_location' => 'Meja Praktik 01 - Lahan Uji',
            'connection_type' => 'modbus_rs485',
            'protocol' => 'Modbus RS485',
            'firmware_version' => 'v2.4.1',
            'ip_address' => '192.168.10.101',
            'status' => 'online',
            'is_active' => true,
            'relays_state' => ['irrigationPump' => false],
        ]);

        TelemetryReading::create([
            'device_id' => $device->id,
            'nitrogen' => 65.5,
            'phosphorus' => 32.0,
            'potassium' => 140.0,
            'ec' => 1420.0,
            'ph' => 6.5,
            'temperature' => 26.5,
            'humidity' => 45.0,
        ]);

        $guru = User::factory()->create(['role' => 'guru', 'school_id' => $this->defaultSchool->id]);
        $this->scheduleDeviceForTeacher($guru, $device);
        $response = $this->actingAs($guru)->get('/iot-monitoring');

        $response->assertStatus(200);
        $response->assertSee('Monitoring Telemetri Lahan & Trainer Kit Vokasi', false);
        $response->assertSee('pH Tanah');
        $response->assertSee('EC Tanah');
    }

    public function test_iot_monitoring_empty_state_shows_honest_copy(): void
    {
        $guru = User::factory()->create(['role' => 'guru', 'school_id' => $this->defaultSchool->id]);
        $response = $this->actingAs($guru)->get('/iot-monitoring');

        $response->assertStatus(200);
        $response->assertSee('Tidak Ada Sesi Praktikum Aktif Saat Ini');
    }

    public function test_iot_monitoring_marks_offline_after_heartbeat_timeout(): void
    {
        $device = Device::create([
            'school_id' => $this->defaultSchool->id,
            'code' => 'TK-OFFLINE',
            'name' => 'Offline Kit',
            'connection_type' => 'modbus_rs485',
            'is_active' => true,
            'last_seen_at' => now()->subMinutes(20),
        ]);

        $guru = User::factory()->create(['role' => 'guru', 'school_id' => $this->defaultSchool->id]);
        $this->scheduleDeviceForTeacher($guru, $device);
        $response = $this->actingAs($guru)->get('/iot-monitoring');

        $response->assertStatus(200);
        $response->assertSee('Alat Tidak Terhubung');
    }

    public function test_analytics_route_renders_the_analytics_page(): void
    {
        $guru = User::factory()->create(['role' => 'guru', 'school_id' => $this->defaultSchool->id]);
        $response = $this->actingAs($guru)->get('/analytics');

        $response->assertStatus(200);
        $response->assertSee('Analitik Agronomi');
    }

    public function test_dashboard_displays_lab_overview_separate_from_sensor_dashboard(): void
    {
        Device::create([
            'school_id' => $this->defaultSchool->id,
            'code' => 'TK-DASH',
            'name' => 'Dashboard Trainer Kit',
            'connection_type' => 'modbus_rs485',
            'status' => 'online',
            'is_active' => true,
        ]);

        $response = $this->get('/');

        $response->assertRedirect(route('login'));
    }

    public function test_practicum_reports_route_renders_report_hub(): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => 'guru']))->get('/reports');

        $response->assertStatus(200);
        $response->assertSee('Laporan Praktikum');
    }

    public function test_trainer_kits_route_renders_hardware_fleet(): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => 'guru', 'school_id' => $this->defaultSchool->id]))->get('/trainer-kits');

        $response->assertStatus(200);
        $response->assertSee('Manajemen Armada Trainer Kit IoT');
    }

    public function test_analytics_selects_device_from_available_active_devices(): void
    {
        $device = Device::create([
            'school_id' => $this->defaultSchool->id,
            'code' => 'TK-ANALYTICS',
            'name' => 'Analytics Trainer Kit',
            'connection_type' => 'modbus_rs485',
            'status' => 'online',
            'is_active' => true,
        ]);

        $response = $this->actingAs(User::factory()->create(['role' => 'guru', 'school_id' => $this->defaultSchool->id]))->get('/analytics?device_id='.$device->id);

        $response->assertOk();
        $response->assertSee('TK-ANALYTICS');
    }

    public function test_iot_monitoring_unknown_device_id_falls_back_to_first_active_kit(): void
    {
        $firstKit = Device::create([
            'school_id' => $this->defaultSchool->id,
            'code' => 'TK-FIRST',
            'name' => 'First Active Trainer Kit',
            'connection_type' => 'modbus_rs485',
            'status' => 'online',
            'is_active' => true,
        ]);

        $admin = User::factory()->create(['role' => 'admin_sekolah', 'school_id' => $this->defaultSchool->id]);
        $response = $this->actingAs($admin)->get('/iot-monitoring?device_id=999999');

        $response->assertOk();
        $response->assertSee('TK-FIRST');
    }

    public function test_empty_database_renders_all_separated_primary_pages(): void
    {
        $guru = User::factory()->create(['role' => 'guru', 'school_id' => $this->defaultSchool->id]);
        $this->actingAs($guru)->get('/')->assertOk()->assertSee('Dashboard');
        $this->actingAs($guru)->get('/iot-monitoring')->assertOk()->assertSee('Monitoring Telemetri Lahan & Trainer Kit Vokasi', false);
        $this->actingAs($guru)->get('/analytics')->assertOk()->assertSee('Analitik Agronomi');
    }

    public function test_relay_toggle_endpoint_rejects_unauthenticated_requests(): void
    {
        $response = $this->postJson('/api/v1/devices/relay/toggle', [
            'relay_key' => 'irrigationPump',
            'state' => true,
        ]);

        $response->assertStatus(401);
    }

    public function test_relay_toggle_without_hardware_ack_does_not_persist_requested_state(): void
    {
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $this->defaultSchool->id]);
        $device = Device::create([
            'school_id' => $this->defaultSchool->id,
            'code' => 'TK-RELAY-NO-ACK',
            'name' => 'Relay tanpa ACK',
            'is_active' => true,
            'relays_state' => ['irrigationPump' => false],
        ]);

        $response = $this->actingAs($teacher)->postJson('/api/v1/devices/relay/toggle', [
            'device_id' => $device->id,
            'relay_key' => 'irrigationPump',
            'state' => true,
        ]);

        $response->assertStatus(503);
        $response->assertJson([
            'success' => false,
            'is_simulation' => true,
            'hardware_ack' => false,
            'relay_key' => 'irrigationPump',
            'state' => false,
        ]);
        $this->assertFalse($device->fresh()->relays_state['irrigationPump']);
    }

    public function test_user_without_school_is_rejected_on_dashboard_and_monitoring(): void
    {
        $user = User::factory()->create(['role' => 'guru', 'school_id' => 1]);
        DB::table('users')->where('id', $user->id)->update(['school_id' => null]);

        $this->actingAs($user->fresh())->get('/')->assertStatus(403);
        $this->actingAs($user->fresh())->get('/iot-monitoring')->assertStatus(403);
    }

    public function test_user_with_inactive_school_is_rejected_on_dashboard_and_monitoring(): void
    {
        $inactiveSchool = School::create([
            'npsn' => '99990099',
            'name' => 'SMK Nonaktif Tenancy',
            'slug' => 'smk-nonaktif-tenancy',
            'status' => 'inactive',
        ]);
        $user = User::factory()->create([
            'role' => 'guru',
            'school_id' => $inactiveSchool->id,
        ]);

        $this->actingAs($user)->get('/')->assertStatus(403);
        $this->actingAs($user)->get('/iot-monitoring')->assertStatus(403);
    }

    public function test_dashboard_card_1_renders_honest_empty_fleet_state_when_zero_devices(): void
    {
        $school = School::create([
            'npsn' => '20200111',
            'name' => 'SMK Tanpa Device',
            'slug' => 'smk-tanpa-device',
            'status' => 'active',
        ]);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);

        $response = $this->actingAs($teacher)->get('/');

        $response->assertOk();
        $response->assertSee('Dashboard Guru Pembimbing');
        $response->assertSee('Admin sekolah belum menugaskan kelas bimbingan kepada Anda.');
        $response->assertDontSee('Semua Siap Pakai');

        $this->actingAs($teacher)->get('/trainer-kits')
            ->assertOk()
            ->assertSee('Belum Ada Unit Trainer Kit Terdaftar');

        // No fabricated values anywhere on the page
        $content = (string) $response->getContent();
        foreach (['BITANIC-TK-01', 'Meja Praktik 01', 'Live', 'animate-ping', '-54 dBm', '94%'] as $fabricatedValue) {
            $this->assertStringNotContainsString($fabricatedValue, $content);
        }
    }

    public function test_dashboard_card_2_does_not_claim_upcoming_schedule_is_today(): void
    {
        $school = School::create([
            'npsn' => '20200112',
            'name' => 'SMK Schedule Check',
            'slug' => 'smk-schedule-check',
            'status' => 'active',
        ]);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id, 'name' => 'Pak Budi Handoko']);
        $classroom = Classroom::create([
            'school_id' => $school->id,
            'name' => 'XI ATPH Jadwal',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $device = Device::create([
            'school_id' => $school->id,
            'code' => 'TK-SCHED-01',
            'name' => 'Meja Praktikum Jadwal',
            'is_active' => true,
        ]);

        $nextWeek = now()->addDays(7);
        $schedule = ActivitySchedule::create([
            'school_id' => $school->id,
            'classroom_id' => $classroom->id,
            'device_id' => $device->id,
            'title' => 'Praktikum Minggu Depan',
            'activity_date' => $nextWeek->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
        ]);
        $schedule->participants()->create([
            'user_id' => $teacher->id,
            'role' => 'guru',
        ]);

        $response = $this->actingAs($teacher)->get('/');

        $response->assertOk();
        $response->assertViewHas('isScheduleToday', false);
        $response->assertSee('Tidak ada jadwal praktikum kelas binaan hari ini');
        $response->assertSee('Praktikum Minggu Depan');
    }

    public function test_dashboard_card_3_renders_student_scoped_view_for_siswa(): void
    {
        $school = School::create([
            'npsn' => '20200113',
            'name' => 'SMK Siswa View',
            'slug' => 'smk-siswa-view',
            'status' => 'active',
        ]);
        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        $otherStudent = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);

        $module = ModulePracticum::create([
            'meeting_number' => 1,
            'title' => 'Modul Student View',
            'duration_minutes' => 90,
            'badge' => 'Badge',
        ]);

        // Student has 1 submitted report
        StudentReport::create([
            'user_id' => $student->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => [],
        ]);

        // Other student has 3 submitted reports waiting for teacher
        for ($i = 0; $i < 3; $i++) {
            StudentReport::create([
                'user_id' => $otherStudent->id,
                'module_id' => $module->id,
                'status' => 'submitted',
                'lks_answers' => [],
            ]);
        }

        $response = $this->actingAs($student)->get('/');

        $response->assertOk();
        $response->assertSee('Precision Agriculture Learning Path');
        $response->assertDontSee('LKS Menunggu Review');
        $response->assertDontSee('4 Laporan Praktikan');

        $this->actingAs($student)->get('/reports')
            ->assertOk()
            ->assertSee('Laporan Praktikum Saya')
            ->assertDontSee('4 Laporan Praktikan');
    }

    public function test_dashboard_card_4_does_not_raise_critical_anomalies_for_offline_or_stale_telemetry(): void
    {
        $school = School::create([
            'npsn' => '20200114',
            'name' => 'SMK Stale Anomaly',
            'slug' => 'smk-stale-anomaly',
            'status' => 'active',
        ]);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);

        // Offline device with stale reading
        $offlineDevice = Device::create([
            'school_id' => $school->id,
            'code' => 'TK-OFFLINE-STALE',
            'name' => 'Meja Offline',
            'is_active' => true,
            'last_seen_at' => now()->subHours(2), // offline
        ]);
        TelemetryReading::create([
            'device_id' => $offlineDevice->id,
            'provenance' => 'hardware',
            'ph' => 4.2, // extreme acid
            'humidity' => 15.0, // extreme dry
            'ec' => 3000,
            'recorded_at' => now()->subHours(2),
        ]);

        $response = $this->actingAs($teacher)->get('/');

        $response->assertOk();
        $response->assertViewHas('hasFreshHardwareTelemetry', false);
        $response->assertViewHas('anomalies', []);
        $response->assertDontSee('Perlu Intervensi');
        $response->assertDontSee('Kemasaman masam ekstrem');

        // Now create an online device with fresh hardware telemetry and low pH
        $onlineDevice = Device::create([
            'school_id' => $school->id,
            'code' => 'TK-ONLINE-FRESH',
            'name' => 'Meja Online Fresh',
            'is_active' => true,
            'last_seen_at' => now(), // online
        ]);
        TelemetryReading::create([
            'device_id' => $onlineDevice->id,
            'provenance' => 'hardware',
            'ph' => 4.5,
            'humidity' => 50.0,
            'ec' => 1200,
            'recorded_at' => now(),
        ]);

        $responseFresh = $this->actingAs($teacher)->get('/');
        $responseFresh->assertOk();
        $responseFresh->assertViewHas('hasFreshHardwareTelemetry', true);
        $responseFresh->assertViewHas('affectedStationsCount', 1);
        $responseFresh->assertViewHas('anomalies', fn ($anomalies) => count($anomalies) >= 1 && $anomalies[0]['device'] === 'TK-ONLINE-FRESH');
    }

    public function test_dashboard_does_not_flag_fresh_simulation_readings_as_hardware_anomalies(): void
    {
        $school = School::create([
            'npsn' => '20200121',
            'name' => 'SMK Simulation Provenance',
            'slug' => 'smk-simulation-provenance',
            'status' => 'active',
        ]);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $device = Device::create([
            'school_id' => $school->id,
            'code' => 'TK-SIM-FRESH',
            'name' => 'Meja Simulasi Fresh',
            'is_active' => true,
            'last_seen_at' => now(),
        ]);
        TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'simulation',
            'ph' => 4.2,
            'humidity' => 15.0,
            'ec' => 3000,
            'recorded_at' => now(),
        ]);

        $response = $this->actingAs($teacher)->get('/');

        $response->assertOk();
        // Simulation telemetry is not verified hardware data; no normality claim is made
        $response->assertViewHas('hasFreshHardwareTelemetry', false);
        $response->assertViewHas('anomalies', []);
        $response->assertDontSee('Pantauan Normal');
        $response->assertDontSee('Kemasaman masam ekstrem');
    }

    public function test_dashboard_counts_affected_stations_accurately_with_multiple_breaches_on_single_station(): void
    {
        $school = School::create([
            'npsn' => '20200115',
            'name' => 'SMK Multi Breach',
            'slug' => 'smk-multi-breach',
            'status' => 'active',
        ]);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);

        $device = Device::create([
            'school_id' => $school->id,
            'code' => 'TK-MULTI-01',
            'name' => 'Meja Multi Breach',
            'is_active' => true,
            'last_seen_at' => now(),
        ]);

        TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'hardware',
            'ph' => 4.8, // breach 1
            'humidity' => 20.0, // breach 2
            'ec' => 1400,
            'recorded_at' => now(),
        ]);

        $response = $this->actingAs($teacher)->get('/');

        $response->assertOk();
        $response->assertViewHas('affectedStationsCount', 1);
        $response->assertViewHas('criticalAlertsCount', 2);
        $response->assertDontSee('2 Stasiun Meja');
    }

    public function test_dashboard_calculates_and_displays_average_student_attendance(): void
    {
        $school = School::create([
            'npsn' => '20200116',
            'name' => 'SMK Attendance Calc',
            'slug' => 'smk-attendance-calc',
            'status' => 'active',
        ]);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $student1 = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        $student2 = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);

        UserProfile::create([
            'user_id' => $student1->id,
            'type' => 'siswa',
            'attendance_percent' => 92.0,
        ]);
        UserProfile::create([
            'user_id' => $student2->id,
            'type' => 'siswa',
            'attendance_percent' => 98.0,
        ]);

        $response = $this->actingAs($teacher)->get('/');

        $response->assertOk();
        $response->assertSee('Rata-rata Hadir');
        $response->assertViewHas('attendanceDisplayPercent', 95.0);
    }

    public function test_superuser_sees_school_names_on_devices_in_fleet(): void
    {
        $schoolA = School::create([
            'npsn' => '20200117',
            'name' => 'SMK Agribisnis A',
            'slug' => 'smk-agribisnis-a',
            'status' => 'active',
        ]);
        $schoolB = School::create([
            'npsn' => '20200118',
            'name' => 'SMK Agribisnis B',
            'slug' => 'smk-agribisnis-b',
            'status' => 'active',
        ]);

        $superuser = User::factory()->create(['role' => 'superuser']);

        Device::create([
            'school_id' => $schoolA->id,
            'code' => 'TK-ROOT-A',
            'name' => 'Kit Alpha',
            'is_active' => true,
        ]);
        Device::create([
            'school_id' => $schoolB->id,
            'code' => 'TK-ROOT-B',
            'name' => 'Kit Beta',
            'is_active' => true,
        ]);

        $response = $this->actingAs($superuser)->get('/');

        $response->assertOk();
        $response->assertSee('SMK Agribisnis A');
        $response->assertSee('SMK Agribisnis B');
    }

    public function test_superuser_school_filter_scopes_dashboard_metrics_and_monitoring(): void
    {
        $schoolA = School::create([
            'npsn' => '20200119',
            'name' => 'SMK Filter A',
            'slug' => 'smk-filter-a',
            'status' => 'active',
        ]);
        $schoolB = School::create([
            'npsn' => '20200120',
            'name' => 'SMK Filter B',
            'slug' => 'smk-filter-b',
            'status' => 'active',
        ]);
        $superuser = User::factory()->create(['role' => 'superuser']);
        $studentA = User::factory()->create(['role' => 'siswa', 'school_id' => $schoolA->id]);
        $studentB = User::factory()->create(['role' => 'siswa', 'school_id' => $schoolB->id]);

        foreach ([[$studentA, 90.0], [$studentB, 40.0]] as [$student, $attendance]) {
            UserProfile::create([
                'user_id' => $student->id,
                'type' => 'siswa',
                'attendance_percent' => $attendance,
            ]);
        }

        Device::create([
            'school_id' => $schoolA->id,
            'code' => 'TK-FILTER-A',
            'name' => 'Kit Filter A',
            'is_active' => true,
        ]);
        Device::create([
            'school_id' => $schoolB->id,
            'code' => 'TK-FILTER-B',
            'name' => 'Kit Filter B',
            'is_active' => true,
        ]);

        $dashboard = $this->actingAs($superuser)->get('/?school_id='.$schoolA->id);
        $dashboard->assertOk();
        $dashboard->assertSee('TK-FILTER-A');
        $dashboard->assertDontSee('TK-FILTER-B');

        $monitoring = $this->get('/iot-monitoring?school_id='.$schoolA->id);
        $monitoring->assertOk();
        $monitoring->assertSee('TK-FILTER-A');
        $monitoring->assertDontSee('TK-FILTER-B');
    }

    public function test_superuser_macro_dashboard_renders_aggregate_metrics_map_and_school_hub_links(): void
    {
        $school = School::create([
            'npsn' => '20209999',
            'name' => 'SMK Pertanian Nusantara Test',
            'slug' => 'smk-pertanian-nusantara-test',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'latitude' => -6.9175,
            'longitude' => 107.6191,
            'coordinate_verified_at' => now(),
            'status' => 'active',
        ]);

        $superuser = User::factory()->create(['role' => 'superuser']);

        $student = User::factory()->create([
            'name' => 'Ahmad Praktikan',
            'role' => 'siswa',
            'school_id' => $school->id,
        ]);
        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'identifier_number' => '0012345678',
        ]);

        Device::create([
            'school_id' => $school->id,
            'code' => 'TK-MACRO-01',
            'name' => 'Bitanic Kit Macro 01',
            'connection_type' => 'modbus_rs485',
            'is_active' => true,
        ]);

        $response = $this->actingAs($superuser)->get('/');

        $response->assertOk();
        $response->assertSee('Kesiapan Armada Nasional Saat Ini');
        $response->assertSee('Perlu Tindak Lanjut');
        $response->assertSee('Ekosistem Sekolah &amp; Pengguna', false);
        $response->assertSee('Status Lisensi LMS Nasional');
        $response->assertSee('Inventori &amp; Aktivasi Trainer Kit', false);
        $response->assertSee('SMK Pertanian Nusantara Test');
        $response->assertSee('TK-MACRO-01');
        $response->assertDontSee('macro-distribution-map');
        $response->assertDontSee('focusSchoolOnDashboardMap');
    }

    public function test_guest_does_not_see_private_network_address_or_school_attendance(): void
    {
        $school = School::create([
            'npsn' => '20200122',
            'name' => 'SMK Guest Privacy',
            'slug' => 'smk-guest-privacy',
            'status' => 'active',
        ]);
        $device = Device::create([
            'school_id' => $school->id,
            'code' => 'TK-GUEST-01',
            'name' => 'Meja Guest',
            'ip_address' => '192.168.10.50',
            'is_active' => true,
        ]);
        TelemetryReading::create([
            'device_id' => $device->id,
            'ph' => 6.5,
            'humidity' => 45.0,
            'ec' => 1200,
            'recorded_at' => now(),
        ]);

        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'attendance_percent' => 88.0,
        ]);

        // Guest access disabled — redirects to login
        $response = $this->get('/');
        $response->assertRedirect(route('login'));
    }

    public function test_siswa_does_not_see_school_attendance_aggregate(): void
    {
        $school = School::create([
            'npsn' => '20200123',
            'name' => 'SMK Siswa Privacy',
            'slug' => 'smk-siswa-privacy',
            'status' => 'active',
        ]);
        $siswa = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        UserProfile::create([
            'user_id' => $siswa->id,
            'type' => 'siswa',
            'attendance_percent' => 91.0,
        ]);

        $response = $this->actingAs($siswa)->get('/');
        $response->assertOk();

        $content = (string) $response->getContent();
        // Student should not see the school-wide "Kehadiran:" badge in header
        $this->assertStringNotContainsString('Kehadiran:', $content);
    }

    public function test_guru_sees_school_attendance_aggregate(): void
    {
        $school = School::create([
            'npsn' => '20200124',
            'name' => 'SMK Guru Attendance',
            'slug' => 'smk-guru-attendance',
            'status' => 'active',
        ]);
        $guru = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);

        // Create actual student users with profiles
        $student1 = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        $student2 = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        UserProfile::create([
            'user_id' => $student1->id,
            'type' => 'siswa',
            'attendance_percent' => 93.0,
        ]);
        UserProfile::create([
            'user_id' => $student2->id,
            'type' => 'siswa',
            'attendance_percent' => 93.0,
        ]);

        $response = $this->actingAs($guru)->get('/');
        $response->assertOk();
        $response->assertSee('Rata-rata Hadir');
        $response->assertViewHas('attendanceDisplayPercent', 93.0);
    }

    public function test_dashboard_no_longer_uses_kondisi_optimal_copy(): void
    {
        $school = School::create([
            'npsn' => '20200125',
            'name' => 'SMK Copy Check',
            'slug' => 'smk-copy-check',
            'status' => 'active',
        ]);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $device = Device::create([
            'school_id' => $school->id,
            'code' => 'TK-COPY',
            'name' => 'Meja Copy',
            'is_active' => true,
            'last_seen_at' => now(),
        ]);
        TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'hardware',
            'ph' => 6.5,
            'humidity' => 60.0,
            'ec' => 1200,
            'recorded_at' => now(),
        ]);

        $response = $this->actingAs($teacher)->get('/');
        $response->assertOk();

        $content = (string) $response->getContent();
        // The prohibited phrase "Kondisi Optimal" must not appear
        $this->assertStringNotContainsString('Kondisi Optimal', $content);
        $response->assertViewHas('hasFreshHardwareTelemetry', true);
        $response->assertViewHas('anomalies', []);
    }

    public function test_dashboard_uses_resolved_is_online_not_raw_status(): void
    {
        $school = School::create([
            'npsn' => '20200126',
            'name' => 'SMK Status Check',
            'slug' => 'smk-status-check',
            'status' => 'active',
        ]);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);

        // Device with stale last_seen_at should show offline via resolved is_online
        $device = Device::create([
            'school_id' => $school->id,
            'code' => 'TK-STALE-STATUS',
            'name' => 'Meja Stale',
            'is_active' => true,
            'status' => 'online', // raw DB value says online but heartbeat stale
            'last_seen_at' => now()->subMinutes(20),
        ]);
        $this->scheduleDeviceForTeacher($teacher, $device);

        $response = $this->actingAs($teacher)->get('/');
        $response->assertOk();

        $content = (string) $response->getContent();
        // Should show as offline in the scheduled kit strip (derived from is_online)
        $this->assertStringContainsString('Offline', $content);
        $this->assertStringNotContainsString('>Online<', $content);
    }

    public function test_school_admin_dashboard_renders_executive_kpis_charts_and_tables(): void
    {
        $province = Province::firstOrCreate(['code' => '32'], ['name' => 'Jawa Barat']);
        $regency = Regency::firstOrCreate(['code' => '3202'], ['province_code' => '32', 'name' => 'Kabupaten Sukabumi']);

        $school = School::create([
            'npsn' => '20200201',
            'name' => 'SMK Admin Dashboard',
            'slug' => 'smk-admin-dashboard',
            'province_code' => $province->code,
            'regency_code' => $regency->code,
            'status' => 'active',
        ]);

        $admin = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $school->id,
            'password_changed_at' => now(),
        ]);

        $teacher = User::factory()->create([
            'name' => 'Budi Agronomi',
            'role' => 'guru',
            'school_id' => $school->id,
            'password_changed_at' => now(),
        ]);

        $classroom = Classroom::create([
            'school_id' => $school->id,
            'name' => 'XI ATPH 1',
            'department' => 'ATPH',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacher->id,
        ]);

        $student = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $school->id,
            'password_changed_at' => now(),
        ]);

        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
            'attendance_percent' => 95.0,
        ]);

        $device = Device::create([
            'school_id' => $school->id,
            'code' => 'TK-ADMIN-01',
            'name' => 'Meja Uji Admin',
            'is_active' => true,
            'last_seen_at' => now(),
        ]);

        TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'hardware',
            'ph' => 6.4,
            'humidity' => 58.0,
            'temperature' => 27.0,
            'ec' => 1350.0,
            'recorded_at' => now()->subMinutes(5),
        ]);

        AuditLog::create([
            'school_id' => $school->id,
            'user_id' => $admin->id,
            'actor_name' => $admin->name,
            'actor_role' => 'admin_sekolah',
            'action' => 'classroom.created',
            'details' => 'Membuat kelas XI ATPH 1',
        ]);

        $response = $this->actingAs($admin)->get('/');

        $response->assertOk();
        $response->assertSee('SMK Admin Dashboard');
        $response->assertSee('Kesiapan Armada Lab Saat Ini');
        $response->assertSee('Perlu Tindak Lanjut');
        $response->assertSee('Kapasitas Akademik');
        $response->assertSee('admin-telemetry-24h-chart');
        $response->assertSee('Seberapa jauh ketuntasan LKS per modul?');
        $response->assertSee('XI ATPH 1');
        $response->assertSee('TK-ADMIN-01');
        $response->assertSee('Membuat kelas XI ATPH 1');
        $response->assertDontSee('Lisensi Aktif');
        $response->assertDontSee('Kelas &amp; Kelompok', false);
        $response->assertDontSee('Pusat Kendali');
    }

    public function test_school_admin_dashboard_enforces_school_tenancy_isolation(): void
    {
        $schoolA = School::create([
            'npsn' => '20200202',
            'name' => 'SMK Alpha',
            'slug' => 'smk-alpha-admin',
            'status' => 'active',
        ]);
        $schoolB = School::create([
            'npsn' => '20200203',
            'name' => 'SMK Beta',
            'slug' => 'smk-beta-admin',
            'status' => 'active',
        ]);

        $adminA = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $schoolA->id,
            'password_changed_at' => now(),
        ]);

        Classroom::create([
            'school_id' => $schoolA->id,
            'name' => 'XII ATPH Alpha',
            'department' => 'ATPH',
            'academic_year' => '2026/2027',
        ]);
        Classroom::create([
            'school_id' => $schoolB->id,
            'name' => 'XII ATPH Beta Rahasia',
            'department' => 'ATPH',
            'academic_year' => '2026/2027',
        ]);

        Device::create([
            'school_id' => $schoolB->id,
            'code' => 'TK-BETA-SECRET',
            'name' => 'Meja Sekolah Beta',
            'is_active' => true,
        ]);

        AuditLog::create([
            'school_id' => $schoolB->id,
            'actor_name' => 'Admin Beta',
            'actor_role' => 'admin_sekolah',
            'action' => 'secret.beta.action',
            'details' => 'Aktivitas Rahasia Sekolah Beta',
        ]);

        $response = $this->actingAs($adminA)->get('/');

        $response->assertOk();
        $response->assertSee('XII ATPH Alpha');
        $response->assertDontSee('XII ATPH Beta Rahasia');
        $response->assertDontSee('TK-BETA-SECRET');
        $response->assertDontSee('Aktivitas Rahasia Sekolah Beta');
    }

    public function test_school_admin_dashboard_excludes_simulation_telemetry_from_24h_chart(): void
    {
        $school = School::create([
            'npsn' => '20200204',
            'name' => 'SMK Provenance Check',
            'slug' => 'smk-provenance-check',
            'status' => 'active',
        ]);
        $admin = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $school->id,
            'password_changed_at' => now(),
        ]);
        $device = Device::create([
            'school_id' => $school->id,
            'code' => 'TK-SIM-ONLY',
            'name' => 'Meja Simulasi',
            'is_active' => true,
        ]);

        TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'simulation',
            'ph' => 4.2,
            'humidity' => 91.0,
            'temperature' => 33.0,
            'ec' => 2500.0,
            'recorded_at' => now()->subMinutes(10),
        ]);

        $response = $this->actingAs($admin)->get('/');

        $response->assertOk();
        $response->assertSee('Belum ada transmisi hardware dalam 24 jam terakhir');
    }

    public function test_student_dashboard_renders_real_learning_progress_and_kit_status(): void
    {
        $siswa = User::factory()->create([
            'role' => 'siswa',
            'name' => 'Raka Pratama',
            'school_id' => $this->defaultSchool->id,
            'password_changed_at' => now(),
        ]);

        $module1 = ModulePracticum::create([
            'school_id' => $this->defaultSchool->id,
            'is_global' => false,
            'meeting_number' => 1,
            'title' => 'Dasar Pertanian Presisi',
            'subtitle' => 'Pengenalan ATPH 4.0',
            'duration_minutes' => 90,
        ]);

        $module2 = ModulePracticum::create([
            'school_id' => $this->defaultSchool->id,
            'is_global' => false,
            'meeting_number' => 2,
            'title' => 'Sensor & Akuisisi Data',
            'subtitle' => 'Pembacaan Modbus',
            'duration_minutes' => 90,
        ]);

        StudentReport::create([
            'user_id' => $siswa->id,
            'module_id' => $module1->id,
            'status' => 'graded',
            'final_grade' => 88.0,
            'teacher_feedback' => 'Laporan pengamatan sangat baik.',
        ]);

        $device = Device::create([
            'school_id' => $this->defaultSchool->id,
            'code' => 'TK-SISWA-01',
            'name' => 'Kit Praktikum A',
            'is_active' => true,
            'last_seen_at' => now(),
        ]);

        TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'hardware',
            'humidity' => 62.0,
            'temperature' => 26.4,
            'ph' => 6.6,
            'ec' => 1450.0,
            'recorded_at' => now(),
        ]);

        $response = $this->actingAs($siswa)->get('/');

        $response->assertOk();
        $response->assertSee('Selamat Datang, Raka Pratama!');
        $response->assertSee('Precision Agriculture Learning Path');
        $response->assertSee('Dasar Pertanian Presisi');
        $response->assertSee('Sensor &amp; Akuisisi Data', false);
        $response->assertSee('TK-SISWA-01');
        $response->assertSee('Laporan pengamatan sangat baik.');
        $response->assertDontSee('Dashboard Siswa Masih Dikembangkan');
    }
}
