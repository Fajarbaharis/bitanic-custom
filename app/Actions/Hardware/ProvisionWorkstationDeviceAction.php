<?php

namespace App\Actions\Hardware;

use App\Models\AuditLog;
use App\Models\Device;
use App\Models\DeviceApiKey;
use App\Models\School;
use App\Models\TrainerKitInventory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProvisionWorkstationDeviceAction
{
    public function __construct(
        protected ?AssignTrainerKitDeviceAction $assignAction = null,
    ) {
        $this->assignAction ??= app(AssignTrainerKitDeviceAction::class);
    }

    /**
     * Provision a new laboratory workstation device for a school, generate its initial API key,
     * and optionally bind a physical Trainer Kit inventory unit to it.
     *
     * @param array{
     *     code?: string|null,
     *     name?: string|null,
     *     bench_location?: string|null,
     *     connection_type?: string|null,
     *     protocol?: string|null,
     *     note?: string|null,
     *     is_active?: bool,
     *     inventory?: TrainerKitInventory|null,
     *     inventory_id?: int|null,
     *     user_id?: int|null,
     * } $data
     * @return array{device: Device, plain_api_key: string}
     */
    public function execute(School $school, array $data = []): array
    {
        return DB::transaction(function () use ($school, $data) {
            /** @var School $lockedSchool */
            $lockedSchool = School::whereKey($school->id)->lockForUpdate()->firstOrFail();

            if ($lockedSchool->status !== 'active') {
                throw ValidationException::withMessages([
                    'school_id' => 'Unit Trainer Kit tidak dapat dibuat karena status sekolah tidak aktif.',
                ]);
            }

            $existingCount = Device::where('school_id', $lockedSchool->id)->count();
            $nextNumber = $existingCount + 1;

            $code = ! empty($data['code']) ? strtoupper(trim((string) $data['code'])) : null;
            if ($code) {
                if (Device::where('code', $code)->exists()) {
                    throw ValidationException::withMessages([
                        'code' => "Kode unit Trainer Kit '{$code}' sudah terdaftar di sistem.",
                    ]);
                }
            } else {
                $seq = $nextNumber;
                do {
                    $candidate = 'TK-S'.$lockedSchool->id.'-'.str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
                    $exists = Device::where('code', $candidate)->exists();
                    $seq++;
                } while ($exists);
                $code = $candidate;
            }

            $inventory = $data['inventory'] ?? null;
            if (! $inventory && ! empty($data['inventory_id'])) {
                $inventory = TrainerKitInventory::where('id', (int) $data['inventory_id'])->lockForUpdate()->first();
            }

            $name = ! empty($data['name'])
                ? trim((string) $data['name'])
                : ($inventory && ! empty($inventory->serial_number)
                    ? trim((string) $inventory->serial_number)
                    : 'Trainer Kit '.str_pad((string) $nextNumber, 2, '0', STR_PAD_LEFT));

            $connectionType = $data['connection_type'] ?? 'wifi';
            if (! in_array($connectionType, ['wifi', 'gsm', 'lora'], true)) {
                $connectionType = 'wifi';
            }

            // Hardware status always starts truthfully as offline until real telemetry arrives.
            $device = Device::create([
                'school_id' => $lockedSchool->id,
                'code' => $code,
                'name' => $name,
                'bench_location' => $data['bench_location'] ?? null,
                'protocol' => $data['protocol'] ?? 'Modbus RS485 RTU',
                'connection_type' => $connectionType,
                'status' => 'offline',
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'note' => $data['note'] ?? null,
            ]);

            $keyData = DeviceApiKey::generateForDevice($device);

            $userId = $data['user_id'] ?? auth()->id();
            $actor = $userId ? User::find($userId) : auth()->user();

            AuditLog::create([
                'school_id' => $lockedSchool->id,
                'user_id' => $userId,
                'actor_name' => $actor?->name ?? 'System',
                'actor_role' => $actor?->role ?? 'system',
                'action' => 'WORKSTATION_PROVISIONED',
                'target_type' => Device::class,
                'target_id' => (string) $device->id,
                'diff' => [
                    'code' => $device->code,
                    'name' => $device->name,
                    'bench_location' => $device->bench_location,
                    'connection_type' => $device->connection_type,
                ],
                'correlation_id' => (string) Str::uuid(),
                'details' => "Unit Trainer Kit '{$device->name}' ({$device->code}) diinisialisasi untuk {$lockedSchool->name}.",
                'ip_address' => request()?->ip() ?? '127.0.0.1',
            ]);

            if (! $inventory && ! empty($data['inventory_id'])) {
                $inventory = TrainerKitInventory::where('id', (int) $data['inventory_id'])->firstOrFail();
            }

            if ($inventory instanceof TrainerKitInventory) {
                $this->assignAction->execute($inventory, [
                    'device_id' => $device->id,
                    'user_id' => $userId,
                ]);
            }

            return [
                'device' => $device->fresh(['activeApiKey', 'trainerKitInventory']),
                'plain_api_key' => $keyData['plain_key'],
            ];
        });
    }
}
