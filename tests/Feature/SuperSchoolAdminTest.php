<?php

namespace Tests\Feature;

use App\Actions\User\BulkImportUsersAction;
use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Device;
use App\Models\ModulePracticum;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\SensorCalibrationProfile;
use App\Models\StudentGroup;
use App\Models\StudentReport;
use App\Models\User;
use App\Services\System\PlatformSimulationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SuperSchoolAdminTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveSchool(string $name, string $npsn): School
    {
        $school = School::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.$npsn,
            'npsn' => $npsn,
            'status' => 'active',
        ]);

        SchoolLicense::create([
            'school_id' => $school->id,
            'license_number' => 'LIC-'.$npsn,
            'status' => SchoolLicense::STATUS_ACTIVE,
            'entitlement_type' => SchoolLicense::ENTITLEMENT_STANDARD,
            'start_date' => now()->subDay(),
            'expiration_date' => now()->addYear(),
        ]);

        return $school;
    }

    public function test_super_admin_sekolah_can_be_created_without_school_id(): void
    {
        $user = User::create([
            'name' => 'Operator Yayasan',
            'email' => 'operator@bitanic.test',
            'password' => bcrypt('password123'),
            'role' => User::ROLE_SUPER_ADMIN_SEKOLAH,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->assertNull($user->school_id);
        $this->assertTrue($user->isSuperSchoolAdmin());
        $this->assertTrue($user->isAdmin());
        $this->assertTrue($user->isSchoolAdmin());
        $this->assertFalse($user->isSuperuser());
    }

    public function test_super_admin_sekolah_can_access_school_admin_routes_but_is_blocked_from_superuser_routes(): void
    {
        $school = $this->createActiveSchool('SMK Pertanian A', '10000001');

        $user = User::create([
            'school_id' => $school->id,
            'name' => 'Super Admin Sekolah',
            'email' => 'superadmin.sekolah@bitanic.test',
            'password' => bcrypt('password123'),
            'role' => User::ROLE_SUPER_ADMIN_SEKOLAH,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->actingAs($user);

        $this->get('/')->assertOk();
        $this->get('/classes')->assertOk();
        $this->get('/schedules')->assertOk();
        $this->get('/users-data')->assertOk();
        $this->get('/settings')->assertOk();
        $this->get('/reports')->assertOk();
        $this->get('/iot-monitoring')->assertOk();

        // Blocked from platform superuser-only routes
        $this->get('/master/schools')->assertForbidden();
        $this->get('/master/licenses')->assertForbidden();
        $this->get('/serial-debugger')->assertForbidden();
    }

    public function test_super_admin_sekolah_can_switch_between_active_schools_without_relogin(): void
    {
        $schoolA = $this->createActiveSchool('SMK Negeri 1 Alpha', '20000001');
        $schoolB = $this->createActiveSchool('SMK Negeri 2 Beta', '20000002');
        $inactiveSchool = School::create([
            'name' => 'SMK Nonaktif',
            'slug' => 'smk-nonaktif',
            'npsn' => '20000003',
            'status' => 'inactive',
        ]);

        $deptA = Department::create([
            'school_id' => $schoolA->id,
            'code' => 'ATPH-A',
            'name' => 'ATPH Alpha',
            'is_active' => true,
        ]);
        $deptB = Department::create([
            'school_id' => $schoolB->id,
            'code' => 'ATPH-B',
            'name' => 'ATPH Beta',
            'is_active' => true,
        ]);

        Classroom::create([
            'school_id' => $schoolA->id,
            'department_id' => $deptA->id,
            'name' => 'XI ATPH Alpha',
            'grade_level' => 'XI',
            'department' => 'ATPH',
            'academic_year' => '2026/2027',
        ]);
        Classroom::create([
            'school_id' => $schoolB->id,
            'department_id' => $deptB->id,
            'name' => 'XI ATPH Beta',
            'grade_level' => 'XI',
            'department' => 'ATPH',
            'academic_year' => '2026/2027',
        ]);

        $user = User::create([
            'school_id' => $schoolA->id,
            'name' => 'Super Admin Sekolah',
            'email' => 'switcher@bitanic.test',
            'password' => bcrypt('password123'),
            'role' => User::ROLE_SUPER_ADMIN_SEKOLAH,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->actingAs($user);

        // Initially scoped to School A
        $this->get('/classes')
            ->assertOk()
            ->assertSee('ATPH Alpha')
            ->assertDontSee('ATPH Beta');

        $this->get('/classes?department_id='.$deptA->id)
            ->assertOk()
            ->assertSee('XI ATPH Alpha')
            ->assertDontSee('XI ATPH Beta');

        // Switch to School B
        $this->post('/school-context/switch', ['school_id' => $schoolB->id])
            ->assertRedirect();

        $this->assertSame($schoolB->id, $user->effectiveSchoolId());

        $this->get('/classes')
            ->assertOk()
            ->assertSee('ATPH Beta')
            ->assertDontSee('ATPH Alpha');

        $this->get('/classes?department_id='.$deptB->id)
            ->assertOk()
            ->assertSee('XI ATPH Beta')
            ->assertDontSee('XI ATPH Alpha');

        // Cannot switch to inactive school
        $this->post('/school-context/switch', ['school_id' => $inactiveSchool->id])
            ->assertSessionHasErrors('school_id');
    }

    public function test_other_roles_cannot_switch_school_context(): void
    {
        $schoolA = $this->createActiveSchool('SMK Negeri 1', '30000001');
        $schoolB = $this->createActiveSchool('SMK Negeri 2', '30000002');

        foreach ([User::ROLE_ADMIN_SEKOLAH, User::ROLE_GURU, User::ROLE_SISWA] as $role) {
            $user = User::create([
                'school_id' => $schoolA->id,
                'name' => "User {$role}",
                'email' => "{$role}@bitanic.test",
                'password' => bcrypt('password123'),
                'role' => $role,
                'is_active' => true,
                'must_change_password' => false,
            ]);

            $this->actingAs($user)
                ->post('/school-context/switch', ['school_id' => $schoolB->id])
                ->assertForbidden();
        }
    }

    public function test_super_admin_sekolah_can_create_batch_and_update_schedules_in_active_school_without_false_tenancy_error(): void
    {
        $schoolA = $this->createActiveSchool('SMK Alpha Jadwal', '40000001');
        $schoolB = $this->createActiveSchool('SMK Beta Jadwal', '40000002');

        $classA = Classroom::create([
            'school_id' => $schoolA->id,
            'name' => 'XI ATPH Alpha',
            'academic_year' => '2026/2027',
        ]);
        $classB = Classroom::create([
            'school_id' => $schoolB->id,
            'name' => 'XI ATPH Beta',
            'academic_year' => '2026/2027',
        ]);

        $groupB = StudentGroup::create([
            'school_id' => $schoolB->id,
            'classroom_id' => $classB->id,
            'name' => 'Kelompok Beta 1',
        ]);
        $groupB2 = StudentGroup::create([
            'school_id' => $schoolB->id,
            'classroom_id' => $classB->id,
            'name' => 'Kelompok Beta 2',
        ]);

        $deviceB1 = Device::create([
            'school_id' => $schoolB->id,
            'code' => 'TK-BETA-01',
            'name' => 'Kit Beta 01',
            'is_active' => true,
        ]);
        $deviceB2 = Device::create([
            'school_id' => $schoolB->id,
            'code' => 'TK-BETA-02',
            'name' => 'Kit Beta 02',
            'is_active' => true,
        ]);

        $operator = User::create([
            'school_id' => null,
            'name' => 'Operator Multi Sekolah',
            'email' => 'operator.schedule@bitanic.test',
            'password' => bcrypt('password123'),
            'role' => User::ROLE_SUPER_ADMIN_SEKOLAH,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->actingAs($operator);
        $this->post('/school-context/switch', ['school_id' => $schoolB->id])->assertRedirect();

        // 1. Single schedule create in active School B succeeds
        $this->post('/schedules', [
            'title' => 'Praktikum Nutrisi Hidroponik',
            'classroom_id' => $classB->id,
            'student_group_id' => $groupB->id,
            'device_id' => $deviceB1->id,
            'activity_date' => '2026-12-15',
            'start_time' => '08:00',
            'end_time' => '10:00',
        ])->assertRedirect('/schedules')->assertSessionHasNoErrors();

        $schedule = ActivitySchedule::where('title', 'Praktikum Nutrisi Hidroponik')->firstOrFail();
        $this->assertSame($schoolB->id, (int) $schedule->school_id);
        $this->assertDatabaseHas('schedule_participants', [
            'activity_schedule_id' => $schedule->id,
            'user_id' => $operator->id,
            'role' => 'guru',
        ]);

        // 2. Update schedule in active School B succeeds
        $this->put("/schedules/{$schedule->id}", [
            'title' => 'Praktikum Nutrisi Hidroponik Revisi',
            'classroom_id' => $classB->id,
            'student_group_id' => $groupB->id,
            'device_id' => $deviceB1->id,
            'activity_date' => '2026-12-15',
            'start_time' => '08:30',
            'end_time' => '10:30',
        ])->assertRedirect('/schedules')->assertSessionHasNoErrors();

        $this->assertDatabaseHas('activity_schedules', [
            'id' => $schedule->id,
            'title' => 'Praktikum Nutrisi Hidroponik Revisi',
        ]);

        // 3. Batch parallel schedule create in active School B succeeds
        $this->post('/schedules', [
            'title' => 'Praktikum Paralel Beta',
            'classroom_id' => $classB->id,
            'activity_date' => '2026-12-16',
            'start_time' => '09:00',
            'end_time' => '11:00',
            'allocations' => [
                ['device_id' => $deviceB1->id, 'student_group_id' => $groupB->id],
                ['device_id' => $deviceB2->id, 'student_group_id' => $groupB2->id],
            ],
        ])->assertRedirect('/schedules')->assertSessionHasNoErrors();

        $this->assertSame(2, ActivitySchedule::where('title', 'Praktikum Paralel Beta')->where('school_id', $schoolB->id)->count());

        // 4. Cross-school classroom from School A must still be rejected
        $this->post('/schedules', [
            'title' => 'Percobaan Lintas Sekolah',
            'classroom_id' => $classA->id,
            'activity_date' => '2026-12-17',
            'start_time' => '08:00',
            'end_time' => '10:00',
        ])->assertSessionHasErrors('classroom_id');
    }

    public function test_super_admin_sekolah_can_grade_request_revision_manage_modules_calibrate_import_and_view_telemetry_in_active_school(): void
    {
        $schoolA = $this->createActiveSchool('SMK Alpha Ops', '50000001');
        $schoolB = $this->createActiveSchool('SMK Beta Ops', '50000002');

        $operator = User::create([
            'school_id' => $schoolA->id,
            'name' => 'Operator Yayasan Ops',
            'email' => 'operator.ops@bitanic.test',
            'password' => bcrypt('password123'),
            'role' => User::ROLE_SUPER_ADMIN_SEKOLAH,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $studentA = User::create([
            'school_id' => $schoolA->id,
            'name' => 'Siswa Alpha',
            'email' => 'siswa.alpha@bitanic.test',
            'password' => bcrypt('password123'),
            'role' => User::ROLE_SISWA,
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $studentB = User::create([
            'school_id' => $schoolB->id,
            'name' => 'Siswa Beta',
            'email' => 'siswa.beta@bitanic.test',
            'password' => bcrypt('password123'),
            'role' => User::ROLE_SISWA,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $globalModule = ModulePracticum::create([
            'school_id' => null,
            'is_global' => true,
            'meeting_number' => 1,
            'title' => 'Modul Nasional 1',
            'duration_minutes' => 120,
            'badge' => 'Hardware & K3',
            'rubric' => [
                ['id' => 'r1', 'name' => 'K3', 'weight' => 40, 'is_k3_gate' => true],
                ['id' => 'r2', 'name' => 'Analisis', 'weight' => 60, 'is_k3_gate' => false],
            ],
        ]);

        $reportA = StudentReport::create([
            'user_id' => $studentA->id,
            'module_id' => $globalModule->id,
            'status' => 'submitted',
        ]);
        $reportB = StudentReport::create([
            'user_id' => $studentB->id,
            'module_id' => $globalModule->id,
            'status' => 'submitted',
        ]);

        $deviceA = Device::create([
            'school_id' => $schoolA->id,
            'code' => 'TK-OPS-A1',
            'name' => 'Kit Ops A1',
            'is_active' => true,
        ]);
        $deviceB = Device::create([
            'school_id' => $schoolB->id,
            'code' => 'TK-OPS-B1',
            'name' => 'Kit Ops B1',
            'is_active' => true,
        ]);

        $this->actingAs($operator);
        $this->post('/school-context/switch', ['school_id' => $schoolB->id])->assertRedirect();

        // 1. Grade & request revision on School B report succeeds, School A report forbidden
        $this->post("/reports/{$reportB->id}/grade", [
            'rubric_scores' => ['r1' => 4, 'r2' => 3],
            'teacher_feedback' => 'Bagus sekali',
        ])->assertRedirect("/reports/{$reportB->id}");

        $this->assertDatabaseHas('student_reports', [
            'id' => $reportB->id,
            'status' => 'graded',
            'graded_by' => $operator->id,
        ]);

        $this->post("/reports/{$reportB->id}/request-revision", [
            'instructions' => 'Lengkapi tabel pengamatan',
        ])->assertRedirect("/reports/{$reportB->id}");

        $this->assertDatabaseHas('student_reports', [
            'id' => $reportB->id,
            'status' => 'revision',
        ]);

        $this->post("/reports/{$reportA->id}/grade", [
            'rubric_scores' => ['r1' => 4, 'r2' => 3],
        ])->assertForbidden();

        // 2. Create & clone custom module into active School B
        $this->post('/modules', [
            'title' => 'Modul Kustom Beta',
            'duration_minutes' => 90,
            'badge' => 'IoT & Modbus',
        ])->assertRedirect();

        $this->assertDatabaseHas('module_practicums', [
            'title' => 'Modul Kustom Beta',
            'school_id' => $schoolB->id,
            'is_global' => false,
        ]);

        $this->post("/modules/{$globalModule->id}/clone")->assertRedirect();
        $this->assertDatabaseHas('module_practicums', [
            'title' => 'Modul Nasional 1 (Kustom)',
            'school_id' => $schoolB->id,
            'is_global' => false,
        ]);

        // 3. Sensor calibration on active School B device succeeds, School A forbidden
        $this->post("/trainer-kits/{$deviceB->id}/calibration", [
            'phOffset' => 0.2,
            'moistureOffset' => 1.5,
            'ecOffset' => 10,
            'reason' => 'Kalibrasi rutin lab Beta',
        ])->assertRedirect('/trainer-kits')->assertSessionHas('success');

        $this->assertSame(3, SensorCalibrationProfile::where('device_id', $deviceB->id)->count());

        $this->post("/trainer-kits/{$deviceA->id}/calibration", [
            'phOffset' => 0.2,
            'moistureOffset' => 1.5,
            'ecOffset' => 10,
        ])->assertForbidden();

        // 4. BulkImportUsersAction lands imported user into active School B (even though operator.school_id = School A)
        $importResult = app(BulkImportUsersAction::class)->execute([[
            'name' => 'Siswa Impor Beta',
            'email' => 'impor.beta@bitanic.test',
            'role' => 'siswa',
            'identifier_number' => '99887766',
        ]], null, $operator);

        $this->assertSame(1, $importResult['imported_count']);
        $this->assertDatabaseHas('users', [
            'email' => 'impor.beta@bitanic.test',
            'school_id' => $schoolB->id,
        ]);

        // 5. Telemetry history exposes raw inspection & simulation controls to super_admin_sekolah
        app(PlatformSimulationService::class)->enable($operator);
        $this->get('/telemetry/history')
            ->assertOk()
            ->assertViewHas('canInspectRaw', true)
            ->assertViewHas('canSimulate', true);
    }
}
