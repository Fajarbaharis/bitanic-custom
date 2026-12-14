<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RegionSearchLocationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_locations_requires_authentication(): void
    {
        $response = $this->getJson('/api/regions/search-locations?q=Cibadak');

        $response->assertUnauthorized();
    }

    public function test_search_locations_returns_empty_when_query_too_short(): void
    {
        $user = User::factory()->create(['role' => 'superuser']);

        $response = $this->actingAs($user)->getJson('/api/regions/search-locations?q=a');

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [],
            ]);
    }

    public function test_search_locations_returns_top_3_recommendations_from_osm(): void
    {
        $user = User::factory()->create(['role' => 'superuser']);

        Http::fake([
            'https://nominatim.openstreetmap.org/search*' => Http::response([
                [
                    'place_id' => 101,
                    'name' => 'SMKN 1 Cibadak',
                    'display_name' => 'SMKN 1 Cibadak, Jl. Al-Muwahid No. 9, Cibadak, Kabupaten Sukabumi, Jawa Barat',
                    'category' => 'amenity',
                    'type' => 'school',
                    'class' => 'amenity',
                    'lat' => '-6.8920101',
                    'lon' => '106.7810101',
                    'address' => [
                        'town' => 'Cibadak',
                        'county' => 'Kabupaten Sukabumi',
                        'state' => 'Jawa Barat',
                    ],
                ],
                [
                    'place_id' => 102,
                    'name' => 'Kecamatan Cibadak',
                    'display_name' => 'Cibadak, Kabupaten Lebak, Banten',
                    'category' => 'boundary',
                    'type' => 'administrative',
                    'class' => 'boundary',
                    'lat' => '-6.3810101',
                    'lon' => '106.2110101',
                    'address' => [
                        'district' => 'Cibadak',
                        'county' => 'Kabupaten Lebak',
                        'state' => 'Banten',
                    ],
                ],
                [
                    'place_id' => 103,
                    'name' => 'Desa Cibadak',
                    'display_name' => 'Cibadak, Banjarsari, Ciamis, Jawa Barat',
                    'category' => 'boundary',
                    'type' => 'administrative',
                    'class' => 'boundary',
                    'lat' => '-7.4110101',
                    'lon' => '108.5110101',
                    'address' => [
                        'village' => 'Cibadak',
                        'county' => 'Kabupaten Ciamis',
                        'state' => 'Jawa Barat',
                    ],
                ],
                [
                    'place_id' => 104,
                    'name' => 'Cibadak Fourth Place Should Be Excluded',
                    'display_name' => 'Fourth, Jawa Barat',
                    'lat' => '-6.9',
                    'lon' => '107.1',
                ],
            ]),
        ]);

        $response = $this->actingAs($user)->getJson('/api/regions/search-locations?q=Cibadak');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $data = $response->json('data');
        $this->assertLessThanOrEqual(3, count($data), 'Must return at most 3 recommendations');
        $this->assertNotEmpty($data);
        $this->assertEquals('school', $data[0]['category']);
        $this->assertNotNull($data[0]['lat']);
        $this->assertNotNull($data[0]['lng']);
    }

    public function test_search_locations_falls_back_to_local_kemendagri_when_osm_fails(): void
    {
        $user = User::factory()->create(['role' => 'superuser']);

        $province = Province::create([
            'code' => '32',
            'name' => 'JAWA BARAT',
        ]);

        $regency = Regency::create([
            'code' => '3202',
            'province_code' => $province->code,
            'name' => 'KABUPATEN SUKABUMI',
        ]);

        $district = District::create([
            'code' => '3202150',
            'regency_code' => $regency->code,
            'name' => 'CIBADAK',
        ]);

        // Force OSM failure
        Http::fake([
            'https://nominatim.openstreetmap.org/search*' => Http::response(null, 500),
        ]);

        // Use a unique administrative district query that does not collide with Kemendikbud school names
        $uniqueDistrict = District::create([
            'code' => '3202999',
            'regency_code' => $regency->code,
            'name' => 'WILAYAHTESTADM',
        ]);

        $response = $this->actingAs($user)->getJson('/api/regions/search-locations?q=wilayahtestadm');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertEquals('Kecamatan WILAYAHTESTADM', $data[0]['name']);
        $this->assertEquals('administrative', $data[0]['category']);
    }
}
