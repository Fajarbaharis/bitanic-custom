<?php

namespace Tests\Feature;

use App\Models\SchoolReference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmartSchoolLocationSearchTest extends TestCase
{
    use RefreshDatabase;

    protected User $superuser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superuser = User::factory()->create([
            'role' => 'superuser',
            'is_active' => true,
        ]);

        SchoolReference::create([
            'npsn' => '20202283',
            'name' => 'SMK Negeri 1 Cibadak',
            'normalized_name' => 'SMK Negeri 1 Cibadak',
            'level' => 'SMK',
            'status' => 'Negeri',
            'province_name' => 'Jawa Barat',
            'regency_name' => 'Kabupaten Sukabumi',
            'district_name' => 'Cibadak',
            'address' => 'Jl. Al-Muwahhiddin No. 9',
            'latitude' => -6.8966420,
            'longitude' => 106.7865180,
            'source' => 'dapodik_kemendikbud',
        ]);
    }

    public function test_search_finds_school_with_abbreviation(): void
    {
        $response = $this->actingAs($this->superuser)
            ->getJson('/api/regions/search-locations?q=smkn+1+cibadak');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertEquals('SMK Negeri 1 Cibadak', $data[0]['name']);
        $this->assertEquals('20202283', $data[0]['npsn']);
        $this->assertEquals('school', $data[0]['category']);
    }

    public function test_search_finds_school_by_npsn(): void
    {
        $response = $this->actingAs($this->superuser)
            ->getJson('/api/regions/search-locations?q=20202283');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertEquals('SMK Negeri 1 Cibadak', $data[0]['name']);
        $this->assertEquals('20202283', $data[0]['npsn']);
    }
}
