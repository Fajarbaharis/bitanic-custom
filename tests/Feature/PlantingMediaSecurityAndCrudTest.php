<?php

namespace Tests\Feature;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\CropType;
use App\Models\Device;
use App\Models\Media;
use App\Models\MediaRecipe;
use App\Models\School;
use App\Models\SoilType;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Services\PlantConditionEvaluator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlantingMediaSecurityAndCrudTest extends TestCase
{
    use RefreshDatabase;

    private School $schoolA;

    private School $schoolB;

    private User $teacherA;

    private User $teacherB;

    private User $studentA;

    private User $superuser;

    private Device $deviceA;

    private Device $deviceB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schoolA = School::create([
            'npsn' => '20200111',
            'name' => 'SMK Pertanian Negeri 1 Sukaraja',
            'slug' => 'smk-pertanian-negeri-1-sukaraja',
            'status' => 'active',
        ]);

        $this->schoolB = School::create([
            'npsn' => '20200222',
            'name' => 'SMK Negeri 2 Subang Pertanian',
            'slug' => 'smk-negeri-2-subang-pertanian',
            'status' => 'active',
        ]);

        $this->teacherA = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->schoolA->id,
            'name' => 'Guru Sukaraja',
        ]);

        $this->teacherB = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->schoolB->id,
            'name' => 'Guru Subang',
        ]);

        $this->studentA = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->schoolA->id,
            'name' => 'Siswa Sukaraja',
        ]);

        $this->superuser = User::factory()->create([
            'role' => 'superuser',
            'school_id' => $this->schoolA->id,
            'name' => 'Superuser Agronomy',
        ]);

        $this->deviceA = Device::create([
            'school_id' => $this->schoolA->id,
            'code' => 'TK-MEDIA-A',
            'name' => 'Meja Praktik A1 Sukaraja',
            'is_active' => true,
        ]);

        $this->deviceB = Device::create([
            'school_id' => $this->schoolB->id,
            'code' => 'TK-MEDIA-B',
            'name' => 'Meja Praktik B1 Subang',
            'is_active' => true,
        ]);

        $classroomA = Classroom::create([
            'school_id' => $this->schoolA->id,
            'name' => 'XI ATPH Media A',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $this->teacherA->id,
        ]);

        $classroomB = Classroom::create([
            'school_id' => $this->schoolB->id,
            'name' => 'XI ATPH Media B',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $this->teacherB->id,
        ]);

        ActivitySchedule::create([
            'school_id' => $this->schoolA->id,
            'classroom_id' => $classroomA->id,
            'device_id' => $this->deviceA->id,
            'title' => 'Jadwal Aktif Media A',
            'activity_date' => now('Asia/Jakarta')->toDateString(),
            'start_time' => '00:00',
            'end_time' => '23:59',
        ]);

        ActivitySchedule::create([
            'school_id' => $this->schoolB->id,
            'classroom_id' => $classroomB->id,
            'device_id' => $this->deviceB->id,
            'title' => 'Jadwal Aktif Media B',
            'activity_date' => now('Asia/Jakarta')->toDateString(),
            'start_time' => '00:00',
            'end_time' => '23:59',
        ]);
    }

    public function test_guest_cannot_access_any_media_endpoint_and_is_redirected_to_login(): void
    {
        $media = Media::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Plot Guest Check',
            'plants' => ['Cabai Rawit'],
        ]);

        $this->get('/media')->assertRedirect('/login');
        $this->get('/media/create')->assertRedirect('/login');
        $this->post('/media', ['name' => 'Test', 'plants' => ['Tomat']])->assertRedirect('/login');
        $this->get("/media/{$media->id}/edit")->assertRedirect('/login');
        $this->put("/media/{$media->id}", ['name' => 'Update', 'plants' => ['Tomat']])->assertRedirect('/login');
        $this->delete("/media/{$media->id}")->assertRedirect('/login');
    }

    public function test_student_role_is_strictly_forbidden_from_all_media_endpoints(): void
    {
        $media = Media::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Plot Student Check',
            'plants' => ['Cabai Rawit'],
        ]);

        $this->actingAs($this->studentA)->get('/media')->assertForbidden();
        $this->actingAs($this->studentA)->get('/media/create')->assertForbidden();
        $this->actingAs($this->studentA)->post('/media', ['name' => 'Hack', 'plants' => ['Tomat']])->assertForbidden();
        $this->actingAs($this->studentA)->get("/media/{$media->id}/edit")->assertForbidden();
        $this->actingAs($this->studentA)->put("/media/{$media->id}", ['name' => 'Hack', 'plants' => ['Tomat']])->assertForbidden();
        $this->actingAs($this->studentA)->delete("/media/{$media->id}")->assertForbidden();
    }

    public function test_teacher_without_school_or_with_inactive_school_fails_closed(): void
    {
        $teacherNoSchool = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->schoolA->id,
        ]);
        DB::table('users')->where('id', $teacherNoSchool->id)->update(['school_id' => null]);
        $teacherNoSchool->refresh();

        $inactiveSchool = School::create([
            'npsn' => '20200999',
            'name' => 'SMK Inactive',
            'slug' => 'smk-inactive',
            'status' => 'inactive',
        ]);

        $teacherInactiveSchool = User::factory()->create([
            'role' => 'guru',
            'school_id' => $inactiveSchool->id,
        ]);

        $this->actingAs($teacherNoSchool)->get('/media')->assertForbidden();
        $this->actingAs($teacherNoSchool)->post('/media', ['name' => 'Fail', 'plants' => ['Cabai']])->assertForbidden();

        $this->actingAs($teacherInactiveSchool)->get('/media')->assertForbidden();
        $this->actingAs($teacherInactiveSchool)->post('/media', ['name' => 'Fail', 'plants' => ['Cabai']])->assertForbidden();
    }

    public function test_functional_views_render_successfully_for_authorized_educator(): void
    {
        $media = Media::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Bedengan Hidroponik Selada Sukaraja',
            'device_id' => $this->deviceA->id,
            'media_slot' => 1,
            'plants' => ['Selada Keriting', 'Pakcoy'],
            'plants_condition' => [
                ['tanaman' => 'Selada Keriting', 'kondisi' => 'Kondisi tanah ideal'],
            ],
            'uploaded_by' => $this->teacherA->id,
        ]);

        // 1. Index view
        $indexResponse = $this->actingAs($this->teacherA)->get('/media');
        $indexResponse->assertOk();
        $indexResponse->assertViewIs('pages.media.index');
        $indexResponse->assertSee('Bedengan Hidroponik Selada Sukaraja');
        $indexResponse->assertSee('TK-MEDIA-A');
        $indexResponse->assertSee('Selada Keriting');

        // 2. Create view
        $createResponse = $this->actingAs($this->teacherA)->get('/media/create');
        $createResponse->assertOk();
        $createResponse->assertViewIs('pages.media.create');

        // 3. Edit view
        $editResponse = $this->actingAs($this->teacherA)->get("/media/{$media->id}/edit");
        $editResponse->assertOk();
        $editResponse->assertViewIs('pages.media.edit');
        $editResponse->assertSee('Bedengan Hidroponik Selada Sukaraja');
    }

    public function test_teacher_can_create_media_tanam_with_agronomy_evaluation(): void
    {
        TelemetryReading::create([
            'device_id' => $this->deviceA->id,
            'provenance' => 'hardware',
            'ph' => 6.20,
            'ec' => 1400.0,
            'humidity' => 68.5,
            'temperature' => 26.5,
            'nitrogen' => 85.0,
            'phosphorus' => 45.0,
            'potassium' => 120.0,
            'recorded_at' => now(),
        ]);

        $response = $this->actingAs($this->teacherA)->post('/media', [
            'name' => 'Plot Cabai & Tomat Sukaraja',
            'device_id' => $this->deviceA->id,
            'plants' => ['Cabai Rawit', 'Tomat Cherry'],
        ]);

        $response->assertRedirect('/media');
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('media', [
            'name' => 'Plot Cabai & Tomat Sukaraja',
            'school_id' => $this->schoolA->id,
            'device_id' => $this->deviceA->id,
            'uploaded_by' => $this->teacherA->id,
        ]);

        $created = Media::where('name', 'Plot Cabai & Tomat Sukaraja')->firstOrFail();
        $this->assertIsArray($created->plants);
        $this->assertCount(2, $created->plants);
        $this->assertIsArray($created->plants_condition);
        $this->assertCount(1, $created->plants_condition);
        $this->assertStringContainsString('pH 6.2', $created->plants_condition[0]['kondisi']);
    }

    public function test_teacher_can_update_media_tanam_and_reevaluate_conditions(): void
    {
        $media = Media::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Plot Awal',
            'device_id' => $this->deviceA->id,
            'plants' => ['Cabai Rawit'],
            'uploaded_by' => $this->teacherA->id,
        ]);

        TelemetryReading::create([
            'device_id' => $this->deviceA->id,
            'provenance' => 'hardware',
            'ph' => 7.10,
            'ec' => 1600.0,
            'humidity' => 72.0,
            'temperature' => 28.0,
            'recorded_at' => now(),
        ]);

        $response = $this->actingAs($this->teacherA)->put("/media/{$media->id}", [
            'name' => 'Plot Terupdate Sukaraja',
            'device_id' => $this->deviceA->id,
            'plants' => ['Melon Golden', 'Semangka'],
        ]);

        $response->assertRedirect('/media');
        $response->assertSessionHas('success');

        $media->refresh();
        $this->assertEquals('Plot Terupdate Sukaraja', $media->name);
        $this->assertEquals(['Melon Golden', 'Semangka'], $media->plants);
        $this->assertStringContainsString('Melon Golden', $media->plants_condition[0]['tanaman']);
        $this->assertStringContainsString('pH 7.1', $media->plants_condition[0]['kondisi']);
    }

    public function test_teacher_can_delete_media_tanam(): void
    {
        $media = Media::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Plot Dihapus',
            'plants' => ['Terong Ungu'],
            'uploaded_by' => $this->teacherA->id,
        ]);

        $this->assertDatabaseHas('media', ['id' => $media->id]);

        $response = $this->actingAs($this->teacherA)->delete("/media/{$media->id}");
        $response->assertRedirect('/media');
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('media', ['id' => $media->id]);
    }

    public function test_cross_school_idor_protection_for_edit_update_destroy(): void
    {
        $mediaB = Media::create([
            'school_id' => $this->schoolB->id,
            'name' => 'Plot Privat Sekolah B',
            'device_id' => $this->deviceB->id,
            'plants' => ['Kangkung Darat'],
            'uploaded_by' => $this->teacherB->id,
        ]);

        // Teacher A cannot edit School B's media
        $this->actingAs($this->teacherA)
            ->get("/media/{$mediaB->id}/edit")
            ->assertForbidden();

        // Teacher A cannot update School B's media
        $this->actingAs($this->teacherA)
            ->put("/media/{$mediaB->id}", [
                'name' => 'IDOR Overwrite',
                'plants' => ['Bawang Merah'],
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('media', [
            'id' => $mediaB->id,
            'name' => 'Plot Privat Sekolah B',
        ]);

        // Teacher A cannot delete School B's media
        $this->actingAs($this->teacherA)
            ->delete("/media/{$mediaB->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('media', ['id' => $mediaB->id]);
    }

    public function test_device_selection_is_strictly_scoped_to_teacher_school(): void
    {
        // Teacher A attempting to bind Device B (belongs to School B) is blocked (403)
        $this->actingAs($this->teacherA)->post('/media', [
            'name' => 'Cross-School Device Binding Attempt',
            'device_id' => $this->deviceB->id,
            'plants' => ['Cabai Rawit'],
        ])->assertForbidden();

        // School admin of School A also cannot bypass device_id tenancy validation
        $schoolAdmin = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->schoolA->id,
        ]);
        $response = $this->actingAs($schoolAdmin)->post('/media', [
            'name' => 'Cross-School Device Binding Attempt',
            'device_id' => $this->deviceB->id,
            'plants' => ['Cabai Rawit'],
        ]);

        $response->assertSessionHasErrors('device_id');
        $this->assertDatabaseMissing('media', ['name' => 'Cross-School Device Binding Attempt']);
    }

    public function test_telemetry_reading_is_isolated_to_school_devices_and_never_leaks_cross_school(): void
    {
        // Device B has acidic readings
        TelemetryReading::create([
            'device_id' => $this->deviceB->id,
            'provenance' => 'hardware',
            'ph' => 4.10,
            'humidity' => 30.0,
            'temperature' => 38.0,
            'recorded_at' => now(),
        ]);

        // School A creates media without specifying a device (should use baseline, NOT School B telemetry!)
        $response = $this->actingAs($this->teacherA)->post('/media', [
            'name' => 'Plot Sukaraja No Workstation',
            'device_id' => null,
            'plants' => ['Cabai Rawit'],
        ]);

        $response->assertRedirect('/media');

        $created = Media::where('name', 'Plot Sukaraja No Workstation')->firstOrFail();
        $this->assertStringNotContainsString('pH 4.1', $created->plants_condition[0]['kondisi']);
        $this->assertStringContainsString('Data telemetri sensor stasiun belum tercatat', $created->plants_condition[0]['kondisi']);
    }

    public function test_superuser_has_management_access_to_media(): void
    {
        $media = Media::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Plot Superuser Sukaraja',
            'plants' => ['Cabai Rawit'],
        ]);

        $this->actingAs($this->superuser)->get('/media')->assertOk();
        $this->actingAs($this->superuser)->get('/media/create')->assertOk();
        $this->actingAs($this->superuser)->get("/media/{$media->id}/edit")->assertOk();
    }

    public function test_school_admin_can_crud_media_with_soil_type_integration(): void
    {
        $schoolAdmin = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->schoolA->id,
            'name' => 'Admin Sekolah Sukaraja',
        ]);

        $soil = SoilType::create([
            'is_global' => true,
            'school_id' => null,
            'name' => 'Andosol Uji',
            'code' => 'SOIL-TEST-01',
            'ideal_ph_min' => 5.5,
            'ideal_ph_max' => 6.5,
            'ideal_ec_min' => 1000,
            'ideal_ec_max' => 2000,
            'ideal_moisture_min' => 55,
            'ideal_moisture_max' => 75,
        ]);

        $createResponse = $this->actingAs($schoolAdmin)->post('/media', [
            'name' => 'Plot Admin Sekolah A',
            'device_id' => $this->deviceA->id,
            'soil_type_id' => $soil->id,
            'plants' => ['Tomat Cherry'],
        ]);

        $createResponse->assertRedirect('/media');
        $this->assertDatabaseHas('media', [
            'name' => 'Plot Admin Sekolah A',
            'school_id' => $this->schoolA->id,
            'soil_type_id' => $soil->id,
        ]);

        $indexResponse = $this->actingAs($schoolAdmin)->get('/media');
        $indexResponse->assertOk();
        $indexResponse->assertSee('Andosol Uji');
    }

    public function test_cross_school_soil_type_idor_is_blocked(): void
    {
        $soilB = SoilType::create([
            'is_global' => false,
            'school_id' => $this->schoolB->id,
            'name' => 'Racikan Rahasia Sekolah B',
            'ideal_ph_min' => 6.0,
            'ideal_ph_max' => 7.0,
            'ideal_ec_min' => 1000,
            'ideal_ec_max' => 2000,
            'ideal_moisture_min' => 50,
            'ideal_moisture_max' => 70,
        ]);

        $response = $this->actingAs($this->teacherA)->post('/media', [
            'name' => 'IDOR Soil Bind',
            'soil_type_id' => $soilB->id,
            'plants' => ['Tomat Cherry'],
        ]);

        $response->assertSessionHasErrors('soil_type_id');
        $this->assertDatabaseMissing('media', ['name' => 'IDOR Soil Bind']);
    }

    public function test_dynamic_agronomy_evaluation_uses_crop_and_soil_benchmarks(): void
    {
        $crop = CropType::create([
            'is_global' => true,
            'school_id' => null,
            'name' => 'Kentang Granola',
            'category' => 'Sayuran Umbi',
            'optimal_ph_min' => 5.2,
            'optimal_ph_max' => 6.2,
            'optimal_ec_min' => 1400,
            'optimal_ec_max' => 2000,
            'optimal_temp_min' => 16,
            'optimal_temp_max' => 22,
            'optimal_moisture_min' => 60,
            'optimal_moisture_max' => 75,
        ]);

        $soil = SoilType::create([
            'is_global' => true,
            'school_id' => null,
            'name' => 'Tanah Andosol',
            'ideal_ph_min' => 5.5,
            'ideal_ph_max' => 6.5,
            'ideal_ec_min' => 1000,
            'ideal_ec_max' => 2000,
            'ideal_moisture_min' => 55,
            'ideal_moisture_max' => 75,
        ]);

        // pH 5.6 is ideal for Kentang Granola (5.2-6.2), temp 20 is ideal (16-22), moisture 65 is ideal (60-75)
        TelemetryReading::create([
            'device_id' => $this->deviceA->id,
            'provenance' => 'hardware',
            'ph' => 5.6,
            'ec' => 1600,
            'humidity' => 65,
            'temperature' => 20,
            'recorded_at' => now(),
        ]);

        $this->actingAs($this->teacherA)->post('/media', [
            'name' => 'Bedengan Kentang Dataran Tinggi',
            'device_id' => $this->deviceA->id,
            'soil_type_id' => $soil->id,
            'plants' => [$crop->name],
        ])->assertRedirect('/media');

        $media = Media::where('name', 'Bedengan Kentang Dataran Tinggi')->firstOrFail();
        $condition = $media->plants_condition[0];

        $this->assertEquals('optimal', $condition['status']);
        $this->assertStringContainsString('Tanah Andosol', $condition['kondisi']);
        $this->assertStringContainsString('ideal 5.2–6.2', $condition['kondisi']);
    }

    public function test_teacher_can_assign_swap_move_and_unassign_media_slots_exclusively(): void
    {
        $mediaOne = Media::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Racikan Pakcoy Laci 1',
            'plants' => ['Pakcoy Hidroponik'],
            'uploaded_by' => $this->teacherA->id,
        ]);

        $mediaTwo = Media::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Racikan Cabai Laci 2',
            'plants' => ['Cabai Merah Keriting'],
            'uploaded_by' => $this->teacherA->id,
        ]);

        // 1. Mount $mediaOne to slot 1
        $this->actingAs($this->teacherA)
            ->post('/media/slots/assign', [
                'device_id' => $this->deviceA->id,
                'media_slot' => 1,
                'assign_mode' => 'existing',
                'media_id' => $mediaOne->id,
            ])
            ->assertRedirect('/media');

        $mediaOne->refresh();
        $this->assertSame($this->deviceA->id, $mediaOne->device_id);
        $this->assertSame(1, $mediaOne->media_slot);

        // 2. Swap slot 1 occupant to $mediaTwo -> $mediaOne is automatically detached (not deleted)
        $this->actingAs($this->teacherA)
            ->post('/media/slots/assign', [
                'device_id' => $this->deviceA->id,
                'media_slot' => 1,
                'assign_mode' => 'existing',
                'media_id' => $mediaTwo->id,
            ])
            ->assertRedirect('/media');

        $mediaOne->refresh();
        $mediaTwo->refresh();
        $this->assertNull($mediaOne->device_id);
        $this->assertNull($mediaOne->media_slot);
        $this->assertSame($this->deviceA->id, $mediaTwo->device_id);
        $this->assertSame(1, $mediaTwo->media_slot);

        // 3. Edit $mediaTwo composition with preserve_placement=1 -> keeps slot 1 placement intact
        $this->actingAs($this->teacherA)
            ->put("/media/{$mediaTwo->id}", [
                'name' => 'Racikan Cabai Updated',
                'plants' => ['Cabai Merah Keriting'],
                'preserve_placement' => '1',
            ])
            ->assertRedirect('/media');

        $mediaTwo->refresh();
        $this->assertSame('Racikan Cabai Updated', $mediaTwo->name);
        $this->assertSame($this->deviceA->id, $mediaTwo->device_id);
        $this->assertSame(1, $mediaTwo->media_slot);

        // 4. Quick-create a new media directly into slot 3
        $this->actingAs($this->teacherA)
            ->post('/media/slots/assign', [
                'device_id' => $this->deviceA->id,
                'media_slot' => 3,
                'assign_mode' => 'quick_create',
                'name' => 'Melon Slot Kanan',
                'plant' => 'Melon Golden',
            ])
            ->assertRedirect('/media');

        $melon = Media::where('name', 'Melon Slot Kanan')->firstOrFail();
        $this->assertSame($this->deviceA->id, $melon->device_id);
        $this->assertSame(3, $melon->media_slot);
        $this->assertSame(['Melon Golden'], $melon->plants);

        // 5. Unassign slot 1 -> $mediaTwo stays in catalog with null device/slot
        $this->actingAs($this->teacherA)
            ->post('/media/slots/unassign', [
                'device_id' => $this->deviceA->id,
                'media_slot' => 1,
            ])
            ->assertRedirect('/media');

        $mediaTwo->refresh();
        $this->assertNull($mediaTwo->device_id);
        $this->assertNull($mediaTwo->media_slot);
    }

    public function test_slot_endpoints_enforce_role_and_school_tenancy(): void
    {
        $mediaB = Media::create([
            'school_id' => $this->schoolB->id,
            'name' => 'Media Sekolah B',
            'plants' => ['Tomat Cherry'],
            'uploaded_by' => $this->teacherB->id,
        ]);

        // Student cannot access slot assignment endpoints
        $this->actingAs($this->studentA)
            ->post('/media/slots/assign', [
                'device_id' => $this->deviceA->id,
                'media_slot' => 1,
                'assign_mode' => 'quick_create',
                'name' => 'Hack',
                'plant' => 'Tomat Cherry',
            ])
            ->assertForbidden();

        // Teacher A cannot mount School B's media onto Device A
        $this->actingAs($this->teacherA)
            ->post('/media/slots/assign', [
                'device_id' => $this->deviceA->id,
                'media_slot' => 1,
                'assign_mode' => 'existing',
                'media_id' => $mediaB->id,
            ])
            ->assertSessionHasErrors('media_id');

        // Teacher A cannot unassign Device B's slots
        $this->actingAs($this->teacherA)
            ->post('/media/slots/unassign', [
                'device_id' => $this->deviceB->id,
                'media_slot' => 1,
            ])
            ->assertSessionHasErrors('device_id');
    }

    public function test_two_level_crop_hierarchy_npk_evaluation_and_hst_growth_progress(): void
    {
        $group = CropType::create([
            'parent_id' => null,
            'is_global' => true,
            'school_id' => null,
            'name' => 'Hortikultura — Buah Semusim',
            'category' => 'Buah Semusim',
            'growing_days' => 75,
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 7.0,
            'optimal_ec_min' => 1500,
            'optimal_ec_max' => 2500,
            'optimal_temp_min' => 24,
            'optimal_temp_max' => 32,
            'optimal_moisture_min' => 50,
            'optimal_moisture_max' => 70,
            'optimal_n_min' => 70,
            'optimal_n_max' => 140,
            'optimal_p_min' => 35,
            'optimal_p_max' => 70,
            'optimal_k_min' => 140,
            'optimal_k_max' => 250,
        ]);

        // Create school variety under parent group omitting NPK/moisture -> inherits from group (admin_sekolah / superuser only)
        $schoolAdmin = User::factory()->create(['role' => 'admin_sekolah', 'school_id' => $this->schoolA->id]);
        $this->actingAs($schoolAdmin)
            ->post('/master/crop-types', [
                'parent_id' => $group->id,
                'target_scope' => 'school',
                'name' => 'Melon Golden Subang',
                'growing_days' => 70,
            ])
            ->assertRedirect();

        $variety = CropType::where('name', 'Melon Golden Subang')->firstOrFail();
        $this->assertSame($group->id, $variety->parent_id);
        $this->assertSame('Buah Semusim', $variety->category);
        $this->assertSame(70, $variety->growing_days);
        $this->assertEquals(140.0, (float) $variety->optimal_k_min);

        // Low N (40 < 70) and low K (90 < 140) should trigger warning/NPK feedback
        TelemetryReading::create([
            'device_id' => $this->deviceA->id,
            'provenance' => 'hardware',
            'ph' => 6.4,
            'ec' => 2000,
            'humidity' => 60,
            'temperature' => 27,
            'nitrogen' => 40,
            'phosphorus' => 50,
            'potassium' => 90,
            'recorded_at' => now(),
        ]);

        $this->actingAs($this->teacherA)
            ->post('/media/slots/assign', [
                'device_id' => $this->deviceA->id,
                'media_slot' => 1,
                'assign_mode' => 'quick_create',
                'name' => 'Plot Melon Laci 1',
                'plant' => 'Melon Golden Subang',
                'planted_at' => now()->subDays(14)->format('Y-m-d'),
            ])
            ->assertRedirect('/media');

        $media = Media::where('name', 'Plot Melon Laci 1')->firstOrFail();
        $cond = $media->plants_condition[0];
        $this->assertSame('warning', $cond['status']);
        $this->assertStringContainsString('kurang; ideal 70–140', $cond['kondisi']);

        $progress = app(PlantConditionEvaluator::class)->resolveGrowthProgress($media, $this->schoolA->id);
        $this->assertNotNull($progress);
        $this->assertSame(14, $progress['hst']);
        $this->assertSame(70, $progress['growing_days']);
        $this->assertFalse($progress['is_harvest_ready']);
    }

    public function test_only_admin_can_activate_sensor_slot_from_media_and_teacher_or_cross_school_is_denied(): void
    {
        $this->actingAs($this->teacherA)
            ->post('/media/slots/activate-sensor', [
                'device_id' => $this->deviceA->id,
                'media_slot' => 2,
            ])
            ->assertForbidden();

        $adminA = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->schoolA->id,
        ]);
        $adminB = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->schoolB->id,
        ]);

        $this->actingAs($adminA)
            ->post('/media/slots/activate-sensor', [
                'device_id' => $this->deviceA->id,
                'media_slot' => 2,
            ])
            ->assertRedirect('/media');

        $this->assertSame(2, $this->deviceA->fresh()->active_media_slot);

        // Cross-school device activation must fail validation (not owned by adminB's school)
        $this->actingAs($adminB)
            ->post('/media/slots/activate-sensor', [
                'device_id' => $this->deviceA->id,
                'media_slot' => 3,
            ])
            ->assertSessionHasErrors('device_id');

        $this->assertSame(2, $this->deviceA->fresh()->active_media_slot);
    }

    public function test_teacher_can_harvest_own_media_and_cross_school_is_forbidden(): void
    {
        $media = Media::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Plot Panen Laci 1',
            'device_id' => $this->deviceA->id,
            'media_slot' => 1,
            'status' => 'active',
            'plants' => ['Cabai Rawit'],
        ]);
        $this->deviceA->update(['active_media_slot' => 1]);

        $this->actingAs($this->teacherB)
            ->post("/media/{$media->id}/harvest")
            ->assertForbidden();

        $this->actingAs($this->teacherA)
            ->post("/media/{$media->id}/harvest")
            ->assertRedirect('/media');

        $freshMedia = $media->fresh();
        $this->assertSame('harvested', $freshMedia->status);
        $this->assertNotNull($freshMedia->harvested_at);
        $this->assertNull($freshMedia->device_id);
        $this->assertNull($freshMedia->media_slot);
        $this->assertNull($this->deviceA->fresh()->active_media_slot);
    }

    public function test_substrate_compatibility_evaluator_detects_ph_and_moisture_mismatch(): void
    {
        $crop = CropType::create([
            'is_global' => true,
            'name' => 'Tanaman Uji Netral',
            'category' => 'Sayuran',
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 7.0,
            'optimal_moisture_min' => 60,
            'optimal_moisture_max' => 80,
        ]);

        $acidSoil = SoilType::create([
            'is_global' => true,
            'name' => 'Gambut Asam Uji',
            'ideal_ph_min' => 4.0,
            'ideal_ph_max' => 5.0,
            'ideal_moisture_min' => 85,
            'ideal_moisture_max' => 95,
        ]);

        $compat = app(PlantConditionEvaluator::class)
            ->evaluateSubstrateCompatibility($crop, $acidSoil);

        $this->assertNotNull($compat);
        $this->assertSame('mismatch', $compat['status']);
        $this->assertNotEmpty($compat['notes']);
    }

    public function test_reusable_media_recipe_can_be_mounted_across_multiple_drawers_and_deleted_safely(): void
    {
        $soil = SoilType::create([
            'is_global' => false,
            'school_id' => $this->schoolA->id,
            'name' => 'Cocopeat Uji Multi',
            'ideal_ph_min' => 5.8,
            'ideal_ph_max' => 6.8,
        ]);

        $this->actingAs($this->teacherA)
            ->post('/media/recipes', [
                'name' => 'Racikan Multi Laci',
                'soil_type_id' => $soil->id,
                'planting_mode' => 'substrate_only',
            ])
            ->assertRedirect('/media');

        $recipe = MediaRecipe::where('name', 'Racikan Multi Laci')->firstOrFail();

        // Deprecated recipe assign_mode is blocked with 403
        $this->actingAs($this->teacherA)
            ->post('/media/slots/assign', [
                'device_id' => $this->deviceA->id,
                'media_slot' => 1,
                'assign_mode' => 'recipe',
                'recipe_id' => $recipe->id,
                'planted_at' => now()->subDays(5)->format('Y-m-d'),
            ])
            ->assertForbidden();

        // Mount media linked to recipe directly and verify recipe deletion leaves drawers intact
        $slot1 = Media::create([
            'school_id' => $this->schoolA->id,
            'device_id' => $this->deviceA->id,
            'media_slot' => 1,
            'recipe_id' => $recipe->id,
            'name' => 'Laci 1 Multi',
            'soil_type_id' => $soil->id,
            'planted_at' => now()->subDays(5),
        ]);
        $slot2 = Media::create([
            'school_id' => $this->schoolA->id,
            'device_id' => $this->deviceA->id,
            'media_slot' => 2,
            'recipe_id' => $recipe->id,
            'name' => 'Laci 2 Multi',
            'soil_type_id' => $soil->id,
            'planted_at' => now()->subDays(1),
        ]);
        $this->assertNotSame($slot1->id, $slot2->id);
        $this->assertSame(5, $slot1->hst);
        $this->assertSame(1, $slot2->hst);

        // Deleting recipe leaves active drawers intact (recipe_id becomes null)
        $this->actingAs($this->teacherA)
            ->delete("/media/recipes/{$recipe->id}")
            ->assertRedirect('/media');

        $this->assertDatabaseMissing('media_recipes', ['id' => $recipe->id]);
        $this->assertSame($this->deviceA->id, $slot1->fresh()->device_id);
        $this->assertSame(1, $slot1->fresh()->media_slot);
        $this->assertNull($slot1->fresh()->recipe_id);
        $this->assertSame($this->deviceA->id, $slot2->fresh()->device_id);
        $this->assertSame(2, $slot2->fresh()->media_slot);
    }

    public function test_media_recipe_crud_enforces_school_tenancy(): void
    {
        $recipeA = MediaRecipe::create([
            'school_id' => $this->schoolA->id,
            'name' => 'Racikan Sekolah A',
            'plants' => ['Cabai Merah Keriting'],
            'created_by' => $this->teacherA->id,
        ]);

        $this->actingAs($this->teacherB)
            ->put("/media/recipes/{$recipeA->id}", [
                'name' => 'Diubah Sekolah B',
                'plants' => ['Tomat'],
            ])
            ->assertForbidden();

        $this->actingAs($this->teacherB)
            ->delete("/media/recipes/{$recipeA->id}")
            ->assertForbidden();

        $this->actingAs($this->teacherB)
            ->post('/media/slots/assign', [
                'device_id' => $this->deviceB->id,
                'media_slot' => 1,
                'assign_mode' => 'recipe',
                'recipe_id' => $recipeA->id,
            ])
            ->assertForbidden();
    }
}
