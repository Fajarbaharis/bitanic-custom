<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\Department;
use App\Models\ModulePracticum;
use App\Models\School;
use App\Models\StudentReport;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuruReportScopingAndDashboardTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $guruA;

    private User $guruB;

    private Classroom $classA;

    private Classroom $classB;

    private StudentReport $reportA;

    private StudentReport $reportB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::factory()->create(['status' => 'active']);
        $department = Department::create([
            'school_id' => $this->school->id,
            'code' => 'ATPH',
            'name' => 'Agribisnis Tanaman Pangan dan Hortikultura',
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
            'department_id' => $department->id,
            'name' => 'XI ATPH 1',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $this->guruA->id,
        ]);
        $this->classB = Classroom::create([
            'school_id' => $this->school->id,
            'department_id' => $department->id,
            'name' => 'XI ATPH 2',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $this->guruB->id,
        ]);

        $studentA = User::factory()->create([
            'role' => 'siswa',
            'name' => 'Siswa Kelas A',
            'school_id' => $this->school->id,
        ]);
        UserProfile::create([
            'user_id' => $studentA->id,
            'type' => 'siswa',
            'classroom_id' => $this->classA->id,
        ]);

        $studentB = User::factory()->create([
            'role' => 'siswa',
            'name' => 'Siswa Kelas B',
            'school_id' => $this->school->id,
        ]);
        UserProfile::create([
            'user_id' => $studentB->id,
            'type' => 'siswa',
            'classroom_id' => $this->classB->id,
        ]);

        $module = ModulePracticum::factory()->create([
            'school_id' => $this->school->id,
            'meeting_number' => 1,
        ]);

        $this->reportA = StudentReport::create([
            'user_id' => $studentA->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        $this->reportB = StudentReport::create([
            'user_id' => $studentB->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);
    }

    public function test_guru_only_sees_and_grades_reports_from_own_classrooms(): void
    {
        $this->actingAs($this->guruA)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Siswa Kelas A')
            ->assertDontSee('Siswa Kelas B');

        $this->actingAs($this->guruA)
            ->get(route('reports.show', $this->reportA->id))
            ->assertOk();

        // Cross-teacher report access denied
        $this->actingAs($this->guruA)
            ->get(route('reports.show', $this->reportB->id))
            ->assertForbidden();

        $this->actingAs($this->guruA)
            ->post(route('reports.grade', $this->reportB->id), [
                'rubric_scores' => ['pemahaman' => 4],
                'teacher_feedback' => 'Ilegal',
            ])
            ->assertForbidden();

        $this->actingAs($this->guruA)
            ->post(route('reports.request-revision', $this->reportB->id), [
                'instructions' => 'Ilegal',
            ])
            ->assertForbidden();

        // Grading own student report succeeds
        $this->actingAs($this->guruA)
            ->post(route('reports.grade', $this->reportA->id), [
                'rubric_scores' => ['pemahaman' => 4],
                'teacher_feedback' => 'Bagus',
            ])
            ->assertRedirect();
    }

    public function test_guru_dashboard_shows_only_assigned_classrooms_and_pending_reports(): void
    {
        $this->actingAs($this->guruA)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('XI ATPH 1')
            ->assertDontSee('XI ATPH 2')
            ->assertSee('Siswa Kelas A')
            ->assertDontSee('Siswa Kelas B');
    }

    public function test_reports_index_shows_unsubmitted_students_within_role_scope(): void
    {
        $unsubmittedA = User::factory()->create([
            'role' => 'siswa',
            'name' => 'Siswa Belum Kumpul A',
            'school_id' => $this->school->id,
        ]);
        UserProfile::create([
            'user_id' => $unsubmittedA->id,
            'type' => 'siswa',
            'classroom_id' => $this->classA->id,
        ]);

        $otherSchool = School::factory()->create(['status' => 'active']);
        $otherSchoolStudent = User::factory()->create([
            'role' => 'siswa',
            'name' => 'Siswa Sekolah Lain',
            'school_id' => $otherSchool->id,
        ]);

        // Guru A sees Siswa Belum Kumpul A, does not see Siswa Kelas B or other school
        $this->actingAs($this->guruA)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Siswa Belum Kumpul A')
            ->assertSee('Belum Mengumpulkan')
            ->assertDontSee('Siswa Kelas B')
            ->assertDontSee('Siswa Sekolah Lain');

        // School admin sees all students in their school, not other schools
        $schoolAdmin = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->school->id,
        ]);

        $this->actingAs($schoolAdmin)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Siswa Belum Kumpul A')
            ->assertSee('Siswa Kelas B')
            ->assertDontSee('Siswa Sekolah Lain');
    }
}
