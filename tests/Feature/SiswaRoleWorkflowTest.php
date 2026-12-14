<?php

namespace Tests\Feature;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Device;
use App\Models\ModulePracticum;
use App\Models\School;
use App\Models\StudentGroup;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SiswaRoleWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private Classroom $classA;

    private Classroom $classB;

    private StudentGroup $group1;

    private StudentGroup $group2;

    private User $siswaA;

    private Device $device1;

    private Device $device2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'name' => 'SMK Negeri 1 Pertanian',
            'slug' => 'smk-negeri-1-pertanian',
            'npsn' => '20209999',
            'city' => 'Bogor',
            'province' => 'Jawa Barat',
            'status' => 'active',
        ]);

        $dept = Department::create([
            'school_id' => $this->school->id,
            'code' => 'ATPH',
            'name' => 'Agribisnis Tanaman Pangan & Hortikultura',
        ]);

        $this->classA = Classroom::create([
            'school_id' => $this->school->id,
            'department_id' => $dept->id,
            'name' => 'X ATPH 1',
            'academic_year' => '2026/2027',
        ]);

        $this->classB = Classroom::create([
            'school_id' => $this->school->id,
            'department_id' => $dept->id,
            'name' => 'X ATPH 2',
            'academic_year' => '2026/2027',
        ]);

        $this->device1 = Device::create([
            'school_id' => $this->school->id,
            'code' => 'BITANIC-TK-01',
            'name' => 'Trainer Kit 01',
            'api_key' => 'test-key-siswa-01',
            'is_active' => true,
        ]);

        $this->device2 = Device::create([
            'school_id' => $this->school->id,
            'code' => 'BITANIC-TK-02',
            'name' => 'Trainer Kit 02',
            'api_key' => 'test-key-siswa-02',
            'is_active' => true,
        ]);

        $this->group1 = StudentGroup::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'name' => 'Kelompok 1',
            'device_id' => $this->device1->id,
        ]);

        $this->group2 = StudentGroup::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'name' => 'Kelompok 2',
            'device_id' => $this->device2->id,
        ]);

        $this->siswaA = User::factory()->create([
            'school_id' => $this->school->id,
            'role' => 'siswa',
            'name' => 'Budi Praktikan',
            'must_change_password' => false,
        ]);

        UserProfile::create([
            'user_id' => $this->siswaA->id,
            'type' => 'siswa',
            'classroom_id' => $this->classA->id,
            'student_group_id' => $this->group1->id,
            'identifier_number' => '1001',
        ]);
    }

    public function test_siswa_classes_redirects_directly_to_own_classroom_read_only_and_blocks_other_class(): void
    {
        $this->actingAs($this->siswaA)
            ->get(route('classes.index'))
            ->assertRedirect(route('classes.show', $this->classA->id));

        $this->actingAs($this->siswaA)
            ->get(route('classes.show', $this->classA->id))
            ->assertOk()
            ->assertSee('X ATPH 1')
            ->assertSee('Budi Praktikan')
            ->assertDontSee('<span>Tambah Kelompok Praktikum</span>', false)
            ->assertDontSee('Tambah Siswa ke Kelas Ini');

        $this->actingAs($this->siswaA)
            ->get(route('classes.show', $this->classB->id))
            ->assertForbidden();

        $this->actingAs($this->siswaA)
            ->post(route('classes.groups.store', $this->classA->id), ['name' => 'Kelompok Ilegal'])
            ->assertForbidden();
    }

    public function test_siswa_iot_monitoring_only_shows_active_scheduled_device_for_class_or_group(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta');

        // 1. Outside any active schedule -> blocked
        $this->actingAs($this->siswaA)
            ->get(route('iot-monitoring.index'))
            ->assertOk()
            ->assertSee('Belum Ada Jadwal Praktikum Aktif Saat Ini')
            ->assertDontSee('Kontrol Pompa');

        // 2. Active schedule for Group 2 only -> Group 1 student still cannot see device2
        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'student_group_id' => $this->group2->id,
            'device_id' => $this->device2->id,
            'title' => 'Praktikum Kelompok 2',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subMinutes(15)->format('H:i:s'),
            'end_time' => $nowWib->copy()->addMinutes(45)->isSameDay($nowWib) ? $nowWib->copy()->addMinutes(45)->format('H:i:s') : '23:59:59',
        ]);

        $this->actingAs($this->siswaA)
            ->get(route('iot-monitoring.index', ['device_id' => $this->device2->id]))
            ->assertOk()
            ->assertSee('Jadwal Praktikum Tidak Aktif');

        $this->actingAs($this->siswaA)
            ->getJson(route('iot.live', ['device_id' => $this->device2->id]))
            ->assertForbidden();

        // 3. Active schedule for Group 1 -> student can monitor device1 (read-only, no pump control)
        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'student_group_id' => $this->group1->id,
            'device_id' => $this->device1->id,
            'title' => 'Praktikum Kelompok 1',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subMinutes(15)->format('H:i:s'),
            'end_time' => $nowWib->copy()->addMinutes(45)->isSameDay($nowWib) ? $nowWib->copy()->addMinutes(45)->format('H:i:s') : '23:59:59',
        ]);

        $this->actingAs($this->siswaA)
            ->get(route('iot-monitoring.index'))
            ->assertOk()
            ->assertSee('BITANIC-TK-01')
            ->assertDontSee('Kontrol Pompa');
    }

    public function test_siswa_can_submit_report_anytime_if_module_was_scheduled_for_class_and_blocked_otherwise(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta');

        $module1 = ModulePracticum::create([
            'school_id' => $this->school->id,
            'is_global' => false,
            'meeting_number' => 1,
            'title' => 'Modul 1 Terjadwal',
            'badge' => 'Dasar',
        ]);

        $module2 = ModulePracticum::create([
            'school_id' => $this->school->id,
            'is_global' => false,
            'meeting_number' => 2,
            'title' => 'Modul 2 Belum Terjadwal',
            'badge' => 'Lanjutan',
        ]);

        // Past schedule for classA on module1 (already ended, whole class)
        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'device_id' => $this->device1->id,
            'module_practicum_id' => $module1->id,
            'title' => 'Sesi Modul 1 Lalu',
            'activity_date' => $nowWib->copy()->subDays(2)->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
        ]);

        // Module 1 is unlocked anytime
        $this->actingAs($this->siswaA)
            ->get(route('modules.show', $module1->id))
            ->assertOk()
            ->assertDontSee('Pengisian Laporan Belum Dibuka');

        $this->actingAs($this->siswaA)
            ->post(route('modules.submit-lks', $module1->id), [
                'lks_answers' => ['q1' => 'Hasil pengamatan pH 6.5'],
                'observation_notes' => 'Tanaman sehat',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('student_reports', [
            'user_id' => $this->siswaA->id,
            'module_id' => $module1->id,
            'status' => 'submitted',
        ]);

        // Module 2 has never been scheduled -> locked in UI & rejected by server
        $this->actingAs($this->siswaA)
            ->get(route('modules.show', $module2->id))
            ->assertOk()
            ->assertSee('Pengisian Laporan Belum Dibuka');

        $this->actingAs($this->siswaA)
            ->post(route('modules.submit-lks', $module2->id), [
                'lks_answers' => ['q1' => 'Percobaan ilegal'],
            ])
            ->assertSessionHasErrors('lks_answers');
    }
}
