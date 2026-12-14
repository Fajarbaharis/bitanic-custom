<?php

namespace Tests\Feature;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\ModulePracticum;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class UserExperienceImprovementsTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'name' => 'SMK Negeri 1 Cibadak',
            'slug' => 'smkn-1-cibadak',
            'npsn' => '20202020',
            'status' => 'active',
        ]);

        SchoolSetting::create([
            'school_id' => $this->school->id,
            'school_name' => $this->school->name,
            'academic_year' => '2026/2027',
            'semester' => 'Ganjil',
            'course_name' => 'Agribisnis Tanaman Pangan dan Hortikultura',
            'lead_teacher' => 'Dra. Hj. Siti Aminah',
            'sensor_thresholds' => [
                'minPH' => 6.0,
                'maxPH' => 7.2,
                'minMoisture' => 45.0,
                'maxMoisture' => 65.0,
                'minEC' => 1000.0,
                'maxEC' => 2200.0,
                'minTemperature' => 22.0,
                'maxTemperature' => 29.0,
                'minNitrogen' => 40.0,
                'maxNitrogen' => 120.0,
                'minPhosphorus' => 25.0,
                'maxPhosphorus' => 60.0,
                'minPotassium' => 100.0,
                'maxPotassium' => 200.0,
            ],
        ]);
    }

    public function test_login_page_renders_lupa_password_button_and_instructions_modal(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('Lupa kata sandi?');
        $response->assertSee('Bantuan Lupa Kata Sandi');
        $response->assertSee('Siswa &amp; Guru Pembimbing', false);
        $response->assertSee('Administrator Sekolah');
        $response->assertSee('support@bitanic.id');
        $response->assertSee('Saya Mengerti');
    }

    public function test_superuser_school_detail_renders_modul_praktikum_tab(): void
    {
        $superuser = User::factory()->create([
            'role' => 'superuser',
        ]);

        // Create standard global module and custom module for this school
        ModulePracticum::create([
            'school_id' => null,
            'is_global' => true,
            'meeting_number' => 1,
            'title' => 'Pengenalan Sensor IoT Pertanian',
            'duration_minutes' => 90,
        ]);

        ModulePracticum::create([
            'school_id' => $this->school->id,
            'is_global' => false,
            'meeting_number' => 2,
            'title' => 'Kustom Irigasi Tetes Cibadak',
            'duration_minutes' => 120,
        ]);

        $response = $this->actingAs($superuser)->get(route('master.schools.show', $this->school));

        $response->assertOk();
        $response->assertSee('Modul Praktikum');
        $response->assertSee('Pengenalan Sensor IoT Pertanian');
        $response->assertSee('Kustom Irigasi Tetes Cibadak');
        $response->assertSee('Standar Nasional');
        $response->assertSee('Kustom:');
    }

    public function test_settings_page_uses_kelembapan_tanah_label(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->school->id,
        ]);

        $response = $this->actingAs($admin)->get('/settings');

        $response->assertOk();
        $response->assertSee('Kelembapan Tanah');
        $response->assertDontSee('Lengas Tanah');
    }

    public function test_monitoring_iot_uses_kelembapan_tanah_labels(): void
    {
        $siswa = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->school->id,
        ]);

        $device = Device::create([
            'school_id' => $this->school->id,
            'code' => 'BITANIC-TK-01',
            'name' => 'Meja Praktik 1',
            'is_online' => true,
            'is_active' => true,
        ]);

        $classroom = Classroom::create([
            'school_id' => $this->school->id,
            'name' => 'XI ATPH UX',
            'academic_year' => '2026/2027',
        ]);
        UserProfile::create([
            'user_id' => $siswa->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
        ]);
        $nowWib = Carbon::now('Asia/Jakarta');
        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $classroom->id,
            'device_id' => $device->id,
            'title' => 'Sesi UX Monitoring',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subHour()->isSameDay($nowWib) ? $nowWib->copy()->subHour()->format('H:i:s') : '00:00:00',
            'end_time' => $nowWib->copy()->addHours(2)->isSameDay($nowWib) ? $nowWib->copy()->addHours(2)->format('H:i:s') : '23:59:59',
        ]);

        $response = $this->actingAs($siswa)->get('/iot-monitoring');

        $response->assertOk();
        $response->assertSee('Kelembapan Tanah');
        $response->assertSee('Kelembapan Tanah (%)');
        $response->assertDontSee('Lengas (%)');
    }

    public function test_guru_sidebar_uses_master_data_and_debugger_serial(): void
    {
        $guru = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->school->id,
        ]);
        $superuser = User::factory()->create([
            'role' => 'superuser',
        ]);

        $guruResponse = $this->actingAs($guru)->get('/');
        $guruResponse->assertOk();
        $guruResponse->assertSee('Trainer Kit');
        $guruResponse->assertDontSee('Debugger Serial');
        $guruResponse->assertDontSee('Debugger RS485');

        $superuserResponse = $this->actingAs($superuser)->get('/');
        $superuserResponse->assertOk();
        $superuserResponse->assertSee('Debugger Serial');
        $superuserResponse->assertDontSee('Debugger RS485');
    }

    public function test_admin_sekolah_master_data_dropdown_renders_all_submenus(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->school->id,
        ]);

        $response = $this->actingAs($admin)->get('/master-data/guru');

        $response->assertOk();
        $response->assertSee('Data Guru &amp; Siswa', false);
        $response->assertSee('Kelas');
        $response->assertSee('Armada Trainer Kit');
    }

    public function test_superuser_settings_with_selected_school_uses_kelembapan_tanah_label(): void
    {
        $superuser = User::factory()->create([
            'role' => 'superuser',
        ]);

        $response = $this->actingAs($superuser)->get('/settings?school_id='.$this->school->id);

        $response->assertOk();
        $response->assertSee('Kelembapan Tanah');
        $response->assertDontSee('Lengas Tanah');
    }

    public function test_dashboard_overview_table_and_cards_use_kelembapan_and_serial_modbus(): void
    {
        $guru = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->school->id,
        ]);

        Device::create([
            'school_id' => $this->school->id,
            'code' => 'BITANIC-TK-01',
            'name' => 'Meja Praktik 1',
            'is_online' => true,
            'is_active' => true,
        ]);

        $response = $this->actingAs($guru)->get('/');

        $response->assertOk();
        $response->assertSee('Dashboard Guru Pembimbing');
        $response->assertDontSee('Lengas (%)');
        $response->assertDontSee('Debugger RS485');
    }

    public function test_guest_dashboard_redirects_to_login(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('login'));
    }

    public function test_telemetry_history_table_uses_kelembapan_tanah_label(): void
    {
        $guru = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->school->id,
        ]);

        $response = $this->actingAs($guru)->get('/telemetry/history');

        $response->assertOk();
        $response->assertSee('Kelembapan (%)');
        $response->assertDontSee('Lengas (%)');
    }
}
