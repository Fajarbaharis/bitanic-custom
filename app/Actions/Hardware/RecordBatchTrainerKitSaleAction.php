<?php

namespace App\Actions\Hardware;

use App\Models\AuditLog;
use App\Models\School;
use App\Models\TrainerKitInventory;
use App\Models\TrainerKitLifecycleLog;
use App\Models\TrainerKitSaleRecord;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecordBatchTrainerKitSaleAction
{
    /**
     * Record a batch sale of multiple trainer kits from factory inventory to a specific school under a single PO.
     *
     * @param  array<int, int>  $inventoryIds
     * @param array{
     *     school_id: int,
     *     sale_reference: string,
     *     sold_at?: string|\DateTimeInterface|null,
     *     sold_by?: int|null,
     *     notes?: string|null,
     * } $data
     * @return Collection<int, TrainerKitInventory>
     */
    public function execute(array $inventoryIds, array $data): Collection
    {
        if (empty($inventoryIds)) {
            throw ValidationException::withMessages([
                'inventory_ids' => 'Pilih setidaknya satu unit Trainer Kit stok pabrik untuk dicatat penjualannya.',
            ]);
        }

        $schoolId = (int) ($data['school_id'] ?? 0);
        $school = School::find($schoolId);
        if (! $school) {
            throw ValidationException::withMessages([
                'school_id' => 'Sekolah penerima alokasi unit tidak ditemukan.',
            ]);
        }

        if ($school->status !== 'active') {
            throw ValidationException::withMessages([
                'school_id' => 'Sekolah penerima berstatus tidak aktif. Unit hanya dapat dialokasikan ke sekolah yang aktif.',
            ]);
        }

        $saleRef = trim($data['sale_reference'] ?? '');
        if (empty($saleRef)) {
            throw ValidationException::withMessages([
                'sale_reference' => 'Nomor Surat Pesanan / Purchase Order (PO) wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($inventoryIds, $school, $saleRef, $data) {
            /** @var Collection<int, TrainerKitInventory> $lockedInventories */
            $lockedInventories = TrainerKitInventory::whereIn('id', $inventoryIds)
                ->lockForUpdate()
                ->get();

            if ($lockedInventories->count() !== count(array_unique($inventoryIds))) {
                throw ValidationException::withMessages([
                    'inventory_ids' => 'Satu atau lebih unit Trainer Kit yang dipilih tidak ditemukan dalam inventaris pabrik.',
                ]);
            }

            foreach ($lockedInventories as $kit) {
                if ($kit->status === TrainerKitInventory::STATUS_PENDING_REGISTRATION) {
                    throw ValidationException::withMessages([
                        'inventory_ids' => "Unit '{$kit->serial_number}' belum melalui tahap scan registrasi pabrik dan belum dapat dijual / di-BAST.",
                    ]);
                }

                if ($kit->status !== TrainerKitInventory::STATUS_REGISTERED) {
                    throw ValidationException::withMessages([
                        'inventory_ids' => "Unit '{$kit->serial_number}' berstatus '{$kit->status}' (bukan stok pabrik). Penjualan kolektif hanya berlaku untuk unit stok gudang.",
                    ]);
                }
            }

            $soldAt = ! empty($data['sold_at']) ? Carbon::parse($data['sold_at']) : now();
            $soldBy = $data['sold_by'] ?? auth()->id();
            $notes = $data['notes'] ?? null;

            foreach ($lockedInventories as $kit) {
                TrainerKitSaleRecord::create([
                    'inventory_id' => $kit->id,
                    'school_id' => $school->id,
                    'sale_reference' => $saleRef,
                    'sold_at' => $soldAt,
                    'sold_by' => $soldBy,
                    'notes' => $notes,
                ]);

                $fromStatus = $kit->status;
                $kit->school_id = $school->id;
                $kit->status = TrainerKitInventory::STATUS_SOLD;
                $kit->save();

                TrainerKitLifecycleLog::create([
                    'inventory_id' => $kit->id,
                    'user_id' => $soldBy,
                    'action' => 'SALE_RECORDED',
                    'from_status' => $fromStatus,
                    'to_status' => TrainerKitInventory::STATUS_SOLD,
                    'from_school_id' => null,
                    'to_school_id' => $school->id,
                    'from_device_id' => null,
                    'to_device_id' => null,
                    'details' => "Penjualan kolektif ke sekolah {$school->name} (Ref PO: {$saleRef})",
                    'created_at' => now(),
                ]);
            }

            $user = auth()->user();
            AuditLog::create([
                'school_id' => $school->id,
                'user_id' => $soldBy,
                'actor_name' => $user?->name ?? 'Super Administrator',
                'actor_role' => $user?->role ?? 'superuser',
                'action' => 'inventory.batch_sold',
                'target_type' => 'trainer_kit_inventory',
                'target_id' => (string) $lockedInventories->first()?->id,
                'diff' => [
                    'school_id' => $school->id,
                    'sale_reference' => $saleRef,
                    'count' => $lockedInventories->count(),
                    'serials' => $lockedInventories->pluck('serial_number')->all(),
                ],
                'correlation_id' => (string) Str::uuid(),
                'details' => "Mencatat penjualan kolektif {$lockedInventories->count()} unit ({$lockedInventories->pluck('serial_number')->implode(', ')}) ke sekolah {$school->name} (Ref: {$saleRef})",
                'ip_address' => request()?->ip(),
            ]);

            return $lockedInventories;
        });
    }
}
