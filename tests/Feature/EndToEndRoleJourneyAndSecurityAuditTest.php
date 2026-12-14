<?php

namespace Tests\Feature;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\DeviceApiKey;
use App\Models\ModulePracticum;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\StudentGroup;
use App\Models\StudentReport;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class EndToEndRoleJourneyAndSecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed basic Indonesian regions for school master tests
        DB::table('provinces')->insertOrIgnore([
            'code' => '32',
            'name' => 'JAWA BARAT',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('regencies')->insertOrIgnore([
            'code' => '3202',
            'province_code' => '32',
            'name' => 'KABUPATEN SUKABUMI',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * JOURNEY 1: Superuser Platform Lifecycle & Administrative Oversight
     */
    public function test_journey_superuser_platform_lifecycle_and_security_controls(): void
    {
        $superuser = User::factory()->superuser()->create([
            'email' => 'superuser.audit@bitanic.id',
            'name' => 'Super Administrator Audit',
        ]);

        $this->actingAs($superuser);

        // 1. Superuser accesses master schools list
        $schoolListResponse = $this->get(route('master.schools.index'));
        $schoolListResponse->assertStatus(200);

        // 2. Superuser creates a new school
        $createSchoolResponse = $this->post(route('master.schools.store'), [
            'name' => 'SMK Negeri 1 Agritech Test',
            'npsn' => '20199999',
            'status' => 'active',
            'province_code' => '32',
            'regency_code' => '3202',
            'address' => 'Jl. Agritech Presisi No. 99',
            'phone' => '081234567899',
        ]);
        $createSchoolResponse->assertRedirect();

        $school = School::where('npsn', '20199999')->firstOrFail();
        $this->assertEquals('active', $school->status);

        // 3. Superuser provisions an Admin Sekolah account from School Workspace Hub
        $provisionAdminResponse = $this->post(route('master.schools.admins.store', $school->id), [
            'name' => 'Admin Sekolah E2E',
            'email' => 'admin.sekolah@smkn1agritech.sch.id',
            'password' => 'SecurePass123!@#',
        ]);
        $provisionAdminResponse->assertRedirect();
        $this->assertDatabaseHas('users', [
            'email' => 'admin.sekolah@smkn1agritech.sch.id',
            'role' => 'admin_sekolah',
            'school_id' => $school->id,
            'must_change_password' => true,
        ]);

        // 4. Superuser provisions an active school license
        $license = SchoolLicense::firstOrCreate(
            ['school_id' => $school->id],
            [
                'license_number' => 'BITANIC-LIC-TEST-2026',
                'status' => 'active',
                'entitlement_type' => 'enterprise',
                'start_date' => now()->toDateString(),
                'expiration_date' => now()->addYear()->toDateString(),
            ]
        );
        $license->update([
            'status' => 'active',
            'entitlement_type' => 'enterprise',
            'start_date' => now()->toDateString(),
            'expiration_date' => now()->addYear()->toDateString(),
        ]);
        $this->assertDatabaseHas('school_licenses', ['id' => $license->id, 'status' => 'active']);

        // 5. Superuser manages device fleet
        $device = Device::create([
            'school_id' => $school->id,
            'code' => 'BITANIC-TK-01',
            'name' => 'Meja IoT Praktikum 01',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('devices', ['id' => $device->id, 'code' => 'BITANIC-TK-01']);
    }

    /**
     * JOURNEY 2: Admin Sekolah Lifecycle, Password Reset Gate, & Group Management
     */
    public function test_journey_school_admin_lifecycle_and_group_management(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        SchoolLicense::create([
            'school_id' => $school->id,
            'license_number' => 'LIC-SCH-ADMIN-01',
            'status' => 'active',
            'entitlement_type' => 'standard',
            'start_date' => now()->toDateString(),
            'expiration_date' => now()->addMonths(6)->toDateString(),
        ]);

        $admin = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $school->id,
            'password' => Hash::make('InitialPassword123!'),
            'must_change_password' => true,
        ]);

        // 1. Password change gate intercepts admin on protected routes
        $gateResponse = $this->actingAs($admin)->get(route('classes.index'));
        $gateResponse->assertRedirect(route('password.first_change'));

        // 2. Admin changes password to satisfy gate
        $changePasswordResponse = $this->actingAs($admin)->post(route('password.first_change.update'), [
            'password' => 'NewStrongPassword2026@#',
            'password_confirmation' => 'NewStrongPassword2026@#',
        ]);
        $changePasswordResponse->assertRedirect(route('dashboard'));
        $admin->refresh();
        $this->assertFalse($admin->must_change_password);

        // 3. Admin can now access classes and academic settings
        $classesIndexResponse = $this->actingAs($admin)->get(route('classes.index'));
        $classesIndexResponse->assertStatus(200);

        // 4. Admin updates school academic settings
        $academicSettingsResponse = $this->actingAs($admin)->post(route('classes.academic-year.update'), [
            'academic_year' => '2026/2027',
            'semester' => 'Ganjil',
        ]);
        $academicSettingsResponse->assertRedirect(route('classes.index'));
        $this->assertDatabaseHas('school_settings', [
            'school_id' => $school->id,
            'academic_year' => '2026/2027',
            'semester' => 'Ganjil',
        ]);

        // 5. Admin creates a Classroom
        $createClassResponse = $this->actingAs($admin)->post(route('classes.store'), [
            'name' => 'XII ATPH Unggulan',
            'department' => 'Agribisnis Tanaman Pangan',
            'academic_year' => '2026/2027',
        ]);
        $createClassResponse->assertRedirect(route('classes.index'));
        $classroom = Classroom::where('name', 'XII ATPH Unggulan')->firstOrFail();

        // 6. Admin creates a Trainer Kit device for the school
        $device = Device::create([
            'school_id' => $school->id,
            'code' => 'TK-SCH-01',
            'name' => 'Meja Lab Hidroponik',
            'is_active' => true,
        ]);

        // 7. Admin creates a Student Group in the class
        $createGroupResponse = $this->actingAs($admin)->post(route('classes.groups.store', $classroom->id), [
            'name' => 'Kelompok 1 (Melon Eksklusif)',
            'device_id' => $device->id,
            'notes' => 'Praktikum budidaya melon hidroponik fertigasi',
        ]);
        $createGroupResponse->assertRedirect(route('classes.show', ['classroom' => $classroom->id, 'tab' => 'groups']));
        $group = StudentGroup::where('name', 'Kelompok 1 (Melon Eksklusif)')->firstOrFail();

        // 8. Provision 2 students imported into the class without groups
        $student1 = User::factory()->create(['role' => 'siswa', 'name' => 'Siswa Satu', 'school_id' => $school->id]);
        UserProfile::create([
            'user_id' => $student1->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
            'class_grade' => $classroom->name,
            'student_group_id' => null,
            'group_name' => null,
        ]);

        $student2 = User::factory()->create(['role' => 'siswa', 'name' => 'Siswa Dua', 'school_id' => $school->id]);
        UserProfile::create([
            'user_id' => $student2->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
            'class_grade' => $classroom->name,
            'student_group_id' => null,
            'group_name' => null,
        ]);

        // 9. Admin allocates Student 1 into Kelompok 1
        $allocateResponse = $this->actingAs($admin)->post(route('students.allocate', $student1->id), [
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'assigned_kit_id' => $device->code,
        ]);
        $allocateResponse->assertRedirect();

        $student1->profile->refresh();
        $this->assertEquals($group->id, $student1->profile->student_group_id);
        $this->assertEquals('Kelompok 1 (Melon Eksklusif)', $student1->profile->group_name);
        $this->assertEquals($device->code, $student1->profile->assigned_kit_id);

        // 10. Admin edits the Group (name, notes)
        $editGroupResponse = $this->actingAs($admin)->put(route('groups.update', $group->id), [
            'name' => 'Kelompok 1 (Melon Fertigasi Presisi)',
            'device_id' => $device->id,
            'leader_id' => $student1->id,
            'notes' => 'Catatan diperbarui untuk evaluasi EC dan pH harian',
        ]);
        $editGroupResponse->assertRedirect(route('classes.show', ['classroom' => $classroom->id, 'tab' => 'groups']));

        // Verify group update synced denormalized group_name on member profile
        $group->refresh();
        $student1->profile->refresh();
        $this->assertEquals('Kelompok 1 (Melon Fertigasi Presisi)', $group->name);
        $this->assertEquals('Kelompok 1 (Melon Fertigasi Presisi)', $student1->profile->group_name);
        $this->assertEquals($student1->id, $group->leader_id);

        // 11. Admin unassigns Student 1 from the group
        $unassignResponse = $this->actingAs($admin)->post(route('students.unassign-group', $student1->id));
        $unassignResponse->assertRedirect();
        $student1->profile->refresh();
        $this->assertNull($student1->profile->student_group_id);
        $this->assertNull($student1->profile->group_name);
        $this->assertEquals($classroom->id, $student1->profile->classroom_id); // Classroom intact!

        // 12. Admin allocates Student 2, then safely deletes the group
        $this->actingAs($admin)->post(route('students.allocate', $student2->id), [
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
        ]);
        $student2->profile->refresh();
        $this->assertEquals($group->id, $student2->profile->student_group_id);

        $deleteGroupResponse = $this->actingAs($admin)->delete(route('groups.destroy', $group->id));
        $deleteGroupResponse->assertRedirect(route('classes.show', ['classroom' => $classroom->id, 'tab' => 'groups']));
        $this->assertDatabaseMissing('student_groups', ['id' => $group->id]);

        // Student 2 is safely detached from group, retaining class membership
        $student2->profile->refresh();
        $this->assertEquals($classroom->id, $student2->profile->classroom_id);
        $this->assertNull($student2->profile->student_group_id);
    }

    /**
     * JOURNEY 3: Guru (Teacher) Practicum Module, Schedule Booking, & Grading Lifecycle
     */
    public function test_journey_teacher_practicum_scheduling_and_grading_lifecycle(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $schoolAdmin = User::factory()->create(['role' => 'admin_sekolah', 'school_id' => $school->id]);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);

        $classroom = Classroom::create([
            'name' => 'XI ATPH 1',
            'school_id' => $school->id,
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $device = Device::create(['code' => 'TK-EDU-01', 'name' => 'Meja Praktik ATPH', 'school_id' => $school->id, 'is_active' => true]);
        $group = StudentGroup::create([
            'classroom_id' => $classroom->id,
            'school_id' => $school->id,
            'name' => 'Kelompok Tani Muda',
            'device_id' => $device->id,
        ]);

        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'group_name' => $group->name,
            'assigned_kit_id' => $device->code,
        ]);

        // 1. School Admin creates a custom module for the school with rubric; teacher is read-only (403)
        $this->actingAs($teacher)
            ->post(route('modules.store'), ['title' => 'Ditolak'])
            ->assertForbidden();

        $createModuleResponse = $this->actingAs($schoolAdmin)->post(route('modules.store'), [
            'title' => 'Teknik Pengukuran EC & pH Larutan Nutrisi',
            'meeting_number' => 15,
            'duration_minutes' => 90,
            'badge' => 'ATPH',
            'theory_summary' => 'Panduan kalibrasi sensor dan pengukuran kepekatan nutrisi hidroponik.',
            'steps' => ['Siapkan larutan baku', 'Celupkan probe sensor 7-in-1'],
            'rubric' => [
                [
                    'id' => 'r1',
                    'name' => 'Keterampilan Kalibrasi Probe',
                    'weight' => 50,
                ],
                [
                    'id' => 'r2',
                    'name' => 'Analisis Data Sensor',
                    'weight' => 50,
                ],
            ],
        ]);
        $createModuleResponse->assertRedirect();
        $this->actingAs($teacher);
        $module = ModulePracticum::where('title', 'Teknik Pengukuran EC & pH Larutan Nutrisi')->firstOrFail();
        $this->assertEquals($school->id, $module->school_id);
        $this->assertFalse((bool) $module->is_global);

        // 2. Teacher books an activity schedule for this module
        $scheduleDate = now()->addDays(2)->toDateString();
        $scheduleResponse = $this->post(route('schedules.store'), [
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'device_id' => $device->id,
            'module_practicum_id' => $module->id,
            'title' => 'Sesi Praktikum Kalibrasi Nutrisi',
            'activity_date' => $scheduleDate,
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);
        $scheduleResponse->assertRedirect(route('schedules.index'));
        $schedule = ActivitySchedule::where('title', 'Sesi Praktikum Kalibrasi Nutrisi')->firstOrFail();

        // 3. Conflict detection: teacher attempts to create overlapping schedule on the same device
        $conflictResponse = $this->post(route('schedules.store'), [
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'device_id' => $device->id,
            'module_practicum_id' => $module->id,
            'title' => 'Sesi Bentrok',
            'activity_date' => $scheduleDate,
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);
        $conflictResponse->assertSessionHasErrors();

        // 4. Student submits a practicum report
        $report = StudentReport::create([
            'user_id' => $student->id,
            'module_id' => $module->id,
            'activity_schedule_id' => $schedule->id,
            'status' => 'submitted',
            'lks_answers' => [
                'observation' => 'Nilai pH terbaca 6.2 dan EC 1.8 mS/cm, ideal untuk fase vegetatif.',
            ],
        ]);

        // 5. Teacher grades the report using the 4-scale rubric
        // r1 = 4 (100% * 50 = 50), r2 = 3 (85% * 50 = 42.5) => Total = 92.5
        $gradeResponse = $this->post(route('modules.grade-report', $report->id), [
            'rubric_scores' => [
                'r1' => 4,
                'r2' => 3,
            ],
            'teacher_feedback' => 'Analisis data sangat akurat dan sesuai rekomendasi agronomis.',
        ]);
        $gradeResponse->assertRedirect();
        $report->refresh();
        $this->assertEquals('graded', $report->status);
        $this->assertEquals(92.5, (float) $report->final_grade);
        $this->assertEquals('Analisis data sangat akurat dan sesuai rekomendasi agronomis.', $report->teacher_feedback);
    }

    /**
     * JOURNEY 4: Siswa (Student) Learning Portal, LKS Submit, & RBAC Restrictions
     */
    public function test_journey_student_portal_and_strict_rbac_boundaries(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        $classroom = Classroom::create(['name' => 'X ATPH 2', 'school_id' => $school->id]);
        $device = Device::create([
            'code' => 'TK-STU-01',
            'name' => 'Meja Student',
            'school_id' => $school->id,
            'ip_address' => '192.168.1.155',
            'mac_address' => 'AA:BB:CC:DD:EE:FF',
            'is_active' => true,
        ]);

        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
            'class_grade' => $classroom->name,
        ]);

        $this->actingAs($student);

        // 1. Student can view modules catalogue
        $modulesResponse = $this->get(route('modules.index'));
        $modulesResponse->assertStatus(200);

        // 2. Student redirected from /classes to own classroom, and CANNOT access teacher/admin routes (RBAC Fail-Closed)
        $this->get(route('classes.index'))->assertRedirect(route('classes.show', $classroom->id));

        $restrictedRoutes = [
            route('master.schools.index'),
            route('settings.index'),
            route('master.trainer-kits.index'),
        ];

        foreach ($restrictedRoutes as $routeUrl) {
            $blockedResponse = $this->get($routeUrl);
            $this->assertContains($blockedResponse->status(), [403, 404]);
        }

        // 3. Student accessing /trainer-kits has sensitive hardware metadata stripped
        $kitsResponse = $this->get(route('kits.index'));
        $kitsResponse->assertStatus(200);
        $kitsResponse->assertDontSee('192.168.1.155');
        $kitsResponse->assertDontSee('AA:BB:CC:DD:EE:FF');

        // 4. Student CANNOT mutate settings, classes, inject frames, or trigger hardware reboot
        $illegalClassCreation = $this->post(route('classes.store'), [
            'name' => 'Kelas Ilegal Siswa',
            'academic_year' => '2026/2027',
        ]);
        $this->assertContains($illegalClassCreation->status(), [403, 404]);

        $illegalReboot = $this->post(route('kits.reboot', $device->id));
        $this->assertContains($illegalReboot->status(), [403, 404]);
    }

    /**
     * JOURNEY 5: Multi-Tenant Zero-IDOR & Hardware Telemetry Authentication
     */
    public function test_journey_multi_tenant_isolation_and_device_key_security(): void
    {
        $schoolA = School::factory()->create(['status' => 'active']);
        $schoolB = School::factory()->create(['status' => 'active']);

        $teacherA = User::factory()->create(['role' => 'guru', 'school_id' => $schoolA->id]);
        $teacherB = User::factory()->create(['role' => 'guru', 'school_id' => $schoolB->id]);

        $classA = Classroom::create(['name' => 'Kelas Sekolah A', 'school_id' => $schoolA->id]);
        $deviceA = Device::create(['code' => 'TK-A-01', 'name' => 'Kit A', 'school_id' => $schoolA->id, 'is_active' => true]);
        $groupA = StudentGroup::create([
            'classroom_id' => $classA->id,
            'school_id' => $schoolA->id,
            'name' => 'Kelompok Sekolah A',
            'device_id' => $deviceA->id,
        ]);

        // 1. Teacher B attempts to update School A's group -> strictly 404/403
        $attackGroupUpdate = $this->actingAs($teacherB)->put(route('groups.update', $groupA->id), [
            'name' => 'Kelompok Dibajak',
        ]);
        $this->assertContains($attackGroupUpdate->status(), [403, 404]);
        $groupA->refresh();
        $this->assertEquals('Kelompok Sekolah A', $groupA->name);

        // 2. Teacher B attempts to delete School A's group -> strictly 404/403
        $attackGroupDelete = $this->actingAs($teacherB)->delete(route('groups.destroy', $groupA->id));
        $this->assertContains($attackGroupDelete->status(), [403, 404]);
        $this->assertDatabaseHas('student_groups', ['id' => $groupA->id]);

        // 3. API Telemetry Ingress with cryptographic X-Device-Key
        $plainSecret = 'bitanic_live_key_'.Str::random(32);
        DeviceApiKey::create([
            'device_id' => $deviceA->id,
            'school_id' => $schoolA->id,
            'key_hash' => hash('sha256', $plainSecret),
            'prefix' => substr($plainSecret, 0, 8),
            'status' => 'active',
            'created_at' => now(),
        ]);

        // Ingest without key -> 401 Unauthorized
        $unauthIngest = $this->postJson('/api/v1/telemetry/ingest', [
            'soilrs485' => [
                'Temperature' => 25.5,
                'Humidity' => 70.0,
                'Ph' => 6.5,
                'Ec' => 1.8,
            ],
        ]);
        $unauthIngest->assertStatus(401);

        // Ingest with valid key -> 201 Created, provenance='hardware', updates last_seen_at
        $validIngest = $this->postJson('/api/v1/telemetry/ingest', [
            'device_id' => $deviceA->code,
            'soilrs485' => [
                'Temperature' => 26.2,
                'Humidity' => 68.5,
                'Ph' => 6.4,
                'Ec' => 1.75,
                'Nitrogen' => 120,
                'Phosphorus' => 45,
                'Potassium' => 180,
            ],
        ], [
            'X-Device-Key' => $plainSecret,
        ]);
        $validIngest->assertStatus(201);

        $deviceA->refresh();
        $this->assertNotNull($deviceA->last_seen_at);
        $this->assertDatabaseHas('telemetry_readings', [
            'device_id' => $deviceA->id,
            'provenance' => 'hardware',
            'ph' => 6.4,
            'ec' => 1.75,
        ]);
    }
}
