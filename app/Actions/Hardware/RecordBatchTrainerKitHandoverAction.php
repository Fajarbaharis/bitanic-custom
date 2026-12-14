<?php

namespace App\Actions\Hardware;

use App\Actions\License\ActivateFirstYearLicenseAction;
use App\Actions\License\InitializeSchoolLicenseAction;
use App\Models\AuditLog;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\SchoolLicenseTerm;
use App\Models\TrainerKitHandover;
use App\Models\TrainerKitInventory;
use App\Models\TrainerKitLifecycleLog;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecordBatchTrainerKitHandoverAction
{
    public function __construct(
        protected ?InitializeSchoolLicenseAction $initLicenseAction = null,
        protected ?ActivateFirstYearLicenseAction $activateLicenseAction = null,
        protected ?ProvisionWorkstationDeviceAction $provisionWorkstationAction = null,
    ) {
        $this->initLicenseAction ??= app(InitializeSchoolLicenseAction::class);
        $this->activateLicenseAction ??= app(ActivateFirstYearLicenseAction::class);
        $this->provisionWorkstationAction ??= app(ProvisionWorkstationDeviceAction::class);
    }

    /**
     * Record physical trainer kit handover (BAST) for multiple units belonging to the same school.
     * All units share the same official BAST number, handover date, recipient info, and 1-year warranty commencement.
     *
     * @param  array<int, int>  $inventoryIds
     * @param  array{
     *     bast_number: string,
     *     handover_date: string|\DateTimeInterface,
     *     recipient_name: string,
     *     recipient_title?: string|null,
     *     recipient_phone?: string|null,
     *     start_warranty_now?: bool|null,
     *     warranty_start_date?: string|\DateTimeInterface|null,
     *     auto_activate_license?: bool|string|null,
     *     notes?: string|null,
     *     recorded_by?: int|null,
     * }  $data
     * @return Collection<int, TrainerKitHandover>
     */
    public function execute(array $inventoryIds, array $data): Collection
    {
        if (empty($inventoryIds)) {
            throw ValidationException::withMessages([
                'inventory_ids' => 'Pilih setidaknya satu unit Trainer Kit untuk diproses serah terima kolektif.',
            ]);
        }

        $bastNumber = trim($data['bast_number'] ?? '');
        if (empty($bastNumber)) {
            throw ValidationException::withMessages([
                'bast_number' => 'Nomor Berita Acara Serah Terima (BAST) wajib diisi.',
            ]);
        }

        if (empty($data['handover_date'])) {
            throw ValidationException::withMessages([
                'handover_date' => 'Tanggal serah terima fisik (BAST) wajib ditentukan.',
            ]);
        }

        $handoverDate = Carbon::parse($data['handover_date'])->startOfDay();
        if ($handoverDate->isFuture()) {
            throw ValidationException::withMessages([
                'handover_date' => 'Tanggal serah terima fisik (BAST) tidak boleh merupakan tanggal di masa depan.',
            ]);
        }

        $recipientName = trim($data['recipient_name'] ?? '');
        if (empty($recipientName)) {
            throw ValidationException::withMessages([
                'recipient_name' => 'Nama pihak penerima dari institusi sekolah wajib dicatat.',
            ]);
        }

        return DB::transaction(function () use ($inventoryIds, $bastNumber, $handoverDate, $recipientName, $data) {
            /** @var Collection<int, TrainerKitInventory> $lockedInventories */
            $lockedInventories = TrainerKitInventory::whereIn('id', $inventoryIds)
                ->lockForUpdate()
                ->get();

            if ($lockedInventories->count() !== count(array_unique($inventoryIds))) {
                throw ValidationException::withMessages([
                    'inventory_ids' => 'Satu atau lebih unit Trainer Kit yang dipilih tidak ditemukan dalam inventaris pabrik.',
                ]);
            }

            // 1. All units must belong to the exact same school
            $schoolIds = $lockedInventories->pluck('school_id')->unique()->filter()->values();
            if ($schoolIds->count() !== 1) {
                throw ValidationException::withMessages([
                    'inventory_ids' => 'Seluruh unit dalam BAST Kolektif harus memiliki penetapan kepemilikan sekolah yang sama.',
                ]);
            }

            $schoolId = $schoolIds->first();
            $school = School::findOrFail($schoolId);

            // 2. Validate status and duplicate handover across all units
            $existingHandovers = TrainerKitHandover::whereIn('inventory_id', $inventoryIds)->pluck('inventory_id');

            foreach ($lockedInventories as $kit) {
                if ($kit->status === TrainerKitInventory::STATUS_PENDING_REGISTRATION) {
                    throw ValidationException::withMessages([
                        'inventory_ids' => "Unit '{$kit->serial_number}' belum melalui tahap scan registrasi pabrik dan belum dapat dijual / di-BAST.",
                    ]);
                }

                if (in_array($kit->status, [TrainerKitInventory::STATUS_REGISTERED, TrainerKitInventory::STATUS_DECOMMISSIONED])) {
                    throw ValidationException::withMessages([
                        'inventory_ids' => "Unit '{$kit->serial_number}' belum terjual atau dalam status tidak aktif sehingga tidak dapat diserahterimakan.",
                    ]);
                }

                if ($existingHandovers->contains($kit->id) || $kit->handover_date !== null) {
                    throw ValidationException::withMessages([
                        'inventory_ids' => "Unit '{$kit->serial_number}' telah memiliki catatan Berita Acara Serah Terima (BAST) sebelumnya.",
                    ]);
                }
            }

            $recordedBy = $data['recorded_by'] ?? auth()->id();
            $startWarranty = $data['start_warranty_now'] ?? true;

            $warrantyStartDate = null;
            $warrantyExpirationDate = null;

            if ($startWarranty) {
                $rawStart = ! empty($data['warranty_start_date']) ? $data['warranty_start_date'] : $handoverDate;
                $warrantyStartDate = Carbon::parse($rawStart)->startOfDay();
                // 1 calendar year calculation with leap-year handling (Feb 29 -> Feb 28)
                $warrantyExpirationDate = $warrantyStartDate->copy()->addYearNoOverflow();
            }

            $createdHandovers = collect();
            $serialNumbers = [];

            // 3. Process each inventory in batch
            foreach ($lockedInventories as $lockedInventory) {
                $serialNumbers[] = $lockedInventory->serial_number;

                $handover = TrainerKitHandover::create([
                    'inventory_id' => $lockedInventory->id,
                    'school_id' => $schoolId,
                    'bast_number' => $bastNumber,
                    'handover_date' => $handoverDate->toDateString(),
                    'recipient_name' => $recipientName,
                    'recipient_title' => $data['recipient_title'] ?? null,
                    'recipient_phone' => $data['recipient_phone'] ?? null,
                    'warranty_start_date' => $warrantyStartDate?->toDateString(),
                    'warranty_expiration_date' => $warrantyExpirationDate?->toDateString(),
                    'recorded_by' => $recordedBy,
                    'notes' => $data['notes'] ?? null,
                ]);

                $lockedInventory->handover_date = $handoverDate->toDateString();
                $lockedInventory->warranty_start_date = $warrantyStartDate?->toDateString();
                $lockedInventory->warranty_expiration_date = $warrantyExpirationDate?->toDateString();
                $lockedInventory->save();

                TrainerKitLifecycleLog::create([
                    'inventory_id' => $lockedInventory->id,
                    'user_id' => $recordedBy,
                    'action' => 'HANDOVER_RECORDED',
                    'from_status' => $lockedInventory->status,
                    'to_status' => $lockedInventory->status,
                    'from_school_id' => $schoolId,
                    'to_school_id' => $schoolId,
                    'from_device_id' => $lockedInventory->device_id,
                    'to_device_id' => $lockedInventory->device_id,
                    'details' => "BAST fisik kolektif dicatat: {$bastNumber} (Penerima: {$recipientName}).",
                    'created_at' => now(),
                ]);

                if ($warrantyStartDate && $warrantyExpirationDate) {
                    TrainerKitLifecycleLog::create([
                        'inventory_id' => $lockedInventory->id,
                        'user_id' => $recordedBy,
                        'action' => 'WARRANTY_COMMENCED',
                        'from_status' => $lockedInventory->status,
                        'to_status' => $lockedInventory->status,
                        'from_school_id' => $schoolId,
                        'to_school_id' => $schoolId,
                        'from_device_id' => $lockedInventory->device_id,
                        'to_device_id' => $lockedInventory->device_id,
                        'details' => "Garansi hardware 1 tahun resmi aktif mulai {$warrantyStartDate->toDateString()} s.d. {$warrantyExpirationDate->toDateString()} (Ref BAST Kolektif: {$bastNumber}).",
                        'created_at' => now(),
                    ]);
                }

                // Auto-provision operational Trainer Kit unit if not yet mounted
                if ($lockedInventory->device_id === null && $school->status === 'active') {
                    $this->provisionWorkstationAction->execute($school, [
                        'name' => $lockedInventory->serial_number,
                        'inventory' => $lockedInventory,
                        'user_id' => $recordedBy,
                        'note' => "Unit Trainer Kit otomatis diaktifkan saat serah terima kolektif unit {$lockedInventory->serial_number} (Ref BAST: {$bastNumber}).",
                    ]);
                    $lockedInventory->refresh();
                }

                // Automatically mark unit as operationally activated upon BAST handover
                if ($lockedInventory->status !== TrainerKitInventory::STATUS_ACTIVATED) {
                    $preActivateStatus = $lockedInventory->status;
                    $lockedInventory->status = TrainerKitInventory::STATUS_ACTIVATED;
                    $lockedInventory->save();

                    TrainerKitLifecycleLog::create([
                        'inventory_id' => $lockedInventory->id,
                        'user_id' => $recordedBy,
                        'action' => 'ACTIVATED',
                        'from_status' => $preActivateStatus,
                        'to_status' => TrainerKitInventory::STATUS_ACTIVATED,
                        'from_school_id' => $schoolId,
                        'to_school_id' => $schoolId,
                        'from_device_id' => $lockedInventory->device_id,
                        'to_device_id' => $lockedInventory->device_id,
                        'details' => "Unit otomatis aktif operasional setelah BAST kolektif {$bastNumber} dicatat.",
                        'created_at' => now(),
                    ]);
                }

                $createdHandovers->push($handover);
            }

            // 4. Handle School LMS License (Bundle Entitlement for the School Tenant)
            $license = SchoolLicense::where('school_id', $schoolId)->first();
            if (! $license) {
                $license = $this->initLicenseAction->execute($school, [
                    'notes' => 'Inisialisasi otomatis hak akses lisensi institusi dari pencatatan BAST fisik kolektif ('.count($serialNumbers)." unit) Ref BAST: {$bastNumber}.",
                    'recorded_by' => $recordedBy,
                ]);
            }

            if (! $license->terms()->exists()) {
                // First kit / bundle BAST handover: optionally auto-activate 1-year license if requested
                if (filter_var($data['auto_activate_license'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $this->activateLicenseAction->execute($license, [
                        'start_date' => $handoverDate->toDateString(),
                        'notes' => 'Aktivasi otomatis bundling perangkat keras dari pencatatan BAST fisik kolektif ('.count($serialNumbers).' unit: '.implode(', ', $serialNumbers).") Ref BAST: {$bastNumber}.",
                        'recorded_by' => $recordedBy,
                    ]);
                }
            } else {
                // Subsequent batch unit BAST handover: refresh/extend 365 days from handover_date with floor protection
                $handoverExpiry = Carbon::parse($handoverDate)->addYear();
                $currentExpiry = $license->expiration_date ? Carbon::parse($license->expiration_date) : null;

                $newExpiration = ($currentExpiry && $currentExpiry->gt($handoverExpiry))
                    ? $currentExpiry
                    : $handoverExpiry;

                $oldStartDate = $license->start_date?->toDateString();
                $oldExpirationDate = $license->expiration_date?->toDateString();

                if (! $license->start_date || $license->status === SchoolLicense::STATUS_EXPIRED) {
                    $license->start_date = $handoverDate->toDateString();
                }
                $license->expiration_date = $newExpiration->toDateString();
                $license->status = SchoolLicense::STATUS_ACTIVE;
                $license->last_authorized_by = $recordedBy;
                $license->last_authorized_at = now();
                $license->save();

                $nextTermNumber = ($license->terms()->max('term_number') ?? 0) + 1;
                $license->terms()->create([
                    'term_number' => $nextTermNumber,
                    'term_type' => SchoolLicenseTerm::TYPE_BUNDLING_ADDITIONAL_KIT,
                    'start_date' => $handoverDate->toDateString(),
                    'expiration_date' => $handoverExpiry->toDateString(),
                    'status' => SchoolLicenseTerm::STATUS_ACTIVE,
                    'authorized_by' => $recordedBy,
                    'notes' => 'Pembaruan hak akses lisensi 1 tahun dari serah terima fisik kolektif ('.count($serialNumbers).' unit: '.implode(', ', $serialNumbers).") Ref BAST: {$bastNumber}.",
                    'created_at' => now(),
                ]);

                $license->logs()->create([
                    'action' => 'ADDITIONAL_KIT_BUNDLING_EXTENDED',
                    'user_id' => $recordedBy,
                    'old_start_date' => $oldStartDate,
                    'new_start_date' => $license->start_date?->toDateString(),
                    'old_expiration_date' => $oldExpirationDate,
                    'new_expiration_date' => $license->expiration_date->toDateString(),
                    'details' => 'Masa aktif lisensi sekolah diperbarui melalui BAST kolektif ('.count($serialNumbers).' unit: '.implode(', ', $serialNumbers).") Ref BAST: {$bastNumber}.",
                    'reason' => 'Serah terima fisik unit Trainer Kit tambahan kolektif ('.implode(', ', $serialNumbers).')',
                    'created_at' => now(),
                ]);
            }

            // 5. Audit Trail for the Batch
            AuditLog::create([
                'user_id' => $recordedBy,
                'school_id' => $schoolId,
                'actor_name' => auth()->user()?->name ?? 'Platform Superuser',
                'actor_role' => auth()->user()?->role ?? 'superuser',
                'action' => 'inventory.batch_handover_recorded',
                'target_type' => 'school',
                'target_id' => (string) $schoolId,
                'details' => 'Mencatat BAST fisik kolektif untuk '.count($serialNumbers)." unit Trainer Kit ke {$school->name} (Ref BAST: {$bastNumber}). Unit: ".implode(', ', $serialNumbers),
                'ip_address' => request()->ip() ?? '127.0.0.1',
                'user_agent' => request()->userAgent() ?? 'System',
                'diff' => [
                    'bast_number' => $bastNumber,
                    'handover_date' => $handoverDate->toDateString(),
                    'recipient' => $recipientName,
                    'unit_count' => count($serialNumbers),
                    'serial_numbers' => $serialNumbers,
                ],
                'correlation_id' => (string) Str::uuid(),
                'created_at' => now(),
            ]);

            return $createdHandovers;
        });
    }
}
