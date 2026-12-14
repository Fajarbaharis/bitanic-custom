<?php

namespace Tests\Feature;

use App\Models\Province;
use App\Models\Regency;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\TrainerKitInventory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SchoolLicenseAutoProvisioningTest extends TestCase
{
    use RefreshDatabase;

    private User $superuser;

    private Province $province;

    private Regency $regency;

    protected function setUp(): void
    {
        parent::setUp();

        $this->province = Province::firstOrCreate(
            ['code' => '32'],
            ['name' => 'JAWA BARAT']
        );

        $this->regency = Regency::firstOrCreate(
            ['code' => '3202'],
            ['province_code' => '32', 'name' => 'KABUPATEN SUKABUMI']
        );

        $this->superuser = User::create([
            'name' => 'Platform Superuser',
            'email' => 'superuser.license@bitanic.test',
            'password' => Hash::make('P@ssword123!'),
            'role' => 'superuser',
            'school_id' => null,
            'is_active' => true,
        ]);
    }

    public function test_school_creation_does_not_prematurely_provision_license(): void
    {
        $payload = [
            'name' => 'SMK Negeri 1 Cibadak Pertanian',
            'npsn' => '20205051',
            'slug' => 'smkn-1-cibadak-pertanian',
            'province_code' => $this->province->code,
            'regency_code' => $this->regency->code,
            'address' => 'Jl. Pendidikan No. 1, Cibadak',
            'phone' => '0266-531234',
            'status' => 'active',
        ];

        $response = $this->actingAs($this->superuser)
            ->post(route('master.schools.store'), $payload);

        $response->assertRedirect(route('master.schools.index'));
        $response->assertSessionHas('success');

        $school = School::where('slug', 'smkn-1-cibadak-pertanian')->first();
        $this->assertNotNull($school);

        // Verify SchoolLicense is NOT created prematurely upon school creation
        $license = SchoolLicense::where('school_id', $school->id)->first();
        $this->assertNull($license, 'SchoolLicense should NOT be created upon school creation before BAST handover.');
    }

    public function test_school_gets_license_upon_first_trainer_kit_bast_handover(): void
    {
        $school = School::create([
            'name' => 'SMK Negeri Agro Mandiri BAST',
            'npsn' => '20205099',
            'slug' => 'smk-negeri-agro-mandiri-bast',
            'province_code' => $this->province->code,
            'regency_code' => $this->regency->code,
            'status' => 'active',
        ]);

        // Prior to kit handover, no license exists
        $this->assertNull(SchoolLicense::where('school_id', $school->id)->first());

        $kit = TrainerKitInventory::create([
            'serial_number' => 'BTK-TEST-BAST-01',
            'model_name' => 'Bitanic Trainer Kit v1.0',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $school->id,
            'handover_date' => null,
        ]);

        // Record physical BAST handover
        $handoverPayload = [
            'bast_number' => 'BAST/2026/XI/001',
            'handover_date' => Carbon::today()->toDateString(),
            'recipient_name' => 'Drs. H. Mulyadi',
            'recipient_title' => 'Kepala Sekolah',
            'recipient_phone' => '081234567890',
            'start_warranty_now' => true,
        ];

        $response = $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.handover', $kit), $handoverPayload);

        $response->assertRedirect();

        // Verify license is now officially generated upon BAST handover
        $license = SchoolLicense::where('school_id', $school->id)->first();
        $this->assertNotNull($license, 'SchoolLicense should be initialized when first physical kit BAST is recorded.');
        $this->assertEquals(SchoolLicense::STATUS_PENDING, $license->status);
        $this->assertStringStartsWith('LIC-', $license->license_number);
    }

    public function test_toggling_school_status_does_not_provision_license(): void
    {
        $payload = [
            'name' => 'SMK Rintisan Mandiri Inaktif',
            'npsn' => '20209999',
            'slug' => 'smk-rintisan-inaktif',
            'province_code' => $this->province->code,
            'regency_code' => $this->regency->code,
            'address' => 'Jl. Rintisan No. 5',
            'phone' => '0266-999888',
            'status' => 'inactive',
        ];

        $response = $this->actingAs($this->superuser)
            ->post(route('master.schools.store'), $payload);

        $response->assertRedirect(route('master.schools.index'));

        $school = School::where('slug', 'smk-rintisan-inaktif')->first();
        $this->assertNotNull($school);
        $this->assertNull(SchoolLicense::where('school_id', $school->id)->first());

        // Now activate the school via toggleStatus
        $toggleResponse = $this->actingAs($this->superuser)
            ->patch(route('master.schools.toggle-status', $school));

        $toggleResponse->assertRedirect();
        $school->refresh();
        $this->assertEquals('active', $school->status);

        // Verify license is still NOT auto-provisioned (waiting for BAST handover)
        $this->assertNull(SchoolLicense::where('school_id', $school->id)->first());
    }

    public function test_master_license_table_shows_locked_when_no_kit_then_menunggu_bast_then_siap_diaktivasi(): void
    {
        // 1. Create active school (has auto-provisioned license)
        $school = School::create([
            'name' => 'SMK Negeri 2 Pelita Tani',
            'npsn' => '20207777',
            'slug' => 'smkn-2-pelita-tani',
            'province_code' => $this->province->code,
            'regency_code' => $this->regency->code,
            'status' => 'active',
        ]);

        // Auto-provision manually to replicate store behavior
        $license = SchoolLicense::create([
            'school_id' => $school->id,
            'license_number' => 'LIC-20207777-'.date('Y'),
            'status' => SchoolLicense::STATUS_PENDING,
            'entitlement_type' => SchoolLicense::ENTITLEMENT_FIRST_YEAR,
        ]);

        // 2. View in master license index: school has 0 unit kit -> Belum Ada Unit & Action Terkunci
        $response = $this->actingAs($this->superuser)
            ->get(route('master.licenses.index'));

        $response->assertOk();
        $response->assertSee('SMK Negeri 2 Pelita Tani');
        $response->assertSee('Belum Ada Unit');
        $response->assertSee('Terkunci');
        // Verify kabupaten is removed from table row for cleanliness
        $response->assertDontSee('KABUPATEN SUKABUMI');

        // 3. School purchases 1 kit, but not yet handed over (BAST pending)
        $kit = TrainerKitInventory::create([
            'serial_number' => 'BTK-TEST-AUTO-01',
            'model_name' => 'Bitanic Trainer Kit v1.0',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $school->id,
            'handover_date' => null,
        ]);

        $responseWithKit = $this->actingAs($this->superuser)
            ->get(route('master.licenses.index'));

        $responseWithKit->assertOk();
        $responseWithKit->assertSee('Menunggu BAST');
        $responseWithKit->assertSee('Kelola');

        // 4. Complete BAST handover -> status changes to Siap Diaktivasi & Action Aktivasi
        $kit->handover_date = Carbon::today()->subDays(2)->toDateString();
        $kit->save();

        $responseAfterBast = $this->actingAs($this->superuser)
            ->get(route('master.licenses.index'));

        $responseAfterBast->assertOk();
        $responseAfterBast->assertSee('Siap Diaktivasi');
        $responseAfterBast->assertSee('Aktivasi');
    }

    public function test_school_show_detail_page_displays_auto_provisioned_license_and_bast_status(): void
    {
        $school = School::create([
            'name' => 'SMK Negeri 3 Agro Mandiri',
            'npsn' => '20208888',
            'slug' => 'smkn-3-agro-mandiri',
            'province_code' => $this->province->code,
            'regency_code' => $this->regency->code,
            'status' => 'active',
        ]);

        $license = SchoolLicense::create([
            'school_id' => $school->id,
            'license_number' => 'LIC-20208888-2026',
            'status' => SchoolLicense::STATUS_PENDING,
            'entitlement_type' => SchoolLicense::ENTITLEMENT_FIRST_YEAR,
        ]);

        $response = $this->actingAs($this->superuser)
            ->get(route('master.schools.show', $school));

        $response->assertOk();
        $response->assertSee('LIC-20208888-2026');
        $response->assertSee('Belum Ada Unit');
        $response->assertSee('Belum ada kepemilikan unit Trainer Kit');
        $response->assertDontSee('+ Inisialisasi Lisensi Sekarang');
        $response->assertSee('Kelola Lisensi: LIC-20208888-2026');
    }

    public function test_license_show_detail_page_displays_menunggu_bast_and_direct_cta_when_kit_is_unhanded(): void
    {
        $school = School::create([
            'name' => 'SMK Negeri 4 Agro Inovasi',
            'npsn' => '20206666',
            'slug' => 'smkn-4-agro-inovasi',
            'province_code' => $this->province->code,
            'regency_code' => $this->regency->code,
            'status' => 'active',
        ]);

        $license = SchoolLicense::create([
            'school_id' => $school->id,
            'license_number' => 'LIC-20206666-2026',
            'status' => SchoolLicense::STATUS_PENDING,
            'entitlement_type' => SchoolLicense::ENTITLEMENT_FIRST_YEAR,
        ]);

        $kit = TrainerKitInventory::create([
            'serial_number' => 'BTK-SHOW-TEST-01',
            'model_name' => 'Bitanic Trainer Kit v1.0',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $school->id,
            'handover_date' => null,
        ]);

        $response = $this->actingAs($this->superuser)
            ->get(route('master.licenses.show', $license));

        $response->assertOk();
        $response->assertSee('Menunggu BAST');
        $response->assertDontSee('Menunggu Efektif');
        $response->assertSee('Catat BAST (BTK-SHOW-TEST-01)');
        $response->assertSee(route('master.trainer-kits.show', $kit));
    }
}
