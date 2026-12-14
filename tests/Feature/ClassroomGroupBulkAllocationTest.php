<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\Device;
use App\Models\School;
use App\Models\StudentGroup;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ClassroomGroupBulkAllocationTest extends TestCase
{
    use RefreshDatabase;

    private School $schoolA;

    private School $schoolB;

    private User $guruA;

    private Classroom $classroomA;

    private StudentGroup $groupA;

    private Device $deviceA;

    private User $siswa1;

    private User $siswa2;

    private User $siswa3;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schoolA = School::create([
            'name' => 'SMK Pertanian Negeri 1',
            'slug' => 'smk-pertanian-negeri-1',
            'status' => 'active',
        ]);

        $this->schoolB = School::create([
            'name' => 'SMK Pertanian Negeri 2',
            'slug' => 'smk-pertanian-negeri-2',
            'status' => 'active',
        ]);

        $this->guruA = User::create([
            'name' => 'Pak Guru A',
            'email' => 'guruA@smk1.sch.id',
            'password' => Hash::make('Secret123!'),
            'role' => 'guru',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);

        $this->deviceA = Device::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Trainer Kit Unit 01',
            'code' => 'BITANIC-TK-01',
            'serial_number' => 'SN-001',
            'status' => 'online',
            'is_active' => true,
        ]);

        $this->classroomA = Classroom::create([
            'school_id' => $this->schoolA->id,
            'name' => 'X ATPH 1',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $this->guruA->id,
            'is_active' => true,
        ]);

        $this->groupA = StudentGroup::create([
            'school_id' => $this->schoolA->id,
            'classroom_id' => $this->classroomA->id,
            'device_id' => $this->deviceA->id,
            'name' => 'Kelompok 1 - Agronomi',
        ]);

        // Siswa 1 in Classroom A
        $this->siswa1 = User::create([
            'name' => 'Ahmad Siswa',
            'email' => 'ahmad@smk1.sch.id',
            'password' => Hash::make('Secret123!'),
            'role' => 'siswa',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);
        UserProfile::create([
            'user_id' => $this->siswa1->id,
            'classroom_id' => $this->classroomA->id,
            'type' => 'siswa',
        ]);

        // Siswa 2 in Classroom A
        $this->siswa2 = User::create([
            'name' => 'Budi Siswa',
            'email' => 'budi@smk1.sch.id',
            'password' => Hash::make('Secret123!'),
            'role' => 'siswa',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);
        UserProfile::create([
            'user_id' => $this->siswa2->id,
            'classroom_id' => $this->classroomA->id,
            'type' => 'siswa',
        ]);

        // Siswa 3 in Classroom A
        $this->siswa3 = User::create([
            'name' => 'Citra Siswa',
            'email' => 'citra@smk1.sch.id',
            'password' => Hash::make('Secret123!'),
            'role' => 'siswa',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);
        UserProfile::create([
            'user_id' => $this->siswa3->id,
            'classroom_id' => $this->classroomA->id,
            'type' => 'siswa',
        ]);
    }

    public function test_guru_can_bulk_allocate_students_to_group_and_redirects_with_groups_tab(): void
    {
        $response = $this->actingAs($this->guruA)->post(
            route('classes.groups.bulk-allocate', [
                'classroom' => $this->classroomA->id,
                'group' => $this->groupA->id,
            ]),
            [
                'student_ids' => [$this->siswa1->id, $this->siswa2->id],
            ]
        );

        $response->assertRedirect(route('classes.show', [
            'classroom' => $this->classroomA->id,
            'tab' => 'groups',
        ]));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $this->siswa1->id,
            'student_group_id' => $this->groupA->id,
            'group_name' => $this->groupA->name,
            'assigned_kit_id' => $this->deviceA->code,
        ]);

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $this->siswa2->id,
            'student_group_id' => $this->groupA->id,
            'group_name' => $this->groupA->name,
            'assigned_kit_id' => $this->deviceA->code,
        ]);

        // Siswa 3 remains without group
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $this->siswa3->id,
            'student_group_id' => null,
        ]);
    }

    public function test_bulk_allocate_rejects_students_outside_the_classroom(): void
    {
        $outsideStudent = User::create([
            'name' => 'Doni Luar Kelas',
            'email' => 'doni@smk1.sch.id',
            'password' => Hash::make('Secret123!'),
            'role' => 'siswa',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);
        UserProfile::create([
            'user_id' => $outsideStudent->id,
            'classroom_id' => null, // Not in classroom A
            'type' => 'siswa',
        ]);

        $response = $this->actingAs($this->guruA)->post(
            route('classes.groups.bulk-allocate', [
                'classroom' => $this->classroomA->id,
                'group' => $this->groupA->id,
            ]),
            [
                'student_ids' => [$outsideStudent->id],
            ]
        );

        $response->assertSessionHasErrors(['student_ids']);
    }

    public function test_bulk_allocate_rejects_students_from_another_school(): void
    {
        $schoolBStudent = User::create([
            'name' => 'Eka Siswa B',
            'email' => 'eka@smk2.sch.id',
            'password' => Hash::make('Secret123!'),
            'role' => 'siswa',
            'school_id' => $this->schoolB->id,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->guruA)->post(
            route('classes.groups.bulk-allocate', [
                'classroom' => $this->classroomA->id,
                'group' => $this->groupA->id,
            ]),
            [
                'student_ids' => [$schoolBStudent->id],
            ]
        );

        $response->assertSessionHasErrors(['student_ids.0']);
    }

    public function test_unassign_student_group_redirects_with_tab_groups(): void
    {
        // Assign first
        $this->siswa1->profile->update([
            'student_group_id' => $this->groupA->id,
            'group_name' => $this->groupA->name,
        ]);

        $response = $this->actingAs($this->guruA)->post(
            route('students.unassign-group', ['student' => $this->siswa1->id])
        );

        $response->assertRedirect(route('classes.show', [
            'classroom' => $this->classroomA->id,
            'tab' => 'groups',
        ]));

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $this->siswa1->id,
            'student_group_id' => null,
            'group_name' => null,
        ]);
    }

    public function test_allocate_single_student_preserves_tab_groups(): void
    {
        $response = $this->actingAs($this->guruA)->post(
            route('students.allocate', ['student' => $this->siswa1->id]),
            [
                'classroom_id' => $this->classroomA->id,
                'student_group_id' => $this->groupA->id,
                'assigned_kit_id' => $this->deviceA->code,
            ]
        );

        $response->assertRedirect(route('classes.show', [
            'classroom' => $this->classroomA->id,
            'tab' => 'groups',
        ]));

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $this->siswa1->id,
            'student_group_id' => $this->groupA->id,
            'group_name' => $this->groupA->name,
        ]);
    }
}
