<?php

namespace Tests\Feature;

use App\Actions\Schedule\CreateScheduleAction;
use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Device;
use App\Models\ModulePracticum;
use App\Models\School;
use App\Models\StudentGroup;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\TrainerKitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ActivityScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TrainerKitSeeder::class);
    }

    public function test_schedules_index_renders_timeline_and_trainer_kits(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $response = $this->actingAs($teacher)->get(route('schedules.index'));

        $response->assertStatus(200);
        $response->assertSee('Jadwal Praktikum');
        $response->assertSee('Pengaturan sesi pembelajaran dan penggunaan Trainer Kit');
        $response->assertSee('TK-01');
        $response->assertSee('Meja Praktik 1');
    }

    public function test_guest_and_student_cannot_create_schedule(): void
    {
        $kit = Device::where('code', 'TK-01')->firstOrFail();
        $payload = [
            'title' => 'Sesi Terlarang',
            'device_id' => $kit->id,
            'activity_date' => now()->addDay()->toDateString(),
            'start_time' => '08:00',
            'end_time' => '10:00',
        ];

        // Guest is redirected to login
        $this->post(route('schedules.store'), $payload)->assertRedirect('/login');

        // Student receives 403 Forbidden
        $student = User::factory()->create(['role' => 'siswa']);
        $this->actingAs($student)->post(route('schedules.store'), $payload)->assertStatus(403);
    }

    public function test_guest_schedule_page_redirects_to_login(): void
    {
        $response = $this->get(route('schedules.index'));

        $response->assertRedirect('/login');
    }

    public function test_teacher_can_create_schedule_with_kit_allocation(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $kit = Device::where('code', 'TK-01')->firstOrFail();
        $classroom = Classroom::create([
            'school_id' => $teacher->school_id,
            'name' => 'XII ATPH 1',
            'homeroom_teacher_id' => $teacher->id,
        ]);

        $response = $this->actingAs($teacher)->post(route('schedules.store'), [
            'title' => 'Praktikum Sensor pH — Kelas XII ATPH 1',
            'classroom_id' => $classroom->id,
            'device_id' => $kit->id,
            'activity_date' => now()->addDay()->toDateString(),
            'start_time' => '08:00',
            'end_time' => '10:30',
            'agenda' => 'Kalibrasi elektroda kaca dengan buffer pH 4 dan pH 7.',
        ]);

        $response->assertRedirect(route('schedules.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('activity_schedules', [
            'title' => 'Praktikum Sensor pH — Kelas XII ATPH 1',
            'device_id' => $kit->id,
        ]);

        $schedule = ActivitySchedule::where('title', 'Praktikum Sensor pH — Kelas XII ATPH 1')->firstOrFail();
        $this->assertDatabaseHas('schedule_participants', [
            'activity_schedule_id' => $schedule->id,
            'user_id' => $teacher->id,
            'role' => 'guru',
        ]);
    }

    public function test_schedule_creation_detects_kit_booking_collision_and_rejects(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $kit = Device::where('code', 'TK-02')->firstOrFail();
        $classroom = Classroom::create([
            'school_id' => $teacher->school_id,
            'name' => 'XI ATPH Collision',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $date = now()->addDays(2)->toDateString();

        // Existing schedule on TK-02 from 08:00 to 11:00
        ActivitySchedule::create([
            'device_id' => $kit->id,
            'title' => 'Sesi Pagi Kelas X',
            'activity_date' => $date,
            'start_time' => '08:00',
            'end_time' => '11:00',
        ]);

        // Attempt overlapping session on same TK-02 from 09:30 to 12:00
        $response = $this->actingAs($teacher)->post(route('schedules.store'), [
            'title' => 'Sesi Bertabrakan Kelas XI',
            'classroom_id' => $classroom->id,
            'device_id' => $kit->id,
            'activity_date' => $date,
            'start_time' => '09:30',
            'end_time' => '12:00',
        ]);

        $response->assertSessionHasErrors(['device_id']);
        $this->assertDatabaseMissing('activity_schedules', [
            'title' => 'Sesi Bertabrakan Kelas XI',
        ]);
    }

    public function test_schedule_creation_validates_end_time_greater_than_start_time(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $kit = Device::where('code', 'TK-03')->firstOrFail();
        $classroom = Classroom::create([
            'school_id' => $teacher->school_id,
            'name' => 'XI ATPH Time',
            'homeroom_teacher_id' => $teacher->id,
        ]);

        $response = $this->actingAs($teacher)->post(route('schedules.store'), [
            'title' => 'Sesi Jam Tidak Valid',
            'classroom_id' => $classroom->id,
            'device_id' => $kit->id,
            'activity_date' => now()->toDateString(),
            'start_time' => '11:00',
            'end_time' => '09:00', // invalid: end before start
        ]);

        $response->assertSessionHasErrors(['end_time']);
    }

    public function test_schedule_creation_detects_teacher_time_collision_and_rejects(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $kit1 = Device::where('code', 'TK-01')->firstOrFail();
        $kit2 = Device::where('code', 'TK-02')->firstOrFail();
        $classroom = Classroom::create([
            'school_id' => $teacher->school_id,
            'name' => 'XI ATPH Guru Collision',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $date = now()->addDays(3)->toDateString();

        // Sesi pertama diajar oleh guru pada kit 1 (08:00 - 10:00)
        $schedule = ActivitySchedule::create([
            'device_id' => $kit1->id,
            'title' => 'Sesi Guru di Meja 1',
            'activity_date' => $date,
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);
        $schedule->participants()->create([
            'user_id' => $teacher->id,
            'role' => 'guru',
        ]);

        // Coba jadwalkan sesi kedua di meja 2 pada jam bertabrakan (09:00 - 11:00) dengan guru yang sama
        $response = $this->actingAs($teacher)->post(route('schedules.store'), [
            'title' => 'Sesi Guru Bertabrakan di Meja 2',
            'classroom_id' => $classroom->id,
            'device_id' => $kit2->id,
            'activity_date' => $date,
            'start_time' => '09:00',
            'end_time' => '11:00',
        ]);

        $response->assertSessionHasErrors(['start_time']);
        $this->assertDatabaseMissing('activity_schedules', [
            'title' => 'Sesi Guru Bertabrakan di Meja 2',
        ]);
    }

    public function test_guest_cannot_delete_schedule(): void
    {
        $schedule = ActivitySchedule::create([
            'title' => 'Sesi Tidak Boleh Dihapus Guest',
            'activity_date' => now()->toDateString(),
            'start_time' => '13:00',
            'end_time' => '15:00',
        ]);

        $response = $this->delete(route('schedules.destroy', $schedule->id));

        $response->assertRedirect('/login');
        $this->assertDatabaseHas('activity_schedules', [
            'id' => $schedule->id,
        ]);
    }

    public function test_student_cannot_delete_schedule(): void
    {
        $student = User::factory()->create(['role' => 'siswa']);
        $schedule = ActivitySchedule::create([
            'title' => 'Sesi Tidak Boleh Dihapus Siswa',
            'activity_date' => now()->toDateString(),
            'start_time' => '13:00',
            'end_time' => '15:00',
        ]);

        $response = $this->actingAs($student)->delete(route('schedules.destroy', $schedule->id));

        $response->assertStatus(403);
        $this->assertDatabaseHas('activity_schedules', [
            'id' => $schedule->id,
        ]);
    }

    public function test_authorized_teacher_can_delete_schedule(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $classroom = Classroom::create([
            'school_id' => $teacher->school_id,
            'name' => 'XI ATPH Delete',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $schedule = ActivitySchedule::create([
            'school_id' => $teacher->school_id,
            'classroom_id' => $classroom->id,
            'title' => 'Sesi Akan Dihapus',
            'activity_date' => now()->toDateString(),
            'start_time' => '13:00',
            'end_time' => '15:00',
        ]);

        $response = $this->actingAs($teacher)->delete(route('schedules.destroy', $schedule->id));

        $response->assertRedirect(route('schedules.index'));
        $this->assertDatabaseMissing('activity_schedules', [
            'id' => $schedule->id,
        ]);
    }

    // -------------------------------------------------------------------------
    // BR-500: Class, Group, Module Allocation & Collision Matrix Tests
    // -------------------------------------------------------------------------

    public function test_teacher_can_create_schedule_with_classroom_group_and_module_allocation(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $kit = Device::where('code', 'TK-01')->firstOrFail();
        $classroom = Classroom::create([
            'school_id' => $teacher->school_id,
            'name' => 'XII ATPH 1',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $group = StudentGroup::create([
            'school_id' => $teacher->school_id,
            'classroom_id' => $classroom->id,
            'name' => 'Kelompok 1 Tanaman Semusim',
        ]);
        $module = ModulePracticum::create([
            'meeting_number' => 101,
            'title' => 'Modul 1: Kalibrasi Sensor pH Tanah',
        ]);

        $response = $this->actingAs($teacher)->post(route('schedules.store'), [
            'title' => 'Praktikum Lapangan Modul 1 — Kelas XII ATPH 1',
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'device_id' => $kit->id,
            'module_practicum_id' => $module->id,
            'activity_date' => now()->addDays(2)->toDateString(),
            'start_time' => '08:00',
            'end_time' => '10:00',
            'agenda' => 'Pencatatan data kalibrasi larutan buffer pH 4 dan 7.',
        ]);

        $response->assertRedirect(route('schedules.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('activity_schedules', [
            'title' => 'Praktikum Lapangan Modul 1 — Kelas XII ATPH 1',
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'device_id' => $kit->id,
            'module_practicum_id' => $module->id,
        ]);

        $schedule = ActivitySchedule::where('title', 'Praktikum Lapangan Modul 1 — Kelas XII ATPH 1')->firstOrFail();
        $this->assertEquals($classroom->id, $schedule->classroom?->id);
        $this->assertEquals($group->id, $schedule->studentGroup?->id);
        $this->assertEquals($module->id, $schedule->modulePracticum?->id);
    }

    public function test_schedule_creation_detects_classroom_collision_and_rejects(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $kit1 = Device::where('code', 'TK-01')->firstOrFail();
        $kit2 = Device::where('code', 'TK-02')->firstOrFail();
        $date = now()->addDays(4)->toDateString();

        $classroom = Classroom::create([
            'school_id' => $teacher->school_id,
            'name' => 'X ATPH 2',
            'homeroom_teacher_id' => $teacher->id,
        ]);

        // Existing schedule for classroom on kit1 (08:00 - 10:00)
        ActivitySchedule::create([
            'school_id' => $teacher->school_id,
            'classroom_id' => $classroom->id,
            'device_id' => $kit1->id,
            'title' => 'Sesi Kelas Awal',
            'activity_date' => $date,
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);

        // Attempting overlapping session for the SAME classroom on kit2 (09:00 - 11:00)
        $response = $this->actingAs($teacher)->post(route('schedules.store'), [
            'title' => 'Sesi Kelas Bertabrakan',
            'classroom_id' => $classroom->id,
            'device_id' => $kit2->id,
            'activity_date' => $date,
            'start_time' => '09:00',
            'end_time' => '11:00',
        ]);

        $response->assertSessionHasErrors(['classroom_id']);
        $this->assertDatabaseMissing('activity_schedules', [
            'title' => 'Sesi Kelas Bertabrakan',
        ]);
    }

    public function test_schedule_creation_detects_student_group_collision_and_rejects(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $kit1 = Device::where('code', 'TK-01')->firstOrFail();
        $kit2 = Device::where('code', 'TK-02')->firstOrFail();
        $date = now()->addDays(5)->toDateString();

        $classroom1 = Classroom::create([
            'school_id' => $teacher->school_id,
            'name' => 'XI ATPH 1',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $group = StudentGroup::create([
            'school_id' => $teacher->school_id,
            'classroom_id' => $classroom1->id,
            'name' => 'Kelompok Khusus Sayur',
        ]);

        // Existing schedule for group on kit1 (13:00 - 15:00)
        ActivitySchedule::create([
            'school_id' => $teacher->school_id,
            'student_group_id' => $group->id,
            'device_id' => $kit1->id,
            'title' => 'Sesi Kelompok Sayur 1',
            'activity_date' => $date,
            'start_time' => '13:00',
            'end_time' => '15:00',
        ]);

        // Attempting overlapping session for the SAME group on kit2 (14:00 - 16:00)
        $response = $this->actingAs($teacher)->post(route('schedules.store'), [
            'title' => 'Sesi Kelompok Sayur Bertabrakan',
            'classroom_id' => $classroom1->id,
            'student_group_id' => $group->id,
            'device_id' => $kit2->id,
            'activity_date' => $date,
            'start_time' => '14:00',
            'end_time' => '16:00',
        ]);

        $response->assertSessionHasErrors(['student_group_id']);
        $this->assertDatabaseMissing('activity_schedules', [
            'title' => 'Sesi Kelompok Sayur Bertabrakan',
        ]);
    }

    public function test_schedule_creation_rejects_student_group_not_belonging_to_selected_classroom(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $kit = Device::where('code', 'TK-01')->firstOrFail();

        $classroomA = Classroom::create(['school_id' => $teacher->school_id, 'name' => 'Kelas A', 'homeroom_teacher_id' => $teacher->id]);
        $classroomB = Classroom::create(['school_id' => $teacher->school_id, 'name' => 'Kelas B', 'homeroom_teacher_id' => $teacher->id]);

        $groupB = StudentGroup::create([
            'school_id' => $teacher->school_id,
            'classroom_id' => $classroomB->id,
            'name' => 'Kelompok Milik Kelas B',
        ]);

        $response = $this->actingAs($teacher)->post(route('schedules.store'), [
            'title' => 'Sesi Mismatch Kelas dan Kelompok',
            'classroom_id' => $classroomA->id,
            'student_group_id' => $groupB->id,
            'device_id' => $kit->id,
            'activity_date' => now()->addDays(6)->toDateString(),
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);

        $response->assertSessionHasErrors(['student_group_id']);
        $this->assertDatabaseMissing('activity_schedules', [
            'title' => 'Sesi Mismatch Kelas dan Kelompok',
        ]);
    }

    public function test_schedule_creation_rejects_cross_school_classroom_or_group(): void
    {
        $schoolA = School::firstOrCreate(
            ['slug' => 'smk-ppn-1-sukaraja'],
            ['npsn' => '20200001', 'name' => 'SMK Sukaraja', 'status' => 'active']
        );
        $schoolB = School::create([
            'npsn' => '20200099',
            'name' => 'SMK B Isolated',
            'slug' => 'smk-b-isolated',
            'status' => 'active',
        ]);

        $teacherA = User::factory()->create(['role' => 'guru', 'school_id' => $schoolA->id]);
        $classroomB = Classroom::create([
            'school_id' => $schoolB->id,
            'name' => 'Kelas Milik Sekolah B',
        ]);
        $kitA = Device::where('code', 'TK-01')->firstOrFail();

        $response = $this->actingAs($teacherA)->post(route('schedules.store'), [
            'title' => 'Sesi Ilegal Lintas Sekolah',
            'classroom_id' => $classroomB->id,
            'device_id' => $kitA->id,
            'activity_date' => now()->addDays(7)->toDateString(),
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);

        $response->assertSessionHasErrors(['classroom_id']);
        $this->assertDatabaseMissing('activity_schedules', [
            'title' => 'Sesi Ilegal Lintas Sekolah',
        ]);
    }

    public function test_module_order_is_teacher_driven_without_sequential_locking(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $kit = Device::where('code', 'TK-01')->firstOrFail();
        $classroom = Classroom::create([
            'school_id' => $teacher->school_id,
            'name' => 'XI ATPH Modul Order',
            'homeroom_teacher_id' => $teacher->id,
        ]);

        // Create Module 1 and Module 5
        ModulePracticum::create([
            'meeting_number' => 1,
            'title' => 'Modul 1: Dasar Sensor',
        ]);
        $module5 = ModulePracticum::create([
            'meeting_number' => 5,
            'title' => 'Modul 5: Otomasi Fertigasi Presisi Lanjut',
        ]);

        // Teacher schedules Module 5 directly without prior modules completed
        $response = $this->actingAs($teacher)->post(route('schedules.store'), [
            'title' => 'Sesi Praktikum Modul 5 Fleksibel',
            'classroom_id' => $classroom->id,
            'device_id' => $kit->id,
            'module_practicum_id' => $module5->id,
            'activity_date' => now()->addDays(8)->toDateString(),
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);

        $response->assertRedirect(route('schedules.index'));
        $this->assertDatabaseHas('activity_schedules', [
            'title' => 'Sesi Praktikum Modul 5 Fleksibel',
            'module_practicum_id' => $module5->id,
        ]);
    }

    public function test_schedules_index_renders_classroom_group_and_module_info(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $kit = Device::where('code', 'TK-01')->firstOrFail();
        $classroom = Classroom::create([
            'school_id' => $teacher->school_id,
            'name' => 'XII ATPH 3',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $group = StudentGroup::create([
            'school_id' => $teacher->school_id,
            'classroom_id' => $classroom->id,
            'name' => 'Kelompok Bedengan C',
        ]);
        $module = ModulePracticum::create([
            'meeting_number' => 202,
            'title' => 'Modul 202: Monitoring NPK Tanah',
        ]);

        ActivitySchedule::create([
            'school_id' => $teacher->school_id,
            'classroom_id' => $classroom->id,
            'student_group_id' => $group->id,
            'device_id' => $kit->id,
            'module_practicum_id' => $module->id,
            'title' => 'Sesi Khusus Bedengan C',
            'activity_date' => now()->toDateString(),
            'start_time' => '10:00',
            'end_time' => '12:00',
        ]);

        $response = $this->actingAs($teacher)->get(route('schedules.index'));

        $response->assertStatus(200);
        $response->assertSee('XII ATPH 3');
        $response->assertSee('Kelompok Bedengan C');
        $response->assertSee('Modul 202: Monitoring NPK Tanah');
    }

    public function test_concurrent_overlapping_bookings_are_serialized_and_rejected(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $kit = Device::where('code', 'TK-01')->firstOrFail();
        $classroom = Classroom::create([
            'school_id' => $teacher->school_id,
            'name' => 'XII ATPH Concurrency Test',
            'homeroom_teacher_id' => $teacher->id,
        ]);

        $action = app(CreateScheduleAction::class);
        $date = now()->addDays(10)->toDateString();

        // Transaction 1 succeeds
        $firstSchedule = $action->execute([
            'title' => 'Sesi Pertama Lock Berhasil',
            'classroom_id' => $classroom->id,
            'device_id' => $kit->id,
            'activity_date' => $date,
            'start_time' => '08:00',
            'end_time' => '10:00',
        ], $teacher);

        $this->assertNotNull($firstSchedule->id);

        // Transaction 2 attempting same classroom and kit overlap is rejected by collision check
        $this->expectException(ValidationException::class);
        $action->execute([
            'title' => 'Sesi Kedua Tabrakan Overlap',
            'classroom_id' => $classroom->id,
            'device_id' => $kit->id,
            'activity_date' => $date,
            'start_time' => '09:00',
            'end_time' => '11:00',
        ], $teacher);
    }

    public function test_weekly_board_renders_all_seven_days_even_for_empty_future_week(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $nextMonday = now('Asia/Jakarta')->addWeeks(2)->startOfWeek(Carbon::MONDAY)->toDateString();

        $response = $this->actingAs($teacher)->get(route('schedules.index', ['week' => $nextMonday]));

        $response->assertOk();
        foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'] as $dayName) {
            $response->assertSee($dayName);
        }
        $response->assertSee('Status Jadwal Kelas (Pekan Ini)');
        $response->assertSee('Status Pemakaian Unit Trainer Kit (Pekan Ini)');
    }

    public function test_teacher_can_update_existing_schedule_without_self_collision(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $kit1 = Device::where('code', 'TK-01')->firstOrFail();
        $kit2 = Device::where('code', 'TK-02')->firstOrFail();
        $classroom = Classroom::create([
            'school_id' => $teacher->school_id,
            'name' => 'XI ATPH Update',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $date = now('Asia/Jakarta')->addDays(3)->toDateString();

        $schedule = ActivitySchedule::create([
            'school_id' => $teacher->school_id,
            'classroom_id' => $classroom->id,
            'device_id' => $kit1->id,
            'title' => 'Sesi Awal',
            'activity_date' => $date,
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);

        $response = $this->actingAs($teacher)->put(route('schedules.update', $schedule->id), [
            'title' => 'Sesi Diperbarui',
            'classroom_id' => $classroom->id,
            'device_id' => $kit2->id,
            'activity_date' => $date,
            'start_time' => '08:30',
            'end_time' => '10:30',
        ]);

        $response->assertRedirect(route('schedules.index'));
        $this->assertDatabaseHas('activity_schedules', [
            'id' => $schedule->id,
            'title' => 'Sesi Diperbarui',
            'device_id' => $kit2->id,
        ]);
    }

    public function test_teacher_can_create_parallel_multi_group_and_multi_kit_allocations_at_same_time(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $kit1 = Device::where('code', 'TK-01')->firstOrFail();
        $kit2 = Device::where('code', 'TK-02')->firstOrFail();
        $classroom = Classroom::create([
            'school_id' => $teacher->school_id,
            'name' => 'XI ATPH Paralel',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $group1 = StudentGroup::create([
            'school_id' => $teacher->school_id,
            'classroom_id' => $classroom->id,
            'device_id' => $kit1->id,
            'name' => 'Kelompok 1',
        ]);
        $group2 = StudentGroup::create([
            'school_id' => $teacher->school_id,
            'classroom_id' => $classroom->id,
            'device_id' => $kit2->id,
            'name' => 'Kelompok 2',
        ]);

        $date = now('Asia/Jakarta')->addDays(4)->toDateString();

        $response = $this->actingAs($teacher)->post(route('schedules.store'), [
            'title' => 'Praktikum Paralel',
            'classroom_id' => $classroom->id,
            'activity_date' => $date,
            'start_time' => '08:00',
            'end_time' => '10:00',
            'allocations' => [
                ['student_group_id' => $group1->id, 'device_id' => $kit1->id],
                ['student_group_id' => $group2->id, 'device_id' => $kit2->id],
            ],
        ]);

        $response->assertRedirect(route('schedules.index'));
        $this->assertSame(2, ActivitySchedule::where('title', 'Praktikum Paralel')->count());
        $this->assertDatabaseHas('activity_schedules', [
            'classroom_id' => $classroom->id,
            'student_group_id' => $group1->id,
            'device_id' => $kit1->id,
        ]);
        $this->assertDatabaseHas('activity_schedules', [
            'classroom_id' => $classroom->id,
            'student_group_id' => $group2->id,
            'device_id' => $kit2->id,
        ]);
    }

    public function test_guru_cannot_create_update_or_delete_past_schedule_while_admin_can(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $admin = User::factory()->create(['role' => 'admin', 'school_id' => $teacher->school_id]);
        $classroom = Classroom::create([
            'school_id' => $teacher->school_id,
            'name' => 'XI ATPH Past Guard',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $kit = Device::where('code', 'TK-01')->firstOrFail();
        $yesterday = now('Asia/Jakarta')->subDay()->toDateString();
        $tomorrow = now('Asia/Jakarta')->addDay()->toDateString();

        // Guru cannot store past schedule
        $guruStore = $this->actingAs($teacher)->post(route('schedules.store'), [
            'title' => 'Jadwal Lampau Guru',
            'classroom_id' => $classroom->id,
            'device_id' => $kit->id,
            'activity_date' => $yesterday,
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);
        $guruStore->assertSessionHasErrors('activity_date');
        $this->assertDatabaseMissing('activity_schedules', ['title' => 'Jadwal Lampau Guru']);

        // Admin CAN store past schedule
        $adminStore = $this->actingAs($admin)->post(route('schedules.store'), [
            'title' => 'Jadwal Lampau Admin',
            'classroom_id' => $classroom->id,
            'device_id' => $kit->id,
            'activity_date' => $yesterday,
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);
        $adminStore->assertRedirect(route('schedules.index'));
        $pastSchedule = ActivitySchedule::where('title', 'Jadwal Lampau Admin')->firstOrFail();

        // Guru cannot update existing past schedule
        $guruUpdatePast = $this->actingAs($teacher)->put(route('schedules.update', $pastSchedule->id), [
            'title' => 'Diubah Guru',
            'classroom_id' => $classroom->id,
            'device_id' => $kit->id,
            'activity_date' => $tomorrow,
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);
        $guruUpdatePast->assertSessionHasErrors('activity_date');
        $this->assertSame('Jadwal Lampau Admin', $pastSchedule->fresh()->title);

        // Guru cannot delete past schedule
        $guruDeletePast = $this->actingAs($teacher)->delete(route('schedules.destroy', $pastSchedule->id));
        $guruDeletePast->assertSessionHasErrors('schedule');
        $this->assertDatabaseHas('activity_schedules', ['id' => $pastSchedule->id]);

        // Admin CAN update and delete past schedule
        $this->actingAs($admin)->put(route('schedules.update', $pastSchedule->id), [
            'title' => 'Diubah Admin',
            'classroom_id' => $classroom->id,
            'device_id' => $kit->id,
            'activity_date' => $yesterday,
            'start_time' => '09:00',
            'end_time' => '11:00',
        ])->assertRedirect(route('schedules.index'));
        $this->assertSame('Diubah Admin', $pastSchedule->fresh()->title);

        $this->actingAs($admin)->delete(route('schedules.destroy', $pastSchedule->id))
            ->assertRedirect(route('schedules.index'));
        $this->assertDatabaseMissing('activity_schedules', ['id' => $pastSchedule->id]);
    }

    public function test_weekly_board_hides_past_card_action_buttons_for_guru_only(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $admin = User::factory()->create(['role' => 'admin', 'school_id' => $teacher->school_id]);
        $kit = Device::where('code', 'TK-01')->firstOrFail();
        $lastMonday = now('Asia/Jakarta')->subWeek()->startOfWeek(Carbon::MONDAY)->toDateString();

        ActivitySchedule::create([
            'school_id' => $teacher->school_id,
            'device_id' => $kit->id,
            'title' => 'Sesi Minggu Lalu',
            'activity_date' => $lastMonday,
            'start_time' => '08:00',
            'end_time' => '10:00',
        ]);

        $guruView = $this->actingAs($teacher)->get(route('schedules.index', ['week' => $lastMonday]));
        $guruView->assertOk();
        $guruView->assertDontSee('title="Edit slot ini"', false);
        $guruView->assertDontSee('title="Hapus slot ini"', false);

        $adminView = $this->actingAs($admin)->get(route('schedules.index', ['week' => $lastMonday]));
        $adminView->assertOk();
        $adminView->assertSee('title="Edit slot ini"', false);
        $adminView->assertSee('title="Hapus slot ini"', false);
    }

    public function test_schedules_index_cascades_department_filter_before_classroom_filter(): void
    {
        $teacher = User::factory()->create(['role' => 'guru']);
        $deptAtph = Department::firstOrCreate(
            ['school_id' => $teacher->school_id, 'code' => 'ATPH'],
            ['name' => 'Agribisnis Tanaman Pangan']
        );
        $deptApt = Department::firstOrCreate(
            ['school_id' => $teacher->school_id, 'code' => 'APT'],
            ['name' => 'Agribisnis Perbenihan Tanaman']
        );

        $classAtph = Classroom::create([
            'school_id' => $teacher->school_id,
            'department_id' => $deptAtph->id,
            'name' => 'X ATPH Filter',
            'homeroom_teacher_id' => $teacher->id,
        ]);
        $classApt = Classroom::create([
            'school_id' => $teacher->school_id,
            'department_id' => $deptApt->id,
            'name' => 'X APT Filter',
            'homeroom_teacher_id' => $teacher->id,
        ]);

        $date = now('Asia/Jakarta')->addDay()->toDateString();
        ActivitySchedule::create([
            'school_id' => $teacher->school_id,
            'classroom_id' => $classAtph->id,
            'title' => 'Sesi Khusus ATPH',
            'activity_date' => $date,
            'start_time' => '08:00',
            'end_time' => '09:30',
        ]);
        ActivitySchedule::create([
            'school_id' => $teacher->school_id,
            'classroom_id' => $classApt->id,
            'title' => 'Sesi Khusus APT',
            'activity_date' => $date,
            'start_time' => '10:00',
            'end_time' => '11:30',
        ]);

        $noDeptRes = $this->actingAs($teacher)->get(route('schedules.index', ['week' => $date]));
        $noDeptRes->assertOk();
        $noDeptRes->assertSee('— Pilih Jurusan dulu —');

        $withDeptRes = $this->actingAs($teacher)->get(route('schedules.index', [
            'week' => $date,
            'department_id' => $deptAtph->id,
        ]));
        $withDeptRes->assertOk();
        $withDeptRes->assertSee('Sesi Khusus ATPH');
        $boardTitles = collect($withDeptRes->viewData('weekDays'))
            ->flatMap(fn (array $day) => collect($day['schedules'] ?? [])->pluck('title'))
            ->all();
        $this->assertContains('Sesi Khusus ATPH', $boardTitles);
        $this->assertNotContains('Sesi Khusus APT', $boardTitles);
    }
}
