<?php

namespace Tests\Feature;

use App\Actions\Practicum\SubmitStudentReportAction;
use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\ModulePracticum;
use App\Models\ScheduleParticipant;
use App\Models\School;
use App\Models\StudentReport;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Models\UserProfile;
use Carbon\Carbon;
use Database\Seeders\ModulePracticumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LksAllocationAndEvidenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ModulePracticumSeeder::class);
    }

    private function scheduleModuleForStudent(User $student, ModulePracticum $module, ?Device $device = null, bool $withClassroom = true): ActivitySchedule
    {
        $classroomId = null;
        if ($withClassroom) {
            $classroom = Classroom::create([
                'school_id' => $student->school_id,
                'name' => 'XI ATPH LKS '.$student->id,
                'academic_year' => '2026/2027',
            ]);
            $classroomId = $classroom->id;
            UserProfile::updateOrCreate(
                ['user_id' => $student->id],
                ['type' => 'siswa', 'classroom_id' => $classroomId]
            );
        }

        $schedule = ActivitySchedule::create([
            'school_id' => $student->school_id,
            'classroom_id' => $classroomId,
            'module_practicum_id' => $module->id,
            'device_id' => $device?->id,
            'title' => 'Jadwal Praktikum '.$module->id,
            'activity_date' => now('Asia/Jakarta')->toDateString(),
            'start_time' => '00:00',
            'end_time' => '23:59',
        ]);

        if (! $withClassroom) {
            ScheduleParticipant::create([
                'activity_schedule_id' => $schedule->id,
                'user_id' => $student->id,
                'role' => 'siswa',
            ]);
        }

        return $schedule;
    }

    public function test_unallocated_student_cannot_cherry_pick_arbitrary_device_telemetry(): void
    {
        $student = User::factory()->create(['role' => 'siswa']);
        $device = Device::create([
            'school_id' => $student->school_id,
            'code' => 'TK-UNALLOCATED-01',
            'name' => 'Meja Tak Dialokasikan',
            'is_active' => true,
        ]);
        $module = ModulePracticum::firstOrFail();
        $this->scheduleModuleForStudent($student, $module);

        // Student has no allocated kit in profile and no device on schedule
        $response = $this->actingAs($student)->post(route('modules.submit-lks', $module->id), [
            'device_id' => $device->id,
            'lks_answers' => ['q1' => 'Mencoba ambil data meja lab sembarangan'],
        ]);

        $response->assertSessionHasErrors('device_id');
    }

    public function test_student_without_profile_cannot_cherry_pick_any_device(): void
    {
        $student = User::factory()->create(['role' => 'siswa']);
        $device = Device::create(['school_id' => $student->school_id, 'code' => 'TK-NO-PROFILE', 'name' => 'Meja Lain', 'is_active' => true]);
        $module = ModulePracticum::firstOrFail();
        $this->scheduleModuleForStudent($student, $module, null, false);

        $response = $this->actingAs($student)->post(route('modules.submit-lks', $module->id), [
            'device_id' => $device->id,
            'lks_answers' => ['q1' => 'Tanpa alokasi profil'],
        ]);

        $response->assertSessionHasErrors('device_id');
        $this->assertDatabaseMissing('student_reports', ['user_id' => $student->id, 'module_id' => $module->id]);
    }

    public function test_explicit_future_schedule_is_rejected_before_its_scheduled_date(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta')->setTime(14, 0);
        $this->travelTo($nowWib->copy()->setTimezone('UTC'));
        $student = User::factory()->create(['role' => 'siswa']);
        $device = Device::create(['school_id' => $student->school_id, 'code' => 'TK-SCHEDULE-TIME', 'name' => 'Meja Jadwal', 'is_active' => true]);
        $module = ModulePracticum::firstOrFail();

        // Student has one opened schedule today so module gate passes
        $this->scheduleModuleForStudent($student, $module, $device);

        // Explicit future schedule cannot be submitted early
        $futureSchedule = ActivitySchedule::create([
            'school_id' => $student->school_id,
            'module_practicum_id' => $module->id,
            'device_id' => $device->id,
            'title' => 'Praktikum besok',
            'activity_date' => $nowWib->copy()->addDay()->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
        ]);
        ScheduleParticipant::create([
            'activity_schedule_id' => $futureSchedule->id,
            'user_id' => $student->id,
            'role' => 'siswa',
        ]);

        $response = $this->actingAs($student)->post(route('modules.submit-lks', $module->id), [
            'activity_schedule_id' => $futureSchedule->id,
            'device_id' => $device->id,
            'lks_answers' => ['q1' => 'Jadwal belum dimulai'],
        ]);

        $response->assertSessionHasErrors('activity_schedule_id');
    }

    public function test_student_cannot_submit_foreign_evidence_reading_id(): void
    {
        $student = User::factory()->create(['role' => 'siswa']);
        $kit1 = Device::create(['school_id' => $student->school_id, 'code' => 'TK-MY-KIT', 'name' => 'Meja Saya', 'is_active' => true]);
        $kit2 = Device::create(['school_id' => $student->school_id, 'code' => 'TK-OTHER-KIT', 'name' => 'Meja Orang Lain', 'is_active' => true]);

        $module = ModulePracticum::firstOrFail();
        $this->scheduleModuleForStudent($student, $module, $kit1);
        UserProfile::where('user_id', $student->id)->update(['assigned_kit_id' => 'TK-MY-KIT']);

        $foreignReading = TelemetryReading::create([
            'device_id' => $kit2->id,
            'ph' => 7.1,
            'temperature' => 26.0,
            'humidity' => 60.0,
            'ec' => 1500,
            'nitrogen' => 45,
            'phosphorus' => 30,
            'potassium' => 120,
            'recorded_at' => now(),
        ]);

        $response = $this->actingAs($student)->post(route('modules.submit-lks', $module->id), [
            'device_id' => $kit1->id,
            'evidence_reading_id' => $foreignReading->id,
            'lks_answers' => ['q1' => 'Mencoba injeksi reading ID meja lain'],
        ]);

        $response->assertSessionHasErrors('evidence_reading_id');
    }

    public function test_unallocated_student_without_device_submits_honest_empty_snapshot(): void
    {
        $student = User::factory()->create(['role' => 'siswa']);
        $module = ModulePracticum::firstOrFail();
        $this->scheduleModuleForStudent($student, $module);

        $response = $this->actingAs($student)->post(route('modules.submit-lks', $module->id), [
            'lks_answers' => ['q1' => 'Laporan teori tanpa hardware kit'],
        ]);

        $response->assertRedirect(route('modules.show', ['id' => $module->id, 'tab' => 'lks']));
        $report = StudentReport::where('user_id', $student->id)->where('module_id', $module->id)->firstOrFail();

        $this->assertNull($report->device_id);
        $this->assertNull($report->evidence_reading_id);
        $this->assertFalse($report->telemetry_snapshot['has_telemetry']);
        $this->assertStringContainsString('belum memiliki alokasi meja', $report->telemetry_snapshot['message']);
    }

    public function test_student_without_profile_or_schedule_does_not_get_a_fallback_device(): void
    {
        $student = User::factory()->create(['role' => 'siswa']);
        Device::create(['school_id' => $student->school_id, 'code' => 'TK-FALLBACK', 'name' => 'Meja Bukan Alokasi', 'is_active' => true]);
        $module = ModulePracticum::firstOrFail();
        $this->scheduleModuleForStudent($student, $module, null, false);

        $response = $this->actingAs($student)->post(route('modules.submit-lks', $module->id), [
            'lks_answers' => ['q1' => 'Laporan tanpa alokasi resmi'],
        ]);

        $response->assertRedirect(route('modules.show', ['id' => $module->id, 'tab' => 'lks']));
        $report = StudentReport::where('user_id', $student->id)->where('module_id', $module->id)->firstOrFail();

        $this->assertNull($report->device_id);
        $this->assertNull($report->evidence_reading_id);
        $this->assertFalse($report->telemetry_snapshot['has_telemetry']);
    }

    public function test_partial_sensor_snapshot_preserves_nulls_and_real_zero_values(): void
    {
        $student = User::factory()->create(['role' => 'siswa']);
        $device = Device::create(['school_id' => $student->school_id, 'code' => 'TK-PARTIAL-SNAPSHOT', 'name' => 'Meja Partial', 'is_active' => true]);
        $module = ModulePracticum::firstOrFail();
        $this->scheduleModuleForStudent($student, $module, $device);
        UserProfile::where('user_id', $student->id)->update(['assigned_kit_id' => $device->code]);
        $reading = TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'simulation',
            'nitrogen' => 0,
            'phosphorus' => null,
            'potassium' => 12.5,
            'ec' => null,
            'ph' => 6.4,
            'temperature' => null,
            'humidity' => 0,
            'recorded_at' => now(),
        ]);

        $report = app(SubmitStudentReportAction::class)->execute(
            $student,
            $module,
            [
                'device_id' => $device->id,
                'evidence_reading_id' => $reading->id,
                'lks_answers' => ['q1' => 'Mencatat telemetri yang sebagian tersedia'],
            ]
        );

        $snapshot = $report->telemetry_snapshot;
        $this->assertSame(0.0, (float) $snapshot['nitrogen']);
        $this->assertNull($snapshot['phosphorus']);
        $this->assertSame(12.5, (float) $snapshot['potassium']);
        $this->assertNull($snapshot['ec']);
        $this->assertSame(6.4, (float) $snapshot['ph']);
        $this->assertNull($snapshot['temperature']);
        $this->assertSame(0.0, (float) $snapshot['humidity']);
        $this->assertSame('simulation', $snapshot['provenance']);
    }

    public function test_missing_reading_provenance_is_not_invented_as_hardware(): void
    {
        $student = User::factory()->create(['role' => 'siswa']);
        $device = Device::create(['school_id' => $student->school_id, 'code' => 'TK-FIXTURE-PROVENANCE', 'name' => 'Meja Fixture', 'is_active' => true]);
        $module = ModulePracticum::firstOrFail();
        $this->scheduleModuleForStudent($student, $module, $device);
        UserProfile::where('user_id', $student->id)->update(['assigned_kit_id' => $device->code]);
        $reading = TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'fixture',
            'ph' => 6.1,
            'recorded_at' => now(),
        ]);

        $report = app(SubmitStudentReportAction::class)->execute(
            $student,
            $module,
            [
                'device_id' => $device->id,
                'evidence_reading_id' => $reading->id,
                'lks_answers' => ['q1' => 'Provenance fixture'],
            ]
        );

        $this->assertSame('fixture', $report->telemetry_snapshot['provenance']);
        $this->assertNotEquals('hardware', $report->telemetry_snapshot['provenance']);
    }

    public function test_scheduled_evidence_requires_timestamp_inside_current_practicum_window(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta')->setTime(10, 30);
        $this->travelTo($nowWib->copy()->setTimezone('UTC'));
        $student = User::factory()->create(['role' => 'siswa']);
        $device = Device::create(['school_id' => $student->school_id, 'code' => 'TK-WINDOW-EVIDENCE', 'name' => 'Meja Window', 'is_active' => true]);
        $module = ModulePracticum::firstOrFail();
        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'assigned_kit_id' => $device->code,
        ]);
        $schedule = ActivitySchedule::create([
            'school_id' => $student->school_id,
            'module_practicum_id' => $module->id,
            'device_id' => $device->id,
            'title' => 'Sesi aktif',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
        ]);
        ScheduleParticipant::create([
            'activity_schedule_id' => $schedule->id,
            'user_id' => $student->id,
            'role' => 'siswa',
        ]);
        $reading = TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'hardware',
            'ph' => 6.3,
            'recorded_at' => $nowWib->copy()->setTime(8, 59)->setTimezone('UTC'),
        ]);

        $response = $this->actingAs($student)->post(route('modules.submit-lks', $module->id), [
            'device_id' => $device->id,
            'activity_schedule_id' => $schedule->id,
            'evidence_reading_id' => $reading->id,
            'lks_answers' => ['q1' => 'Evidence before session'],
        ]);

        $response->assertSessionHasErrors('evidence_reading_id');
        $this->assertDatabaseMissing('student_reports', [
            'user_id' => $student->id,
            'module_id' => $module->id,
        ]);
    }

    public function test_cross_school_evidence_reading_is_strictly_rejected(): void
    {
        $schoolA = School::create([
            'npsn' => '20200991',
            'name' => 'SMK Pertanian A',
            'slug' => 'smk-pertanian-a',
            'status' => 'active',
        ]);
        $schoolB = School::create([
            'npsn' => '20200992',
            'name' => 'SMK Pertanian B',
            'slug' => 'smk-pertanian-b',
            'status' => 'active',
        ]);

        $studentA = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $schoolA->id,
        ]);
        $kitA = Device::create([
            'school_id' => $schoolA->id,
            'code' => 'TK-SCHOOL-A',
            'name' => 'Meja Sekolah A',
            'is_active' => true,
        ]);
        $kitB = Device::create([
            'school_id' => $schoolB->id,
            'code' => 'TK-SCHOOL-B',
            'name' => 'Meja Sekolah B',
            'is_active' => true,
        ]);
        $module = ModulePracticum::firstOrFail();
        $this->scheduleModuleForStudent($studentA, $module, $kitA);
        UserProfile::where('user_id', $studentA->id)->update(['assigned_kit_id' => $kitA->code]);

        $foreignReading = TelemetryReading::create([
            'device_id' => $kitB->id,
            'provenance' => 'hardware',
            'ph' => 7.0,
            'recorded_at' => now(),
        ]);

        $response = $this->actingAs($studentA)->post(route('modules.submit-lks', $module->id), [
            'device_id' => $kitA->id,
            'evidence_reading_id' => $foreignReading->id,
            'lks_answers' => ['q1' => 'Mencoba injeksi telemetri sekolah lain'],
        ]);

        $response->assertSessionHasErrors('evidence_reading_id');
    }
}
