<?php

namespace Tests\Feature;

use App\Actions\Practicum\GradeStudentReportAction;
use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Device;
use App\Models\ModulePracticum;
use App\Models\School;
use App\Models\StudentGroup;
use App\Models\StudentReport;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Models\UserProfile;
use Carbon\Carbon;
use Database\Seeders\ModulePracticumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ModuleWorksheetGroupAndGradingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $guruA;

    private User $guruOther;

    private Classroom $classA;

    private Classroom $classOther;

    private Device $deviceA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ModulePracticumSeeder::class);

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
            'name' => 'Guru Pembimbing A',
        ]);
        $this->guruOther = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->school->id,
            'name' => 'Guru Kelas Lain',
        ]);

        $this->classA = Classroom::create([
            'school_id' => $this->school->id,
            'department_id' => $department->id,
            'name' => 'XI ATPH 1',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $this->guruA->id,
        ]);
        $this->classOther = Classroom::create([
            'school_id' => $this->school->id,
            'department_id' => $department->id,
            'name' => 'XI ATPH 2',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $this->guruOther->id,
        ]);

        $this->deviceA = Device::create([
            'school_id' => $this->school->id,
            'code' => 'BITANIC-TK-TEST-01',
            'name' => 'Meja Trainer Uji 01',
            'connection_type' => 'wifi',
            'is_active' => true,
        ]);
    }

    public function test_seeder_configures_12_modules_with_individual_default_k3_gate_and_teacher_guide(): void
    {
        $modules = ModulePracticum::where('is_global', true)->orderBy('meeting_number')->get();

        $this->assertCount(12, $modules);
        foreach ($modules as $module) {
            $this->assertSame('individual', $module->submission_mode);
            $this->assertTrue($module->usesK3Gate());
            $this->assertNotEmpty($module->safety_checklist);
            $this->assertNotEmpty($module->worksheet_schema);
            $this->assertNotEmpty($module->teacher_guide);
            $this->assertNotEmpty($module->teacher_guide['answer_keys'] ?? []);
        }
    }

    public function test_lks_submission_is_locked_to_students_and_teacher_guide_is_hidden_from_students(): void
    {
        $module = ModulePracticum::where('meeting_number', 5)->firstOrFail();

        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $this->school->id]);
        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $this->classA->id,
        ]);

        $admin = User::factory()->create(['role' => 'admin_sekolah', 'school_id' => $this->school->id]);

        // Non-students cannot post LKS submissions
        $this->actingAs($this->guruA)
            ->post(route('modules.submit-lks', $module->id), ['lks_answers' => ['q1' => 'test']])
            ->assertForbidden();
        $this->actingAs($admin)
            ->post(route('modules.submit-report', $module->id), ['lks_answers' => ['q1' => 'test']])
            ->assertForbidden();

        // Guru sees read-only preview + exclusive teacher_guide
        $guruView = $this->actingAs($this->guruA)->get(route('modules.show', ['id' => $module->id, 'tab' => 'lks']));
        $guruView->assertOk();
        $guruView->assertSee('Pratinjau Format LKS (Khusus Pengajar)');
        $guruView->assertSee('Panduan Persiapan & Kunci Acuan Guru');
        $guruView->assertSee($module->teacher_guide['target_notes']);

        // Student does NOT see teacher_guide / answer keys
        $studentView = $this->actingAs($student)->get(route('modules.show', ['id' => $module->id, 'tab' => 'lks']));
        $studentView->assertOk();
        $studentView->assertDontSee('Panduan Persiapan & Kunci Acuan Guru');
        $studentView->assertDontSee($module->teacher_guide['target_notes']);
    }

    public function test_student_can_save_draft_validate_k3_checklist_and_submit_structured_lks_in_individual_mode(): void
    {
        Storage::fake('public');

        $nowWib = Carbon::now('Asia/Jakarta')->setTime(10, 0);
        $this->travelTo($nowWib->copy()->setTimezone('UTC'));

        $module = ModulePracticum::where('meeting_number', 5)->firstOrFail();

        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $this->school->id]);
        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $this->classA->id,
            'assigned_kit_id' => $this->deviceA->code,
        ]);

        $schedule = ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'device_id' => $this->deviceA->id,
            'module_practicum_id' => $module->id,
            'title' => 'Praktikum Modul 5',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => '09:00',
            'end_time' => '11:30',
        ]);

        TelemetryReading::create([
            'device_id' => $this->deviceA->id,
            'provenance' => 'hardware',
            'nitrogen' => 52.0,
            'phosphorus' => 28.0,
            'potassium' => 115.0,
            'ph' => 6.4,
            'ec' => 1320.0,
            'temperature' => 25.5,
            'humidity' => 62.0,
            'recorded_at' => $nowWib->copy()->setTime(9, 45)->setTimezone('UTC'),
        ]);

        // 1. Save Draft without creating an immutable attempt
        $draftRes = $this->actingAs($student)->post(route('modules.submit-lks', $module->id), [
            'submission_intent' => 'draft',
            'activity_schedule_id' => $schedule->id,
            'device_id' => $this->deviceA->id,
            'safety_checked_items' => [0, 1],
            'log_entries' => [
                'rows' => [
                    ['id_repl' => 'T01-K R1', 'n' => '52', 'p' => '28', 'k' => '115', 'ph' => '6.4', 'ec' => '1320', 'suhu' => '25.5', 'moisture' => '62.0'],
                ],
                'calculations' => [
                    ['parameter' => 'Rerata pH', 'formula' => '(6.4)/1', 'result' => '6.4 pH'],
                ],
            ],
            'lks_answers' => ['q1' => 'Draft jawaban awal'],
        ]);
        $draftRes->assertRedirect(route('modules.show', ['id' => $module->id, 'tab' => 'lks']));

        $report = StudentReport::where('user_id', $student->id)->where('module_id', $module->id)->firstOrFail();
        $this->assertSame('draft', $report->status);
        $this->assertSame(0, $report->attempt_count);
        $this->assertCount(0, $report->attempts);

        // 2. Final submit fails if enforce_safety_checklist is set and not all items are checked
        $failK3 = $this->actingAs($student)->post(route('modules.submit-lks', $module->id), [
            'submission_intent' => 'submit',
            'enforce_safety_checklist' => '1',
            'safety_checked_items' => [0, 1],
            'lks_answers' => ['q1' => 'Jawaban 1', 'q2' => 'Jawaban 2'],
        ]);
        $failK3->assertSessionHasErrors('safety_checked_items');

        // 3. Final submit with full K3 checklist, structured log, calculations, conclusion, photo, link
        $allSafetyIndices = array_keys($module->safety_checklist);
        $photo = UploadedFile::fake()->image('sensor_log.jpg', 640, 480);

        $submitRes = $this->actingAs($student)->post(route('modules.submit-lks', $module->id), [
            'submission_intent' => 'submit',
            'enforce_safety_checklist' => '1',
            'activity_schedule_id' => $schedule->id,
            'device_id' => $this->deviceA->id,
            'safety_checked_items' => $allSafetyIndices,
            'log_entries' => [
                'rows' => [
                    ['id_repl' => 'T01-K R1', 'n' => '52', 'p' => '28', 'k' => '115', 'ph' => '6.4', 'ec' => '1320', 'suhu' => '25.5', 'moisture' => '62.0'],
                ],
                'calculations' => [
                    ['parameter' => 'Rerata pH', 'formula' => '(6.4)/1', 'result' => '6.4 pH'],
                ],
            ],
            'lks_answers' => [
                'q1' => 'Kadar lengas memengaruhi kontak elektroda terhadap ion larutan tanah.',
                'q2' => 'Tanpa satuan, angka tidak dapat dibandingkan antar alat maupun standar.',
            ],
            'conclusion_data' => [
                'main_findings' => 'Sensor mencatat pH 6.4 dan EC 1320 µS/cm pada media lembap.',
                'limitations' => 'Pengujian NPK sensor bersifat estimasi kualitatif.',
                'follow_up' => 'Uji kalibrasi buffer pH 7.0 sebelum pertemuan berikut.',
            ],
            'evidence_photos' => [$photo],
            'evidence_link' => 'https://example.com/lampiran-lks',
        ]);
        $submitRes->assertRedirect(route('modules.show', ['id' => $module->id, 'tab' => 'lks']));

        $report->refresh();
        $this->assertSame('submitted', $report->status);
        $this->assertSame(1, $report->attempt_count);
        $this->assertCount(1, $report->attempts);
        $this->assertCount(count($allSafetyIndices), $report->safety_checked_items['checked'] ?? []);
        $this->assertCount(1, $report->log_entries['rows'] ?? []);
        $this->assertSame('https://example.com/lampiran-lks', $report->evidence_files['link'] ?? null);
        $this->assertCount(1, $report->evidence_files['photos'] ?? []);
        Storage::disk('public')->assertExists($report->evidence_files['photos'][0]);
    }

    public function test_group_mode_allows_only_leader_to_submit_and_shares_report_with_group_members(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta')->setTime(10, 0);
        $this->travelTo($nowWib->copy()->setTimezone('UTC'));

        $module = ModulePracticum::where('meeting_number', 7)->firstOrFail();
        $module->update(['submission_mode' => 'group']);

        $leader = User::factory()->create(['role' => 'siswa', 'school_id' => $this->school->id, 'name' => 'Ketua Budi']);
        $member = User::factory()->create(['role' => 'siswa', 'school_id' => $this->school->id, 'name' => 'Anggota Siti']);
        $outsider = User::factory()->create(['role' => 'siswa', 'school_id' => $this->school->id, 'name' => 'Siswa Kelompok Lain']);

        $group1 = StudentGroup::create([
            'classroom_id' => $this->classA->id,
            'name' => 'Kelompok Hidroponik 1',
            'leader_id' => $leader->id,
        ]);
        $group2 = StudentGroup::create([
            'classroom_id' => $this->classA->id,
            'name' => 'Kelompok Hidroponik 2',
            'leader_id' => $outsider->id,
        ]);

        UserProfile::create(['user_id' => $leader->id, 'type' => 'siswa', 'classroom_id' => $this->classA->id, 'student_group_id' => $group1->id]);
        UserProfile::create(['user_id' => $member->id, 'type' => 'siswa', 'classroom_id' => $this->classA->id, 'student_group_id' => $group1->id]);
        UserProfile::create(['user_id' => $outsider->id, 'type' => 'siswa', 'classroom_id' => $this->classA->id, 'student_group_id' => $group2->id]);

        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'device_id' => $this->deviceA->id,
            'module_practicum_id' => $module->id,
            'title' => 'Praktikum Kelompok 7',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => '08:00',
            'end_time' => '12:00',
        ]);

        // Member non-leader sees notice and is blocked on POST
        $this->actingAs($member)
            ->get(route('modules.show', ['id' => $module->id, 'tab' => 'lks']))
            ->assertOk()
            ->assertSee('dilakukan oleh Ketua Kelompok')
            ->assertSee('Ketua Budi');

        $this->actingAs($member)
            ->post(route('modules.submit-lks', $module->id), [
                'lks_answers' => ['q1' => 'Dikirim anggota bukan ketua'],
            ])
            ->assertForbidden();

        // Leader submits group report cleanly
        $this->actingAs($leader)
            ->post(route('modules.submit-lks', $module->id), [
                'lks_answers' => ['q1' => 'Laporan resmi dari Ketua Kelompok'],
            ])
            ->assertRedirect(route('modules.show', ['id' => $module->id, 'tab' => 'lks']));

        $groupReport = StudentReport::where('module_id', $module->id)
            ->where('student_group_id', $group1->id)
            ->firstOrFail();

        // Member can view shared group report in /reports and /reports/{id}; outsider is forbidden
        $this->actingAs($member)->get(route('reports.index'))->assertOk()->assertSee('Kelompok Hidroponik 1');
        $this->actingAs($member)->get(route('reports.show', $groupReport->id))->assertOk()->assertSee('Laporan resmi dari Ketua Kelompok');
        $this->actingAs($outsider)->get(route('reports.show', $groupReport->id))->assertForbidden();
    }

    public function test_grading_enforces_55_70_85_100_scale_kktp_75_k3_gate_and_homeroom_scoping(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta')->setTime(10, 0);
        $this->travelTo($nowWib->copy()->setTimezone('UTC'));

        $module = ModulePracticum::where('meeting_number', 5)->firstOrFail();
        // Rubric weights on meeting 5: r1=25 (K3 gate), r2=30, r3=25, r4=20

        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $this->school->id, 'name' => 'Praktikan K3']);
        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $this->classA->id,
        ]);

        $report = StudentReport::create([
            'user_id' => $student->id,
            'module_id' => $module->id,
            'device_id' => $this->deviceA->id,
            'status' => 'submitted',
            'safety_checked_items' => ['checked' => [0, 1, 2, 3], 'total' => 4],
            'lks_answers' => ['q1' => 'Jawaban analisis', 'q2' => 'Pentingnya satuan'],
            'conclusion_data' => ['main_findings' => 'Temuan media stabil'],
            'attempt_count' => 1,
        ]);

        // Non-homeroom teacher cannot view or grade
        $this->actingAs($this->guruOther)->get(route('reports.show', $report->id))->assertForbidden();
        $this->actingAs($this->guruOther)->post(route('reports.grade', $report->id), [
            'rubric_scores' => ['r1' => 4, 'r2' => 4, 'r3' => 4, 'r4' => 4],
        ])->assertForbidden();

        // Homeroom teacher sees verification assistant & collapsible teacher guide on /reports/{id}
        $detail = $this->actingAs($this->guruA)->get(route('reports.show', $report->id));
        $detail->assertOk();
        $detail->assertSee('Asisten Verifikasi Kelengkapan LKS');
        $detail->assertSee('Lihat Acuan Jawaban Guru');

        // 1. K3 Gate failed: r1=1 (55%), r2..r4=4 (100%) => raw = 88.75, capped to 69.00 & not_competent_k3
        $this->actingAs($this->guruA)->post(route('reports.grade', $report->id), [
            'rubric_scores' => ['r1' => 1, 'r2' => 4, 'r3' => 4, 'r4' => 4],
            'teacher_feedback' => 'Wajib mengulang praktik K3 listrik-air.',
        ])->assertRedirect(route('reports.show', $report->id));

        $report->refresh();
        $this->assertFalse((bool) $report->k3_passed);
        $this->assertSame('not_competent_k3', $report->competency_status);
        $this->assertEquals(GradeStudentReportAction::K3_FAIL_GRADE_CAP, (float) $report->final_grade);

        // 2. Below KKTP 75 without K3 fail: r1..r4 = 2 (70%) => 70.00 & needs_guidance
        $this->actingAs($this->guruA)->post(route('reports.grade', $report->id), [
            'rubric_scores' => ['r1' => 2, 'r2' => 2, 'r3' => 2, 'r4' => 2],
            'teacher_feedback' => 'Sudah patuh K3 namun analisis masih perlu bimbingan.',
        ])->assertRedirect(route('reports.show', $report->id));

        $report->refresh();
        $this->assertTrue((bool) $report->k3_passed);
        $this->assertSame('needs_guidance', $report->competency_status);
        $this->assertEquals(70.0, (float) $report->final_grade);

        // 3. Passing KKTP >= 75: r1=3(85)*0.25 + r2=3(85)*0.30 + r3=2(70)*0.25 + r4=3(85)*0.20 = 81.25
        $this->actingAs($this->guruA)->post(route('reports.grade', $report->id), [
            'rubric_scores' => ['r1' => 3, 'r2' => 3, 'r3' => 2, 'r4' => 3],
            'teacher_feedback' => 'Kompeten.',
        ])->assertRedirect(route('reports.show', $report->id));

        $report->refresh();
        $this->assertTrue((bool) $report->k3_passed);
        $this->assertSame('competent', $report->competency_status);
        $this->assertEquals(81.25, (float) $report->final_grade);
        $this->assertCount(3, $report->gradeHistory);
    }
}
