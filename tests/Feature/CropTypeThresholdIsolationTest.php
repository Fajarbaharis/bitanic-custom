<?php

namespace Tests\Feature;

use App\Models\CropType;
use App\Models\Media;
use App\Models\School;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Services\Agronomy\AgronomicThresholdResolver;
use App\Services\PlantConditionEvaluator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CropTypeThresholdIsolationTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::factory()->create(['status' => 'active']);
        $this->admin = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->school->id,
        ]);
    }

    public function test_category_parent_thresholds_do_not_override_or_leak_into_live_evaluation(): void
    {
        $category = CropType::create([
            'school_id' => $this->school->id,
            'is_global' => false,
            'name' => 'Sayuran Buah',
            'category' => 'Sayuran Buah',
            'growing_days' => 90,
            'optimal_ph_min' => 4.2,
            'optimal_ph_max' => 4.8,
            'optimal_ec_min' => 3000,
            'optimal_ec_max' => 3500,
            'optimal_n_min' => 250,
            'optimal_n_max' => 300,
        ]);

        // Child has its own distinct thresholds (different from parent category)
        $strawberry = CropType::create([
            'parent_id' => $category->id,
            'school_id' => $this->school->id,
            'is_global' => false,
            'name' => 'Stroberi',
            'category' => 'Sayuran Buah',
            'growing_days' => 60,
            'optimal_ph_min' => 5.5,
            'optimal_ph_max' => 6.5,
            'optimal_ec_min' => 1200,
            'optimal_ec_max' => 1800,
            'optimal_temp_min' => 18,
            'optimal_temp_max' => 25,
            'optimal_moisture_min' => 60,
            'optimal_moisture_max' => 75,
            'optimal_n_min' => 80,
            'optimal_n_max' => 140,
        ]);

        $media = Media::create([
            'school_id' => $this->school->id,
            'name' => 'Plot Stroberi 1',
            'crop_type_id' => $strawberry->id,
            'plants' => ['Stroberi'],
            'status' => 'active',
        ]);

        $resolver = app(AgronomicThresholdResolver::class);
        $resolved = $resolver->resolveForContext($this->school->id, $media);

        // Uses Stroberi's own thresholds, never parent category's (4.2, 3000, 250)
        $this->assertSame(5.5, (float) $resolved['ph']['ideal_min']);
        $this->assertSame(6.5, (float) $resolved['ph']['ideal_max']);
        $this->assertSame(1200.0, (float) $resolved['ec']['ideal_min']);
        $this->assertSame(80.0, (float) $resolved['nitrogen']['ideal_min']);
        $this->assertSame(140.0, (float) $resolved['nitrogen']['ideal_max']);

        // PlantConditionEvaluator also ignores parent category thresholds
        $reading = new TelemetryReading([
            'ph' => 6.0,
            'humidity' => 65.0,
            'ec' => 1500.0,
            'temperature' => 22.0,
            'nitrogen' => 100.0,
            'phosphorus' => 45.0,
            'potassium' => 150.0,
        ]);

        $evals = app(PlantConditionEvaluator::class)->evaluateMedia($media, $reading);
        $this->assertSame('optimal', $evals[0]['status']);
    }

    public function test_creating_new_crop_copies_category_defaults_to_crop_row_as_template(): void
    {
        $category = CropType::create([
            'school_id' => null,
            'is_global' => true,
            'name' => 'Sayuran Daun',
            'category' => 'Sayuran Daun',
            'growing_days' => 35,
            'optimal_ph_min' => 6.1,
            'optimal_ph_max' => 6.9,
            'optimal_ec_min' => 1400,
            'optimal_ec_max' => 2100,
            'optimal_temp_min' => 20,
            'optimal_temp_max' => 28,
            'optimal_moisture_min' => 60,
            'optimal_moisture_max' => 80,
            'optimal_n_min' => 80,
            'optimal_n_max' => 160,
            'optimal_p_min' => 30,
            'optimal_p_max' => 60,
            'optimal_k_min' => 100,
            'optimal_k_max' => 180,
        ]);

        $this->actingAs($this->admin)
            ->post(route('master.crop-types.store'), [
                'parent_id' => $category->id,
                'category' => 'Sayuran Daun',
                'name' => 'Bayam Merah Lokal',
                'target_scope' => 'school',
            ])
            ->assertRedirect();

        $created = CropType::where('name', 'Bayam Merah Lokal')->first();
        $this->assertNotNull($created);
        $this->assertSame(35, (int) $created->growing_days);
        $this->assertSame(6.1, (float) $created->optimal_ph_min);
        $this->assertSame(1400.0, (float) $created->optimal_ec_min);
        $this->assertSame(80.0, (float) $created->optimal_n_min);
    }
}
