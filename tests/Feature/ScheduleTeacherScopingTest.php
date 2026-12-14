<?php

namespace Tests\Feature;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Device;
use App\Models\School;
use App\Models\StudentGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ScheduleTeacherScopingTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private Department $department;

    private User $guruA;

    private User $guruB;

    private Classroom $classA;

    private Classroom $classB;

    private StudentGroup $groupA;

    private Device $device;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::factory()->create(['status' => 'active']);
        $this->department = Department::create([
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
            'department_id' => $this->department->id,
            'name' => 'XI ATPH 1',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $this->guruA->id,
        ]);
        $this->classB = Classroom::create([
            'school_id' => $this->school->id,
            'department_id' => $this->department->id,
            'name' => 'XI ATPH 2',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $this->guruB->id,
        ]);

        $this->groupA = StudentGroup::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'name' => 'Kelompok A1',
        ]);

        $this->device = Device::factory()->create([
            'school_id' => $this->school->id,
            'code' => 'BITANIC-TK-01',
            'is_active' => true,
        ]);
    }

    public function test_guru_can_book_free_slot_for_own_classroom_with_device_and_drawer(): void
    {
        $date = Carbon::now('Asia/Jakarta')->addDays(2)->toDateString();

        $this->actingAs($this->guruA)
            ->post(route('schedules.store'), [
                'title' => 'Praktikum Nutrisi Hidroponik',
                'classroom_id' => $this->classA->id,
                'student_group_id' => $this->groupA->id,
                'device_id' => $this->device->id,
                'media_slot' => 2,
                'activity_date' => $date,
                'start_time' => '08:00',
                'end_time' => '10:00',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('activity_schedules', [
            'classroom_id' => $this->classA->id,
            'student_group_id' => $this->groupA->id,
            'device_id' => $this->device->id,
            'media_slot' => 2,
        ]);
        $this->assertTrue(
            ActivitySchedule::query()
                ->where('classroom_id', $this->classA->id)
                ->where('device_id', $this->device->id)
                ->whereDate('activity_date', $date)
                ->exists()
        );
    }

    public function test_guru_cannot_book_device_during_occupied_school_slot(): void
    {
        $date = Carbon::now('Asia/Jakarta')->addDays(2)->toDateString();

        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classB->id,
            'device_id' => $this->device->id,
            'title' => 'Sesi Kelas B',
            'activity_date' => $date,
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
        ]);

        $this->actingAs($this->guruA)
            ->post(route('schedules.store'), [
                'title' => 'Bentrok Alat',
                'classroom_id' => $this->classA->id,
                'student_group_id' => $this->groupA->id,
                'device_id' => $this->device->id,
                'media_slot' => 1,
                'activity_date' => $date,
                'start_time' => '09:00',
                'end_time' => '11:00',
            ])
            ->assertSessionHasErrors();
    }

    public function test_guru_cannot_schedule_or_mutate_another_teachers_classroom_schedule(): void
    {
        $date = Carbon::now('Asia/Jakarta')->addDays(2)->toDateString();

        $otherSchedule = ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classB->id,
            'device_id' => $this->device->id,
            'title' => 'Sesi Kelas B',
            'activity_date' => $date,
            'start_time' => '13:00:00',
            'end_time' => '15:00:00',
        ]);

        $this->actingAs($this->guruA)
            ->post(route('schedules.store'), [
                'title' => 'Jadwal Ilegal Kelas B',
                'classroom_id' => $this->classB->id,
                'device_id' => $this->device->id,
                'activity_date' => $date,
                'start_time' => '10:00',
                'end_time' => '12:00',
            ])
            ->assertForbidden();

        $this->actingAs($this->guruA)
            ->put(route('schedules.update', $otherSchedule->id), [
                'title' => 'Ubah Ilegal',
                'classroom_id' => $this->classB->id,
                'device_id' => $this->device->id,
                'activity_date' => $date,
                'start_time' => '13:00',
                'end_time' => '15:00',
            ])
            ->assertForbidden();

        $this->actingAs($this->guruA)
            ->delete(route('schedules.destroy', $otherSchedule->id))
            ->assertForbidden();
    }
}
