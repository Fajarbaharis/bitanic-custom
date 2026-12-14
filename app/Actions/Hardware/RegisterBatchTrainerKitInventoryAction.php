<?php

namespace App\Actions\Hardware;

use App\Models\AuditLog;
use App\Models\TrainerKitInventory;
use App\Models\TrainerKitLifecycleLog;
use App\Services\Hardware\TrainerKitConfigService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegisterBatchTrainerKitInventoryAction
{
    /**
     * Register multiple new physical trainer kit serials sequentially in the central inventory.
     *
     * @param array{
     *     quantity: int,
     *     model_name?: string,
     *     hardware_revision?: string|null,
     *     batch_number?: string|null,
     *     notes?: string|null,
     *     registered_by?: int|null,
     * } $data
     * @return Collection<int, TrainerKitInventory>
     */
    public function execute(array $data): Collection
    {
        $quantity = (int) ($data['quantity'] ?? 0);
        if ($quantity < 1 || $quantity > 50) {
            throw ValidationException::withMessages([
                'quantity' => 'Jumlah pendaftaran unit batch harus antara 1 hingga 50 unit per transaksi.',
            ]);
        }

        return DB::transaction(function () use ($data, $quantity) {
            $config = app(TrainerKitConfigService::class)->get();
            $prefix = $config['serial_prefix'];
            $digits = $config['serial_digits'];

            $escapedPrefix = str_replace(['%', '_'], ['\\%', '\\_'], $prefix);
            $latestSerial = TrainerKitInventory::where('serial_number', 'LIKE', $escapedPrefix.'%')
                ->lockForUpdate()
                ->orderByDesc('id')
                ->value('serial_number');

            $nextSeq = 1;
            if ($latestSerial) {
                $suffix = substr($latestSerial, strlen($prefix));
                if (preg_match('/^(\d+)/', $suffix, $matches)) {
                    $nextSeq = (int) $matches[1] + 1;
                }
            } else {
                $nextSeq = TrainerKitInventory::count() + 1;
            }

            $modelName = ! empty($data['model_name']) ? trim($data['model_name']) : $config['model_name'];
            $hardwareRevision = ! empty($data['hardware_revision']) ? trim($data['hardware_revision']) : $config['hardware_revision'];
            $batchNumber = $data['batch_number'] ?? null;
            $registeredBy = $data['registered_by'] ?? auth()->id();
            $notes = $data['notes'] ?? null;

            $createdInventories = collect();
            $format = sprintf('%%s%%0%dd', $digits);

            for ($i = 0; $i < $quantity; $i++) {
                $candidateSeq = $nextSeq + $i;
                $serial = sprintf($format, $prefix, $candidateSeq);

                // Collision prevention
                while (TrainerKitInventory::where('serial_number', $serial)->exists()) {
                    $nextSeq++;
                    $candidateSeq = $nextSeq + $i;
                    $serial = sprintf($format, $prefix, $candidateSeq);
                }

                $inventory = TrainerKitInventory::create([
                    'serial_number' => $serial,
                    'model_name' => $modelName,
                    'hardware_revision' => $hardwareRevision,
                    'batch_number' => $batchNumber,
                    'status' => TrainerKitInventory::STATUS_PENDING_REGISTRATION,
                    'school_id' => null,
                    'device_id' => null,
                    'registered_at' => null,
                    'registered_by' => $registeredBy,
                    'notes' => $notes,
                ]);

                TrainerKitLifecycleLog::create([
                    'inventory_id' => $inventory->id,
                    'user_id' => $registeredBy,
                    'action' => 'PRE_REGISTERED',
                    'from_status' => null,
                    'to_status' => TrainerKitInventory::STATUS_PENDING_REGISTRATION,
                    'from_school_id' => null,
                    'to_school_id' => null,
                    'from_device_id' => null,
                    'to_device_id' => null,
                    'details' => 'Nomor seri unit dibuat secara massal (Batch) dan menunggu scan registrasi QR fisik via Bitanic Scanner.',
                    'created_at' => now(),
                ]);

                $createdInventories->push($inventory);
            }

            $user = auth()->user();
            AuditLog::create([
                'school_id' => null,
                'user_id' => $registeredBy,
                'actor_name' => $user?->name ?? 'Super Administrator',
                'actor_role' => $user?->role ?? 'superuser',
                'action' => 'inventory.batch_created',
                'target_type' => 'trainer_kit_inventory',
                'target_id' => (string) $createdInventories->first()?->id,
                'diff' => [
                    'quantity' => $quantity,
                    'first_serial' => $createdInventories->first()?->serial_number,
                    'last_serial' => $createdInventories->last()?->serial_number,
                    'batch_number' => $batchNumber,
                ],
                'correlation_id' => (string) Str::uuid(),
                'details' => "Mendaftarkan {$quantity} unit hardware baru secara massal ({$createdInventories->first()?->serial_number} s/d {$createdInventories->last()?->serial_number})",
                'ip_address' => request()?->ip(),
            ]);

            return $createdInventories;
        });
    }
}
