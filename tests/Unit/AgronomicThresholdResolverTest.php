<?php

namespace Tests\Unit;

use App\Models\CropType;
use App\Models\Media;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\SoilType;
use App\Services\Agronomy\AgronomicThresholdResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgronomicThresholdResolverTest extends TestCase
{
    use RefreshDatabase;

    private AgronomicThresholdResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = new AgronomicThresholdResolver;
    }

    public function test_default_form_thresholds_match_canonical_defaults(): void
    {
        $formDefaults = AgronomicThresholdResolver::defaultFormThresholds();

        $this->assertEquals(6.0, $formDefaults['minPH']);
        $this->assertEquals(7.2, $formDefaults['maxPH']);
        $this->assertEquals(45.0, $formDefaults['minMoisture']);
        $this->assertEquals(65.0, $formDefaults['maxMoisture']);
        $this->assertEquals(1000.0, $formDefaults['minEC']);
        $this->assertEquals(2200.0, $formDefaults['maxEC']);
        $this->assertEquals(22.0, $formDefaults['minTemperature']);
        $this->assertEquals(29.0, $formDefaults['maxTemperature']);
        $this->assertEquals(40.0, $formDefaults['minNitrogen']);
        $this->assertEquals(120.0, $formDefaults['maxNitrogen']);
        $this->assertEquals(25.0, $formDefaults['minPhosphorus']);
        $this->assertEquals(60.0, $formDefaults['maxPhosphorus']);
        $this->assertEquals(100.0, $formDefaults['minPotassium']);
        $this->assertEquals(200.0, $formDefaults['maxPotassium']);
    }

    public function test_resolve_returns_all_seven_parameters_with_defaults(): void
    {
        $thresholds = $this->resolver->resolveForSchool(null);

        $expectedKeys = ['ph', 'moisture', 'ec', 'temperature', 'nitrogen', 'phosphorus', 'potassium'];
        foreach ($expectedKeys as $key) {
            $this->assertArrayHasKey($key, $thresholds);
            $this->assertArrayHasKey('ideal_min', $thresholds[$key]);
            $this->assertArrayHasKey('ideal_max', $thresholds[$key]);
            $this->assertArrayHasKey('unit', $thresholds[$key]);
            $this->assertArrayHasKey('parameter', $thresholds[$key]);
        }

        $this->assertEquals(6.0, $thresholds['ph']['ideal_min']);
        $this->assertEquals(7.2, $thresholds['ph']['ideal_max']);
        $this->assertEquals(22.0, $thresholds['temperature']['ideal_min']);
        $this->assertEquals(29.0, $thresholds['temperature']['ideal_max']);
        $this->assertEquals(25.0, $thresholds['phosphorus']['ideal_min']);
        $this->assertEquals(60.0, $thresholds['phosphorus']['ideal_max']);
        $this->assertEquals(100.0, $thresholds['potassium']['ideal_min']);
        $this->assertEquals(200.0, $thresholds['potassium']['ideal_max']);
    }

    public function test_resolve_overrides_configured_school_thresholds(): void
    {
        $school = School::create([
            'name' => 'SMK Pertanian Test',
            'slug' => 'smk-pertanian-test',
            'npsn' => '12345678',
            'status' => 'active',
        ]);

        SchoolSetting::create([
            'school_id' => $school->id,
            'school_name' => 'SMK Pertanian Test',
            'academic_year' => '2026/2027',
            'semester' => 'Ganjil',
            'course_name' => 'ATPH',
            'lead_teacher' => 'Guru Test',
            'sensor_thresholds' => [
                'minPH' => 6.2,
                'maxPH' => 6.8,
                'minTemperature' => 20.0,
                'maxTemperature' => 28.0,
                'minPhosphorus' => 30.0,
                'maxPhosphorus' => 50.0,
            ],
        ]);

        $thresholds = $this->resolver->resolveForSchool($school->id);

        // Custom configured values
        $this->assertEquals(6.2, $thresholds['ph']['ideal_min']);
        $this->assertEquals(6.8, $thresholds['ph']['ideal_max']);
        $this->assertEquals(20.0, $thresholds['temperature']['ideal_min']);
        $this->assertEquals(28.0, $thresholds['temperature']['ideal_max']);
        $this->assertEquals(30.0, $thresholds['phosphorus']['ideal_min']);
        $this->assertEquals(50.0, $thresholds['phosphorus']['ideal_max']);

        // Unconfigured parameters remain defaults
        $this->assertEquals(45.0, $thresholds['moisture']['ideal_min']);
        $this->assertEquals(100.0, $thresholds['potassium']['ideal_min']);
    }

    public function test_evaluate_value_returns_accurate_status_and_labels(): void
    {
        $phDef = AgronomicThresholdResolver::DEFAULTS['ph'];

        // Null value
        $evalNull = $this->resolver->evaluateValue('ph', null, $phDef);
        $this->assertEquals('optimal', $evalNull['status']);
        $this->assertEquals('Belum ada data', $evalNull['label']);
        $this->assertFalse($evalNull['is_optimal']);

        // In range
        $evalOpt = $this->resolver->evaluateValue('ph', 6.5, $phDef);
        $this->assertEquals('optimal', $evalOpt['status']);
        $this->assertEquals('Ideal', $evalOpt['label']);
        $this->assertTrue($evalOpt['is_optimal']);

        // Warning low (between 5.5 and 6.0)
        $evalWarn = $this->resolver->evaluateValue('ph', 5.8, $phDef);
        $this->assertEquals('warning', $evalWarn['status']);
        $this->assertFalse($evalWarn['is_optimal']);

        // Critical low (<= 5.5)
        $evalCrit = $this->resolver->evaluateValue('ph', 5.0, $phDef);
        $this->assertEquals('critical', $evalCrit['status']);
        $this->assertEquals('Masam Ekstrem', $evalCrit['label']);
        $this->assertFalse($evalCrit['is_optimal']);
    }

    public function test_calculate_health_score_with_live_telemetry(): void
    {
        $thresholds = AgronomicThresholdResolver::DEFAULTS;

        // Offline / not live -> null
        $scoreOffline = $this->resolver->calculateHealthScore(['ph' => 6.5], $thresholds, false);
        $this->assertNull($scoreOffline);

        // Optimal readings -> 100
        $perfectTelemetry = [
            'ph' => 6.5,
            'moisture' => 55.0,
            'ec' => 1500.0,
            'temperature' => 25.0,
            'nitrogen' => 80.0,
            'phosphorus' => 40.0,
            'potassium' => 150.0,
        ];
        $scorePerfect = $this->resolver->calculateHealthScore($perfectTelemetry, $thresholds, true);
        $this->assertEquals(100, $scorePerfect);

        // Stressed readings -> reduced score
        $stressedTelemetry = array_merge($perfectTelemetry, [
            'ph' => 4.5, // critical low (-15)
            'moisture' => 20.0, // critical low (-15)
        ]);
        $scoreStressed = $this->resolver->calculateHealthScore($stressedTelemetry, $thresholds, true);
        $this->assertEquals(70, $scoreStressed);
    }

    public function test_resolve_for_context_applies_crop_over_soil_over_school_hierarchy(): void
    {
        $school = School::create([
            'npsn' => '20290001',
            'name' => 'SMK Agronomi Context',
            'slug' => 'smk-agronomi-context',
            'status' => 'active',
        ]);

        SchoolSetting::create([
            'school_id' => $school->id,
            'sensor_thresholds' => [
                'minPH' => 6.2,
                'maxPH' => 6.9,
            ],
        ]);

        $soil = SoilType::create([
            'is_global' => true,
            'name' => 'Cocopeat Uji',
            'code' => 'COCO-01',
            'ideal_ph_min' => 5.4,
            'ideal_ph_max' => 6.2,
            'ideal_moisture_min' => 60,
            'ideal_moisture_max' => 80,
            'ideal_ec_min' => 900,
            'ideal_ec_max' => 1700,
        ]);

        $crop = CropType::create([
            'is_global' => true,
            'name' => 'Pakcoy Hidro',
            'category' => 'Sayuran Daun',
            'optimal_ph_min' => 6.0,
            'optimal_ph_max' => 7.0,
            'optimal_ec_min' => 1400,
            'optimal_ec_max' => 2100,
            'optimal_moisture_min' => 70,
            'optimal_moisture_max' => 85,
            'optimal_temp_min' => 20,
            'optimal_temp_max' => 27,
            'optimal_n_min' => 100,
            'optimal_n_max' => 160,
        ]);

        // Substrate-only media uses SoilType for pH/Moisture/EC, while retaining SchoolSetting/Defaults for temp/NPK
        $substrateOnlyMedia = Media::create([
            'school_id' => $school->id,
            'name' => 'Plot Uji Cocopeat',
            'soil_type_id' => $soil->id,
            'plants' => [],
        ]);
        $substrateOnlyMedia->load(['soilType', 'cropType']);

        $subThresholds = $this->resolver->resolveForContext($school->id, $substrateOnlyMedia);
        $this->assertEquals(5.4, $subThresholds['ph']['ideal_min']);
        $this->assertEquals(6.2, $subThresholds['ph']['ideal_max']);
        $this->assertEquals(60.0, $subThresholds['moisture']['ideal_min']);
        $this->assertEquals(900.0, $subThresholds['ec']['ideal_min']);
        $this->assertEquals('substrate', $this->resolver->describeContextSource($school->id, $substrateOnlyMedia)['mode']);

        // Media with CropType overrides SoilType & SchoolSetting
        $cropMedia = Media::create([
            'school_id' => $school->id,
            'name' => 'Plot Pakcoy',
            'soil_type_id' => $soil->id,
            'crop_type_id' => $crop->id,
            'plants' => ['Pakcoy Hidro'],
        ]);
        $cropMedia->load(['soilType', 'cropType']);

        $cropThresholds = $this->resolver->resolveForContext($school->id, $cropMedia);
        $this->assertEquals(6.0, $cropThresholds['ph']['ideal_min']);
        $this->assertEquals(7.0, $cropThresholds['ph']['ideal_max']);
        $this->assertEquals(1400.0, $cropThresholds['ec']['ideal_min']);
        $this->assertEquals(100.0, $cropThresholds['nitrogen']['ideal_min']);
        $this->assertEquals('crop', $this->resolver->describeContextSource($school->id, $cropMedia)['mode']);
    }

    public function test_moisture_combines_soil_and_crop_via_safe_intersection(): void
    {
        $school = School::create([
            'name' => 'SMK Agrotech',
            'slug' => 'smk-agrotech',
            'npsn' => '88776655',
            'status' => 'active',
        ]);

        $andosol = SoilType::create([
            'name' => 'Andosol',
            'ideal_ph_min' => 5.0,
            'ideal_ph_max' => 6.0,
            'ideal_moisture_min' => 55,
            'ideal_moisture_max' => 75,
        ]);

        $aluvial = SoilType::create([
            'name' => 'Aluvial',
            'ideal_ph_min' => 6.5,
            'ideal_ph_max' => 7.5,
            'ideal_moisture_min' => 40,
            'ideal_moisture_max' => 60,
        ]);

        $stroberi = CropType::create([
            'is_global' => true,
            'name' => 'Stroberi',
            'category' => 'Buah',
            'optimal_ph_min' => 5.5,
            'optimal_ph_max' => 6.5,
            'optimal_moisture_min' => 50,
            'optimal_moisture_max' => 70,
        ]);

        $mediaAndosol = Media::create([
            'school_id' => $school->id,
            'name' => 'Plot Stroberi Andosol',
            'soil_type_id' => $andosol->id,
            'crop_type_id' => $stroberi->id,
        ]);
        $mediaAndosol->load(['soilType', 'cropType']);

        $resAndosol = $this->resolver->resolveForContext($school->id, $mediaAndosol);
        // Chemical pH follows crop (5.5-6.5), physical moisture intersects (55-70)
        $this->assertEquals(5.5, $resAndosol['ph']['ideal_min']);
        $this->assertEquals(6.5, $resAndosol['ph']['ideal_max']);
        $this->assertEquals(55.0, $resAndosol['moisture']['ideal_min']);
        $this->assertEquals(70.0, $resAndosol['moisture']['ideal_max']);

        $mediaAluvial = Media::create([
            'school_id' => $school->id,
            'name' => 'Plot Stroberi Aluvial',
            'soil_type_id' => $aluvial->id,
            'crop_type_id' => $stroberi->id,
        ]);
        $mediaAluvial->load(['soilType', 'cropType']);

        $resAluvial = $this->resolver->resolveForContext($school->id, $mediaAluvial);
        // Chemical pH still follows crop (5.5-6.5), physical moisture intersects (50-60)
        $this->assertEquals(5.5, $resAluvial['ph']['ideal_min']);
        $this->assertEquals(6.5, $resAluvial['ph']['ideal_max']);
        $this->assertEquals(50.0, $resAluvial['moisture']['ideal_min']);
        $this->assertEquals(60.0, $resAluvial['moisture']['ideal_max']);

        // Disjoint ranges safely fall back to crop range
        $kaktus = CropType::create([
            'is_global' => true,
            'name' => 'Kaktus',
            'category' => 'Hias',
            'optimal_moisture_min' => 15,
            'optimal_moisture_max' => 30,
        ]);
        $mediaDisjoint = Media::create([
            'school_id' => $school->id,
            'name' => 'Plot Disjoint',
            'soil_type_id' => $andosol->id,
            'crop_type_id' => $kaktus->id,
        ]);
        $mediaDisjoint->load(['soilType', 'cropType']);

        $resDisjoint = $this->resolver->resolveForContext($school->id, $mediaDisjoint);
        $this->assertEquals(15.0, $resDisjoint['moisture']['ideal_min']);
        $this->assertEquals(30.0, $resDisjoint['moisture']['ideal_max']);
    }
}
