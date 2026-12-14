<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\Department;
use App\Models\School;
use App\Models\StudentGroup;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassroomTeacherScopingTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private Department $deptA;

    private Department $deptB;

    private User $guruA;

    private User $guruB;

    private Classroom $classA;

    private Classroom $classB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::factory()->create(['status' => 'active']);
        $this->deptA = Department::create([
            'school_id' => $this->school->id,
            'code' => 'ATPH',
            'name' => 'Agribisnis Tanaman Pangan dan Hortikultura',
            'is_active' => true,
        ]);
        $this->deptB = Department::create([
            'school_id' => $this->school->id,
            'code' => 'ATP',
            'name' => 'Agribisnis Tanaman Perkebunan',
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
            'department_id' => $this->deptA->id,
            'name' => 'XI ATPH 1',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $this->guruA->id,
        ]);

        $this->classB = Classroom::create([
            'school_id' => $this->school->id,
            'department_id' => $this->deptB->id,
            'name' => 'XI ATP 1',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $this->guruB->id,
        ]);
    }

    public function test_guru_only_sees_assigned_classrooms_directly(): void
    {
        $this->actingAs($this->guruA)
            ->get(route('classes.index'))
            ->assertOk()
            ->assertSee('Kelas Saya')
            ->assertSee('XI ATPH 1')
            ->assertDontSee('XI ATP 1')
            ->assertDontSee('Tambah Kelas');
    }

    public function test_guru_cannot_view_or_mutate_another_teachers_classroom(): void
    {
        $groupB = StudentGroup::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classB->id,
            'name' => 'Kelompok B1',
        ]);

        $this->actingAs($this->guruA)
            ->get(route('classes.show', $this->classB))
            ->assertForbidden();

        $this->actingAs($this->guruA)
            ->post(route('classes.groups.store', $this->classB), ['name' => 'Ilegal'])
            ->assertForbidden();

        $this->actingAs($this->guruA)
            ->put(route('groups.update', $groupB), ['name' => 'Ilegal'])
            ->assertForbidden();

        $this->actingAs($this->guruA)
            ->delete(route('groups.destroy', $groupB))
            ->assertForbidden();
    }

    public function test_guru_is_denied_master_crud_for_departments_classrooms_and_students(): void
    {
        $student = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->school->id,
        ]);
        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $this->classA->id,
        ]);

        $this->actingAs($this->guruA)
            ->post(route('classes.departments.store'), ['code' => 'NEW', 'name' => 'Baru'])
            ->assertForbidden();

        $this->actingAs($this->guruA)
            ->post(route('classes.store'), ['name' => 'XII ATPH 1', 'academic_year' => '2026/2027'])
            ->assertForbidden();

        $this->actingAs($this->guruA)
            ->put(route('classes.update', $this->classA), ['name' => 'Ubah', 'academic_year' => '2026/2027'])
            ->assertForbidden();

        $this->actingAs($this->guruA)
            ->post(route('classes.homeroom.update', $this->classA), ['homeroom_teacher_id' => $this->guruB->id])
            ->assertForbidden();

        $this->actingAs($this->guruA)
            ->post(route('classes.students.storeDirect', $this->classA), [
                'name' => 'Siswa Baru',
                'email' => 'baru@example.com',
            ])
            ->assertForbidden();

        $this->actingAs($this->guruA)
            ->delete(route('classes.students.remove', [$this->classA, $student]))
            ->assertForbidden();
    }

    public function test_guru_can_manage_groups_and_allocate_students_within_own_classroom(): void
    {
        $studentInClassA = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->school->id,
        ]);
        UserProfile::create([
            'user_id' => $studentInClassA->id,
            'type' => 'siswa',
            'classroom_id' => $this->classA->id,
        ]);

        $studentInClassB = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->school->id,
        ]);
        UserProfile::create([
            'user_id' => $studentInClassB->id,
            'type' => 'siswa',
            'classroom_id' => $this->classB->id,
        ]);

        // Guru A creates a group in Class A
        $this->actingAs($this->guruA)
            ->post(route('classes.groups.store', $this->classA), ['name' => 'Kelompok 1'])
            ->assertRedirect();

        $groupA = StudentGroup::where('classroom_id', $this->classA->id)->firstOrFail();

        // Guru A allocates own student into Kelompok 1
        $this->actingAs($this->guruA)
            ->post(route('students.allocate', $studentInClassA), [
                'classroom_id' => $this->classA->id,
                'student_group_id' => $groupA->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $studentInClassA->id,
            'student_group_id' => $groupA->id,
        ]);

        // Guru A cannot pull student from Class B into Class A
        $this->actingAs($this->guruA)
            ->post(route('students.allocate', $studentInClassB), [
                'classroom_id' => $this->classA->id,
                'student_group_id' => $groupA->id,
            ])
            ->assertForbidden();
    }
}
