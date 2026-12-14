<?php

namespace Tests\Feature;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Device;
use App\Models\School;
use App\Models\StudentGroup;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassroomManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_can_crud_classrooms(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin_sekolah', 'school_id' => $school->id]);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);

        // Guru cannot create classroom (only admin_sekolah / superuser)
        $this->actingAs($teacher)->post(route('classes.store'), [
            'name' => 'XII ATPH Guru Ditolak',
            'academic_year' => '2026/2027',
        ])->assertForbidden();

        // 1. Create Class (School Admin)
        $response = $this->actingAs($admin)->post(route('classes.store'), [
            'name' => 'XII ATPH 1',
            'department' => 'Agribisnis Tanaman Pangan & Hortikultura',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $response->assertRedirect(route('classes.index'));
        $this->assertDatabaseHas('classrooms', ['name' => 'XII ATPH 1']);

        $classroom = Classroom::where('name', 'XII ATPH 1')->firstOrFail();

        // 2. Update Class (School Admin)
        $updateResponse = $this->actingAs($admin)->put(route('classes.update', $classroom->id), [
            'name' => 'XII ATPH 1 Unggulan',
            'department' => 'Agribisnis Tanaman Pangan & Hortikultura',
            'academic_year' => '2026/2027',
        ]);
        $updateResponse->assertRedirect(route('classes.index'));
        $this->assertDatabaseHas('classrooms', ['name' => 'XII ATPH 1 Unggulan']);

        // 3. Delete Class (School Admin)
        $deleteResponse = $this->actingAs($admin)->delete(route('classes.destroy', $classroom->id));
        $deleteResponse->assertRedirect(route('classes.index'));
        $this->assertDatabaseMissing('classrooms', ['id' => $classroom->id]);
    }

    public function test_teacher_can_crud_student_groups_with_trainer_kit(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $this->actingAs($teacher);

        $classroom = Classroom::create(['name' => 'XI ATPH 2', 'school_id' => $school->id, 'homeroom_teacher_id' => $teacher->id]);
        $device = Device::create(['code' => 'TK-GRP-01', 'name' => 'Meja Kelompok 1', 'is_active' => true, 'school_id' => $school->id]);

        // 1. Create Group
        $response = $this->post(route('classes.groups.store', $classroom->id), [
            'name' => 'Kelompok 1 (Bedengan Melati)',
            'device_id' => $device->id,
            'notes' => 'Fokus komoditas tomat beef',
        ]);
        $response->assertRedirect(route('classes.show', ['classroom' => $classroom->id, 'tab' => 'groups']));
        $this->assertDatabaseHas('student_groups', [
            'classroom_id' => $classroom->id,
            'name' => 'Kelompok 1 (Bedengan Melati)',
        ]);

        $group = StudentGroup::where('name', 'Kelompok 1 (Bedengan Melati)')->firstOrFail();

        // 2. Update Group
        $updateResponse = $this->put(route('groups.update', $group->id), [
            'name' => 'Kelompok 1 (Bedengan Mawar)',
            'device_id' => $device->id,
        ]);
        $updateResponse->assertRedirect(route('classes.show', ['classroom' => $classroom->id, 'tab' => 'groups']));
        $this->assertDatabaseHas('student_groups', ['name' => 'Kelompok 1 (Bedengan Mawar)']);

        // 3. Delete Group
        $deleteResponse = $this->delete(route('groups.destroy', $group->id));
        $deleteResponse->assertRedirect(route('classes.show', ['classroom' => $classroom->id, 'tab' => 'groups']));
        $this->assertDatabaseMissing('student_groups', ['id' => $group->id]);
    }

    public function test_teacher_can_allocate_student_to_class_group_and_trainer_kit(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        $classroom = Classroom::create(['name' => 'X ATPH 3', 'school_id' => $school->id, 'homeroom_teacher_id' => $teacher->id]);
        UserProfile::create(['user_id' => $student->id, 'type' => 'siswa', 'classroom_id' => $classroom->id]);

        $device = Device::create(['code' => 'TK-ALLOC-01', 'name' => 'Meja Praktik 1', 'is_active' => true, 'school_id' => $school->id]);
        $group = StudentGroup::create([
            'classroom_id' => $classroom->id,
            'school_id' => $school->id,
            'name' => 'Kelompok Bedengan 3A',
            'device_id' => $device->id,
        ]);

        $response = $this->actingAs($teacher)->post(route('students.allocate', $student->id), [
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'assigned_kit_id' => 'TK-ALLOC-01',
        ]);

        $response->assertRedirect();
        $student->refresh();
        $this->assertEquals($classroom->id, $student->profile->classroom_id);
        $this->assertEquals($group->id, $student->profile->student_group_id);
        $this->assertEquals('X ATPH 3', $student->profile->class_grade);
        $this->assertEquals('Kelompok Bedengan 3A', $student->profile->group_name);
        $this->assertEquals('TK-ALLOC-01', $student->profile->assigned_kit_id);
    }

    public function test_teacher_can_view_classes_index(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        Classroom::create(['name' => 'X ATPH 1', 'school_id' => $school->id, 'homeroom_teacher_id' => $teacher->id]);

        $response = $this->actingAs($teacher)->get(route('classes.index'));
        $response->assertStatus(200);
        $response->assertSee('X ATPH 1');
        $response->assertSee('Kelas Saya');
    }

    public function test_cannot_delete_classroom_with_assigned_students(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin_sekolah', 'school_id' => $school->id]);
        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        $classroom = Classroom::create(['name' => 'XII ATPH 3', 'school_id' => $school->id]);

        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
        ]);

        $response = $this->actingAs($admin)->delete(route('classes.destroy', $classroom->id));
        $response->assertSessionHasErrors(['classroom']);
        $this->assertDatabaseHas('classrooms', ['id' => $classroom->id]);
    }

    public function test_student_allocation_validates_group_kit_mismatch(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        $classroom = Classroom::create(['name' => 'X ATPH 4', 'school_id' => $school->id, 'homeroom_teacher_id' => $teacher->id]);
        UserProfile::create(['user_id' => $student->id, 'type' => 'siswa', 'classroom_id' => $classroom->id]);

        $device1 = Device::create(['code' => 'TK-GRP-01', 'name' => 'Meja 1', 'is_active' => true, 'school_id' => $school->id]);
        Device::create(['code' => 'TK-GRP-02', 'name' => 'Meja 2', 'is_active' => true, 'school_id' => $school->id]);

        $group = StudentGroup::create([
            'classroom_id' => $classroom->id,
            'school_id' => $school->id,
            'name' => 'Kelompok 1',
            'device_id' => $device1->id,
        ]);

        // Attempt to allocate student to group 1 but with kit 2 (mismatch!)
        $response = $this->actingAs($teacher)->post(route('students.allocate', $student->id), [
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'assigned_kit_id' => 'TK-GRP-02',
        ]);

        $response->assertSessionHasErrors(['assigned_kit_id']);
    }

    public function test_school_admin_and_superuser_can_manage_classes_and_groups(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $adminSekolah = User::factory()->create(['role' => 'admin_sekolah', 'school_id' => $school->id]);
        $superuser = User::factory()->create(['role' => 'superuser']);

        // 1. Admin Sekolah can view classes
        $responseAdmin = $this->actingAs($adminSekolah)->get(route('classes.index'));
        $responseAdmin->assertStatus(200);

        // 2. Admin Sekolah can create classroom and group
        $classResponse = $this->actingAs($adminSekolah)->post(route('classes.store'), [
            'name' => 'X ATPH Unggulan Admin',
            'department' => 'Agribisnis',
            'academic_year' => '2026/2027',
        ]);
        $classResponse->assertRedirect(route('classes.index'));
        $classroom = Classroom::where('name', 'X ATPH Unggulan Admin')->firstOrFail();

        $groupResponse = $this->actingAs($adminSekolah)->post(route('classes.groups.store', $classroom->id), [
            'name' => 'Kelompok Riset Admin',
        ]);
        $groupResponse->assertRedirect(route('classes.show', ['classroom' => $classroom->id, 'tab' => 'groups']));
        $this->assertDatabaseHas('student_groups', ['name' => 'Kelompok Riset Admin', 'classroom_id' => $classroom->id]);

        // 3. Superuser can view classes with school_id filter
        $responseSuper = $this->actingAs($superuser)->get(route('classes.index', ['school_id' => $school->id]));
        $responseSuper->assertStatus(200);
        $responseSuper->assertSee('X ATPH Unggulan Admin');
    }

    public function test_updating_group_name_synchronizes_assigned_student_profiles(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        $classroom = Classroom::create(['name' => 'X ATPH 5', 'school_id' => $school->id, 'homeroom_teacher_id' => $teacher->id]);
        $group = StudentGroup::create([
            'classroom_id' => $classroom->id,
            'school_id' => $school->id,
            'name' => 'Kelompok Lama',
        ]);

        $profile = UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'group_name' => 'Kelompok Lama',
        ]);

        $response = $this->actingAs($teacher)->put(route('groups.update', $group->id), [
            'name' => 'Kelompok Baru Terpadu',
        ]);
        $response->assertRedirect(route('classes.show', ['classroom' => $classroom->id, 'tab' => 'groups']));

        $this->assertDatabaseHas('student_groups', ['id' => $group->id, 'name' => 'Kelompok Baru Terpadu']);
        $profile->refresh();
        $this->assertEquals('Kelompok Baru Terpadu', $profile->group_name);
    }

    public function test_deleting_group_safely_unassigns_students_without_deleting_profiles(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        $classroom = Classroom::create(['name' => 'X ATPH 6', 'school_id' => $school->id, 'homeroom_teacher_id' => $teacher->id]);
        $group = StudentGroup::create([
            'classroom_id' => $classroom->id,
            'school_id' => $school->id,
            'name' => 'Kelompok Dihapus',
        ]);

        $profile = UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'group_name' => 'Kelompok Dihapus',
        ]);

        $response = $this->actingAs($teacher)->delete(route('groups.destroy', $group->id));
        $response->assertRedirect(route('classes.show', ['classroom' => $classroom->id, 'tab' => 'groups']));
        $this->assertDatabaseMissing('student_groups', ['id' => $group->id]);

        // Student still exists and still belongs to the classroom, but group is unassigned
        $profile->refresh();
        $this->assertEquals($classroom->id, $profile->classroom_id);
        $this->assertNull($profile->student_group_id);
        $this->assertNull($profile->group_name);
    }

    public function test_teacher_can_unassign_student_from_group(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        $classroom = Classroom::create(['name' => 'X ATPH 7', 'school_id' => $school->id, 'homeroom_teacher_id' => $teacher->id]);
        $group = StudentGroup::create([
            'classroom_id' => $classroom->id,
            'school_id' => $school->id,
            'name' => 'Kelompok 7A',
        ]);

        $profile = UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'group_name' => 'Kelompok 7A',
            'assigned_kit_id' => 'TK-01',
        ]);

        $response = $this->actingAs($teacher)->post(route('students.unassign-group', $student->id));
        $response->assertRedirect();

        $profile->refresh();
        $this->assertEquals($classroom->id, $profile->classroom_id);
        $this->assertNull($profile->student_group_id);
        $this->assertNull($profile->group_name);
        $this->assertNull($profile->assigned_kit_id);

        // Cross-school IDOR attempt is blocked with 404
        $otherSchool = School::factory()->create(['status' => 'active']);
        $otherSchoolTeacher = User::factory()->create(['role' => 'guru', 'school_id' => $otherSchool->id]);
        $attackResponse = $this->actingAs($otherSchoolTeacher)->post(route('students.unassign-group', $student->id));
        $attackResponse->assertStatus(404);
    }

    public function test_superuser_can_delete_classroom_and_cascades_safely_without_deleting_students(): void
    {
        $superuser = User::factory()->create(['role' => 'superuser']);
        $school = School::factory()->create(['status' => 'active']);
        $classroom = Classroom::create(['name' => 'XII ATPH 99', 'school_id' => $school->id]);
        $group = StudentGroup::create([
            'classroom_id' => $classroom->id,
            'school_id' => $school->id,
            'name' => 'Kelompok 99',
        ]);

        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        $profile = UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'group_name' => 'Kelompok 99',
        ]);

        $response = $this->actingAs($superuser)->delete(route('classes.destroy', $classroom->id));
        $response->assertRedirect();

        // Classroom and group deleted
        $this->assertDatabaseMissing('classrooms', ['id' => $classroom->id]);
        $this->assertDatabaseMissing('student_groups', ['id' => $group->id]);

        // Student account STILL EXISTS, only unlinked
        $this->assertDatabaseHas('users', ['id' => $student->id]);
        $profile->refresh();
        $this->assertNull($profile->classroom_id);
        $this->assertNull($profile->student_group_id);
    }

    public function test_non_superuser_cannot_delete_department(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $department = Department::create([
            'school_id' => $school->id,
            'code' => 'ATPH-TEST',
            'name' => 'Agribisnis ATPH Test',
        ]);

        $response = $this->actingAs($teacher)->delete(route('classes.departments.destroy', $department->id));
        $response->assertStatus(403);
        $this->assertDatabaseHas('departments', ['id' => $department->id]);
    }

    public function test_superuser_can_delete_department_and_cascades_classes_without_deleting_students(): void
    {
        $superuser = User::factory()->create(['role' => 'superuser']);
        $school = School::factory()->create(['status' => 'active']);
        $department = Department::create([
            'school_id' => $school->id,
            'code' => 'KIM',
            'name' => 'Kimia Industri',
        ]);

        $classroom = Classroom::create([
            'name' => 'X KIM 1',
            'school_id' => $school->id,
            'department_id' => $department->id,
            'academic_year' => '2026/2027',
        ]);

        $group = StudentGroup::create([
            'classroom_id' => $classroom->id,
            'school_id' => $school->id,
            'name' => 'Kelompok Kimia 1',
        ]);

        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        $profile = UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'department' => 'Kimia Industri',
        ]);

        $schedule = ActivitySchedule::create([
            'school_id' => $school->id,
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'title' => 'Praktikum Kimia Organik',
            'activity_date' => now()->toDateString(),
            'start_time' => '08:00',
            'end_time' => '10:00',
            'status' => 'scheduled',
            'created_by' => $superuser->id,
        ]);

        $response = $this->actingAs($superuser)->delete(route('classes.departments.destroy', $department->id));
        $response->assertRedirect();

        // Department and class deleted
        $this->assertDatabaseMissing('departments', ['id' => $department->id]);
        $this->assertDatabaseMissing('classrooms', ['id' => $classroom->id]);
        $this->assertDatabaseMissing('student_groups', ['id' => $group->id]);

        // Activity Schedule is unlinked, not deleted
        $schedule->refresh();
        $this->assertNull($schedule->classroom_id);
        $this->assertNull($schedule->student_group_id);

        // Student account STILL EXISTS, only unlinked
        $this->assertDatabaseHas('users', ['id' => $student->id]);
        $profile->refresh();
        $this->assertNull($profile->classroom_id);
        $this->assertNull($profile->student_group_id);
        $this->assertNull($profile->department);
    }
}
