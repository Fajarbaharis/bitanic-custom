<?php

namespace App\Actions\Hardware;

use App\Models\AuditLog;
use App\Models\TrainerKitInventory;
use App\Models\TrainerKitLifecycleLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VerifyQrRegistrationAction
{
    public const METHOD_QR_SCANNER = 'qr_scanner';

    public const METHOD_MANUAL_WEB = 'manual_web';

    /**
     * Extract a Trainer Kit serial number from a raw serial or scanned /unit/{serial} URL.
     */
    public function extractSerial(string $rawPayload): string
    {
        $trimmed = trim($rawPayload);
        if ($trimmed === '') {
            return '';
        }

        // Handle full URLs such as https://host/unit/Bitanic%20Trainer%20Kit%20V2%20-%20001
        if (preg_match('#^https?://#i', $trimmed) || str_contains($trimmed, '/unit/')) {
            $path = parse_url($trimmed, PHP_URL_PATH);
            if (is_string($path) && preg_match('#/unit/(.+?)/?$#', $path, $matches)) {
                return trim(rawurldecode($matches[1]));
            }
        }

        return trim(rawurldecode($trimmed));
    }

    /**
     * Verify a pending_registration unit and transition it to registered.
     *
     * @param array{
     *     registered_by?: int|null,
     *     hardware_revision?: string|null,
     *     notes?: string|null,
     *     method?: string,
     * } $data
     */
    public function execute(string $qrPayload, array $data = []): TrainerKitInventory
    {
        $serial = $this->extractSerial($qrPayload);
        if ($serial === '') {
            throw ValidationException::withMessages([
                'qr_payload' => 'Kode QR atau nomor seri unit wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($serial, $data) {
            /** @var TrainerKitInventory|null $lockedInventory */
            $lockedInventory = TrainerKitInventory::where('serial_number', $serial)
                ->lockForUpdate()
                ->first();

            if (! $lockedInventory) {
                throw ValidationException::withMessages([
                    'qr_payload' => "Unit dengan nomor seri '{$serial}' tidak ditemukan di registri pabrik.",
                ]);
            }

            if ($lockedInventory->status !== TrainerKitInventory::STATUS_PENDING_REGISTRATION) {
                throw ValidationException::withMessages([
                    'qr_payload' => "Unit '{$lockedInventory->serial_number}' sudah berstatus '{$lockedInventory->status}' dan tidak dapat diregistrasikan ulang.",
                ]);
            }

            return $this->finalizeRegistration($lockedInventory, $data);
        });
    }

    /**
     * Batch-register multiple pending_registration units manually from the admin table.
     *
     * @param  array<int, int>  $inventoryIds
     * @param array{
     *     registered_by?: int|null,
     *     notes?: string|null,
     * } $data
     * @return Collection<int, TrainerKitInventory>
     */
    public function executeBatch(array $inventoryIds, array $data = []): Collection
    {
        $uniqueIds = array_values(array_unique(array_map('intval', $inventoryIds)));
        if (empty($uniqueIds)) {
            throw ValidationException::withMessages([
                'inventory_ids' => 'Pilih setidaknya satu unit Belum Diregistrasi untuk diproses.',
            ]);
        }

        return DB::transaction(function () use ($uniqueIds, $data) {
            /** @var Collection<int, TrainerKitInventory> $lockedInventories */
            $lockedInventories = TrainerKitInventory::whereIn('id', $uniqueIds)
                ->lockForUpdate()
                ->get();

            if ($lockedInventories->count() !== count($uniqueIds)) {
                throw ValidationException::withMessages([
                    'inventory_ids' => 'Satu atau lebih unit yang dipilih tidak ditemukan dalam inventaris.',
                ]);
            }

            foreach ($lockedInventories as $kit) {
                if ($kit->status !== TrainerKitInventory::STATUS_PENDING_REGISTRATION) {
                    throw ValidationException::withMessages([
                        'inventory_ids' => "Unit '{$kit->serial_number}' berstatus '{$kit->status}' dan tidak dapat diregistrasikan ulang.",
                    ]);
                }
            }

            $registered = collect();
            foreach ($lockedInventories as $kit) {
                $registered->push($this->finalizeRegistration($kit, [
                    'registered_by' => $data['registered_by'] ?? auth()->id(),
                    'notes' => $data['notes'] ?? null,
                    'method' => self::METHOD_MANUAL_WEB,
                ]));
            }

            return $registered;
        });
    }

    /**
     * @param array{
     *     registered_by?: int|null,
     *     hardware_revision?: string|null,
     *     notes?: string|null,
     *     method?: string,
     * } $data
     */
    private function finalizeRegistration(TrainerKitInventory $lockedInventory, array $data): TrainerKitInventory
    {
        $method = ($data['method'] ?? self::METHOD_QR_SCANNER) === self::METHOD_MANUAL_WEB
            ? self::METHOD_MANUAL_WEB
            : self::METHOD_QR_SCANNER;
        $userId = $data['registered_by'] ?? auth()->id();

        if (! empty($data['hardware_revision'])) {
            $lockedInventory->hardware_revision = trim((string) $data['hardware_revision']);
        }

        if (! empty($data['notes'])) {
            $note = trim((string) $data['notes']);
            $prefix = $method === self::METHOD_MANUAL_WEB ? '[Registrasi Manual]' : '[QC Scanner]';
            $lockedInventory->notes = empty($lockedInventory->notes)
                ? $note
                : $lockedInventory->notes."\n{$prefix} ".$note;
        }

        $lockedInventory->status = TrainerKitInventory::STATUS_REGISTERED;
        $lockedInventory->registered_at = now();
        $lockedInventory->registered_by = $userId;
        $lockedInventory->save();

        $lifecycleDetails = $method === self::METHOD_MANUAL_WEB
            ? 'Unit diregistrasikan secara manual melalui panel Master Inventaris (tanpa scan kamera) dan siap dijual.'
            : 'Unit lolos scan verifikasi QR fisik melalui Bitanic Scanner (PWA) dan siap dijual.';

        TrainerKitLifecycleLog::create([
            'inventory_id' => $lockedInventory->id,
            'user_id' => $userId,
            'action' => 'REGISTRATION',
            'from_status' => TrainerKitInventory::STATUS_PENDING_REGISTRATION,
            'to_status' => TrainerKitInventory::STATUS_REGISTERED,
            'from_school_id' => null,
            'to_school_id' => null,
            'from_device_id' => null,
            'to_device_id' => null,
            'details' => $lifecycleDetails,
            'created_at' => now(),
        ]);

        $user = auth()->user();
        $auditAction = $method === self::METHOD_MANUAL_WEB
            ? 'inventory.manual_registered'
            : 'inventory.qr_registered';
        $auditDetails = $method === self::METHOD_MANUAL_WEB
            ? "Registrasi manual unit {$lockedInventory->serial_number} via Master Inventaris."
            : "Registrasi QR fisik unit {$lockedInventory->serial_number} berhasil via Bitanic Scanner PWA.";

        AuditLog::create([
            'school_id' => null,
            'user_id' => $userId,
            'actor_name' => $user?->name ?? 'Super Administrator',
            'actor_role' => $user?->role ?? 'superuser',
            'action' => $auditAction,
            'target_type' => 'trainer_kit_inventory',
            'target_id' => (string) $lockedInventory->id,
            'diff' => [
                'serial_number' => $lockedInventory->serial_number,
                'from_status' => TrainerKitInventory::STATUS_PENDING_REGISTRATION,
                'to_status' => TrainerKitInventory::STATUS_REGISTERED,
                'method' => $method,
            ],
            'correlation_id' => (string) Str::uuid(),
            'details' => $auditDetails,
            'ip_address' => request()?->ip(),
        ]);

        return $lockedInventory;
    }
}
