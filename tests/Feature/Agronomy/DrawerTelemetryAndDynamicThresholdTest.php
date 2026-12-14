<?php

namespace Tests\Feature\Agronomy;

use App\Actions\Telemetry\IngestTelemetryAction;
use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\CropType;
use App\Models\Device;
use App\Models\Media;
use App\Models\School;
use App\Models\SoilType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DrawerTelemetryAndDynamicThresholdTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private School $otherSchool;

    private User $teacher;

    private Device $device;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '30301111',
            'name' => 'SMK Pertanian Presisi Nusantara',
            'slug' => 'smk-pertanian-presisi-nusantara',
            'status' => 'active',
        ]);

        $this->otherSchool = School::create([
            'npsn' => '30302222',
            'name' => 'SMK Agribisnis Seberang',
            'slug' => 'smk-agribisnis-seberang',
            'status' => 'active',
        ]);

        $this->teacher = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->school->id,
            'name' => 'Guru Agronomi Presisi',
        ]);

        $this->device = Device::create([
            'school_id' => $this->school->id,
            'code' => 'TK-SLOT-01',
            'name' => 'Meja Trainer Kit 01',
            'is_active' => true,
            'active_media_slot' => 1,
        ]);

        $classroom = Classroom::create([
            'school_id' => $this->school->id,
            'name' => 'XI ATPH Presisi',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $this->teacher->id,
        ]);

        $nowWib = Carbon::now('Asia/Jakarta');
        ActivitySchedule::create([
            'school_id' => $this->school->id,
            'classroom_id' => $classroom->id,
            'device_id' => $this->device->id,
            'title' => 'Praktikum Slot Aktif',
            'activity_date' => $nowWib->toDateString(),
            'start_time' => $nowWib->copy()->subHour()->isSameDay($nowWib) ? $nowWib->copy()->subHour()->format('H:i:s') : '00:00:00',
            'end_time' => $nowWib->copy()->addHours(2)->isSameDay($nowWib) ? $nowWib->copy()->addHours(2)->format('H:i:s') : '23:59:59',
        ]);
    }

    public function test_ingest_tags_telemetry_with_active_drawer_slot_and_media_and_contextual_flags(): void
    {
        $soil = SoilType::create([
            'is_global' => true,
            'name' => 'Tanah Andosol Vulkanik',
            'code' => 'AND-TST',
            'ideal_ph_min' => 5.5,
            'ideal_ph_max' => 6.5,
            'ideal_ec_min' => 1000,
            'ideal_ec_max' => 2000,
            'ideal_moisture_min' => 55,
            'ideal_moisture_max' => 75,
        ]);

        $lettuce = CropType::create([
            'is_global' => true,
            'name' => 'Selada Hijau',
            'category' => 'Sayuran Daun',
            'growing_days' => 35,
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 6.8,
            'optimal_ec_min' => 800,
            'optimal_ec_max' => 1400,
            'optimal_temp_min' => 18,
            'optimal_temp_max' => 24,
            'optimal_moisture_min' => 70,
            'optimal_moisture_max' => 85,
        ]);

        $chili = CropType::create([
            'is_global' => true,
            'name' => 'Cabai Merah',
            'category' => 'Sayuran Buah',
            'growing_days' => 90,
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 6.8,
            'optimal_ec_min' => 1800,
            'optimal_ec_max' => 2600,
            'optimal_temp_min' => 22,
            'optimal_temp_max' => 30,
            'optimal_moisture_min' => 50,
            'optimal_moisture_max' => 65,
        ]);

        $mediaSlot1 = Media::create([
            'school_id' => $this->school->id,
            'device_id' => $this->device->id,
            'media_slot' => 1,
            'status' => 'active',
            'name' => 'Laci 1 Selada',
            'soil_type_id' => $soil->id,
            'crop_type_id' => $lettuce->id,
            'plants' => ['Selada Hijau'],
            'uploaded_by' => $this->teacher->id,
        ]);

        $mediaSlot2 = Media::create([
            'school_id' => $this->school->id,
            'device_id' => $this->device->id,
            'media_slot' => 2,
            'status' => 'active',
            'name' => 'Laci 2 Cabai',
            'soil_type_id' => $soil->id,
            'crop_type_id' => $chili->id,
            'plants' => ['Cabai Merah'],
            'uploaded_by' => $this->teacher->id,
        ]);

        $ingest = app(IngestTelemetryAction::class);

        // Probe in Slot 1 (Selada 70-85 x Andosol 55-75 => effective 70-75, EC ideal 800-1400)
        $reading1 = $ingest->execute($this->device, [
            'ph' => 6.4,
            'humidity' => 73,
            'ec' => 1100,
            'temperature' => 22,
        ], 'hardware');

        $this->assertSame(1, $reading1->media_slot);
        $this->assertSame($mediaSlot1->id, $reading1->media_id);
        $this->assertSame('optimal', $reading1->threshold_flags['Ec']);
        $this->assertSame('optimal', $reading1->threshold_flags['Humidity']);

        // Move physical probe to Slot 2 (Cabai: EC ideal 1800-2600, Moisture ideal 50-65)
        $this->device->update(['active_media_slot' => 2]);

        $reading2 = $ingest->execute($this->device->fresh(), [
            'ph' => 6.4,
            'humidity' => 78, // High for Cabai (> 65)
            'ec' => 1100,     // Low for Cabai (< 1800)
            'temperature' => 25,
        ], 'hardware');

        $this->assertSame(2, $reading2->media_slot);
        $this->assertSame($mediaSlot2->id, $reading2->media_id);
        $this->assertSame('low', $reading2->threshold_flags['Ec']);
        $this->assertSame('high', $reading2->threshold_flags['Humidity']);

        // Monitoring switches thresholds dynamically when switching ?media_slot=1 vs ?media_slot=2
        $mon1 = $this->actingAs($this->teacher)->get("/iot-monitoring?device_id={$this->device->id}&media_slot=1");
        $mon1->assertOk();
        $mon1->assertSee('Selada Hijau');
        $mon1->assertViewHas('thresholds', fn ($t) => $t['ec']['ideal_max'] === 1400.0 && $t['moisture']['ideal_min'] === 70.0);

        $mon2 = $this->actingAs($this->teacher)->get("/iot-monitoring?device_id={$this->device->id}&media_slot=2");
        $mon2->assertOk();
        $mon2->assertSee('Cabai Merah');
        $mon2->assertViewHas('thresholds', fn ($t) => $t['ec']['ideal_min'] === 1800.0 && $t['moisture']['ideal_max'] === 65.0);

        // Analytics filters readings strictly by ?media_slot=1 vs ?media_slot=2
        $ana1 = $this->actingAs($this->teacher)->get("/analytics?device_id={$this->device->id}&media_slot=1");
        $ana1->assertOk();
        $ana1->assertViewHas('readingCount', 1);
        $ana1->assertViewHas('readings', fn ($rows) => $rows->pluck('id')->all() === [$reading1->id]);
        $ana1->assertViewHas('thresholds', fn ($t) => $t['ec']['ideal_max'] === 1400.0);

        $ana2 = $this->actingAs($this->teacher)->get("/analytics?device_id={$this->device->id}&media_slot=2");
        $ana2->assertOk();
        $ana2->assertViewHas('readingCount', 1);
        $ana2->assertViewHas('readings', fn ($rows) => $rows->pluck('id')->all() === [$reading2->id]);
        $ana2->assertViewHas('thresholds', fn ($t) => $t['ec']['ideal_min'] === 1800.0);

        // Analytics without media_slot shows combined device readings
        $anaAll = $this->actingAs($this->teacher)->get("/analytics?device_id={$this->device->id}");
        $anaAll->assertOk();
        $anaAll->assertViewHas('readingCount', 2);
    }

    public function test_media_can_be_created_in_substrate_only_mode_and_validates_cross_school_crop_type(): void
    {
        $soil = SoilType::create([
            'is_global' => true,
            'name' => 'Tanah Gambut Uji',
            'code' => 'GAM-TST',
            'ideal_ph_min' => 5.0,
            'ideal_ph_max' => 5.8,
            'ideal_ec_min' => 800,
            'ideal_ec_max' => 1500,
            'ideal_moisture_min' => 60,
            'ideal_moisture_max' => 80,
        ]);

        $otherSchoolCrop = CropType::create([
            'school_id' => $this->otherSchool->id,
            'is_global' => false,
            'name' => 'Melon Rahasia Sekolah Lain',
            'category' => 'Buah Semusim',
        ]);

        // Reject completely empty submission (no soil_type_id, no crop_type_id, no plants)
        $this->actingAs($this->teacher)
            ->post('/media', [
                'name' => 'Plot Kosong Invalid',
            ])
            ->assertSessionHasErrors('soil_type_id');

        // Reject cross-school crop_type_id (Zero IDOR)
        $this->actingAs($this->teacher)
            ->post('/media', [
                'name' => 'Plot IDOR Crop',
                'soil_type_id' => $soil->id,
                'crop_type_id' => $otherSchoolCrop->id,
            ])
            ->assertSessionHasErrors('crop_type_id');

        // Allow Substrate-Only mode (Tanpa Tanaman)
        $this->actingAs($this->teacher)
            ->post('/media', [
                'name' => 'Laci Uji Tanah Gambut',
                'soil_type_id' => $soil->id,
                'device_id' => $this->device->id,
                'media_slot' => 3,
            ])
            ->assertRedirect('/media');

        $media = Media::where('name', 'Laci Uji Tanah Gambut')->firstOrFail();
        $this->assertNull($media->crop_type_id);
        $this->assertSame([], $media->plants);
        $this->assertSame($soil->id, $media->soil_type_id);

        // Monitoring on Slot 3 shows Substrate reference (Tanah Gambut Uji)
        $mon3 = $this->actingAs($this->teacher)->get("/iot-monitoring?device_id={$this->device->id}&media_slot=3");
        $mon3->assertOk();
        $mon3->assertSee('Tanah Gambut Uji');
        $mon3->assertViewHas('thresholds', fn ($t) => $t['ph']['ideal_min'] === 5.0 && $t['ph']['ideal_max'] === 5.8);
    }

    public function test_crop_types_master_renders_flat_list_including_standalone_global_commodities(): void
    {
        $standalone = CropType::create([
            'parent_id' => null,
            'is_global' => true,
            'school_id' => null,
            'name' => 'Kangkung Darat Flat',
            'category' => 'Sayuran Daun',
            'growing_days' => 25,
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 6.8,
            'optimal_ec_min' => 1200,
            'optimal_ec_max' => 1800,
            'optimal_temp_min' => 22,
            'optimal_temp_max' => 30,
            'optimal_moisture_min' => 65,
            'optimal_moisture_max' => 80,
        ]);

        $response = $this->actingAs($this->teacher)->get(route('master.crop-types.index'));
        $response->assertOk();
        $response->assertSee($standalone->name);
        $response->assertSee('Sayuran Daun');
    }
}
