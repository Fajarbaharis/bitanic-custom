<?php

namespace Tests\Feature;

use App\Actions\Hardware\ActivateTrainerKitAction;
use App\Actions\Hardware\RecordBatchTrainerKitHandoverAction;
use App\Actions\Hardware\RecordTrainerKitHandoverAction;
use App\Actions\Hardware\RecordTrainerKitSaleAction;
use App\Models\Device;
use App\Models\DeviceApiKey;
use App\Models\School;
use App\Models\TrainerKitInventory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrainerKitEndToEndProvisioningTest extends TestCase
{
    use RefreshDatabase;

    private School $schoolA;

    private School $schoolB;

    private User $superuser;

    private User $adminA;

    private User $guruA;

    private User $siswaA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schoolA = School::create([
            'name' => 'SMK Pertanian Negeri 1',
            'slug' => 'smk-pertanian-negeri-1',
            'npsn' => '20290001',
            'status' => 'active',
        ]);

        $this->schoolB = School::create([
            'name' => 'SMK Pertanian Negeri 2',
            'slug' => 'smk-pertanian-negeri-2',
            'npsn' => '20290002',
            'status' => 'active',
        ]);

        $this->superuser = User::factory()->create([
            'role' => 'superuser',
            'school_id' => null,
            'is_active' => true,
        ]);

        $this->adminA = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);

        $this->guruA = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);

        $this->siswaA = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);
    }

    public function test_single_bast_handover_auto_provisions_workstation_for_school_fleet(): void
    {
        $kit = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-E2E-01',
            'model_name' => 'Bitanic Trainer Kit v2.0',
            'status' => TrainerKitInventory::STATUS_REGISTERED,
        ]);

        // 1. Record sale to School A
        app(RecordTrainerKitSaleAction::class)->execute($kit, [
            'school_id' => $this->schoolA->id,
            'sale_reference' => 'PO-2026-E2E-01',
            'sold_by' => $this->superuser->id,
        ]);

        // 2. Record BAST handover
        app(RecordTrainerKitHandoverAction::class)->execute($kit->fresh(), [
            'bast_number' => 'BAST-2026-E2E-01',
            'handover_date' => now()->toDateString(),
            'recipient_name' => 'Kepala Lab ATPH',
            'auto_activate_license' => true,
            'recorded_by' => $this->superuser->id,
        ]);

        $kit->refresh();

        // Inventory must now be automatically activated and bound to an active workstation with offline honest state
        $this->assertNotNull($kit->device_id);
        $this->assertSame(TrainerKitInventory::STATUS_ACTIVATED, $kit->status);

        $device = Device::findOrFail($kit->device_id);
        $this->assertSame($this->schoolA->id, (int) $device->school_id);
        $this->assertTrue($device->is_active);
        $this->assertSame('offline', $device->status);
        $this->assertSame(1, DeviceApiKey::where('device_id', $device->id)->whereNull('revoked_at')->count());

        // 3. Idempotent re-activation remains valid
        app(ActivateTrainerKitAction::class)->execute($kit, ['user_id' => $this->superuser->id]);
        $this->assertSame(TrainerKitInventory::STATUS_ACTIVATED, $kit->fresh()->status);

        // 4. School Admin & Guru immediately see the workstation in /trainer-kits and /classes
        $adminKitsResponse = $this->actingAs($this->adminA)->get(route('kits.index'));
        $adminKitsResponse->assertOk();
        $adminKitsResponse->assertSee($device->code);
        $adminKitsResponse->assertSee('BTK-2026-E2E-01');
        $adminKitsResponse->assertSee('BAST-2026-E2E-01');

        $guruKitsResponse = $this->actingAs($this->guruA)->get(route('kits.index'));
        $guruKitsResponse->assertOk();
        $guruKitsResponse->assertSee($device->name);
    }

    public function test_batch_bast_handover_auto_provisions_distinct_workstations(): void
    {
        $kit1 = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-B-01',
            'model_name' => 'Bitanic Trainer Kit v2.0',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $this->schoolA->id,
        ]);

        $kit2 = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-B-02',
            'model_name' => 'Bitanic Trainer Kit v2.0',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $this->schoolA->id,
        ]);

        app(RecordBatchTrainerKitHandoverAction::class)->execute([$kit1->id, $kit2->id], [
            'bast_number' => 'BAST-BATCH-E2E',
            'handover_date' => now()->toDateString(),
            'recipient_name' => 'Wakasek Sarpras',
            'auto_activate_license' => true,
            'recorded_by' => $this->superuser->id,
        ]);

        $kit1->refresh();
        $kit2->refresh();

        $this->assertNotNull($kit1->device_id);
        $this->assertNotNull($kit2->device_id);
        $this->assertNotSame($kit1->device_id, $kit2->device_id);
        $this->assertSame(2, Device::where('school_id', $this->schoolA->id)->count());
    }

    public function test_school_admin_and_superuser_workstation_crud_and_tenancy_boundaries(): void
    {
        $spareKit = TrainerKitInventory::create([
            'serial_number' => 'BTK-2026-SPARE-01',
            'model_name' => 'Bitanic Trainer Kit v2.0',
            'status' => TrainerKitInventory::STATUS_SOLD,
            'school_id' => $this->schoolA->id,
        ]);

        // Admin A creates workstation (forged school_id for B must be ignored; no raw API key leaked)
        $createResponse = $this->actingAs($this->adminA)->post(route('kits.workstations.store'), [
            'school_id' => $this->schoolB->id,
            'name' => 'Meja Greenhouse Timur',
            'bench_location' => 'Greenhouse Blok A',
            'connection_type' => 'wifi',
            'inventory_id' => $spareKit->id,
        ]);

        $createResponse->assertRedirect(route('kits.index'));
        $createResponse->assertSessionHas('success');
        $createResponse->assertSessionMissing('new_api_key');

        $deviceA = Device::where('school_id', $this->schoolA->id)->where('name', 'Meja Greenhouse Timur')->firstOrFail();
        $this->assertSame(0, Device::where('school_id', $this->schoolB->id)->count());
        $this->assertSame($deviceA->id, $spareKit->fresh()->device_id);

        // Admin A updates workstation metadata
        $updateResponse = $this->actingAs($this->adminA)->put(route('kits.workstations.update', $deviceA), [
            'name' => 'Meja Greenhouse Barat',
            'bench_location' => 'Greenhouse Blok B',
            'connection_type' => 'lora',
            'is_active' => 0,
        ]);

        $updateResponse->assertRedirect(route('kits.index'));
        $deviceA->refresh();
        $this->assertSame('Meja Greenhouse Barat', $deviceA->name);
        $this->assertSame('lora', $deviceA->connection_type);
        $this->assertFalse($deviceA->is_active);

        // Superuser creates workstation for School B and receives one-time API key reveal
        $superResponse = $this->actingAs($this->superuser)->post(route('kits.workstations.store'), [
            'school_id' => $this->schoolB->id,
            'name' => 'Meja Utama SMK B',
            'connection_type' => 'wifi',
        ]);
        $superResponse->assertRedirect(route('kits.index', ['school_id' => $this->schoolB->id]));
        $superResponse->assertSessionHas('new_api_key');

        $deviceB = Device::where('school_id', $this->schoolB->id)->firstOrFail();

        // Cross-school update by Admin A must be forbidden (403)
        $this->actingAs($this->adminA)->put(route('kits.workstations.update', $deviceB), [
            'name' => 'IDOR Tamper',
            'connection_type' => 'wifi',
        ])->assertForbidden();

        // Guru and Siswa cannot create or update workstations
        $this->actingAs($this->guruA)->post(route('kits.workstations.store'), [
            'name' => 'Meja Guru',
            'connection_type' => 'wifi',
        ])->assertForbidden();

        $this->actingAs($this->siswaA)->post(route('kits.workstations.store'), [
            'name' => 'Meja Siswa',
            'connection_type' => 'wifi',
        ])->assertForbidden();

        $this->actingAs($this->guruA)->put(route('kits.workstations.update', $deviceA), [
            'name' => 'Update Guru',
            'connection_type' => 'wifi',
        ])->assertForbidden();
    }

    public function test_student_cannot_search_workstations_by_sensitive_inventory_serial_number(): void
    {
        $device = Device::create([
            'school_id' => $this->schoolA->id,
            'code' => 'TK-SEARCH-01',
            'name' => 'Meja Uji Search',
            'is_active' => true,
        ]);

        TrainerKitInventory::create([
            'serial_number' => 'SECRET-SN-9999',
            'model_name' => 'Bitanic Trainer Kit v2.0',
            'status' => TrainerKitInventory::STATUS_ACTIVATED,
            'school_id' => $this->schoolA->id,
            'device_id' => $device->id,
        ]);

        // Admin can find workstation by Serial Number
        $this->actingAs($this->adminA)
            ->get(route('kits.index', ['search' => 'SECRET-SN-9999']))
            ->assertOk()
            ->assertSee('TK-SEARCH-01');

        // Student cannot discover workstation via Serial Number search
        $this->actingAs($this->siswaA)
            ->get(route('kits.index', ['search' => 'SECRET-SN-9999']))
            ->assertOk()
            ->assertDontSee('TK-SEARCH-01');
    }
}
