<?php

namespace Tests\Feature;

use App\Actions\Hardware\RecordBatchTrainerKitHandoverAction;
use App\Actions\Hardware\RecordTrainerKitHandoverAction;
use App\Models\School;
use App\Models\TrainerKitInventory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TrainerKitQrRegistrationPwaTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $superuser;

    private User $adminSekolah;

    private User $guru;

    private User $siswa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'name' => 'SMK Negeri 1 Subang',
            'slug' => 'smk-negeri-1-subang',
            'npsn' => '20233601',
            'city' => 'Subang',
            'province' => 'Jawa Barat',
            'status' => 'active',
        ]);

        $this->superuser = User::factory()->create([
            'name' => 'Superuser Pabrik',
            'role' => 'superuser',
            'school_id' => null,
            'is_active' => true,
        ]);

        $this->adminSekolah = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->school->id,
            'is_active' => true,
        ]);

        $this->guru = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->school->id,
            'is_active' => true,
        ]);

        $this->siswa = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->school->id,
            'is_active' => true,
        ]);
    }

    public function test_new_unit_starts_pending_registration_and_blocks_public_spec_sale_and_handover(): void
    {
        // 1. Create unit via store
        $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.store'), [
                'serial_number' => 'Bitanic Trainer Kit V2 - 101',
                'model_name' => 'Bitanic Trainer Kit V2',
                'hardware_revision' => 'rev2.0',
                'batch_number' => 'BATCH-QR-01',
            ])
            ->assertRedirect(route('master.trainer-kits.index', ['tab' => 'pending_registration']));

        $kit = TrainerKitInventory::where('serial_number', 'Bitanic Trainer Kit V2 - 101')->firstOrFail();
        $this->assertSame(TrainerKitInventory::STATUS_PENDING_REGISTRATION, $kit->status);
        $this->assertNull($kit->registered_at);
        $this->assertFalse($kit->canBeSold());

        // 2. Public Chrome / free QR scan at /unit/{serial} is blocked with 403 and does not leak specs
        $publicSpec = $this->get(route('kit.spec', ['serial' => $kit->serial_number]));
        $publicSpec->assertStatus(403);
        $publicSpec->assertSee('Unit Belum Diregistrasi di Pabrik');
        $publicSpec->assertDontSee('BATCH-QR-01');
        $publicSpec->assertDontSee('Serial Modbus RS485');

        // 3. Single sale is blocked
        $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.sale', $kit), [
                'school_id' => $this->school->id,
                'sale_reference' => 'PO-BLOCK-01',
            ])
            ->assertSessionHasErrors('status');

        // 4. Batch sale is blocked
        $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.batch-sale'), [
                'inventory_ids' => [$kit->id],
                'school_id' => $this->school->id,
                'sale_reference' => 'PO-BLOCK-BATCH',
            ])
            ->assertSessionHasErrors('inventory_ids');

        // 5. Handover & batch handover are blocked
        try {
            app(RecordTrainerKitHandoverAction::class)->execute($kit, [
                'bast_number' => 'BAST-BLOCK-01',
                'handover_date' => now()->toDateString(),
                'recipient_name' => 'Kepala Lab',
            ]);
            $this->fail('Expected ValidationException for pending_registration handover.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        try {
            app(RecordBatchTrainerKitHandoverAction::class)->execute([$kit->id], [
                'bast_number' => 'BAST-BLOCK-02',
                'handover_date' => now()->toDateString(),
                'recipient_name' => 'Kepala Lab',
            ]);
            $this->fail('Expected ValidationException for pending_registration batch handover.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('inventory_ids', $e->errors());
        }

        $kit->refresh();
        $this->assertSame(TrainerKitInventory::STATUS_PENDING_REGISTRATION, $kit->status);
    }

    public function test_non_superuser_and_guest_are_forbidden_from_scanner_pwa_endpoints(): void
    {
        $kit = TrainerKitInventory::create([
            'serial_number' => 'BTK-PWA-SEC-01',
            'model_name' => 'Bitanic Trainer Kit V2',
            'status' => TrainerKitInventory::STATUS_PENDING_REGISTRATION,
        ]);

        // Guest redirects to login
        $this->get(route('master.trainer-kits.scanner'))->assertRedirect(route('login'));
        $this->postJson(route('master.trainer-kits.scanner.register'), [
            'qr_payload' => $kit->serial_number,
        ])->assertUnauthorized();

        // Non-superuser roles get 403
        foreach ([$this->adminSekolah, $this->guru, $this->siswa] as $actor) {
            $this->actingAs($actor)->get(route('master.trainer-kits.scanner'))->assertForbidden();
            $this->actingAs($actor)->postJson(route('master.trainer-kits.scanner.lookup'), [
                'qr_payload' => $kit->serial_number,
            ])->assertForbidden();
            $this->actingAs($actor)->postJson(route('master.trainer-kits.scanner.register'), [
                'qr_payload' => $kit->serial_number,
            ])->assertForbidden();
        }

        $kit->refresh();
        $this->assertSame(TrainerKitInventory::STATUS_PENDING_REGISTRATION, $kit->status);
    }

    public function test_superuser_can_lookup_and_register_via_pwa_scanner_and_unlock_public_spec_and_sale(): void
    {
        $kit = TrainerKitInventory::create([
            'serial_number' => 'Bitanic Trainer Kit V2 - 205',
            'model_name' => 'Bitanic Trainer Kit V2',
            'hardware_revision' => 'rev2.0',
            'batch_number' => 'BATCH-PWA-02',
            'status' => TrainerKitInventory::STATUS_PENDING_REGISTRATION,
        ]);

        // Scanner PWA page loads cleanly and stays focused on scanning
        $this->actingAs($this->superuser)
            ->get(route('master.trainer-kits.scanner'))
            ->assertOk()
            ->assertSee('Bitanic Scanner')
            ->assertSee('/manifest-scanner.webmanifest')
            ->assertDontSee('Antrean Unit Belum Diregistrasi');

        // Lookup using full QR URL (encoded spaces)
        $qrUrl = 'https://bitanic.test/unit/'.rawurlencode($kit->serial_number);
        $lookup = $this->actingAs($this->superuser)
            ->postJson(route('master.trainer-kits.scanner.lookup'), [
                'qr_payload' => $qrUrl,
            ]);

        $lookup->assertOk()
            ->assertJsonPath('found', true)
            ->assertJsonPath('serial', $kit->serial_number)
            ->assertJsonPath('unit.can_register', true)
            ->assertJsonPath('unit.status', TrainerKitInventory::STATUS_PENDING_REGISTRATION);

        // Register via QR URL
        $register = $this->actingAs($this->superuser)
            ->postJson(route('master.trainer-kits.scanner.register'), [
                'qr_payload' => $qrUrl,
                'notes' => 'Stiker QR tertempel rapi, uji sensor OK',
            ]);

        $register->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('unit.status', TrainerKitInventory::STATUS_REGISTERED)
            ->assertJsonPath('unit.can_register', false);

        $kit->refresh();
        $this->assertSame(TrainerKitInventory::STATUS_REGISTERED, $kit->status);
        $this->assertNotNull($kit->registered_at);
        $this->assertSame($this->superuser->id, $kit->registered_by);
        $this->assertTrue($kit->canBeSold());

        $this->assertDatabaseHas('trainer_kit_lifecycle_logs', [
            'inventory_id' => $kit->id,
            'action' => 'REGISTRATION',
            'from_status' => TrainerKitInventory::STATUS_PENDING_REGISTRATION,
            'to_status' => TrainerKitInventory::STATUS_REGISTERED,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'inventory.qr_registered',
            'target_id' => (string) $kit->id,
        ]);

        // Duplicate registration attempt via scanner is rejected cleanly
        $this->actingAs($this->superuser)
            ->postJson(route('master.trainer-kits.scanner.register'), [
                'qr_payload' => $kit->serial_number,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('qr_payload');

        // Public Chrome / free QR scan now unlocks specification sheet
        $this->get(route('kit.spec', ['serial' => $kit->serial_number]))
            ->assertOk()
            ->assertSee($kit->serial_number)
            ->assertSee('Spesifikasi Teknis Perangkat');

        // Sale now succeeds
        $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.sale', $kit), [
                'school_id' => $this->school->id,
                'sale_reference' => 'PO-2026-UNLOCKED',
            ])
            ->assertRedirect(route('master.trainer-kits.show', $kit));

        $kit->refresh();
        $this->assertSame(TrainerKitInventory::STATUS_SOLD, $kit->status);
    }

    public function test_superuser_can_manually_register_single_and_batch_pending_units_from_inventory_tab(): void
    {
        $singleKit = TrainerKitInventory::create([
            'serial_number' => 'BTK-MAN-01',
            'model_name' => 'Bitanic Trainer Kit V2',
            'status' => TrainerKitInventory::STATUS_PENDING_REGISTRATION,
        ]);

        $batchKit1 = TrainerKitInventory::create([
            'serial_number' => 'BTK-MAN-02',
            'model_name' => 'Bitanic Trainer Kit V2',
            'status' => TrainerKitInventory::STATUS_PENDING_REGISTRATION,
        ]);

        $batchKit2 = TrainerKitInventory::create([
            'serial_number' => 'BTK-MAN-03',
            'model_name' => 'Bitanic Trainer Kit V2',
            'status' => TrainerKitInventory::STATUS_PENDING_REGISTRATION,
        ]);

        // Non-superuser is forbidden
        foreach ([$this->adminSekolah, $this->guru, $this->siswa] as $actor) {
            $this->actingAs($actor)
                ->post(route('master.trainer-kits.manual-register', $singleKit))
                ->assertForbidden();
            $this->actingAs($actor)
                ->post(route('master.trainer-kits.batch-manual-register'), [
                    'inventory_ids' => [$batchKit1->id],
                ])
                ->assertForbidden();
        }

        // Single manual registration
        $this->actingAs($this->superuser)
            ->from(route('master.trainer-kits.index', ['tab' => 'pending_registration']))
            ->post(route('master.trainer-kits.manual-register', $singleKit), [
                'notes' => 'Registrasi manual QC laptop',
            ])
            ->assertRedirect(route('master.trainer-kits.index', ['tab' => 'pending_registration']))
            ->assertSessionHas('status');

        $singleKit->refresh();
        $this->assertSame(TrainerKitInventory::STATUS_REGISTERED, $singleKit->status);
        $this->assertNotNull($singleKit->registered_at);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'inventory.manual_registered',
            'target_id' => (string) $singleKit->id,
        ]);

        // Public spec card now unlocked
        $this->get(route('kit.spec', ['serial' => $singleKit->serial_number]))->assertOk();

        // Batch manual registration rejects mixed already-registered unit
        $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.batch-manual-register'), [
                'inventory_ids' => [$singleKit->id, $batchKit1->id],
            ])
            ->assertSessionHasErrors('inventory_ids');

        $batchKit1->refresh();
        $this->assertSame(TrainerKitInventory::STATUS_PENDING_REGISTRATION, $batchKit1->status);

        // Valid batch manual registration succeeds
        $this->actingAs($this->superuser)
            ->post(route('master.trainer-kits.batch-manual-register'), [
                'inventory_ids' => [$batchKit1->id, $batchKit2->id],
                'notes' => 'Batch QC selesai',
            ])
            ->assertRedirect(route('master.trainer-kits.index', ['tab' => 'factory_stock']))
            ->assertSessionHas('status');

        $batchKit1->refresh();
        $batchKit2->refresh();
        $this->assertSame(TrainerKitInventory::STATUS_REGISTERED, $batchKit1->status);
        $this->assertSame(TrainerKitInventory::STATUS_REGISTERED, $batchKit2->status);
    }

    public function test_pwa_manifest_and_service_worker_assets_are_valid(): void
    {
        $manifestPath = public_path('manifest-scanner.webmanifest');
        $swPath = public_path('sw-scanner.js');

        $this->assertFileExists($manifestPath);
        $this->assertFileExists($swPath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);
        $this->assertSame('Bitanic Scanner', $manifest['name'] ?? null);
        $this->assertSame('standalone', $manifest['display'] ?? null);
        $this->assertSame('/master/trainer-kits/scanner', $manifest['start_url'] ?? null);
        $this->assertNotEmpty($manifest['icons'] ?? []);
    }
}
