<?php

namespace Tests\Feature;

use App\Actions\Practicum\SubmitStudentReportAction;
use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\Media;
use App\Models\ModulePracticum;
use App\Models\School;
use App\Models\StudentGroup;
use App\Models\StudentReport;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\Academic\ScheduleContextResolver;
use App\Services\PlantConditionEvaluator;
use Carbon\Carbon;
use Database\Seeders\ModulePracticumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduleCrossModuleIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ModulePracticumSeeder::class);
    }

    public function test_schedule_context_resolver_matches_student_by_classroom_and_group_and_isolates_foreign_schools(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta')->setTime(9, 30);
        $this->travelTo($nowWib->copy()->setTimezone('UTC'));

        $schoolA = School::create(['npsn' => '30300101', 'name' => 'SMK Tani A', 'slug' => 'smk-tani-a', 'status' => 'active']);
        $schoolB = School::create(['npsn' => '30300102', 'name' => 'SMK Tani B', 'slug' => 'smk-tani-b', 'status' => 'active']);

        $classA1 = Classroom::create(['school_id' => $schoolA->id, 'name' => 'XI ATPH 1']);
        $group1 = StudentGroup::create(['school_id' => $schoolA->id, 'classroom_id' => $classA1->id, 'name' => 'Kelompok 1']);
        $group2 = StudentGroup::create(['school_id' => $schoolA->id, 'classroom_id' => $classA1->id, 'name' => 'Kelompok 2']);

        $kit1 = Device::create(['school_id' => $schoolA->id, 'code' => 'TK-INT-01', 'name' => 'Kit 1', 'is_active' => true]);
        $kit2 = Device::create(['school_id' => $schoolA->id, 'code' => 'TK-INT-02', 'name' => 'Kit 2', 'is_active' => true]);
        $kitForeign = Device::create(['school_id' => $schoolB->id, 'code' => 'TK-INT-B1', 'name' => 'Kit Foreign', 'is_active' => true]);

        $student1 = User::factory()->create(['role' => 'siswa', 'school_id' => $schoolA->id]);
        UserProfile::create([
            'user_id' => $student1->id,
            'type' => 'siswa',
            'classroom_id' => $classA1->id,
            'student_group_id' => $group1->id,
        ]);

        // Schedule for Kelompok 2 (must NOT match student1)
        $schedGroup2 = ActivitySchedule::create([
            'school_id' => $schoolA->id,
            'classroom_id' => $classA1->id,
            'student_group_id' => $group2->id,
            'device_id' => $kit2->id,
            'title' => 'Praktikum Kelompok 2',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => '09:00',
            'end_time' => '11:00',
        ]);

        // Schedule for Kelompok 1 (MUST match student1)
        $schedGroup1 = ActivitySchedule::create([
            'school_id' => $schoolA->id,
            'classroom_id' => $classA1->id,
            'student_group_id' => $group1->id,
            'device_id' => $kit1->id,
            'title' => 'Praktikum Kelompok 1',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => '09:00',
            'end_time' => '11:00',
        ]);

        // Foreign school schedule (must NEVER match)
        $schedForeign = ActivitySchedule::create([
            'school_id' => $schoolB->id,
            'device_id' => $kitForeign->id,
            'title' => 'Praktikum Sekolah Lain',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => '09:00',
            'end_time' => '11:00',
        ]);

        $resolver = app(ScheduleContextResolver::class);

        $this->assertTrue($resolver->studentMatchesSchedule($student1, $schedGroup1));
        $this->assertFalse($resolver->studentMatchesSchedule($student1, $schedGroup2));
        $this->assertFalse($resolver->studentMatchesSchedule($student1, $schedForeign));

        $activeForStudent = $resolver->findActiveNowForStudent($student1, null, $nowWib);
        $this->assertNotNull($activeForStudent);
        $this->assertEquals($schedGroup1->id, $activeForStudent->id);

        // Whole-class schedule (student_group_id = null) must also match student1
        $schedWholeClass = ActivitySchedule::create([
            'school_id' => $schoolA->id,
            'classroom_id' => $classA1->id,
            'student_group_id' => null,
            'device_id' => $kit2->id,
            'title' => 'Praktikum Seluruh Kelas',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => '13:00',
            'end_time' => '15:00',
        ]);

        $this->assertTrue($resolver->studentMatchesSchedule($student1, $schedWholeClass));
    }

    public function test_iot_monitoring_prioritizes_student_scheduled_device_and_renders_active_session_context(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta')->setTime(10, 0);
        $this->travelTo($nowWib->copy()->setTimezone('UTC'));

        $school = School::create(['npsn' => '30300201', 'name' => 'SMK Monitor', 'slug' => 'smk-monitor', 'status' => 'active']);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id, 'name' => 'Pak Hendra']);
        $classroom = Classroom::create(['school_id' => $school->id, 'name' => 'XII ATPH 2']);
        $group = StudentGroup::create(['school_id' => $school->id, 'classroom_id' => $classroom->id, 'name' => 'Kelompok Melati']);

        // First kit alphabetically (would normally be default)
        Device::create(['school_id' => $school->id, 'code' => 'TK-A01', 'name' => 'Meja Alpha', 'is_active' => true]);
        // Second kit assigned to student's active schedule
        $kitTarget = Device::create(['school_id' => $school->id, 'code' => 'TK-B02', 'name' => 'Meja Beta', 'is_active' => true]);

        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
        ]);

        $module = ModulePracticum::firstOrFail();

        $schedule = ActivitySchedule::create([
            'school_id' => $school->id,
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'device_id' => $kitTarget->id,
            'module_practicum_id' => $module->id,
            'title' => 'Pengukuran EC Larutan Nutrisi',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => '09:00',
            'end_time' => '11:00',
        ]);
        $schedule->participants()->create(['user_id' => $teacher->id, 'role' => 'guru']);

        $response = $this->actingAs($student)->get('/iot-monitoring');

        $response->assertOk();
        $response->assertViewHas('activeDevice', fn ($dev) => $dev && $dev->id === $kitTarget->id);
        $response->assertViewHas('activeDeviceSchedule', fn ($s) => $s && $s->id === $schedule->id);
        $response->assertSee('Praktikum: Pengukuran EC Larutan Nutrisi');
    }

    public function test_telemetry_history_filters_precisely_by_session_start_and_end_time_in_wib(): void
    {
        $school = School::create(['npsn' => '30300301', 'name' => 'SMK Telemetri', 'slug' => 'smk-telemetri', 'status' => 'active']);
        $teacher = User::factory()->create(['role' => 'admin_sekolah', 'school_id' => $school->id]);
        $device = Device::create(['school_id' => $school->id, 'code' => 'TK-TIME-01', 'name' => 'Meja Waktu', 'is_active' => true]);

        $dateStr = '2026-12-02';
        // Before session (07:30 WIB -> 00:30 UTC)
        TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'simulation',
            'ph' => 5.1,
            'recorded_at' => Carbon::createFromFormat('Y-m-d H:i:s', "{$dateStr} 07:30:00", 'Asia/Jakarta')->setTimezone('UTC'),
        ]);
        // Inside session (09:15 WIB -> 02:15 UTC)
        TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'simulation',
            'ph' => 6.5,
            'recorded_at' => Carbon::createFromFormat('Y-m-d H:i:s', "{$dateStr} 09:15:00", 'Asia/Jakarta')->setTimezone('UTC'),
        ]);
        // After session (11:30 WIB -> 04:30 UTC)
        TelemetryReading::create([
            'device_id' => $device->id,
            'provenance' => 'simulation',
            'ph' => 7.9,
            'recorded_at' => Carbon::createFromFormat('Y-m-d H:i:s', "{$dateStr} 11:30:00", 'Asia/Jakarta')->setTimezone('UTC'),
        ]);

        $response = $this->actingAs($teacher)->get(route('telemetry.history', [
            'device_id' => $device->id,
            'start_date' => $dateStr,
            'end_date' => $dateStr,
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]));

        $response->assertOk();
        $response->assertSee('08:00–10:00 (WIB)');
        $response->assertSee('6,5');
        $response->assertViewHas('readings', fn ($readings) => $readings->count() === 1 && (float) $readings->first()->ph === 6.5);

        // Fail-closed validation when start_time > end_time on same date
        $invalidResponse = $this->actingAs($teacher)->get(route('telemetry.history', [
            'device_id' => $device->id,
            'start_date' => $dateStr,
            'end_date' => $dateStr,
            'start_time' => '11:00',
            'end_time' => '08:00',
        ]));

        $invalidResponse->assertOk();
        $invalidResponse->assertSee('Jam mulai tidak boleh melebihi jam akhir');
        $invalidResponse->assertViewHas('readings', fn ($readings) => $readings->isEmpty());
    }

    public function test_reports_dashboard_and_classroom_workspace_expose_schedule_integrations(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta')->setTime(9, 30);
        $this->travelTo($nowWib->copy()->setTimezone('UTC'));

        $school = School::create(['npsn' => '30300401', 'name' => 'SMK Terintegrasi', 'slug' => 'smk-terintegrasi', 'status' => 'active']);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id, 'name' => 'Bu Sari']);
        $classTarget = Classroom::create([
            'school_id' => $school->id,
            'name' => 'X ATPH A',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $classOther = Classroom::create(['school_id' => $school->id, 'name' => 'X ATPH B']);
        $device = Device::create(['school_id' => $school->id, 'code' => 'TK-HUB-99', 'name' => 'Meja Terpadu', 'is_active' => true]);

        $student = User::factory()->create(['role' => 'siswa', 'school_id' => $school->id]);
        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'classroom_id' => $classTarget->id,
        ]);

        $module = ModulePracticum::firstOrFail();

        // Another class's earlier schedule today (must NOT appear on student's own dashboard KPI)
        ActivitySchedule::create([
            'school_id' => $school->id,
            'classroom_id' => $classOther->id,
            'device_id' => $device->id,
            'title' => 'Praktikum Kelas Sebelah',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => '07:00',
            'end_time' => '08:30',
        ]);

        $studentSchedule = ActivitySchedule::create([
            'school_id' => $school->id,
            'classroom_id' => $classTarget->id,
            'device_id' => $device->id,
            'module_practicum_id' => $module->id,
            'title' => 'Praktikum Kelas Target',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => '09:00',
            'end_time' => '11:00',
        ]);
        $studentSchedule->participants()->create(['user_id' => $teacher->id, 'role' => 'guru']);

        // Student can submit LKS via classroom match without explicit ScheduleParticipant row
        $report = app(SubmitStudentReportAction::class)->execute($student, $module, [
            'activity_schedule_id' => $studentSchedule->id,
            'lks_answers' => ['q1' => 'Pengamatan kelas X ATPH A'],
        ]);
        $this->assertInstanceOf(StudentReport::class, $report);
        $this->assertEquals($studentSchedule->id, $report->activity_schedule_id);

        // 1. Dashboard for student scopes KPI and today list to student's own schedule
        $dashRes = $this->actingAs($student)->get(route('dashboard'));
        $dashRes->assertOk();
        $dashRes->assertSee('Precision Agriculture Learning Path');
        $dashRes->assertViewHas('todaySchedule', fn ($s) => $s && $s->id === $studentSchedule->id);
        $dashRes->assertViewHas('todaySchedulesList', fn ($list) => $list->contains('id', $studentSchedule->id) && $list->doesntContain('title', 'Praktikum Kelas Sebelah'));

        // 2. Practicum reports page renders telemetry snapshot column & link
        $reportsRes = $this->actingAs($teacher)->get('/reports');
        $reportsRes->assertOk();
        $reportsRes->assertSee('Telemetri');

        // 3. Classroom workspace shows class weekly schedule
        $classRes = $this->actingAs($teacher)->get(route('classes.show', $classTarget->id));
        $classRes->assertOk();
        $classRes->assertSee('Jadwal Pekan Ini');
        $classRes->assertSee('Praktikum Kelas Target');
        $classRes->assertSee('Bu Sari');
    }

    public function test_dual_mode_planting_media_prioritizes_active_session_and_falls_back_to_permanent_device_plot(): void
    {
        $school = School::create(['npsn' => '30300501', 'name' => 'SMK Media Dual', 'slug' => 'smk-media-dual', 'status' => 'active']);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $device = Device::create(['school_id' => $school->id, 'code' => 'TK-DUAL-01', 'name' => 'Meja Dual', 'is_active' => true]);

        // Permanent device cycle plot (no schedule attached)
        $permanentPlot = Media::create([
            'school_id' => $school->id,
            'device_id' => $device->id,
            'activity_schedule_id' => null,
            'name' => 'Bedengan Permanen Cabai',
            'plants' => ['Cabai Merah Keriting'],
            'uploaded_by' => $teacher->id,
        ]);

        // Future/other session sample plot (created later, so higher ID!)
        $futureDate = Carbon::now('Asia/Jakarta')->addDay()->toDateString();
        $futureSchedule = ActivitySchedule::create([
            'school_id' => $school->id,
            'device_id' => $device->id,
            'title' => 'Sesi Uji Sampel Besok',
            'activity_date' => $futureDate,
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);
        $futurePlot = Media::create([
            'school_id' => $school->id,
            'device_id' => $device->id,
            'activity_schedule_id' => $futureSchedule->id,
            'name' => 'Tray Uji Sawi Besok',
            'plants' => ['Sawi Pakcoy'],
            'uploaded_by' => $teacher->id,
        ]);

        // Active session right now
        $nowWib = Carbon::now('Asia/Jakarta')->setTime(9, 30);
        $this->travelTo($nowWib->copy()->setTimezone('UTC'));

        $classroom = Classroom::create([
            'school_id' => $school->id,
            'name' => 'XI ATPH Sesi',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $activeSchedule = ActivitySchedule::create([
            'school_id' => $school->id,
            'classroom_id' => $classroom->id,
            'device_id' => $device->id,
            'title' => 'Sesi Uji Sampel Sekarang',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => '09:00',
            'end_time' => '11:00',
        ]);
        $sessionPlot = Media::create([
            'school_id' => $school->id,
            'device_id' => $device->id,
            'activity_schedule_id' => $activeSchedule->id,
            'name' => 'Tray Uji Tomat Sesi Aktif',
            'plants' => ['Tomat'],
            'uploaded_by' => $teacher->id,
        ]);

        $evaluator = app(PlantConditionEvaluator::class);

        // 1. Inside active session -> session plot overrides permanent plot
        $duringSession = $evaluator->resolveForDevice($device, null, $activeSchedule);
        $this->assertEquals($sessionPlot->id, $duringSession['media']?->id);
        $this->assertEquals('session', $duringSession['resolution_mode']);

        // Monitoring IoT shows session plot badge
        $monRes = $this->actingAs($teacher)->get('/iot-monitoring?device_id='.$device->id);
        $monRes->assertOk();
        $monRes->assertSee('Plot Khusus Sesi Aktif');
        $monRes->assertSee('Tray Uji Tomat Sesi Aktif');

        // /media index marks sessionPlot as active in monitoring
        $mediaRes = $this->actingAs($teacher)->get(route('media.index'));
        $mediaRes->assertOk();
        $mediaRes->assertViewHas('activeMonitoringMediaIds', fn ($ids) => in_array($sessionPlot->id, $ids, true) && ! in_array($futurePlot->id, $ids, true));

        // 2. Outside active session (13:00 WIB) -> falls back to permanent plot, NOT futurePlot
        $afterWib = Carbon::now('Asia/Jakarta')->setTime(13, 0);
        $this->travelTo($afterWib->copy()->setTimezone('UTC'));

        $outsideSession = $evaluator->resolveForDevice($device);
        $this->assertEquals($permanentPlot->id, $outsideSession['media']?->id);
        $this->assertEquals('device_cycle', $outsideSession['resolution_mode']);

        $admin = User::factory()->create(['role' => 'admin_sekolah', 'school_id' => $school->id]);
        $monAfterRes = $this->actingAs($admin)->get('/iot-monitoring?device_id='.$device->id);
        $monAfterRes->assertOk();
        $monAfterRes->assertSee('Plot Siklus Alat');
        $monAfterRes->assertSee('Bedengan Permanen Cabai');
    }

    public function test_three_drawer_media_slots_work_simultaneously_without_overwriting_each_other(): void
    {
        $school = School::create(['npsn' => '30300601', 'name' => 'SMK 3 Laci', 'slug' => 'smk-3-laci', 'status' => 'active']);
        $teacher = User::factory()->create(['role' => 'guru', 'school_id' => $school->id]);
        $device = Device::create(['school_id' => $school->id, 'code' => 'TK-3SLOT-01', 'name' => 'Meja 3 Laci', 'is_active' => true]);
        $classroom = Classroom::create([
            'school_id' => $school->id,
            'name' => 'XI ATPH 3 Laci',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $nowWib = Carbon::now('Asia/Jakarta');
        ActivitySchedule::create([
            'school_id' => $school->id,
            'classroom_id' => $classroom->id,
            'device_id' => $device->id,
            'title' => 'Sesi 3 Laci',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subHour()->isSameDay($nowWib) ? $nowWib->copy()->subHour()->format('H:i:s') : '00:00:00',
            'end_time' => $nowWib->copy()->addHours(2)->isSameDay($nowWib) ? $nowWib->copy()->addHours(2)->format('H:i:s') : '23:59:59',
        ]);

        $plot1 = Media::create([
            'school_id' => $school->id,
            'device_id' => $device->id,
            'media_slot' => 1,
            'name' => 'Laci 1 Tanah Kebun',
            'plants' => ['Cabai Merah Keriting'],
            'uploaded_by' => $teacher->id,
        ]);
        $plot2 = Media::create([
            'school_id' => $school->id,
            'device_id' => $device->id,
            'media_slot' => 2,
            'name' => 'Laci 2 Cocopeat',
            'plants' => ['Sawi Pakcoy'],
            'uploaded_by' => $teacher->id,
        ]);
        $plot3 = Media::create([
            'school_id' => $school->id,
            'device_id' => $device->id,
            'media_slot' => 3,
            'name' => 'Laci 3 Sekam Bakar',
            'plants' => ['Tomat'],
            'uploaded_by' => $teacher->id,
        ]);

        // All 3 drawer plots must be marked active in /media simultaneously
        $mediaRes = $this->actingAs($teacher)->get(route('media.index'));
        $mediaRes->assertOk();
        $mediaRes->assertViewHas('activeMonitoringMediaIds', function ($ids) use ($plot1, $plot2, $plot3) {
            return in_array($plot1->id, $ids, true)
                && in_array($plot2->id, $ids, true)
                && in_array($plot3->id, $ids, true);
        });

        // Explicit ?media_slot=2 switches Monitoring IoT to Laci 2
        $monSlot2 = $this->actingAs($teacher)->get('/iot-monitoring?device_id='.$device->id.'&media_slot=2');
        $monSlot2->assertOk();
        $monSlot2->assertSee('Laci 2 (Laci 2 Cocopeat)');

        // Active schedule targeting media_slot = 3 auto-focuses Laci 3 when ?media_slot omitted
        $nowWib = Carbon::now('Asia/Jakarta')->setTime(9, 30);
        $this->travelTo($nowWib->copy()->setTimezone('UTC'));
        ActivitySchedule::where('device_id', $device->id)->update([
            'media_slot' => 3,
            'title' => 'Praktikum Uji Laci 3',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
        ]);

        $monAutoSlot3 = $this->actingAs($teacher)->get('/iot-monitoring?device_id='.$device->id);
        $monAutoSlot3->assertOk();
        $monAutoSlot3->assertSee('Laci 3 Sekam Bakar');
        $monAutoSlot3->assertViewHas('selectedMediaSlot', 3);
    }
}
