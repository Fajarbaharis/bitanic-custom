<?php

namespace Tests\Feature;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\CropType;
use App\Models\Department;
use App\Models\Device;
use App\Models\Media;
use App\Models\ModulePracticum;
use App\Models\School;
use App\Models\SoilType;
use App\Models\StudentReport;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class GuruModulesAgronomyAndMediaTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $guruA;

    private User $guruB;

    private Classroom $classA;

    private Classroom $classB;

    private Device $device1;

    private Device $device2;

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

        $this->device1 = Device::factory()->create([
            'school_id' => $this->school->id,
            'code' => 'BITANIC-TK-01',
            'is_active' => true,
        ]);
        $this->device2 = Device::factory()->create([
            'school_id' => $this->school->id,
            'code' => 'BITANIC-TK-02',
            'is_active' => true,
        ]);
    }

    public function test_guru_has_read_only_access_to_modules_soil_types_and_crop_types(): void
    {
        $module = ModulePracticum::factory()->create([
            'school_id' => $this->school->id,
            'is_global' => false,
            'meeting_number' => 1,
        ]);
        $soil = SoilType::create([
            'school_id' => $this->school->id,
            'name' => 'Andosol',
            'is_global' => false,
        ]);
        $crop = CropType::create([
            'school_id' => $this->school->id,
            'name' => 'Cabai Rawit',
            'category' => 'Sayuran Buah',
            'is_global' => false,
        ]);

        // Read allowed
        $this->actingAs($this->guruA)->get(route('modules.index'))->assertOk();
        $this->actingAs($this->guruA)->get(route('modules.show', $module->id))->assertOk();
        $this->actingAs($this->guruA)->get(route('master.soil-types.index'))->assertOk();
        $this->actingAs($this->guruA)->get(route('master.crop-types.index'))->assertOk();

        // Mutations forbidden (403)
        $this->actingAs($this->guruA)->get(route('modules.create'))->assertForbidden();
        $this->actingAs($this->guruA)->post(route('modules.store'), ['title' => 'Ilegal'])->assertForbidden();
        $this->actingAs($this->guruA)->put(route('modules.update', $module->id), ['title' => 'Ilegal'])->assertForbidden();
        $this->actingAs($this->guruA)->delete(route('modules.destroy', $module->id))->assertForbidden();

        $this->actingAs($this->guruA)->post(route('master.soil-types.store'), ['name' => 'Ilegal'])->assertForbidden();
        $this->actingAs($this->guruA)->put(route('master.soil-types.update', $soil->id), ['name' => 'Ilegal'])->assertForbidden();
        $this->actingAs($this->guruA)->delete(route('master.soil-types.destroy', $soil->id))->assertForbidden();

        $this->actingAs($this->guruA)->post(route('master.crop-types.store'), ['name' => 'Ilegal'])->assertForbidden();
        $this->actingAs($this->guruA)->put(route('master.crop-types.update', $crop->id), ['name' => 'Ilegal'])->assertForbidden();
        $this->actingAs($this->guruA)->delete(route('master.crop-types.destroy', $crop->id))->assertForbidden();
    }

    public function test_guru_cannot_mutate_media_slots_without_active_schedule(): void
    {
        $this->actingAs($this->guruA)
            ->get(route('media.index'))
            ->assertOk()
            ->assertSee('Jadwal Praktikum Belum Aktif / Sudah Habis');

        $this->actingAs($this->guruA)
            ->post(route('media.slots.assign'), [
                'device_id' => $this->device1->id,
                'media_slot' => 1,
                'assign_mode' => 'quick_create',
                'name' => 'Racikan Uji',
            ])
            ->assertForbidden();

        $this->actingAs($this->guruA)
            ->post(route('media.slots.unassign'), [
                'device_id' => $this->device1->id,
                'media_slot' => 1,
            ])
            ->assertForbidden();
    }

    public function test_guru_can_assign_mixed_crops_to_drawer_only_for_active_scheduled_device(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta');

        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'device_id' => $this->device1->id,
            'title' => 'Sesi Aktif Kelas A',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subMinutes(15)->format('H:i:s'),
            'end_time' => $nowWib->copy()->addMinutes(45)->isSameDay($nowWib) ? $nowWib->copy()->addMinutes(45)->format('H:i:s') : '23:59:59',
        ]);

        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classB->id,
            'device_id' => $this->device2->id,
            'title' => 'Sesi Aktif Kelas B',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subMinutes(15)->format('H:i:s'),
            'end_time' => $nowWib->copy()->addMinutes(45)->isSameDay($nowWib) ? $nowWib->copy()->addMinutes(45)->format('H:i:s') : '23:59:59',
        ]);

        $this->actingAs($this->guruA)
            ->get(route('media.index'))
            ->assertOk()
            ->assertSee('BITANIC-TK-01')
            ->assertDontSee('BITANIC-TK-02');

        // Can assign mixed crops to scheduled device1
        $this->actingAs($this->guruA)
            ->post(route('media.slots.assign'), [
                'device_id' => $this->device1->id,
                'media_slot' => 1,
                'assign_mode' => 'quick_create',
                'planting_mode' => 'crop',
                'crop_selection_mode' => 'custom_new',
                'name' => 'Laci Campuran Selada + Kangkung',
                'plant' => 'Selada Romaine',
            ])
            ->assertRedirect();

        // Cannot assign to unscheduled/other-teacher device2
        $this->actingAs($this->guruA)
            ->post(route('media.slots.assign'), [
                'device_id' => $this->device2->id,
                'media_slot' => 1,
                'assign_mode' => 'quick_create',
                'name' => 'Ilegal',
            ])
            ->assertForbidden();
    }

    public function test_recipe_mode_is_rejected_and_admin_sekolah_cannot_reuse_existing_media(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta');

        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'device_id' => $this->device1->id,
            'title' => 'Sesi Aktif Kelas A',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subMinutes(15)->format('H:i:s'),
            'end_time' => $nowWib->copy()->addMinutes(45)->isSameDay($nowWib) ? $nowWib->copy()->addMinutes(45)->format('H:i:s') : '23:59:59',
        ]);

        $adminSekolah = User::factory()->create([
            'school_id' => $this->school->id,
            'role' => 'admin',
            'must_change_password' => false,
        ]);

        // Guru cannot use deprecated recipe mode
        $this->actingAs($this->guruA)
            ->post(route('media.slots.assign'), [
                'device_id' => $this->device1->id,
                'media_slot' => 1,
                'assign_mode' => 'recipe',
                'recipe_id' => 1,
            ])
            ->assertForbidden();

        // Admin Sekolah cannot use deprecated recipe mode
        $this->actingAs($adminSekolah)
            ->post(route('media.slots.assign'), [
                'device_id' => $this->device1->id,
                'media_slot' => 1,
                'assign_mode' => 'recipe',
                'recipe_id' => 1,
            ])
            ->assertForbidden();

        // Admin Sekolah cannot reuse existing saved media (1-per-1 quick_create only)
        $this->actingAs($adminSekolah)
            ->post(route('media.slots.assign'), [
                'device_id' => $this->device1->id,
                'media_slot' => 1,
                'assign_mode' => 'existing',
                'media_id' => 1,
            ])
            ->assertForbidden();
    }

    public function test_guru_can_unassign_and_remount_saved_media_with_running_hst(): void
    {
        $nowWib = Carbon::now('Asia/Jakarta');
        $originalPlantedAt = $nowWib->copy()->subDays(12)->toDateString();

        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'device_id' => $this->device1->id,
            'title' => 'Sesi Aktif Kelas A',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subMinutes(15)->format('H:i:s'),
            'end_time' => $nowWib->copy()->addMinutes(45)->isSameDay($nowWib) ? $nowWib->copy()->addMinutes(45)->format('H:i:s') : '23:59:59',
        ]);

        $media = Media::create([
            'school_id' => $this->school->id,
            'device_id' => $this->device1->id,
            'media_slot' => 1,
            'name' => 'Cabai Rawit Laci 1',
            'status' => 'active',
            'planted_at' => $originalPlantedAt,
            'plants' => ['Cabai Rawit'],
            'uploaded_by' => $this->guruA->id,
        ]);

        // Unassign keeps media active with original planted_at so HST keeps running
        $this->actingAs($this->guruA)
            ->post(route('media.slots.unassign'), [
                'device_id' => $this->device1->id,
                'media_slot' => 1,
            ])
            ->assertRedirect();

        $media->refresh();
        $this->assertNull($media->device_id);
        $this->assertNull($media->media_slot);
        $this->assertSame('active', $media->status);
        $this->assertSame($originalPlantedAt, $media->planted_at?->toDateString());

        // Remount later via existing mode preserves original planted_at
        $this->actingAs($this->guruA)
            ->post(route('media.slots.assign'), [
                'device_id' => $this->device1->id,
                'media_slot' => 2,
                'assign_mode' => 'existing',
                'media_id' => $media->id,
                'planted_at' => $nowWib->toDateString(),
            ])
            ->assertRedirect();

        $media->refresh();
        $this->assertSame($this->device1->id, $media->device_id);
        $this->assertSame(2, $media->media_slot);
        $this->assertSame($originalPlantedAt, $media->planted_at?->toDateString());
    }

    public function test_guru_module_show_scopes_classrooms_schedules_and_reports_to_homeroom(): void
    {
        $module = ModulePracticum::create([
            'school_id' => $this->school->id,
            'is_global' => false,
            'meeting_number' => 1,
            'title' => 'Modul Praktikum Terisolasi',
            'badge' => 'Dasar',
        ]);

        $studentA = User::factory()->create([
            'school_id' => $this->school->id,
            'role' => 'siswa',
            'name' => 'Siswa Kelas A',
            'must_change_password' => false,
        ]);
        UserProfile::create([
            'user_id' => $studentA->id,
            'type' => 'siswa',
            'classroom_id' => $this->classA->id,
        ]);

        $studentB = User::factory()->create([
            'school_id' => $this->school->id,
            'role' => 'siswa',
            'name' => 'Siswa Kelas B',
            'must_change_password' => false,
        ]);
        UserProfile::create([
            'user_id' => $studentB->id,
            'type' => 'siswa',
            'classroom_id' => $this->classB->id,
        ]);

        StudentReport::create([
            'user_id' => $studentA->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => ['q1' => 'Jawaban A'],
        ]);

        StudentReport::create([
            'user_id' => $studentB->id,
            'module_id' => $module->id,
            'status' => 'submitted',
            'lks_answers' => ['q1' => 'Jawaban B'],
        ]);

        $nowWib = Carbon::now('Asia/Jakarta');
        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classA->id,
            'device_id' => $this->device1->id,
            'module_practicum_id' => $module->id,
            'title' => 'Jadwal Modul Kelas A',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
        ]);

        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $this->classB->id,
            'device_id' => $this->device2->id,
            'module_practicum_id' => $module->id,
            'title' => 'Jadwal Modul Kelas B',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
        ]);

        $this->actingAs($this->guruA)
            ->get(route('modules.show', $module->id))
            ->assertOk()
            ->assertSee($this->classA->name)
            ->assertDontSee($this->classB->name)
            ->assertSee('Siswa Kelas A')
            ->assertDontSee('Siswa Kelas B');

        $this->actingAs($this->guruA)
            ->get(route('schedules.index'))
            ->assertOk()
            ->assertSee('Jadwal Modul Kelas A');
    }
}
