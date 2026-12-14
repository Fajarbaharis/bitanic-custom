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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecordTrainerKitHandoverAction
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
     * Record physical trainer kit handover (BAST) and configure the 1-year hardware warranty.
     *
     * @param array{
     *     bast_number: string,
     *     handover_date: string|\DateTimeInterface,
     *     recipient_name: string,
     *     recipient_title?: string|null,
     *     recipient_phone?: string|null,
     *     start_warranty_now?: bool,
     *     warranty_start_date?: string|\DateTimeInterface|null,
     *     notes?: string|null,
     *     recorded_by?: int|null,
     * } $data
     */
    public function execute(TrainerKitInventory $inventory, array $data): TrainerKitHandover
    {
        $bastNumber = trim($data['bast_number'] ?? '');
        if (empty($bastNumber)) {
            throw ValidationException::withMessages([
                'bast_number' => 'Nomor Berita Acara Serah Terima (BAST) wajib diisi.',
            ]);
        }

        if (empty($data['handover_date'])) {
            throw ValidationException::withMessages([
                'handover_date' => 'Tanggal serah terima fisik unit wajib diisi.',
            ]);
        }

        $handoverDate = Carbon::parse($data['handover_date'])->startOfDay();
        if ($handoverDate->isFuture()) {
            throw ValidationException::withMessages([
                'handover_date' => 'Tanggal serah terima tidak boleh di masa depan.',
            ]);
        }

        $recipientName = trim($data['recipient_name'] ?? '');
        if (empty($recipientName)) {
            throw ValidationException::withMessages([
                'recipient_name' => 'Nama pihak penerima unit di sekolah wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($inventory, $bastNumber, $handoverDate, $recipientName, $data) {
            /** @var TrainerKitInventory $lockedInventory */
            $lockedInventory = TrainerKitInventory::where('id', $inventory->id)->lockForUpdate()->firstOrFail();

            if ($lockedInventory->status === TrainerKitInventory::STATUS_PENDING_REGISTRATION) {
                throw ValidationException::withMessages([
                    'status' => 'Unit Trainer Kit belum melalui tahap scan registrasi pabrik dan belum dapat dijual / di-BAST.',
                ]);
            }

            // 1. Legitimate school ownership validation
            if (empty($lockedInventory->school_id)) {
                throw ValidationException::withMessages([
                    'school_id' => 'Perangkat belum memiliki penetapan kepemilikan sekolah (stok pabrik belum terjual).',
                ]);
            }

            if (in_array($lockedInventory->status, [TrainerKitInventory::STATUS_REGISTERED, TrainerKitInventory::STATUS_DECOMMISSIONED])) {
                throw ValidationException::withMessages([
                    'status' => 'Serah terima hanya dapat dicatat untuk unit yang telah terjual ke sekolah.',
                ]);
            }

            // 2. Duplicate handover prevention
            if (TrainerKitHandover::where('inventory_id', $lockedInventory->id)->exists()) {
                throw ValidationException::withMessages([
                    'bast_number' => 'Berita Acara Serah Terima (BAST) untuk unit ini sudah pernah tercatat.',
                ]);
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

            // 3. Create Handover record
            $handover = TrainerKitHandover::create([
                'inventory_id' => $lockedInventory->id,
                'school_id' => $lockedInventory->school_id,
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

            // 4. Update Inventory cache dates
            $lockedInventory->handover_date = $handoverDate->toDateString();
            $lockedInventory->warranty_start_date = $warrantyStartDate?->toDateString();
            $lockedInventory->warranty_expiration_date = $warrantyExpirationDate?->toDateString();
            $lockedInventory->save();

            // 5. Append-only lifecycle logs (recorded before optional auto-provisioning so initial handover status is clear)
            TrainerKitLifecycleLog::create([
                'inventory_id' => $lockedInventory->id,
                'user_id' => $recordedBy,
                'action' => 'HANDOVER_RECORDED',
                'from_status' => $lockedInventory->status,
                'to_status' => $lockedInventory->status,
                'from_school_id' => $lockedInventory->school_id,
                'to_school_id' => $lockedInventory->school_id,
                'from_device_id' => $lockedInventory->device_id,
                'to_device_id' => $lockedInventory->device_id,
                'details' => "BAST fisik dicatat: {$bastNumber} (Penerima: {$recipientName}).",
                'created_at' => now(),
            ]);

            if ($warrantyStartDate && $warrantyExpirationDate) {
                TrainerKitLifecycleLog::create([
                    'inventory_id' => $lockedInventory->id,
                    'user_id' => $recordedBy,
                    'action' => 'WARRANTY_COMMENCED',
                    'from_status' => $lockedInventory->status,
                    'to_status' => $lockedInventory->status,
                    'from_school_id' => $lockedInventory->school_id,
                    'to_school_id' => $lockedInventory->school_id,
                    'from_device_id' => $lockedInventory->device_id,
                    'to_device_id' => $lockedInventory->device_id,
                    'details' => "Garansi hardware 1 tahun resmi aktif mulai {$warrantyStartDate->toDateString()} s.d. {$warrantyExpirationDate->toDateString()} (Ref BAST: {$bastNumber}).",
                    'created_at' => now(),
                ]);
            }

            // 5b. Auto-provision operational Trainer Kit unit for the school if kit is not yet mounted
            if ($lockedInventory->device_id === null && $lockedInventory->school_id) {
                $targetSchool = School::find($lockedInventory->school_id);
                if ($targetSchool && $targetSchool->status === 'active') {
                    $this->provisionWorkstationAction->execute($targetSchool, [
                        'name' => $lockedInventory->serial_number,
                        'inventory' => $lockedInventory,
                        'user_id' => $recordedBy,
                        'note' => "Unit Trainer Kit otomatis diaktifkan saat serah terima fisik unit {$lockedInventory->serial_number} (Ref BAST: {$bastNumber}).",
                    ]);
                    $lockedInventory->refresh();
                }
            }

            // 5c. Automatically mark unit as operationally activated upon BAST handover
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
                    'from_school_id' => $lockedInventory->school_id,
                    'to_school_id' => $lockedInventory->school_id,
                    'from_device_id' => $lockedInventory->device_id,
                    'to_device_id' => $lockedInventory->device_id,
                    'details' => "Unit otomatis aktif operasional setelah BAST fisik {$bastNumber} dicatat.",
                    'created_at' => now(),
                ]);
            }

            // 6. Audit Trail
            $user = auth()->user();
            AuditLog::create([
                'user_id' => $recordedBy,
                'actor_name' => $user?->name ?? 'Superuser',
                'actor_role' => $user?->role ?? 'superuser',
                'action' => 'TRAINER_KIT_HANDOVER_RECORDED',
                'target_type' => TrainerKitInventory::class,
                'target_id' => $lockedInventory->id,
                'school_id' => $lockedInventory->school_id,
                'ip_address' => request()->ip() ?? '127.0.0.1',
                'user_agent' => request()->userAgent() ?? 'System',
                'diff' => [
                    'bast_number' => $bastNumber,
                    'handover_date' => $handoverDate->toDateString(),
                    'recipient' => $recipientName,
                    'warranty_start' => $warrantyStartDate?->toDateString(),
                    'warranty_expiration' => $warrantyExpirationDate?->toDateString(),
                ],
                'correlation_id' => (string) Str::uuid(),
                'created_at' => now(),
            ]);

            // 7. Ensure School LMS License is initialized in pending state, or extended upon subsequent BAST handover
            if ($lockedInventory->school_id) {
                $school = School::find($lockedInventory->school_id);
                if ($school) {
                    $license = SchoolLicense::where('school_id', $school->id)->first();
                    if (! $license) {
                        $license = $this->initLicenseAction->execute($school, [
                            'notes' => "Inisialisasi otomatis hak akses lisensi institusi dari pencatatan BAST fisik unit {$lockedInventory->serial_number} (Ref BAST: {$bastNumber}). Menunggu aktivasi resmi di Master Lisensi LMS.",
                            'recorded_by' => $recordedBy,
                        ]);
                    }

                    if (! $license->terms()->exists()) {
                        // First kit BAST handover: optionally auto-activate 1-year license if requested
                        if (filter_var($data['auto_activate_license'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                            $this->activateLicenseAction->execute($license, [
                                'start_date' => $handoverDate->toDateString(),
                                'notes' => "Aktivasi otomatis bundling perangkat keras dari pencatatan BAST unit {$lockedInventory->serial_number} (Ref BAST: {$bastNumber}).",
                                'recorded_by' => $recordedBy,
                            ]);
                        }
                    } else {
                        // Subsequent unit BAST handover: refresh/extend 365 days from handover_date with floor protection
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
                            'notes' => "Pembaruan hak akses lisensi 1 tahun dari serah terima fisik unit tambahan {$lockedInventory->serial_number} (Ref BAST: {$bastNumber}).",
                            'created_at' => now(),
                        ]);

                        $license->logs()->create([
                            'action' => 'ADDITIONAL_KIT_BUNDLING_EXTENDED',
                            'user_id' => $recordedBy,
                            'old_start_date' => $oldStartDate,
                            'new_start_date' => $license->start_date?->toDateString(),
                            'old_expiration_date' => $oldExpirationDate,
                            'new_expiration_date' => $license->expiration_date->toDateString(),
                            'details' => "Masa aktif lisensi sekolah diperbarui melalui BAST unit tambahan {$lockedInventory->serial_number} (Ref BAST: {$bastNumber}).",
                            'reason' => "Serah terima fisik unit Trainer Kit tambahan ({$lockedInventory->serial_number})",
                            'created_at' => now(),
                        ]);
                    }
                }
            }

            return $handover;
        });
    }
}
