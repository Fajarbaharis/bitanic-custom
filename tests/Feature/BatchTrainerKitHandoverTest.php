<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\SchoolLicenseTerm;
use App\Models\TrainerKitHandover;
use App\Models\TrainerKitInventory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchTrainerKitHandoverTest extends TestCase
{
    use RefreshDatabase;

    protected School $schoolA;

    protected School $schoolB;

    protected User $superuser;

    protected User $guruA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schoolA = School::create([
            'name' => 'SMK Pertanian Negeri 1 Sukaraja',
            'slug' => 'smk-pertanian-negeri-1-sukaraja',
            'npsn' => '20100091',
            'address' => 'Jl. Pendidikan No. 10',
            'city' => 'Sukaraja',
            'province' => 'Jawa Barat',
            'status' => 'active',
        ]);

        $this->schoolB = School::create([
            'name' => 'SMK Pertanian Swasta 2 Lembang',
            'slug' => 'smk-pertanian-swasta-2-lembang',
            'npsn' => '20100092',
            'address' => 'Jl. Maribaya No. 20',
            'city' => 'Lembang',
            'province' => 'Jawa Barat',
            'status' => 'active',
        ]);

        $this->superuser = User::factory()->create([
            'name' => 'Super Administrator Platform',
            'email' => 'superuser@bitanic.test',
            'role' => 'superuser',
            'school_id' => null,
            'is_active' => true,
        ]);

        $this->guruA = User::factory()->create([
            'name' => 'Guru Pertanian Sukaraja',
            'email' => 'guru@sukaraja.sch.id',
            'role' => 'guru',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);
    }

    public function test_superuser_can_record_batch_handover_for_multiple_units_and_auto_activates_initial_license(): void
    {
        $today = Carbon::parse('2026-03-01')->startOfDay();
        Carbon::setTestNow($today);

        $kit1 = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-BATCH-001',
            'model_name' => 'Bitanic Trainer Kit v1.0',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $this->schoolA->id,
        ]);

        $kit2 = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-BATCH-002',
            'model_name' => 'Bitanic Trainer Kit v1.0',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $this->schoolA->id,
        ]);

        $kit3 = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-BATCH-003',
            'model_name' => 'Bitanic Trainer Kit v1.0',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $this->schoolA->id,
        ]);

        $payload = [
            'inventory_ids' => [$kit1->id, $kit2->id, $kit3->id],
            'bast_number' => 'BAST/2026/0088',
            'handover_date' => '2026-03-01',
            'recipient_name' => 'Drs. H. Maman Suratman, M.Pd.',
            'recipient_title' => 'Kepala Sekolah',
            'recipient_phone' => '081234567890',
            'auto_activate_license' => 1,
            'notes' => 'Pengadaan 3 unit Trainer Kit gelombang I Tahun Anggaran 2026.',
        ];

        $response = $this->actingAs($this->superuser)
            ->from(route('master.licenses.show', 1)) // Referrer
            ->post(route('master.trainer-kits.batch-handover'), $payload);

        $response->assertRedirect(route('master.licenses.show', 1));
        $response->assertSessionHas('status');

        // 1. Verify all 3 handovers are created with identical BAST number
        $handovers = TrainerKitHandover::where('bast_number', 'BAST/2026/0088')->get();
        $this->assertCount(3, $handovers);

        foreach ([$kit1, $kit2, $kit3] as $kit) {
            $kit->refresh();
            $this->assertEquals('2026-03-01', $kit->handover_date->toDateString());
            $this->assertEquals('2026-03-01', $kit->warranty_start_date->toDateString());
            $this->assertEquals('2027-03-01', $kit->warranty_expiration_date->toDateString());
            $this->assertEquals('active', $kit->warranty_status);

            $this->assertDatabaseHas('trainer_kit_lifecycle_logs', [
                'inventory_id' => $kit->id,
                'action' => 'HANDOVER_RECORDED',
            ]);
        }

        // 2. Verify School LMS License is provisioned and activated
        $license = SchoolLicense::where('school_id', $this->schoolA->id)->first();
        $this->assertNotNull($license);
        $this->assertEquals(SchoolLicense::STATUS_ACTIVE, $license->status);
        $this->assertEquals('2026-03-01', $license->start_date->toDateString());
        $this->assertEquals('2027-03-01', $license->expiration_date->toDateString());
        $this->assertCount(1, $license->terms);

        // 3. Verify Audit Log
        $this->assertDatabaseHas('audit_logs', [
            'school_id' => $this->schoolA->id,
            'action' => 'inventory.batch_handover_recorded',
        ]);

        Carbon::setTestNow();
    }

    public function test_batch_handover_rejects_units_belonging_to_different_schools(): void
    {
        $kitA = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-SCHA',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $this->schoolA->id,
        ]);

        $kitB = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-SCHB',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $this->schoolB->id,
        ]);

        $response = $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.batch-handover'), [
                'inventory_ids' => [$kitA->id, $kitB->id],
                'bast_number' => 'BAST/2026/0089',
                'handover_date' => '2026-03-01',
                'recipient_name' => 'Budi Santoso',
            ]);

        $response->assertSessionHasErrors(['inventory_ids']);
        $this->assertEquals(0, TrainerKitHandover::count());
    }

    public function test_batch_handover_rejects_already_handed_over_units(): void
    {
        $kit1 = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-HANDED',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $this->schoolA->id,
            'handover_date' => '2026-01-10',
        ]);

        $kit2 = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-UNHANDED',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $this->schoolA->id,
        ]);

        $response = $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.batch-handover'), [
                'inventory_ids' => [$kit1->id, $kit2->id],
                'bast_number' => 'BAST/2026/0090',
                'handover_date' => '2026-03-01',
                'recipient_name' => 'Budi Santoso',
            ]);

        $response->assertSessionHasErrors(['inventory_ids']);
        $this->assertEquals(0, TrainerKitHandover::where('bast_number', 'BAST/2026/0090')->count());
    }

    public function test_batch_handover_rejects_registered_unsold_units(): void
    {
        $kitRegistered = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-STOCK',
            'status' => TrainerKitInventory::STATUS_REGISTERED,
            'school_id' => null,
        ]);

        $response = $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.batch-handover'), [
                'inventory_ids' => [$kitRegistered->id],
                'bast_number' => 'BAST/2026/0091',
                'handover_date' => '2026-03-01',
                'recipient_name' => 'Budi Santoso',
            ]);

        $response->assertSessionHasErrors(['inventory_ids']);
    }

    public function test_batch_handover_extends_active_license_with_floor_protection(): void
    {
        $handoverDate = Carbon::parse('2026-06-01')->startOfDay();
        Carbon::setTestNow($handoverDate);

        // School already has an active license expiring on 2027-01-01
        $license = SchoolLicense::create([
            'school_id' => $this->schoolA->id,
            'license_number' => 'LIC-20100091-2026',
            'status' => SchoolLicense::STATUS_ACTIVE,
            'entitlement_type' => 'first_year_included',
            'start_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
            'is_grace_period_active' => false,
        ]);

        $license->terms()->create([
            'term_number' => 1,
            'term_type' => SchoolLicenseTerm::TYPE_INITIAL_INCLUDED,
            'start_date' => '2026-01-01',
            'expiration_date' => '2027-01-01',
            'status' => SchoolLicenseTerm::STATUS_ACTIVE,
            'authorized_by' => $this->superuser->id,
        ]);

        $kit1 = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-EXTRA-1',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $this->schoolA->id,
        ]);

        $kit2 = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-EXTRA-2',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $this->schoolA->id,
        ]);

        // Handover on 2026-06-01 -> +1 year = 2027-06-01 (> 2027-01-01)
        $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.batch-handover'), [
                'inventory_ids' => [$kit1->id, $kit2->id],
                'bast_number' => 'BAST/2026/0092',
                'handover_date' => '2026-06-01',
                'recipient_name' => 'Budi Santoso',
            ]);

        $license->refresh();
        $this->assertEquals('2027-06-01', $license->expiration_date->toDateString());
        $this->assertCount(2, $license->terms);

        // Floor protection test: If school has license expiring on 2029-01-01,
        // handover on 2026-06-01 should NOT downgrade it to 2027-06-01
        $license->expiration_date = '2029-01-01';
        $license->save();

        $kit3 = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-EXTRA-3',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $this->schoolA->id,
        ]);

        $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.batch-handover'), [
                'inventory_ids' => [$kit3->id],
                'bast_number' => 'BAST/2026/0093',
                'handover_date' => '2026-06-01',
                'recipient_name' => 'Budi Santoso',
            ]);

        $license->refresh();
        $this->assertEquals('2029-01-01', $license->expiration_date->toDateString());

        Carbon::setTestNow();
    }

    public function test_non_superuser_cannot_perform_batch_handover(): void
    {
        $kit = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-UNAUTH',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $this->schoolA->id,
        ]);

        // 1. Guest
        $responseGuest = $this->post(route('master.trainer-kits.batch-handover'), [
            'inventory_ids' => [$kit->id],
            'bast_number' => 'BAST/2026/0094',
            'handover_date' => '2026-03-01',
            'recipient_name' => 'Budi Santoso',
        ]);
        $responseGuest->assertRedirect('/login');

        // 2. Guru
        $responseGuru = $this->actingAs($this->guruA)
            ->post(route('master.trainer-kits.batch-handover'), [
                'inventory_ids' => [$kit->id],
                'bast_number' => 'BAST/2026/0094',
                'handover_date' => '2026-03-01',
                'recipient_name' => 'Budi Santoso',
            ]);
        $responseGuru->assertForbidden();
    }
}
