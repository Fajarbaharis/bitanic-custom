<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ModulePracticum;
use App\Models\School;
use App\Models\StudentReport;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PracticumReportHubTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_hub_requires_authentication(): void
    {
        $response = $this->get('/reports');
        $response->assertRedirect('/login');
    }

    public function test_user_without_school_is_rejected_on_reports_hub(): void
    {
        $user = User::factory()->create(['role' => 'guru', 'school_id' => 1]);
        DB::table('users')->where('id', $user->id)->update(['school_id' => null]);

        $this->actingAs($user->fresh())->get('/reports')->assertStatus(403);
    }

    public function test_user_with_inactive_school_is_rejected_on_reports_hub(): void
    {
        $school = School::create([
            'npsn' => '99990088',
            'name' => 'SMK Inaktif Laporan',
            'slug' => 'smk-inaktif-laporan',
            'status' => 'inactive',
        ]);
        $teacher = User::factory()->create([
            'role' => 'guru',
            'school_id' => $school->id,
        ]);

        $this->actingAs($teacher)->get('/reports')->assertStatus(403);
    }

    public function test_student_only_sees_own_reports(): void
    {
        $school = School::create([
            'npsn' => '20200201',
            'name' => 'SMK ATPH 1',
            'slug' => 'smk-atph-1',
            'status' => 'active',
        ]);
        $studentA = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id, 'name' => 'Ahmad Praktikan']);
        $studentB = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id, 'name' => 'Bambang Siswa']);

        $module = ModulePracticum::create([
            'meeting_number' => 1,
            'title' => 'Pengenalan Sensor Tanah',
            'duration_minutes' => 90,
            'badge' => 'Badge 1',
        ]);

        StudentReport::create([
            'user_id' => $studentA->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => ['q1' => 'Jawaban Ahmad'],
        ]);

        StudentReport::create([
            'user_id' => $studentB->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => ['q1' => 'Jawaban Bambang'],
        ]);

        $response = $this->actingAs($studentA)->get('/reports');

        $response->assertOk();
        $response->assertSee('Ahmad Praktikan');
        $response->assertDontSee('Bambang Siswa');
    }

    public function test_teacher_cannot_see_reports_from_another_school(): void
    {
        $schoolA = School::create([
            'npsn' => '20200202',
            'name' => 'SMK Pertanian A',
            'slug' => 'smk-pertanian-a',
            'status' => 'active',
        ]);
        $schoolB = School::create([
            'npsn' => '20200203',
            'name' => 'SMK Pertanian B',
            'slug' => 'smk-pertanian-b',
            'status' => 'active',
        ]);

        $teacherA = User::factory()->create(['role' => 'guru', 'school_id' => $schoolA->id]);
        $classroomA = Classroom::create([
            'school_id' => $schoolA->id,
            'name' => 'XII ATPH A',
            'grade_level' => 12,
            'major' => 'ATPH',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacherA->id,
        ]);
        $studentA = User::factory()->create(['role' => 'siswa', 'school_id' => $schoolA->id, 'name' => 'Siswa Sekolah A']);
        UserProfile::create([
            'user_id' => $studentA->id,
            'type' => 'siswa',
            'classroom_id' => $classroomA->id,
        ]);
        $studentB = User::factory()->create(['role' => 'siswa', 'school_id' => $schoolB->id, 'name' => 'Siswa Sekolah B']);

        $module = ModulePracticum::create([
            'meeting_number' => 2,
            'title' => 'Kalibrasi Sensor pH',
            'duration_minutes' => 90,
            'badge' => 'Badge 2',
        ]);

        StudentReport::create([
            'user_id' => $studentA->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => [],
        ]);
        StudentReport::create([
            'user_id' => $studentB->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => [],
        ]);

        $response = $this->actingAs($teacherA)->get('/reports');

        $response->assertOk();
        $response->assertSee('Siswa Sekolah A');
        $response->assertDontSee('Siswa Sekolah B');
    }

    public function test_superuser_can_see_all_or_filter_by_school(): void
    {
        $schoolA = School::create([
            'npsn' => '20200204',
            'name' => 'SMK Sukaraja',
            'slug' => 'smk-sukaraja',
            'status' => 'active',
        ]);
        $schoolB = School::create([
            'npsn' => '20200205',
            'name' => 'SMK Cianjur',
            'slug' => 'smk-cianjur',
            'status' => 'active',
        ]);

        $superuser = User::factory()->create(['role' => 'superuser']);
        $studentA = User::factory()->create(['role' => 'siswa', 'school_id' => $schoolA->id, 'name' => 'Siswa Sukaraja']);
        $studentB = User::factory()->create(['role' => 'siswa', 'school_id' => $schoolB->id, 'name' => 'Siswa Cianjur']);

        $module = ModulePracticum::create([
            'meeting_number' => 3,
            'title' => 'Monitoring Salinitas EC',
            'duration_minutes' => 90,
            'badge' => 'Badge 3',
        ]);

        StudentReport::create([
            'user_id' => $studentA->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => [],
        ]);
        StudentReport::create([
            'user_id' => $studentB->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => [],
        ]);

        // Unfiltered superuser sees both
        $all = $this->actingAs($superuser)->get('/reports');
        $all->assertOk();
        $all->assertSee('Siswa Sukaraja');
        $all->assertSee('Siswa Cianjur');

        // Filtered superuser only sees target school
        $filtered = $this->actingAs($superuser)->get('/reports?school_id='.$schoolA->id);
        $filtered->assertOk();
        $filtered->assertSee('Siswa Sukaraja');
        $filtered->assertDontSee('Siswa Cianjur');
    }

    public function test_reports_hub_filters_by_status_and_module(): void
    {
        $school = School::create([
            'npsn' => '20200206',
            'name' => 'SMK Filter Test',
            'slug' => 'smk-filter-test',
            'status' => 'active',
        ]);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $classroom = Classroom::create([
            'school_id' => $school->id,
            'name' => 'XII ATPH Filter',
            'grade_level' => 12,
            'major' => 'ATPH',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id, 'name' => 'Siswa Filter']);
        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
        ]);

        $mod1 = ModulePracticum::create([
            'meeting_number' => 1,
            'title' => 'Modul Satu Alpha',
            'duration_minutes' => 90,
            'badge' => 'BadgeAlphaUnique',
        ]);
        $mod2 = ModulePracticum::create([
            'meeting_number' => 2,
            'title' => 'Modul Dua Beta',
            'duration_minutes' => 90,
            'badge' => 'BadgeBetaUnique',
        ]);

        StudentReport::create([
            'user_id' => $student->id,
            'module_id' => $mod1->id,
            'status' => 'submitted',
            'lks_answers' => [],
        ]);
        StudentReport::create([
            'user_id' => $student->id,
            'module_id' => $mod2->id,
            'status' => 'graded',
            'final_grade' => 88.5,
            'lks_answers' => [],
        ]);
        StudentReport::create([
            'user_id' => $student->id,
            'module_id' => $mod1->id,
            'status' => 'revision',
            'lks_answers' => [],
        ]);

        // Filter status=submitted
        $resSubmitted = $this->actingAs($teacher)->get('/reports?status=submitted');
        $resSubmitted->assertOk();
        $resSubmitted->assertSee('BadgeAlphaUnique');
        $resSubmitted->assertDontSee('/100');

        // Filter status=graded
        $resGraded = $this->actingAs($teacher)->get('/reports?status=graded');
        $resGraded->assertOk();
        $resGraded->assertSee('BadgeBetaUnique');
        $resGraded->assertSee('/100');
        $resGraded->assertDontSee('BadgeAlphaUnique');

        // Filter status=revision (and revision_needed)
        $resRev = $this->actingAs($teacher)->get('/reports?status=revision');
        $resRev->assertOk();
        $resRev->assertSee('BadgeAlphaUnique');
        $resRev->assertDontSee('BadgeBetaUnique');

        $resRevNeeded = $this->actingAs($teacher)->get('/reports?status=revision_needed');
        $resRevNeeded->assertOk();
        $resRevNeeded->assertSee('BadgeAlphaUnique');
        $resRevNeeded->assertDontSee('BadgeBetaUnique');

        // Filter module_id
        $resMod2 = $this->actingAs($teacher)->get('/reports?module_id='.$mod2->id);
        $resMod2->assertOk();
        $resMod2->assertSee('BadgeBetaUnique');
        $resMod2->assertDontSee('BadgeAlphaUnique');
    }

    public function test_reports_hub_filters_by_classroom(): void
    {
        $school = School::create([
            'npsn' => '20200207',
            'name' => 'SMK Class Filter',
            'slug' => 'smk-class-filter',
            'status' => 'active',
        ]);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);

        $classroom1 = Classroom::create([
            'school_id' => $school->id,
            'name' => 'XII ATPH 1',
            'grade_level' => 12,
            'major' => 'ATPH',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $classroom2 = Classroom::create([
            'school_id' => $school->id,
            'name' => 'XII ATPH 2',
            'grade_level' => 12,
            'major' => 'ATPH',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacher->id,
        ]);

        $student1 = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id, 'name' => 'Siswa Kelas 1']);
        UserProfile::create([
            'user_id' => $student1->id,
            'type' => 'siswa',
            'classroom_id' => $classroom1->id,
            'class_grade' => 'XII ATPH 1',
        ]);

        $student2 = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id, 'name' => 'Siswa Kelas 2']);
        UserProfile::create([
            'user_id' => $student2->id,
            'type' => 'siswa',
            'classroom_id' => $classroom2->id,
            'class_grade' => 'XII ATPH 2',
        ]);

        $module = ModulePracticum::create([
            'meeting_number' => 4,
            'title' => 'Pengujian Fosfor',
            'duration_minutes' => 90,
            'badge' => 'B4',
        ]);

        StudentReport::create([
            'user_id' => $student1->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => [],
        ]);
        StudentReport::create([
            'user_id' => $student2->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => [],
        ]);

        $response = $this->actingAs($teacher)->get('/reports?class=XII ATPH 1');
        $response->assertOk();
        $response->assertSee('Siswa Kelas 1');
        $response->assertDontSee('Siswa Kelas 2');
    }

    public function test_reports_hub_displays_telemetry_snapshot_honestly(): void
    {
        $school = School::create([
            'npsn' => '20200208',
            'name' => 'SMK Telemetry Honest',
            'slug' => 'smk-telemetry-honest',
            'status' => 'active',
        ]);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $classroom = Classroom::create([
            'school_id' => $school->id,
            'name' => 'XII ATPH Telemetry',
            'grade_level' => 12,
            'major' => 'ATPH',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $studentA = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id, 'name' => 'Siswa Dengan Telemetri']);
        UserProfile::create([
            'user_id' => $studentA->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
        ]);
        $studentB = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id, 'name' => 'Siswa Tanpa Telemetri']);
        UserProfile::create([
            'user_id' => $studentB->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
        ]);

        $module = ModulePracticum::create([
            'meeting_number' => 5,
            'title' => 'Snapshot Telemetri Test',
            'duration_minutes' => 90,
            'badge' => 'B5',
        ]);

        // Report with real telemetry snapshot
        StudentReport::create([
            'user_id' => $studentA->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => [],
            'telemetry_snapshot' => [
                'ph' => 6.25,
                'moisture' => 55.4,
                'ec' => 1420,
            ],
        ]);

        // Report with NO telemetry snapshot
        StudentReport::create([
            'user_id' => $studentB->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => [],
            'telemetry_snapshot' => null,
        ]);

        $response = $this->actingAs($teacher)->get('/reports');

        $response->assertOk();
        $response->assertSee('pH: 6.25');
        $response->assertSee('Lengas: 55.4%');
        $response->assertSee('EC: 1420');
        $response->assertSee('Tidak ada snapshot');
    }

    public function test_reports_export_downloads_csv(): void
    {
        $school = School::create([
            'npsn' => '20200209',
            'name' => 'SMK Export Test',
            'slug' => 'smk-export-test',
            'status' => 'active',
        ]);
        $teacher = User::factory()->create([
            'role' => 'guru',
            'school_id' => $school->id,
        ]);
        $classroom = Classroom::create([
            'school_id' => $school->id,
            'name' => 'XII ATPH Export',
            'grade_level' => 12,
            'major' => 'ATPH',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $student = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $school->id,
            'name' => 'Siswa Export Test',
        ]);
        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
        ]);
        $module = ModulePracticum::create([
            'meeting_number' => 1,
            'title' => 'Modul Export Test',
            'duration_minutes' => 60,
        ]);
        StudentReport::create([
            'user_id' => $student->id,
            'module_id' => $module->id,
            'status' => 'graded',
            'final_grade' => 88.5,
            'lks_answers' => [],
        ]);

        $response = $this->actingAs($teacher)->get('/reports/export');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Siswa Export Test', $response->streamedContent());
        $this->assertStringContainsString('Modul Export Test', $response->streamedContent());
    }

    public function test_reports_hub_supports_search_by_student_name_or_identifier_and_renders_draft_honestly(): void
    {
        $school = School::create([
            'npsn' => '20200210',
            'name' => 'SMK Search Test',
            'slug' => 'smk-search-test',
            'status' => 'active',
        ]);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $classroom = Classroom::create([
            'school_id' => $school->id,
            'name' => 'XII ATPH Search',
            'grade_level' => 12,
            'major' => 'ATPH',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $studentA = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id, 'name' => 'Rina Agronomi']);
        UserProfile::create([
            'user_id' => $studentA->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
            'identifier_number' => 'NIS-991122',
        ]);
        $studentB = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id, 'name' => 'Doni Hidroponik']);
        UserProfile::create([
            'user_id' => $studentB->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
            'identifier_number' => 'NIS-884455',
        ]);

        $module = ModulePracticum::create([
            'meeting_number' => 6,
            'title' => 'Nutrisi Hidroponik',
            'duration_minutes' => 90,
            'badge' => 'B6',
        ]);

        StudentReport::create([
            'user_id' => $studentA->id,
            'module_id' => $module->id,
            'status' => 'draft',
            'lks_answers' => [],
        ]);
        StudentReport::create([
            'user_id' => $studentB->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => [],
        ]);

        $byName = $this->actingAs($teacher)->get('/reports?q=rina');
        $byName->assertOk();
        $byName->assertSee('Rina Agronomi');
        $byName->assertDontSee('Doni Hidroponik');

        $byNis = $this->actingAs($teacher)->get('/reports?q=884455');
        $byNis->assertOk();
        $byNis->assertSee('Doni Hidroponik');
        $byNis->assertDontSee('Rina Agronomi');

        $draftOnly = $this->actingAs($teacher)->get('/reports?status=draft');
        $draftOnly->assertOk();
        $draftOnly->assertSee('Rina Agronomi');
        $draftOnly->assertDontSee('Doni Hidroponik');
    }

    public function test_reports_export_respects_status_and_search_filters_and_denies_students(): void
    {
        $school = School::create([
            'npsn' => '20200211',
            'name' => 'SMK Export Filter',
            'slug' => 'smk-export-filter',
            'status' => 'active',
        ]);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $classroom = Classroom::create([
            'school_id' => $school->id,
            'name' => 'XII ATPH CSV',
            'grade_level' => 12,
            'major' => 'ATPH',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $studentA = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id, 'name' => 'Siswa Graded CSV']);
        UserProfile::create([
            'user_id' => $studentA->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
        ]);
        $studentB = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id, 'name' => 'Siswa Submitted CSV']);
        UserProfile::create([
            'user_id' => $studentB->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
        ]);

        $module = ModulePracticum::create([
            'meeting_number' => 7,
            'title' => 'Modul Filter CSV',
            'duration_minutes' => 60,
        ]);

        StudentReport::create([
            'user_id' => $studentA->id,
            'module_id' => $module->id,
            'status' => 'graded',
            'final_grade' => 92,
            'lks_answers' => [],
        ]);
        StudentReport::create([
            'user_id' => $studentB->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => [],
        ]);

        // Siswa cannot export CSV
        $this->actingAs($studentA)->get('/reports/export')->assertStatus(403);

        // Teacher export filtered by status=submitted
        $resSubmitted = $this->actingAs($teacher)->get('/reports/export?status=submitted');
        $resSubmitted->assertOk();
        $csvContent = $resSubmitted->streamedContent();
        $this->assertStringContainsString('Siswa Submitted CSV', $csvContent);
        $this->assertStringNotContainsString('Siswa Graded CSV', $csvContent);

        // Teacher export filtered by search q
        $resSearch = $this->actingAs($teacher)->get('/reports/export?q=Graded');
        $resSearch->assertOk();
        $csvSearch = $resSearch->streamedContent();
        $this->assertStringContainsString('Siswa Graded CSV', $csvSearch);
        $this->assertStringNotContainsString('Siswa Submitted CSV', $csvSearch);
    }

    public function test_report_detail_page_enforces_rbac_and_school_tenancy(): void
    {
        $schoolA = School::create([
            'npsn' => '20200212',
            'name' => 'SMK Detail A',
            'slug' => 'smk-detail-a',
            'status' => 'active',
        ]);
        $schoolB = School::create([
            'npsn' => '20200213',
            'name' => 'SMK Detail B',
            'slug' => 'smk-detail-b',
            'status' => 'active',
        ]);

        $teacherA = User::factory()->create(['role' => 'guru', 'school_id' => $schoolA->id]);
        $teacherB = User::factory()->create(['role' => 'guru', 'school_id' => $schoolB->id]);
        $classroomA = Classroom::create([
            'school_id' => $schoolA->id,
            'name' => 'XII ATPH Detail',
            'grade_level' => 12,
            'major' => 'ATPH',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacherA->id,
        ]);
        $studentA1 = User::factory()->create(['role' => 'siswa', 'school_id' => $schoolA->id, 'name' => 'Siswa Pemilik']);
        UserProfile::create([
            'user_id' => $studentA1->id,
            'type' => 'siswa',
            'classroom_id' => $classroomA->id,
        ]);
        $studentA2 = User::factory()->create(['role' => 'siswa', 'school_id' => $schoolA->id, 'name' => 'Siswa Lain']);
        $superuser = User::factory()->create(['role' => 'superuser']);

        $module = ModulePracticum::create([
            'meeting_number' => 8,
            'title' => 'Irigasi Tetes Presisi',
            'duration_minutes' => 90,
            'lks_questions' => [
                ['id' => 'q1', 'question' => 'Berapa nilai lengas optimal?'],
            ],
            'rubric' => [
                ['id' => 'r1', 'name' => 'Analisis Sensor', 'weight' => 100],
            ],
        ]);

        $report = StudentReport::create([
            'user_id' => $studentA1->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => ['q1' => 'Sekitar 60% untuk media tanam cabai'],
            'telemetry_snapshot' => [
                'has_telemetry' => true,
                'ph' => 6.4,
                'humidity' => 61.2,
                'ec' => 1350,
                'provenance' => 'hardware',
            ],
        ]);

        // Guest redirected
        $this->get('/reports/'.$report->id)->assertRedirect('/login');

        // Owner student can view
        $ownRes = $this->actingAs($studentA1)->get('/reports/'.$report->id);
        $ownRes->assertOk();
        $ownRes->assertSee('Berapa nilai lengas optimal?');
        $ownRes->assertSee('Sekitar 60% untuk media tanam cabai');

        // Another student in same school is forbidden
        $this->actingAs($studentA2)->get('/reports/'.$report->id)->assertStatus(403);

        // Teacher in same school can view
        $this->actingAs($teacherA)->get('/reports/'.$report->id)->assertOk();

        // Cross-school teacher is forbidden
        $this->actingAs($teacherB)->get('/reports/'.$report->id)->assertStatus(403);

        // Superuser can view
        $this->actingAs($superuser)->get('/reports/'.$report->id)->assertOk();
    }

    public function test_teacher_can_grade_and_request_revision_from_reports_hub_with_tenancy_guard(): void
    {
        $schoolA = School::create([
            'npsn' => '20200214',
            'name' => 'SMK Nilai A',
            'slug' => 'smk-nilai-a',
            'status' => 'active',
        ]);
        $schoolB = School::create([
            'npsn' => '20200215',
            'name' => 'SMK Nilai B',
            'slug' => 'smk-nilai-b',
            'status' => 'active',
        ]);

        $teacherA = User::factory()->create(['role' => 'guru', 'school_id' => $schoolA->id]);
        $teacherB = User::factory()->create(['role' => 'guru', 'school_id' => $schoolB->id]);
        $classroomA = Classroom::create([
            'school_id' => $schoolA->id,
            'name' => 'XII ATPH Nilai',
            'grade_level' => 12,
            'major' => 'ATPH',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacherA->id,
        ]);
        $studentA = User::factory()->create(['role' => 'siswa', 'school_id' => $schoolA->id]);
        UserProfile::create([
            'user_id' => $studentA->id,
            'type' => 'siswa',
            'classroom_id' => $classroomA->id,
        ]);

        $module = ModulePracticum::create([
            'meeting_number' => 9,
            'title' => 'Kalibrasi EC Meter',
            'duration_minutes' => 90,
            'rubric' => [
                ['id' => 'asp1', 'name' => 'Akurasi Kalibrasi', 'weight' => 50],
                ['id' => 'asp2', 'name' => 'Analisis LKS', 'weight' => 50],
            ],
        ]);

        $report = StudentReport::create([
            'user_id' => $studentA->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => ['q1' => 'Hasil kalibrasi 1413 uS/cm'],
        ]);

        // Student and cross-school teacher cannot grade or request revision
        $this->actingAs($studentA)->post("/reports/{$report->id}/grade", [
            'rubric_scores' => ['asp1' => 4, 'asp2' => 4],
        ])->assertStatus(403);

        $this->actingAs($teacherB)->post("/reports/{$report->id}/grade", [
            'rubric_scores' => ['asp1' => 4, 'asp2' => 4],
        ])->assertStatus(403);

        $this->actingAs($teacherB)->post("/reports/{$report->id}/request-revision", [
            'instructions' => 'Harusnya ditolak lintas sekolah',
        ])->assertStatus(403);

        // Same-school teacher grades report: score 4 (100%) * 50% + score 3 (85%) * 50% = 92.5
        $gradeRes = $this->actingAs($teacherA)->post("/reports/{$report->id}/grade", [
            'rubric_scores' => ['asp1' => 4, 'asp2' => 3],
            'teacher_feedback' => 'Bagus, pembacaan sensor akurat.',
        ]);
        $gradeRes->assertRedirect("/reports/{$report->id}");

        $report->refresh();
        $this->assertSame('graded', $report->status);
        $this->assertEquals(92.50, (float) $report->final_grade);
        $this->assertDatabaseHas('grade_history', [
            'student_report_id' => $report->id,
            'graded_by' => $teacherA->id,
            'transition' => 'initial_grade',
        ]);

        // Same-school teacher requests revision
        $revRes = $this->actingAs($teacherA)->post("/reports/{$report->id}/request-revision", [
            'instructions' => 'Lampirkan perhitungan konversi EC ke ppm.',
        ]);
        $revRes->assertRedirect("/reports/{$report->id}");

        $report->refresh();
        $this->assertSame('revision', $report->status);
        $this->assertSame('Lampirkan perhitungan konversi EC ke ppm.', $report->teacher_feedback);
    }
}
