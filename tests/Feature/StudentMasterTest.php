<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\Department;
use App\Models\ModulePracticum;
use App\Models\School;
use App\Models\StudentGroup;
use App\Models\StudentReport;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentMasterTest extends TestCase
{
    use RefreshDatabase;

    private School $schoolA;

    private School $schoolB;

    private User $adminA;

    private User $adminB;

    private User $guruA;

    private User $siswaA;

    private User $siswaB;

    private Classroom $classA;

    private Classroom $classB;

    private StudentGroup $groupA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schoolA = School::create([
            'name' => 'SMK Negeri 1 Pertanian A',
            'slug' => 'smk-negeri-1-pertanian-a',
            'status' => 'active',
        ]);

        $this->schoolB = School::create([
            'name' => 'SMK Negeri 2 Pertanian B',
            'slug' => 'smk-negeri-2-pertanian-b',
            'status' => 'active',
        ]);

        $this->adminA = User::create([
            'name' => 'Admin Sekolah A',
            'email' => 'admin.a@smk.id',
            'password' => Hash::make('Secret123456!'),
            'role' => 'admin_sekolah',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);

        $this->adminB = User::create([
            'name' => 'Admin Sekolah B',
            'email' => 'admin.b@smk.id',
            'password' => Hash::make('Secret123456!'),
            'role' => 'admin_sekolah',
            'school_id' => $this->schoolB->id,
            'is_active' => true,
        ]);

        $this->guruA = User::create([
            'name' => 'Guru Pertanian A',
            'email' => 'guru.a@smk.id',
            'password' => Hash::make('Secret123456!'),
            'role' => 'guru',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);

        $this->classA = Classroom::create([
            'school_id' => $this->schoolA->id,
            'name' => 'X ATPH 1',
            'department' => 'ATPH',
        ]);

        $this->classB = Classroom::create([
            'school_id' => $this->schoolB->id,
            'name' => 'X ATPH 2 (Sekolah B)',
            'department' => 'ATPH',
        ]);

        $this->groupA = StudentGroup::create([
            'school_id' => $this->schoolA->id,
            'classroom_id' => $this->classA->id,
            'name' => 'Kelompok Mawar',
        ]);

        $this->siswaA = User::create([
            'name' => 'Siswa Sekolah A',
            'email' => 'siswa.a@smk.id',
            'password' => Hash::make('Secret123456!'),
            'role' => 'siswa',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);
        UserProfile::create([
            'user_id' => $this->siswaA->id,
            'type' => 'siswa',
            'identifier_number' => '10001',
            'classroom_id' => $this->classA->id,
            'student_group_id' => $this->groupA->id,
        ]);

        $this->siswaB = User::create([
            'name' => 'Siswa Sekolah B',
            'email' => 'siswa.b@smk.id',
            'password' => Hash::make('Secret123456!'),
            'role' => 'siswa',
            'school_id' => $this->schoolB->id,
            'is_active' => true,
        ]);
        UserProfile::create([
            'user_id' => $this->siswaB->id,
            'type' => 'siswa',
            'identifier_number' => '20001',
            'classroom_id' => $this->classB->id,
        ]);
    }

    public function test_admin_sekolah_can_view_student_master_page(): void
    {
        $response = $this->actingAs($this->adminA)->get(route('master.students.index'));

        $response->assertOk();
        $response->assertSee('Data Siswa Praktikan');
        $response->assertSee($this->siswaA->name);
        $response->assertDontSee($this->siswaB->name);
    }

    public function test_admin_sekolah_can_create_student(): void
    {
        $response = $this->actingAs($this->adminA)->post(route('master.students.store'), [
            'name' => 'Siswa Baru A',
            'email' => 'siswa.baru.a@smk.id',
            'identifier_number' => '10002',
            'phone' => '081234567888',
            'classroom_id' => $this->classA->id,
            'student_group_id' => $this->groupA->id,
        ]);

        $response->assertRedirect(route('master.students.index'));
        $response->assertSessionHas('success');

        $user = User::where('email', 'siswa.baru.a@smk.id')->first();
        $this->assertNotNull($user);
        $this->assertEquals($this->schoolA->id, $user->school_id);
        $this->assertEquals('siswa', $user->role);
        $this->assertEquals('10002', $user->profile?->identifier_number);
        $this->assertEquals($this->classA->id, $user->profile?->classroom_id);
    }

    public function test_admin_sekolah_cannot_assign_classroom_from_another_school(): void
    {
        $response = $this->actingAs($this->adminA)->post(route('master.students.store'), [
            'name' => 'Siswa Infiltrasi',
            'email' => 'infiltrasi@smk.id',
            'identifier_number' => '10099',
            'classroom_id' => $this->classB->id, // Milik sekolah B
        ]);

        $response->assertSessionHasErrors('classroom_id');
        $this->assertDatabaseMissing('users', ['email' => 'infiltrasi@smk.id']);
    }

    public function test_admin_sekolah_cannot_update_student_from_another_school(): void
    {
        $response = $this->actingAs($this->adminA)->put(route('master.students.update', $this->siswaB->id), [
            'name' => 'Hacked Student',
            'email' => 'siswa.b@smk.id',
            'identifier_number' => '20001',
        ]);

        $response->assertStatus(403);
        $this->siswaB->refresh();
        $this->assertEquals('Siswa Sekolah B', $this->siswaB->name);
    }

    public function test_admin_sekolah_can_update_own_student(): void
    {
        $response = $this->actingAs($this->adminA)->put(route('master.students.update', $this->siswaA->id), [
            'name' => 'Siswa A Updated',
            'email' => 'siswa.a@smk.id',
            'identifier_number' => '10001-REV',
            'classroom_id' => $this->classA->id,
        ]);

        $response->assertRedirect(route('master.students.index'));
        $this->siswaA->refresh();
        $this->assertEquals('Siswa A Updated', $this->siswaA->name);
        $this->assertEquals('10001-REV', $this->siswaA->profile->identifier_number);
    }

    public function test_admin_sekolah_can_toggle_student_status(): void
    {
        $this->assertTrue($this->siswaA->is_active);

        $response = $this->actingAs($this->adminA)->patch(route('master.students.toggle-status', $this->siswaA->id));
        $response->assertRedirect();
        $this->siswaA->refresh();
        $this->assertFalse($this->siswaA->is_active);
    }

    public function test_clean_student_can_be_deleted(): void
    {
        $cleanStudent = User::create([
            'name' => 'Siswa Bersih',
            'email' => 'bersih@smk.id',
            'password' => Hash::make('Secret123456!'),
            'role' => 'siswa',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->adminA)->delete(route('master.students.destroy', $cleanStudent->id));
        $response->assertRedirect(route('master.students.index'));

        $this->assertDatabaseMissing('users', ['id' => $cleanStudent->id]);
    }

    public function test_superuser_can_delete_student_with_reports_and_group_leadership(): void
    {
        $superuser = User::create([
            'name' => 'Root Superuser',
            'email' => 'root@bitanic.id',
            'password' => Hash::make('Secret123456!'),
            'role' => 'superuser',
            'is_active' => true,
        ]);

        $this->groupA->update(['leader_id' => $this->siswaA->id]);

        $module = ModulePracticum::create([
            'school_id' => $this->schoolA->id,
            'meeting_number' => 101,
            'title' => 'Modul Uji Siswa',
            'topic' => 'Irigasi Presisi',
            'duration_minutes' => 90,
            'learning_objectives' => ['Memahami sensor'],
            'tools_and_materials' => ['Sensor Kit'],
            'work_steps' => ['Langkah 1'],
            'rubric_schema' => ['kriteria' => 'A'],
            'min_passing_grade' => 75.0,
        ]);

        $report = StudentReport::create([
            'school_id' => $this->schoolA->id,
            'user_id' => $this->siswaA->id,
            'module_id' => $module->id,
            'status' => 'submitted',
        ]);

        $response = $this->actingAs($superuser)->delete(route('master.students.destroy', $this->siswaA->id));

        $response->assertRedirect(route('master.students.index', ['school_id' => $this->schoolA->id]));
        $this->assertDatabaseMissing('users', ['id' => $this->siswaA->id]);
        $this->assertDatabaseMissing('student_reports', ['id' => $report->id]);
        $this->assertNull($this->groupA->fresh()->leader_id);
    }

    public function test_admin_sekolah_cannot_delete_student_with_reports(): void
    {
        $module = ModulePracticum::create([
            'school_id' => $this->schoolA->id,
            'meeting_number' => 102,
            'title' => 'Modul Uji Laporan Siswa',
            'topic' => 'Fertigasi',
            'duration_minutes' => 90,
            'learning_objectives' => ['Memahami fertigasi'],
            'tools_and_materials' => ['Kit Nutrisi'],
            'work_steps' => ['Langkah 1'],
            'rubric_schema' => ['kriteria' => 'B'],
            'min_passing_grade' => 75.0,
        ]);

        StudentReport::create([
            'school_id' => $this->schoolA->id,
            'user_id' => $this->siswaA->id,
            'module_id' => $module->id,
            'status' => 'submitted',
        ]);

        $response = $this->actingAs($this->adminA)->delete(route('master.students.destroy', $this->siswaA->id));

        $response->assertSessionHasErrors('user');
        $this->assertDatabaseHas('users', ['id' => $this->siswaA->id]);
    }

    public function test_guru_and_siswa_cannot_access_student_master(): void
    {
        $this->actingAs($this->guruA)->get(route('master.students.index'))->assertStatus(403);
        $this->actingAs($this->siswaA)->get(route('master.students.index'))->assertStatus(403);
    }

    public function test_admin_sekolah_can_create_student_with_department_and_classroom(): void
    {
        $dept = Department::create([
            'school_id' => $this->schoolA->id,
            'code' => 'ATPH',
            'name' => 'Agribisnis Tanaman Pangan & Hortikultura',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->adminA)->post(route('master.students.store'), [
            'name' => 'Siswa Jurusan ATPH',
            'email' => 'siswa.atph@smk.id',
            'identifier_number' => '20261001',
            'department_id' => $dept->id,
            'classroom_id' => $this->classA->id,
        ]);

        $response->assertRedirect(route('master.students.index'));
        $user = User::where('email', 'siswa.atph@smk.id')->first();
        $this->assertNotNull($user);
        $this->assertEquals($dept->code, $user->profile?->department);
        $this->assertEquals($this->classA->id, $user->profile?->classroom_id);
    }

    public function test_admin_sekolah_can_create_student_with_department_without_classroom(): void
    {
        $dept = Department::create([
            'school_id' => $this->schoolA->id,
            'code' => 'ATPH2',
            'name' => 'Agribisnis Tanaman Pangan',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->adminA)->post(route('master.students.store'), [
            'name' => 'Siswa Jurusan Tanpa Kelas',
            'email' => 'siswa.tanpakelas@smk.id',
            'identifier_number' => '20261002',
            'department_id' => $dept->id,
            'classroom_id' => null,
        ]);

        $response->assertRedirect(route('master.students.index'));
        $user = User::where('email', 'siswa.tanpakelas@smk.id')->first();
        $this->assertNotNull($user);
        $this->assertEquals($dept->name, $user->profile?->department);
        $this->assertNull($user->profile?->classroom_id);
    }

    public function test_create_student_without_password_uses_nis_as_default_password(): void
    {
        $nis = '20261003';

        $response = $this->actingAs($this->adminA)->post(route('master.students.store'), [
            'name' => 'Siswa Default NIS',
            'email' => 'siswa.nis@smk.id',
            'identifier_number' => $nis,
        ]);

        $response->assertRedirect(route('master.students.index'));
        $response->assertSessionHasNoErrors();

        $user = User::where('email', 'siswa.nis@smk.id')->firstOrFail();
        $this->assertFalse(Hash::check($nis, $user->password));
        $this->assertTrue($user->must_change_password);
    }

    public function test_create_student_with_custom_password_uses_custom_password(): void
    {
        $superuser = User::create([
            'name' => 'Superuser Test',
            'email' => 'su.student@bitanic.id',
            'password' => Hash::make('Secret123456!'),
            'role' => 'superuser',
            'school_id' => null,
            'is_active' => true,
        ]);

        $customPassword = 'CustomStudentPass123!';

        $response = $this->actingAs($superuser)->post(route('master.students.store'), [
            'school_id' => $this->schoolA->id,
            'name' => 'Siswa Custom Password',
            'email' => 'siswa.custom@smk.id',
            'identifier_number' => '20261004',
            'password' => $customPassword,
        ]);

        $response->assertRedirect(route('master.students.index', ['school_id' => $this->schoolA->id]));
        $response->assertSessionHasNoErrors();

        $user = User::where('email', 'siswa.custom@smk.id')->firstOrFail();
        $this->assertTrue(Hash::check($customPassword, $user->password));
        $this->assertFalse(Hash::check('20261004', $user->password));
        $this->assertTrue($user->must_change_password);
    }

    public function test_create_student_requires_identifier_number(): void
    {
        $response = $this->actingAs($this->adminA)->post(route('master.students.store'), [
            'name' => 'Siswa Tanpa NIS',
            'email' => 'siswa.nonis@smk.id',
        ]);

        $response->assertSessionHasErrors('identifier_number');
        $this->assertDatabaseMissing('users', ['email' => 'siswa.nonis@smk.id']);
    }

    public function test_update_student_without_password_preserves_existing_password(): void
    {
        $response = $this->actingAs($this->adminA)->put(route('master.students.update', $this->siswaA->id), [
            'name' => 'Siswa A Tetap Password',
            'email' => 'siswa.a@smk.id',
            'identifier_number' => '10001',
            'password' => '',
        ]);

        $response->assertRedirect(route('master.students.index'));
        $response->assertSessionHasNoErrors();

        $this->siswaA->refresh();
        $this->assertTrue(Hash::check('Secret123456!', $this->siswaA->password));
    }

    public function test_update_student_with_new_password_changes_password(): void
    {
        $newPassword = 'NewStudentPass99!';

        $response = $this->actingAs($this->adminA)->put(route('master.students.update', $this->siswaA->id), [
            'name' => 'Siswa A Password Baru',
            'email' => 'siswa.a@smk.id',
            'identifier_number' => '10001',
            'password' => $newPassword,
        ]);

        $response->assertRedirect(route('master.students.index'));
        $response->assertSessionHasNoErrors();

        $this->siswaA->refresh();
        $this->assertTrue(Hash::check($newPassword, $this->siswaA->password));
        $this->assertFalse(Hash::check('Secret123456!', $this->siswaA->password));
    }
}
