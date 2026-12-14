<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\TrainerKitInventory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BatchTrainerKitSaleAndRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected School $schoolA;

    protected School $inactiveSchool;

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

        $this->inactiveSchool = School::create([
            'name' => 'SMK Non Aktif Cibadak',
            'slug' => 'smk-non-aktif-cibadak',
            'npsn' => '20100099',
            'address' => 'Jl. Cibadak No. 1',
            'city' => 'Sukabumi',
            'province' => 'Jawa Barat',
            'status' => 'inactive',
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

    public function test_superuser_can_batch_register_sequential_trainer_kits(): void
    {
        $response = $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.batch-register'), [
                'quantity' => 5,
                'model_name' => 'Bitanic Trainer Kit V2',
                'hardware_revision' => 'rev2.0',
                'batch_number' => 'BATCH-2026-Q1',
                'notes' => 'Batch perakitan lab pertanian 5 unit',
            ]);

        $response->assertRedirect(route('master.trainer-kits.index', ['tab' => 'pending_registration']));
        $response->assertSessionHas('status');

        $this->assertDatabaseCount('trainer_kit_inventories', 5);

        $inventories = TrainerKitInventory::orderBy('id')->get();
        $this->assertCount(5, $inventories);

        foreach ($inventories as $index => $inventory) {
            $expectedSeq = sprintf('%03d', $index + 1);
            $this->assertEquals("Bitanic Trainer Kit V2 - {$expectedSeq}", $inventory->serial_number);
            $this->assertEquals(TrainerKitInventory::STATUS_PENDING_REGISTRATION, $inventory->status);
            $this->assertNull($inventory->registered_at);
            $this->assertNull($inventory->school_id);
            $this->assertEquals('BATCH-2026-Q1', $inventory->batch_number);

            $this->assertDatabaseHas('trainer_kit_lifecycle_logs', [
                'inventory_id' => $inventory->id,
                'action' => 'PRE_REGISTERED',
                'to_status' => TrainerKitInventory::STATUS_PENDING_REGISTRATION,
            ]);
        }

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'inventory.batch_created',
        ]);
    }

    public function test_batch_register_validates_quantity_range(): void
    {
        $responseZero = $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.batch-register'), [
                'quantity' => 0,
            ]);
        $responseZero->assertSessionHasErrors(['quantity']);

        $responseTooLarge = $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.batch-register'), [
                'quantity' => 51,
            ]);
        $responseTooLarge->assertSessionHasErrors(['quantity']);
    }

    public function test_superuser_can_record_batch_sale_for_multiple_registered_kits_under_one_po(): void
    {
        $kit1 = TrainerKitInventory::create([
            'serial_number' => 'BTK-BATCH-01',
            'model_name' => 'Bitanic Trainer Kit V2',
            'status' => TrainerKitInventory::STATUS_REGISTERED,
            'school_id' => null,
        ]);

        $kit2 = TrainerKitInventory::create([
            'serial_number' => 'BTK-BATCH-02',
            'model_name' => 'Bitanic Trainer Kit V2',
            'status' => TrainerKitInventory::STATUS_REGISTERED,
            'school_id' => null,
        ]);

        $kit3 = TrainerKitInventory::create([
            'serial_number' => 'BTK-BATCH-03',
            'model_name' => 'Bitanic Trainer Kit V2',
            'status' => TrainerKitInventory::STATUS_REGISTERED,
            'school_id' => null,
        ]);

        $response = $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.batch-sale'), [
                'inventory_ids' => [$kit1->id, $kit2->id, $kit3->id],
                'school_id' => $this->schoolA->id,
                'sale_reference' => 'PO-2026-0099',
                'sold_at' => '2026-11-20',
                'notes' => 'Pengadaan paket 3 unit DAK SMK Sukaraja',
            ]);

        $response->assertRedirect(route('master.trainer-kits.index'));
        $response->assertSessionHas('status');

        foreach ([$kit1, $kit2, $kit3] as $kit) {
            $kit->refresh();
            $this->assertEquals(TrainerKitInventory::STATUS_SOLD, $kit->status);
            $this->assertEquals($this->schoolA->id, $kit->school_id);

            $this->assertDatabaseHas('trainer_kit_sale_records', [
                'inventory_id' => $kit->id,
                'school_id' => $this->schoolA->id,
                'sale_reference' => 'PO-2026-0099',
                'sold_at' => '2026-11-20 00:00:00',
            ]);

            $this->assertDatabaseHas('trainer_kit_lifecycle_logs', [
                'inventory_id' => $kit->id,
                'action' => 'SALE_RECORDED',
                'from_status' => TrainerKitInventory::STATUS_REGISTERED,
                'to_status' => TrainerKitInventory::STATUS_SOLD,
                'to_school_id' => $this->schoolA->id,
            ]);
        }

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'inventory.batch_sold',
            'school_id' => $this->schoolA->id,
        ]);
    }

    public function test_batch_sale_rejects_already_sold_or_decommissioned_units(): void
    {
        $registeredKit = TrainerKitInventory::create([
            'serial_number' => 'BTK-BATCH-REG',
            'status' => TrainerKitInventory::STATUS_REGISTERED,
            'school_id' => null,
        ]);

        $alreadySoldKit = TrainerKitInventory::create([
            'serial_number' => 'BTK-BATCH-SOLD',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $this->schoolA->id,
        ]);

        $response = $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.batch-sale'), [
                'inventory_ids' => [$registeredKit->id, $alreadySoldKit->id],
                'school_id' => $this->schoolA->id,
                'sale_reference' => 'PO-2026-0100',
            ]);

        $response->assertSessionHasErrors(['inventory_ids']);

        $registeredKit->refresh();
        $this->assertEquals(TrainerKitInventory::STATUS_REGISTERED, $registeredKit->status);
        $this->assertNull($registeredKit->school_id);
    }

    public function test_batch_sale_rejects_inactive_school(): void
    {
        $kit = TrainerKitInventory::create([
            'serial_number' => 'BTK-BATCH-INACTIVE',
            'status' => TrainerKitInventory::STATUS_REGISTERED,
            'school_id' => null,
        ]);

        $response = $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.batch-sale'), [
                'inventory_ids' => [$kit->id],
                'school_id' => $this->inactiveSchool->id,
                'sale_reference' => 'PO-2026-0101',
            ]);

        $response->assertSessionHasErrors(['school_id']);
        $kit->refresh();
        $this->assertEquals(TrainerKitInventory::STATUS_REGISTERED, $kit->status);
    }

    public function test_non_superuser_cannot_perform_batch_register_or_batch_sale(): void
    {
        $responseRegister = $this->actingAs($this->guruA)
            ->post(route('master.trainer-kits.batch-register'), [
                'quantity' => 3,
            ]);
        $responseRegister->assertForbidden();

        $kit = TrainerKitInventory::create([
            'serial_number' => 'BTK-BATCH-FORBIDDEN',
            'status' => TrainerKitInventory::STATUS_REGISTERED,
            'school_id' => null,
        ]);

        $responseSale = $this->actingAs($this->guruA)
            ->post(route('master.trainer-kits.batch-sale'), [
                'inventory_ids' => [$kit->id],
                'school_id' => $this->schoolA->id,
                'sale_reference' => 'PO-2026-0102',
            ]);
        $responseSale->assertForbidden();
    }
}
