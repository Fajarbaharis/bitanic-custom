<?php

namespace App\Http\Controllers\IoT;

use App\Actions\Hardware\AssignTrainerKitDeviceAction;
use App\Actions\Hardware\CreateSensorCalibrationProfileAction;
use App\Actions\Hardware\ProvisionWorkstationDeviceAction;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\DeviceApiKey;
use App\Models\School;
use App\Models\TrainerKitInventory;
use App\Services\Hardware\DeviceAvailabilityResolver;
use App\Services\Tenancy\SchoolContextResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TrainerKitManagerController extends Controller
{
    /**
     * Display the Trainer Kit fleet and hardware status.
     */
    public function index(Request $request, DeviceAvailabilityResolver $resolver, SchoolContextResolver $contextResolver): View
    {
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);

        $targetSchoolId = $context->targetSchoolId;
        $selectedSchoolId = $context->selectedSchoolId;
        $schools = $context->schools;
        $isSuperuser = $context->isSuperuser;

        $canViewSensitiveMetadata = $user && ($user->isGuru() || $user->isSuperuser() || $user->isAdmin());
        $canReboot = $user && ($user->isGuru() || $user->isSuperuser() || $user->isAdmin());
        $canRotateApiKey = (bool) $user?->isSuperuser();
        $canManageKits = $user && ($user->isAdmin() || $user->isSuperuser());

        $search = trim((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('status_filter', 'all');
        if (! in_array($statusFilter, ['all', 'online', 'offline', 'inactive', 'unbound'], true)) {
            $statusFilter = 'all';
        }

        $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $onlineDeviceIds = null;
        if (in_array($statusFilter, ['online', 'offline'], true)) {
            $onlineDeviceIds = Device::query()
                ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
                ->with('school')
                ->get(['id', 'school_id', 'is_active', 'last_seen_at', 'connection_config'])
                ->filter(fn (Device $d) => $resolver->isOnline($d))
                ->pluck('id')
                ->all();
        }

        $kits = Device::with(['latestReading', 'activeApiKey', 'school', 'trainerKitInventory.handover', 'activeMedia.cropType:id,name', 'activeMedia.recipe:id,name'])
            ->when($targetSchoolId, fn ($query) => $query->where('school_id', $targetSchoolId))
            ->when($search !== '', function ($query) use ($search, $likeOp, $canViewSensitiveMetadata) {
                $pattern = '%'.$search.'%';
                $query->where(function ($sub) use ($pattern, $likeOp, $canViewSensitiveMetadata) {
                    $sub->where('code', $likeOp, $pattern)
                        ->orWhere('name', $likeOp, $pattern)
                        ->orWhere('bench_location', $likeOp, $pattern);
                    if ($canViewSensitiveMetadata) {
                        $sub->orWhereHas('trainerKitInventory', function ($invQuery) use ($pattern, $likeOp) {
                            $invQuery->where('serial_number', $likeOp, $pattern)
                                ->orWhere('model_name', $likeOp, $pattern);
                        });
                    }
                });
            })
            ->when($statusFilter === 'online', fn ($query) => $query->whereIn('id', $onlineDeviceIds ?: [0]))
            ->when($statusFilter === 'offline' && ! empty($onlineDeviceIds), fn ($query) => $query->whereNotIn('id', $onlineDeviceIds))
            ->when($statusFilter === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($statusFilter === 'unbound', fn ($query) => $query->whereDoesntHave('trainerKitInventory', function ($invQuery) {
                $invQuery->whereNotIn('status', [TrainerKitInventory::STATUS_DECOMMISSIONED]);
            }))
            ->orderBy('code')
            ->paginate($this->resolvePerPage($request, 10))
            ->withQueryString();

        // Compute deterministic availability per device based on heartbeat
        $kits->getCollection()->transform(fn ($kit) => $resolver->applyToDevice($kit));

        // Server-side metadata stripping for guests and students (QA-01)
        if (! $canViewSensitiveMetadata) {
            $kits->getCollection()->each(function ($kit) {
                $kit->ip_address = null;
                $kit->mac_address = null;
                $kit->firmware_version = null;
                $kit->connection_config = null;
                $kit->unsetRelation('activeApiKey');
                $kit->unsetRelation('apiKeys');
                $kit->setRelation('trainerKitInventory', null);
                $kit->makeHidden(['ip_address', 'mac_address', 'firmware_version', 'connection_config', 'activeApiKey', 'apiKeys', 'trainerKitInventory']);
            });
        }

        $totalCount = $resolver->countTotal($targetSchoolId);
        $onlineCount = $resolver->countOnline($targetSchoolId);
        $inactiveCount = Device::query()
            ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->where('is_active', false)
            ->count();
        $unboundCount = $canViewSensitiveMetadata
            ? Device::query()
                ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
                ->whereDoesntHave('trainerKitInventory', function ($invQuery) {
                    $invQuery->whereNotIn('status', [TrainerKitInventory::STATUS_DECOMMISSIONED]);
                })
                ->count()
            : 0;

        $availableInventories = collect();
        if ($targetSchoolId && $canViewSensitiveMetadata) {
            $availableInventories = TrainerKitInventory::with(['device:id,code,name', 'handover'])
                ->where('school_id', $targetSchoolId)
                ->whereNotIn('status', [TrainerKitInventory::STATUS_DECOMMISSIONED])
                ->orderBy('serial_number')
                ->get([
                    'id',
                    'serial_number',
                    'model_name',
                    'status',
                    'device_id',
                    'handover_date',
                    'warranty_start_date',
                    'warranty_expiration_date',
                ]);
        }

        $inventoryStats = [
            'total' => $availableInventories->count(),
            'mounted' => $availableInventories->whereNotNull('device_id')->count(),
            'unmounted' => $availableInventories->whereNull('device_id')->count(),
        ];

        return view('pages.kits.trainer-kits', [
            'kits' => $kits,
            'schools' => $schools,
            'selectedSchoolId' => $selectedSchoolId,
            'targetSchoolId' => $targetSchoolId,
            'search' => $search,
            'statusFilter' => $statusFilter,
            'isSuperuser' => $isSuperuser,
            'canViewSensitiveMetadata' => $canViewSensitiveMetadata,
            'canManageKits' => $canManageKits,
            'canReboot' => $canReboot,
            'canRotateApiKey' => $canRotateApiKey,
            'availableInventories' => $availableInventories,
            'inventoryStats' => $inventoryStats,
            'stats' => [
                'total' => $totalCount,
                'online' => $onlineCount,
                'offline' => max(0, $totalCount - $onlineCount),
                'inactive' => $inactiveCount,
                'unbound' => $unboundCount,
                'attention' => max(0, $totalCount - $onlineCount),
            ],
        ]);
    }

    /**
     * Provision a new laboratory workstation device for a school.
     */
    public function storeWorkstation(
        Request $request,
        ProvisionWorkstationDeviceAction $provisionAction
    ): RedirectResponse {
        $this->authorize('create', Device::class);
        $user = $request->user();

        if ($user->isSuperuser()) {
            $validatedSchool = $request->validate([
                'school_id' => ['required', 'integer', Rule::exists('schools', 'id')->where('status', 'active')],
            ], [
                'school_id.required' => 'Pilih sekolah pemilik Unit Trainer Kit terlebih dahulu.',
                'school_id.exists' => 'Sekolah target tidak ditemukan atau tidak aktif.',
            ]);
            $school = School::findOrFail((int) $validatedSchool['school_id']);
        } else {
            // Fail-closed tenancy: School Admin can only create devices in their own active school
            $school = $user->effectiveSchool();
            if (! $school || $school->status !== 'active') {
                abort(403, 'Akses ditolak: sekolah Anda tidak aktif atau belum terdaftar.');
            }
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:50', 'alpha_dash', 'unique:devices,code'],
            'bench_location' => ['nullable', 'string', 'max:150'],
            'connection_type' => ['required', Rule::in(['wifi', 'gsm', 'lora'])],
            'inventory_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'name.required' => 'Nama Unit Trainer Kit wajib diisi.',
            'code.unique' => 'Kode unit sudah digunakan perangkat lain.',
            'code.alpha_dash' => 'Kode unit hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).',
        ]);

        $inventory = null;
        if (! empty($validated['inventory_id'])) {
            $inventory = TrainerKitInventory::where('id', (int) $validated['inventory_id'])->firstOrFail();
            if ((int) $inventory->school_id !== (int) $school->id) {
                abort(403, 'Unit Trainer Kit bukan milik sekolah target.');
            }
        }

        $result = $provisionAction->execute($school, [
            'name' => $validated['name'],
            'code' => $validated['code'] ?? null,
            'bench_location' => $validated['bench_location'] ?? null,
            'connection_type' => $validated['connection_type'],
            'note' => $validated['note'] ?? null,
            'inventory' => $inventory,
            'user_id' => $user->id,
        ]);

        $device = $result['device'];
        $redirectParams = $user->isSuperuser() ? ['school_id' => $school->id] : [];

        $redirect = redirect()->route('kits.index', $redirectParams)
            ->with('success', "Unit Trainer Kit {$device->name} ({$device->code}) berhasil ditambahkan.");

        if ($user->isSuperuser()) {
            $redirect->with('new_api_key', $result['plain_api_key']);
        }

        return $redirect;
    }

    /**
     * Update metadata or operational active status for an existing workstation.
     */
    public function updateWorkstation(Request $request, Device $device): RedirectResponse
    {
        $this->authorize('update', $device);
        $user = $request->user();

        $school = $device->school ?? School::find($device->school_id);
        if (! $school || $school->status !== 'active') {
            abort(403, 'Aksi ditolak: sekolah perangkat tidak aktif atau belum terdaftar.');
        }

        abort_unless($user->isSuperuser() || ($user->effectiveSchool() && $user->effectiveSchool()->status === 'active'), 403, 'Akses ditolak: sekolah Anda tidak aktif atau belum terdaftar.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'bench_location' => ['nullable', 'string', 'max:150'],
            'connection_type' => ['required', Rule::in(['wifi', 'gsm', 'lora'])],
            'is_active' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'name.required' => 'Nama Unit Trainer Kit wajib diisi.',
        ]);

        $oldValues = [
            'name' => $device->name,
            'bench_location' => $device->bench_location,
            'connection_type' => $device->connection_type,
            'is_active' => (bool) $device->is_active,
        ];

        $device->update([
            'name' => trim($validated['name']),
            'bench_location' => isset($validated['bench_location']) ? trim($validated['bench_location']) ?: null : null,
            'connection_type' => $validated['connection_type'],
            'is_active' => $request->boolean('is_active', true),
            'note' => $validated['note'] ?? null,
        ]);

        AuditLog::create([
            'school_id' => $device->school_id,
            'user_id' => $user->id,
            'actor_name' => $user->name ?? 'System',
            'actor_role' => $user->role ?? 'unknown',
            'action' => 'WORKSTATION_UPDATED',
            'target_type' => Device::class,
            'target_id' => (string) $device->id,
            'diff' => [
                'before' => $oldValues,
                'after' => [
                    'name' => $device->name,
                    'bench_location' => $device->bench_location,
                    'connection_type' => $device->connection_type,
                    'is_active' => (bool) $device->is_active,
                ],
            ],
            'correlation_id' => (string) Str::uuid(),
            'details' => "Detail Unit Trainer Kit {$device->code} diperbarui.",
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        return redirect()->route('kits.index')
            ->with('success', "Detail Unit Trainer Kit {$device->name} ({$device->code}) berhasil diperbarui.");
    }

    /**
     * Handle simulated soft-reboot of a Trainer Kit.
     */
    public function reboot(Request $request, Device $device): RedirectResponse
    {
        $this->authorize('reboot', $device);
        $user = $request->user();

        // Fail-closed tenant validation: device's school must exist and be active (QA-05)
        $school = $device->school ?? School::find($device->school_id);
        if (! $school || $school->status !== 'active') {
            abort(403, 'Aksi ditolak: sekolah perangkat tidak aktif atau belum terdaftar.');
        }

        abort_unless($user->isSuperuser() || ($user->effectiveSchool() && $user->effectiveSchool()->status === 'active'), 403, 'Akses ditolak: sekolah Anda tidak aktif atau belum terdaftar.');

        // No command transport or physical ACK is currently implemented.
        // Record the simulated operation, but never claim the device rebooted or changed its heartbeat/status.
        AuditLog::create([
            'school_id' => $device->school_id,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Unknown',
            'actor_role' => $user?->role ?? 'unknown',
            'action' => 'Simulasi Soft-Reboot (Transport Hardware Belum Tersedia)',
            'target_type' => Device::class,
            'target_id' => (string) $device->id,
            'diff' => [
                'operation' => 'simulated_soft_reboot',
                'hardware_transport' => 'unavailable',
                'device_status_mutated' => false,
                'is_cross_school' => $user && $user->effectiveSchoolId() && (int) $user->effectiveSchoolId() !== (int) $device->school_id,
            ],
            'details' => 'Simulasi permintaan reboot untuk '.$device->code.' dicatat: perintah fisik tidak dikirim karena transport hardware/ACK belum tersedia.',
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        return redirect()->route('kits.index')
            ->with('warning', 'Permintaan simulasi reboot dicatat. Perintah fisik tidak dikirim karena Trainer Kit belum memiliki transport hardware dan ACK terverifikasi.');
    }

    /**
     * Bind or unbind a physical Trainer Kit inventory to a workstation device.
     */
    public function bindInventory(
        Request $request,
        Device $device,
        AssignTrainerKitDeviceAction $assignAction
    ): RedirectResponse {
        $user = $request->user();
        if (! $user || (! $user->isAdmin() && ! $user->isSuperuser())) {
            abort(403, 'Aksi ditolak: Hanya Admin Sekolah atau Superuser yang dapat mengaitkan boks hardware ke Unit Trainer Kit.');
        }

        // Fail-closed tenant validation: Admin Sekolah can only manage devices in their own school
        if (! $user->isSuperuser() && (int) $user->effectiveSchoolId() !== (int) $device->school_id) {
            abort(403, 'Aksi ditolak: Perangkat bukan milik sekolah Anda.');
        }

        $validated = $request->validate([
            'inventory_id' => ['nullable', 'integer'],
        ]);

        $inventoryId = $validated['inventory_id'] ?? null;

        // If inventory_id is empty, unbind existing kit if any
        if (empty($inventoryId)) {
            $currentKit = TrainerKitInventory::where('device_id', $device->id)->first();
            if ($currentKit) {
                $assignAction->execute($currentKit, [
                    'device_id' => null,
                    'user_id' => $user->id,
                ]);
            }

            return redirect()->route('kits.index')
                ->with('success', "Unit Trainer Kit {$device->name} ({$device->code}) berhasil dilepas dari boks hardware.");
        }

        // Find the selected inventory kit
        $inventory = TrainerKitInventory::where('id', $inventoryId)->firstOrFail();

        // Strict tenancy check: inventory must belong to the exact same school
        if ((int) $inventory->school_id !== (int) $device->school_id) {
            abort(403, 'Boks hardware bukan milik sekolah yang sama dengan Unit Trainer Kit.');
        }

        $assignAction->execute($inventory, [
            'device_id' => $device->id,
            'user_id' => $user->id,
        ]);

        return redirect()->route('kits.index')
            ->with('success', "Boks hardware {$inventory->serial_number} berhasil dipasangkan ke Unit Trainer Kit {$device->name} ({$device->code}).");
    }

    /**
     * Update calibration offsets for sensors atomically.
     */
    public function updateCalibration(
        Request $request,
        Device $device,
        CreateSensorCalibrationProfileAction $createCalibrationProfile
    ): RedirectResponse {
        $this->authorize('calibrate', $device);
        $user = $request->user();

        // Fail-closed tenant validation: device's school must exist and be active (QA-05)
        $school = $device->school ?? School::find($device->school_id);
        if (! $school || $school->status !== 'active') {
            abort(403, 'Aksi ditolak: sekolah perangkat tidak aktif atau belum terdaftar.');
        }

        abort_unless($user->isSuperuser() || ($user->effectiveSchool() && $user->effectiveSchool()->status === 'active'), 403, 'Akses ditolak: sekolah Anda tidak aktif atau belum terdaftar.');

        $validated = $request->validate([
            'phOffset' => 'required|numeric|between:-5,5',
            'moistureOffset' => 'required|numeric|between:-20,20',
            'ecOffset' => 'required|numeric|between:-500,500',
            'reason' => 'nullable|string|max:255',
        ]);

        $reason = ! empty($validated['reason'])
            ? $validated['reason']
            : 'Penyetelan offset kalibrasi sensor Unit Trainer Kit oleh guru pengampu.';

        // Enforce all-or-nothing multi-parameter calibration in a single atomic transaction (QA-03)
        try {
            DB::transaction(function () use ($device, $validated, $reason, $user, $createCalibrationProfile) {
                // Pessimistic lock on device row to serialize concurrent calibration updates
                Device::query()->whereKey($device->getKey())->lockForUpdate()->firstOrFail();

                $createCalibrationProfile->execute(
                    device: $device,
                    sensorModel: 'RS485-SOIL-7IN1',
                    parameter: 'ph',
                    method: 'offset',
                    parameters: ['offset' => (float) $validated['phOffset']],
                    reason: $reason,
                    profileName: 'Profil Kalibrasi pH '.$device->code,
                    user: $user
                );

                $createCalibrationProfile->execute(
                    device: $device,
                    sensorModel: 'RS485-SOIL-7IN1',
                    parameter: 'humidity',
                    method: 'offset',
                    parameters: ['offset' => (float) $validated['moistureOffset']],
                    reason: $reason,
                    profileName: 'Profil Kalibrasi Kelembapan '.$device->code,
                    user: $user
                );

                $createCalibrationProfile->execute(
                    device: $device,
                    sensorModel: 'RS485-SOIL-7IN1',
                    parameter: 'ec',
                    method: 'offset',
                    parameters: ['offset' => (float) $validated['ecOffset']],
                    reason: $reason,
                    profileName: 'Profil Kalibrasi EC '.$device->code,
                    user: $user
                );
            });
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('kits.index')
                ->with('error', 'Gagal memperbarui kalibrasi multi-parameter. Tidak ada perubahan yang disimpan; silakan periksa nilai dan coba lagi.');
        }

        return redirect()->route('kits.index')
            ->with('success', 'Offset kalibrasi sensor untuk '.$device->code.' berhasil diperbarui secara atomik (Profil software aktif; downlink hardware: BLOCKED).');
    }

    /**
     * Safely rotate the API key for a device.
     */
    public function rotateApiKey(Request $request, Device $device): RedirectResponse
    {
        $this->authorize('rotateApiKey', $device);

        // Fail-closed tenant validation: device's school must exist and be active (QA-05)
        $school = $device->school ?? School::find($device->school_id);
        if (! $school || $school->status !== 'active') {
            abort(403, 'Aksi ditolak: sekolah perangkat tidak aktif atau belum terdaftar.');
        }

        $rotation = DeviceApiKey::rotateForDevice($device, $request->user());

        return redirect()->route('kits.index')
            ->with('success', "Kunci API untuk {$device->code} berhasil dirotasi. Salin kunci baru yang hanya ditampilkan satu kali.")
            ->with('new_api_key', $rotation['plain_key']);
    }

    /**
     * Generate or rotate the read-only kiosk display token for a device.
     */
    public function rotateKioskToken(Request $request, Device $device): RedirectResponse
    {
        $user = $request->user();
        if (! $user || (! $user->isSuperuser() && (int) $user->effectiveSchoolId() !== (int) $device->school_id)) {
            abort(403, 'Anda tidak berwenang mengelola layar kiosk untuk perangkat ini.');
        }

        $token = $device->rotateKioskToken();
        $kioskUrl = route('display.kiosk', ['device' => $device->code, 'token' => $token]);

        AuditLog::create([
            'school_id' => $device->school_id,
            'user_id' => $user->id,
            'actor_name' => $user->name,
            'actor_role' => $user->role,
            'action' => 'DEVICE_KIOSK_TOKEN_ROTATED',
            'details' => "Membuat/mereset link layar kiosk untuk perangkat {$device->code}.",
            'ip_address' => $request->ip() ?? '127.0.0.1',
        ]);

        return redirect()->route('kits.index')
            ->with('success', "Link layar kiosk untuk {$device->code} siap digunakan di Mini PC.")
            ->with('new_kiosk_url', $kioskUrl);
    }
}
