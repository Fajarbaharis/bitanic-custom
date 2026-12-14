<?php

namespace Tests\Feature;

use App\Models\CropType;
use App\Models\School;
use App\Models\SoilType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SoilAndCropMasterTest extends TestCase
{
    use RefreshDatabase;

    private User $superuser;

    private User $admin;

    private User $otherAdmin;

    private User $teacher;

    private User $otherTeacher;

    private School $school;

    private School $otherSchool;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '10203050',
            'name' => 'SMK Pertanian Sejahtera',
            'slug' => 'smk-pertanian-sejahtera',
            'status' => 'active',
        ]);

        $this->otherSchool = School::create([
            'npsn' => '10203099',
            'name' => 'SMKN 2 Agribisnis',
            'slug' => 'smkn-2-agribisnis',
            'status' => 'active',
        ]);

        $this->superuser = User::factory()->create([
            'role' => 'superuser',
            'name' => 'Root Superuser',
        ]);

        $this->admin = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->school->id,
            'name' => 'Admin Sekolah Agronomi',
        ]);

        $this->otherAdmin = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->otherSchool->id,
            'name' => 'Admin Sekolah Lain',
        ]);

        $this->teacher = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->school->id,
            'name' => 'Guru Agronomi',
        ]);

        $this->otherTeacher = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->otherSchool->id,
            'name' => 'Guru Sekolah Lain',
        ]);
    }

    public function test_superuser_can_crud_soil_types(): void
    {
        // 1. Create global soil type
        $createResponse = $this->actingAs($this->superuser)->post(route('master.soil-types.store'), [
            'name' => 'Tanah Vertisol Lempung Hitam',
            'code' => 'SOIL-VRT-01',
            'characteristics' => 'Kadar lempung montmorilonit tinggi, mengembang saat basah dan retak saat kering.',
            'ideal_ph_min' => 6.5,
            'ideal_ph_max' => 7.8,
            'ideal_ec_min' => 800,
            'ideal_ec_max' => 1800,
            'ideal_moisture_min' => 40,
            'ideal_moisture_max' => 60,
        ]);

        $createResponse->assertRedirect();
        $this->assertDatabaseHas('soil_types', [
            'name' => 'Tanah Vertisol Lempung Hitam',
            'code' => 'SOIL-VRT-01',
            'is_global' => true,
            'school_id' => null,
        ]);

        $soil = SoilType::where('code', 'SOIL-VRT-01')->first();
        $this->assertNotNull($soil);

        // 2. Read Index
        $indexResponse = $this->actingAs($this->superuser)->get(route('master.soil-types.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Tanah Vertisol Lempung Hitam');

        // 3. Update
        $updateResponse = $this->actingAs($this->superuser)->put(route('master.soil-types.update', $soil->id), [
            'name' => 'Tanah Vertisol Lempung Hitam Revisi',
            'code' => 'SOIL-VRT-01-REV',
            'ideal_ph_min' => 6.2,
            'ideal_ph_max' => 7.5,
            'ideal_ec_min' => 850,
            'ideal_ec_max' => 1900,
            'ideal_moisture_min' => 45,
            'ideal_moisture_max' => 65,
        ]);
        $updateResponse->assertRedirect();
        $this->assertDatabaseHas('soil_types', [
            'id' => $soil->id,
            'name' => 'Tanah Vertisol Lempung Hitam Revisi',
            'code' => 'SOIL-VRT-01-REV',
        ]);

        // 4. Delete
        $deleteResponse = $this->actingAs($this->superuser)->delete(route('master.soil-types.destroy', $soil->id));
        $deleteResponse->assertRedirect();
        $this->assertDatabaseMissing('soil_types', ['id' => $soil->id]);
    }

    public function test_superuser_can_crud_crop_types(): void
    {
        // 1. Create global crop type
        $createResponse = $this->actingAs($this->superuser)->post(route('master.crop-types.store'), [
            'name' => 'Selada Romaine Hidroponik',
            'scientific_name' => 'Lactuca sativa L. var. longifolia',
            'category' => 'Sayuran Daun',
            'growing_days' => 45,
            'description' => 'Selada renyah kebutuhan EC rendah-sedang.',
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 6.8,
            'optimal_ec_min' => 1200,
            'optimal_ec_max' => 1800,
            'optimal_temp_min' => 18,
            'optimal_temp_max' => 24,
            'optimal_moisture_min' => 65,
            'optimal_moisture_max' => 85,
            'optimal_n_min' => 120,
            'optimal_n_max' => 180,
            'optimal_p_min' => 30,
            'optimal_p_max' => 60,
            'optimal_k_min' => 150,
            'optimal_k_max' => 220,
        ]);

        $createResponse->assertRedirect();
        $this->assertDatabaseHas('crop_types', [
            'name' => 'Selada Romaine Hidroponik',
            'scientific_name' => 'Lactuca sativa L. var. longifolia',
            'is_global' => true,
            'school_id' => null,
        ]);

        $crop = CropType::where('name', 'Selada Romaine Hidroponik')->first();
        $this->assertNotNull($crop);

        // 2. Read Index
        $indexResponse = $this->actingAs($this->superuser)->get(route('master.crop-types.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Selada Romaine Hidroponik');

        // 3. Update
        $updateResponse = $this->actingAs($this->superuser)->put(route('master.crop-types.update', $crop->id), [
            'name' => 'Selada Romaine Super Green',
            'scientific_name' => 'Lactuca sativa L.',
            'category' => 'Sayuran Daun',
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 6.7,
            'optimal_ec_min' => 1300,
            'optimal_ec_max' => 1900,
            'optimal_temp_min' => 19,
            'optimal_temp_max' => 25,
            'optimal_moisture_min' => 70,
            'optimal_moisture_max' => 90,
        ]);
        $updateResponse->assertRedirect();
        $this->assertDatabaseHas('crop_types', [
            'id' => $crop->id,
            'name' => 'Selada Romaine Super Green',
        ]);

        // 4. Delete
        $deleteResponse = $this->actingAs($this->superuser)->delete(route('master.crop-types.destroy', $crop->id));
        $deleteResponse->assertRedirect();
        $this->assertDatabaseMissing('crop_types', ['id' => $crop->id]);
    }

    public function test_teacher_can_view_global_master_data_and_create_own_school_crop(): void
    {
        // Setup global crop
        $globalCrop = CropType::create([
            'is_global' => true,
            'school_id' => null,
            'name' => 'Tomat Cherry Nasional',
            'category' => 'Sayuran Buah',
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 6.8,
            'optimal_ec_min' => 1500,
            'optimal_ec_max' => 2500,
            'optimal_temp_min' => 22,
            'optimal_temp_max' => 30,
            'optimal_moisture_min' => 60,
            'optimal_moisture_max' => 80,
        ]);

        // Teacher can view the list and see the global crop
        $indexResponse = $this->actingAs($this->teacher)->get(route('master.crop-types.index'));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Tomat Cherry Nasional');
        $indexResponse->assertSee('Standar Nasional');

        // Teacher (guru) is read-only on crop master mutations
        $this->actingAs($this->teacher)->post(route('master.crop-types.store'), [
            'name' => 'Tomat Guru Ditolak',
            'category' => 'Sayuran Buah',
            'optimal_ph_min' => 6.2,
            'optimal_ph_max' => 6.9,
            'optimal_ec_min' => 1600,
            'optimal_ec_max' => 2400,
            'optimal_temp_min' => 21,
            'optimal_temp_max' => 29,
            'optimal_moisture_min' => 65,
            'optimal_moisture_max' => 75,
        ])->assertForbidden();

        // School admin creates a school custom crop
        $createResponse = $this->actingAs($this->admin)->post(route('master.crop-types.store'), [
            'name' => 'Tomat Cherry Servo Lahan A',
            'category' => 'Sayuran Buah',
            'optimal_ph_min' => 6.2,
            'optimal_ph_max' => 6.9,
            'optimal_ec_min' => 1600,
            'optimal_ec_max' => 2400,
            'optimal_temp_min' => 21,
            'optimal_temp_max' => 29,
            'optimal_moisture_min' => 65,
            'optimal_moisture_max' => 75,
        ]);

        $createResponse->assertRedirect();
        $this->assertDatabaseHas('crop_types', [
            'name' => 'Tomat Cherry Servo Lahan A',
            'school_id' => $this->school->id,
            'is_global' => false,
        ]);
    }

    public function test_teacher_can_update_and_delete_own_school_crop(): void
    {
        $schoolCrop = CropType::create([
            'is_global' => false,
            'school_id' => $this->school->id,
            'name' => 'Cabai Rawit SMKN 1',
            'category' => 'Sayuran Buah',
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 6.8,
            'optimal_ec_min' => 1500,
            'optimal_ec_max' => 2500,
            'optimal_temp_min' => 22,
            'optimal_temp_max' => 30,
            'optimal_moisture_min' => 60,
            'optimal_moisture_max' => 80,
        ]);

        // School admin updates own crop
        $updateResponse = $this->actingAs($this->admin)->put(route('master.crop-types.update', $schoolCrop->id), [
            'name' => 'Cabai Rawit SMKN 1 Revisi',
            'category' => 'Sayuran Buah',
            'optimal_ph_min' => 6.1,
            'optimal_ph_max' => 6.7,
            'optimal_ec_min' => 1550,
            'optimal_ec_max' => 2450,
            'optimal_temp_min' => 22,
            'optimal_temp_max' => 30,
            'optimal_moisture_min' => 60,
            'optimal_moisture_max' => 80,
        ]);

        $updateResponse->assertRedirect();
        $this->assertDatabaseHas('crop_types', [
            'id' => $schoolCrop->id,
            'name' => 'Cabai Rawit SMKN 1 Revisi',
        ]);

        // School admin deletes own crop
        $deleteResponse = $this->actingAs($this->admin)->delete(route('master.crop-types.destroy', $schoolCrop->id));
        $deleteResponse->assertRedirect();
        $this->assertDatabaseMissing('crop_types', ['id' => $schoolCrop->id]);
    }

    public function test_teacher_cannot_update_or_delete_global_crop(): void
    {
        $globalCrop = CropType::create([
            'is_global' => true,
            'school_id' => null,
            'name' => 'Melon Madu Nasional',
            'category' => 'Buah Semusim',
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 7.0,
            'optimal_ec_min' => 1800,
            'optimal_ec_max' => 2500,
            'optimal_temp_min' => 24,
            'optimal_temp_max' => 32,
            'optimal_moisture_min' => 50,
            'optimal_moisture_max' => 70,
        ]);

        // Teacher attempts to update global crop -> forbidden
        $this->actingAs($this->teacher)
            ->put(route('master.crop-types.update', $globalCrop->id), [
                'name' => 'Melon Madu Diubah Guru',
                'category' => 'Buah Semusim',
                'optimal_ph_min' => 6.0,
                'optimal_ph_max' => 7.0,
                'optimal_ec_min' => 1800,
                'optimal_ec_max' => 2500,
                'optimal_temp_min' => 24,
                'optimal_temp_max' => 32,
                'optimal_moisture_min' => 50,
                'optimal_moisture_max' => 70,
            ])
            ->assertForbidden();

        // Teacher attempts to delete global crop -> forbidden
        $this->actingAs($this->teacher)
            ->delete(route('master.crop-types.destroy', $globalCrop->id))
            ->assertForbidden();

        $this->assertDatabaseHas('crop_types', ['id' => $globalCrop->id]);
    }

    public function test_cross_school_idor_protection_for_crops(): void
    {
        // Crop belonging to otherSchool
        $otherCrop = CropType::create([
            'is_global' => false,
            'school_id' => $this->otherSchool->id,
            'name' => 'Varietas Rahasia Sekolah Lain',
            'category' => 'Tanaman Khusus',
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 7.0,
            'optimal_ec_min' => 1000,
            'optimal_ec_max' => 2000,
            'optimal_temp_min' => 20,
            'optimal_temp_max' => 30,
            'optimal_moisture_min' => 50,
            'optimal_moisture_max' => 70,
        ]);

        // Teacher of school cannot see otherSchool's crop in index
        $indexResponse = $this->actingAs($this->teacher)->get(route('master.crop-types.index'));
        $indexResponse->assertOk();
        $indexResponse->assertDontSee('Varietas Rahasia Sekolah Lain');

        // School admin of school cannot update otherSchool's crop
        $this->actingAs($this->admin)
            ->put(route('master.crop-types.update', $otherCrop->id), [
                'name' => 'Dibajak',
                'category' => 'Tanaman Khusus',
                'optimal_ph_min' => 6.0,
                'optimal_ph_max' => 7.0,
                'optimal_ec_min' => 1000,
                'optimal_ec_max' => 2000,
                'optimal_temp_min' => 20,
                'optimal_temp_max' => 30,
                'optimal_moisture_min' => 50,
                'optimal_moisture_max' => 70,
            ])
            ->assertForbidden();

        // School admin of school cannot delete otherSchool's crop
        $this->actingAs($this->admin)
            ->delete(route('master.crop-types.destroy', $otherCrop->id))
            ->assertForbidden();
    }

    public function test_teacher_can_create_and_manage_own_school_soil_type(): void
    {
        // Teacher (guru) is read-only on soil master mutations
        $this->actingAs($this->teacher)->post(route('master.soil-types.store'), [
            'name' => 'Formula Soil Guru Ditolak',
            'ideal_ph_min' => 6.0,
            'ideal_ph_max' => 6.8,
            'ideal_ec_min' => 1200,
            'ideal_ec_max' => 2000,
            'ideal_moisture_min' => 55,
            'ideal_moisture_max' => 75,
        ])->assertForbidden();

        // School admin creates a school-specific soil type
        $createResponse = $this->actingAs($this->admin)->post(route('master.soil-types.store'), [
            'name' => 'Formula Media Kompos + Cocopeat Lab A',
            'code' => 'SOIL-SCH-01',
            'characteristics' => 'Porositas tinggi untuk pembibitan cabai dan tomat.',
            'ideal_ph_min' => 6.0,
            'ideal_ph_max' => 6.8,
            'ideal_ec_min' => 1200,
            'ideal_ec_max' => 2000,
            'ideal_moisture_min' => 55,
            'ideal_moisture_max' => 75,
        ]);

        $createResponse->assertRedirect();
        $this->assertDatabaseHas('soil_types', [
            'name' => 'Formula Media Kompos + Cocopeat Lab A',
            'school_id' => $this->school->id,
            'is_global' => false,
        ]);

        $soil = SoilType::where('name', 'Formula Media Kompos + Cocopeat Lab A')->first();
        $this->assertNotNull($soil);

        // School admin can update own soil type
        $updateResponse = $this->actingAs($this->admin)->put(route('master.soil-types.update', $soil->id), [
            'name' => 'Formula Media Kompos + Cocopeat Lab A Revisi',
            'ideal_ph_min' => 6.1,
            'ideal_ph_max' => 6.9,
            'ideal_ec_min' => 1250,
            'ideal_ec_max' => 2050,
            'ideal_moisture_min' => 55,
            'ideal_moisture_max' => 75,
        ]);
        $updateResponse->assertRedirect();
        $this->assertDatabaseHas('soil_types', [
            'id' => $soil->id,
            'name' => 'Formula Media Kompos + Cocopeat Lab A Revisi',
        ]);

        // School admin can delete own soil type
        $deleteResponse = $this->actingAs($this->admin)->delete(route('master.soil-types.destroy', $soil->id));
        $deleteResponse->assertRedirect();
        $this->assertDatabaseMissing('soil_types', ['id' => $soil->id]);
    }

    public function test_teacher_cannot_update_or_delete_global_soil_type(): void
    {
        $globalSoil = SoilType::create([
            'is_global' => true,
            'school_id' => null,
            'name' => 'Andosol Nasional',
            'code' => 'SOIL-AND-NAS',
            'ideal_ph_min' => 5.5,
            'ideal_ph_max' => 6.5,
            'ideal_ec_min' => 1000,
            'ideal_ec_max' => 2000,
            'ideal_moisture_min' => 50,
            'ideal_moisture_max' => 70,
        ]);

        // Forbidden to update global
        $this->actingAs($this->teacher)
            ->put(route('master.soil-types.update', $globalSoil->id), [
                'name' => 'Andosol Diubah Guru',
                'ideal_ph_min' => 5.5,
                'ideal_ph_max' => 6.5,
                'ideal_ec_min' => 1000,
                'ideal_ec_max' => 2000,
                'ideal_moisture_min' => 50,
                'ideal_moisture_max' => 70,
            ])
            ->assertForbidden();

        // Forbidden to delete global
        $this->actingAs($this->teacher)
            ->delete(route('master.soil-types.destroy', $globalSoil->id))
            ->assertForbidden();

        $this->assertDatabaseHas('soil_types', ['id' => $globalSoil->id]);
    }

    public function test_guest_cannot_access_soil_and_crop_masters(): void
    {
        $this->get(route('master.soil-types.index'))->assertRedirect(route('login'));
        $this->get(route('master.crop-types.index'))->assertRedirect(route('login'));

        $this->post(route('master.soil-types.store'), ['name' => 'Tanah Ilegal'])
            ->assertRedirect(route('login'));

        $this->post(route('master.crop-types.store'), ['name' => 'Tanaman Ilegal'])
            ->assertRedirect(route('login'));
    }

    public function test_student_can_view_agronomic_standards_read_only_but_cannot_mutate(): void
    {
        $student = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->school->id,
            'name' => 'Siswa Praktikan',
        ]);

        $globalCrop = CropType::create([
            'is_global' => true,
            'school_id' => null,
            'name' => 'Cabai Praktikum Siswa',
            'category' => 'Sayuran Buah',
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 6.8,
            'optimal_ec_min' => 1500,
            'optimal_ec_max' => 2400,
            'optimal_temp_min' => 22,
            'optimal_temp_max' => 30,
            'optimal_moisture_min' => 60,
            'optimal_moisture_max' => 75,
        ]);

        // Student can view both index pages (read-only) without seeing mutation buttons
        $cropIndex = $this->actingAs($student)->get(route('master.crop-types.index'));
        $cropIndex->assertOk();
        $cropIndex->assertSee('Cabai Praktikum Siswa');
        $cropIndex->assertDontSee('Tambah Varietas Sekolah');
        $cropIndex->assertDontSee('Salin ke Sekolah');

        $soilIndex = $this->actingAs($student)->get(route('master.soil-types.index'));
        $soilIndex->assertOk();
        $soilIndex->assertDontSee('Tambah Racikan Tanah Sekolah');

        // Student is strictly forbidden from mutating
        $this->actingAs($student)->post(route('master.crop-types.store'), ['name' => 'Ilegal'])->assertForbidden();
        $this->actingAs($student)->delete(route('master.crop-types.destroy', $globalCrop->id))->assertForbidden();
        $this->actingAs($student)->post(route('master.soil-types.store'), ['name' => 'Ilegal'])->assertForbidden();
    }

    public function test_superuser_can_upload_replace_and_delete_photo_for_soil_types(): void
    {
        Storage::fake('public');

        $photo = UploadedFile::fake()->image('tanah_humus.jpg', 600, 600);

        // 1. Create with photo
        $response = $this->actingAs($this->superuser)->post(route('master.soil-types.store'), [
            'name' => 'Tanah Humus Hutan Tropis',
            'code' => 'SOIL-HMS-01',
            'photo' => $photo,
            'ideal_ph_min' => 6.0,
            'ideal_ph_max' => 7.0,
            'ideal_ec_min' => 1000,
            'ideal_ec_max' => 2000,
            'ideal_moisture_min' => 50,
            'ideal_moisture_max' => 70,
        ]);

        $response->assertRedirect();
        $soil = SoilType::where('code', 'SOIL-HMS-01')->firstOrFail();
        $this->assertNotNull($soil->photo_path);
        Storage::disk('public')->assertExists($soil->photo_path);
        $oldPath = $soil->photo_path;

        // 2. Replace photo
        $newPhoto = UploadedFile::fake()->image('tanah_humus_baru.png', 800, 800);
        $updateResponse = $this->actingAs($this->superuser)->put(route('master.soil-types.update', $soil->id), [
            'name' => 'Tanah Humus Hutan Tropis Revisi',
            'code' => 'SOIL-HMS-01',
            'photo' => $newPhoto,
            'ideal_ph_min' => 6.0,
            'ideal_ph_max' => 7.0,
            'ideal_ec_min' => 1000,
            'ideal_ec_max' => 2000,
            'ideal_moisture_min' => 50,
            'ideal_moisture_max' => 70,
        ]);

        $updateResponse->assertRedirect();
        $soil->refresh();
        $this->assertNotEquals($oldPath, $soil->photo_path);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($soil->photo_path);

        // 3. Remove photo with remove_photo flag
        $removeResponse = $this->actingAs($this->superuser)->put(route('master.soil-types.update', $soil->id), [
            'name' => 'Tanah Humus Hutan Tropis Tanpa Foto',
            'code' => 'SOIL-HMS-01',
            'remove_photo' => 1,
            'ideal_ph_min' => 6.0,
            'ideal_ph_max' => 7.0,
            'ideal_ec_min' => 1000,
            'ideal_ec_max' => 2000,
            'ideal_moisture_min' => 50,
            'ideal_moisture_max' => 70,
        ]);

        $removeResponse->assertRedirect();
        $currentPath = $soil->photo_path;
        $soil->refresh();
        $this->assertNull($soil->photo_path);
        Storage::disk('public')->assertMissing($currentPath);
    }

    public function test_teacher_can_upload_and_delete_photo_for_school_crop_types(): void
    {
        Storage::fake('public');

        $cropPhoto = UploadedFile::fake()->image('cabai_sekolah.webp', 500, 500);

        // School admin creates school-scoped crop with photo
        $response = $this->actingAs($this->admin)->post(route('master.crop-types.store'), [
            'name' => 'Cabai Rawit Merah Sekolah',
            'scientific_name' => 'Capsicum frutescens',
            'category' => 'Sayuran Buah',
            'photo' => $cropPhoto,
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 6.8,
            'optimal_ec_min' => 1500,
            'optimal_ec_max' => 2500,
            'optimal_temp_min' => 20,
            'optimal_temp_max' => 30,
            'optimal_moisture_min' => 60,
            'optimal_moisture_max' => 80,
        ]);

        $response->assertRedirect();
        $crop = CropType::where('name', 'Cabai Rawit Merah Sekolah')->firstOrFail();
        $this->assertEquals($this->school->id, $crop->school_id);
        $this->assertFalse($crop->is_global);
        $this->assertNotNull($crop->photo_path);
        Storage::disk('public')->assertExists($crop->photo_path);

        $photoPath = $crop->photo_path;

        // Other school admin cannot mutate or remove photo (IDOR check)
        $this->actingAs($this->otherAdmin)->put(route('master.crop-types.update', $crop->id), [
            'name' => 'Cabai Diretas',
            'category' => 'Sayuran Buah',
            'remove_photo' => 1,
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 6.8,
            'optimal_ec_min' => 1500,
            'optimal_ec_max' => 2500,
            'optimal_temp_min' => 20,
            'optimal_temp_max' => 30,
            'optimal_moisture_min' => 60,
            'optimal_moisture_max' => 80,
        ])->assertForbidden();

        // Delete cleans up photo file
        $deleteResponse = $this->actingAs($this->admin)->delete(route('master.crop-types.destroy', $crop->id));
        $deleteResponse->assertRedirect();
        $this->assertDatabaseMissing('crop_types', ['id' => $crop->id]);
        Storage::disk('public')->assertMissing($photoPath);
    }

    public function test_soil_and_crop_photo_upload_validates_file_type_and_size(): void
    {
        Storage::fake('public');

        $invalidFile = UploadedFile::fake()->create('malicious.php', 100, 'application/x-php');
        $oversizedFile = UploadedFile::fake()->image('huge.jpg')->size(3000); // 3MB > 2MB

        // Invalid MIME type rejected
        $this->actingAs($this->superuser)->post(route('master.soil-types.store'), [
            'name' => 'Tanah Test Invalid',
            'photo' => $invalidFile,
            'ideal_ph_min' => 6.0,
            'ideal_ph_max' => 7.0,
            'ideal_ec_min' => 1000,
            'ideal_ec_max' => 2000,
            'ideal_moisture_min' => 50,
            'ideal_moisture_max' => 70,
        ])->assertSessionHasErrors('photo');

        // Oversized file rejected
        $this->actingAs($this->superuser)->post(route('master.crop-types.store'), [
            'name' => 'Tanaman Test Oversized',
            'category' => 'Sayuran Daun',
            'photo' => $oversizedFile,
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 6.8,
            'optimal_ec_min' => 1500,
            'optimal_ec_max' => 2500,
            'optimal_temp_min' => 20,
            'optimal_temp_max' => 30,
            'optimal_moisture_min' => 60,
            'optimal_moisture_max' => 80,
        ])->assertSessionHasErrors('photo');
    }
}
