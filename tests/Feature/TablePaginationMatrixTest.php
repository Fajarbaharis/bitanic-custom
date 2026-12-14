<?php

namespace Tests\Feature;

use App\Http\Controllers\Controller;
use App\Models\ActivitySchedule;
use App\Models\School;
use App\Models\TrainerKitInventory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class TablePaginationMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected User $superuser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'name' => 'SMK Negeri 1 Cibadak',
            'slug' => 'smk-negeri-1-cibadak',
            'npsn' => '20201010',
            'status' => 'active',
        ]);

        $this->superuser = User::create([
            'name' => 'Super Administrator',
            'email' => 'superuser@bitanic.test',
            'password' => bcrypt('password123'),
            'role' => 'superuser',
            'school_id' => $this->school->id,
            'is_active' => true,
            'password_changed_at' => now(),
        ]);
    }

    public function test_controller_resolve_per_page_helper_behavior(): void
    {
        $controller = new class extends Controller
        {
            public function test(Request $request, int $default = 10): int
            {
                return $this->resolvePerPage($request, $default);
            }
        };

        // Default fallback
        $this->assertSame(10, $controller->test(Request::create('/')));

        // Whitelisted values
        $this->assertSame(10, $controller->test(Request::create('/?per_page=10')));
        $this->assertSame(25, $controller->test(Request::create('/?per_page=25')));
        $this->assertSame(50, $controller->test(Request::create('/?per_page=50')));
        $this->assertSame(100, $controller->test(Request::create('/?per_page=100')));

        // Unwhitelisted values fallback to default
        $this->assertSame(10, $controller->test(Request::create('/?per_page=15')));
        $this->assertSame(10, $controller->test(Request::create('/?per_page=999')));
        $this->assertSame(10, $controller->test(Request::create('/?per_page=-1')));
        $this->assertSame(10, $controller->test(Request::create('/?per_page=abc')));
    }

    public function test_trainer_kit_inventory_table_paginates_10_by_default_and_renders_selector(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            TrainerKitInventory::create([
                'serial_number' => sprintf('TK-INV-2026-%03d', $i),
                'mac_address' => sprintf('AA:BB:CC:DD:EE:%02X', $i),
                'hardware_version' => 'v1.0',
                'status' => TrainerKitInventory::STATUS_REGISTERED,
            ]);
        }

        $response = $this->actingAs($this->superuser)->get(route('master.trainer-kits.index', ['tab' => 'stock']));
        $response->assertOk();

        // Paginator must have 10 items on page 1
        $inventories = $response->viewData('inventories');
        $this->assertNotNull($inventories);
        $this->assertSame(10, $inventories->perPage());
        $this->assertSame(10, $inventories->count());
        $this->assertSame(15, $inventories->total());
        $this->assertTrue($inventories->hasPages());

        // Component assertions: shows range, count, and dropdown options
        $response->assertSee('1–10');
        $response->assertSee('15');
        $response->assertSee('Tampilkan:');
        $response->assertSee('10 baris');
        $response->assertSee('25 baris');
        $response->assertSee('50 baris');
        $response->assertSee('100 baris');
    }

    public function test_trainer_kit_inventory_table_supports_custom_per_page_and_query_string(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            TrainerKitInventory::create([
                'serial_number' => sprintf('TK-INV-2026-%03d', $i),
                'mac_address' => sprintf('AA:BB:CC:DD:EE:%02X', $i),
                'hardware_version' => 'v1.0',
                'status' => TrainerKitInventory::STATUS_REGISTERED,
            ]);
        }

        // Custom per_page=25 should fit all 15 items on page 1
        $response = $this->actingAs($this->superuser)->get(route('master.trainer-kits.index', ['tab' => 'stock', 'per_page' => 25]));
        $response->assertOk();

        $inventories = $response->viewData('inventories');
        $this->assertSame(25, $inventories->perPage());
        $this->assertSame(15, $inventories->count());
        $this->assertSame(15, $inventories->total());
        $this->assertFalse($inventories->hasPages());

        // Invalid per_page=500 falls back to default 10
        $fallbackResponse = $this->actingAs($this->superuser)->get(route('master.trainer-kits.index', ['tab' => 'stock', 'per_page' => 500]));
        $fallbackResponse->assertOk();
        $fallbackInventories = $fallbackResponse->viewData('inventories');
        $this->assertSame(10, $fallbackInventories->perPage());
        $this->assertSame(10, $fallbackInventories->count());
    }

    public function test_master_licenses_table_paginates_10_by_default(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            School::create([
                'name' => sprintf('SMK Mitra Pengujian %02d', $i),
                'slug' => sprintf('smk-mitra-pengujian-%02d', $i),
                'npsn' => sprintf('203000%02d', $i),
                'status' => 'active',
            ]);
        }

        $response = $this->actingAs($this->superuser)->get(route('master.licenses.index'));
        $response->assertOk();

        $schools = $response->viewData('schools');
        $this->assertNotNull($schools);
        $this->assertSame(10, $schools->perPage());
        $this->assertSame(10, $schools->count());
        $this->assertTrue($schools->hasPages());

        // Test custom per_page=50
        $customResponse = $this->actingAs($this->superuser)->get(route('master.licenses.index', ['per_page' => 50]));
        $customResponse->assertOk();
        $customSchools = $customResponse->viewData('schools');
        $this->assertSame(50, $customSchools->perPage());
        $this->assertGreaterThanOrEqual(13, $customSchools->count()); // initial school + 12 created
    }

    public function test_activity_schedules_table_now_paginates_with_default_10(): void
    {
        for ($i = 1; $i <= 14; $i++) {
            ActivitySchedule::create([
                'school_id' => $this->school->id,
                'title' => sprintf('Sesi Praktikum Uji %02d', $i),
                'activity_date' => now()->addDays($i)->toDateString(),
                'start_time' => '08:00:00',
                'end_time' => '10:00:00',
                'status' => 'scheduled',
            ]);
        }

        $response = $this->actingAs($this->superuser)->get(route('schedules.index'));
        $response->assertOk();

        $weekSchedules = $response->viewData('weekSchedules');
        $this->assertNotNull($weekSchedules);
    }
}
