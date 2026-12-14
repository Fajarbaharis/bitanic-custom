<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Hardware\ActivateTrainerKitAction;
use App\Actions\Hardware\AssignTrainerKitDeviceAction;
use App\Actions\Hardware\CorrectTrainerKitWarrantyAction;
use App\Actions\Hardware\RecordBatchTrainerKitHandoverAction;
use App\Actions\Hardware\RecordBatchTrainerKitSaleAction;
use App\Actions\Hardware\RecordTrainerKitHandoverAction;
use App\Actions\Hardware\RecordTrainerKitSaleAction;
use App\Actions\Hardware\RegisterBatchTrainerKitInventoryAction;
use App\Actions\Hardware\RegisterTrainerKitInventoryAction;
use App\Actions\Hardware\UpdateTrainerKitConfigAction;
use App\Actions\Hardware\UpdateTrainerKitMetadataAction;
use App\Actions\Hardware\VerifyQrRegistrationAction;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\School;
use App\Models\TrainerKitInventory;
use App\Services\Hardware\TrainerKitBastNumberGenerator;
use App\Services\Hardware\TrainerKitConfigService;
use App\Services\Hardware\TrainerKitSaleReferenceGenerator;
use App\Services\License\SchoolLicenseResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MasterTrainerKitController extends Controller
{
    /**
     * Display a listing of physical trainer kit inventories.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', TrainerKitInventory::class);

        $search = trim((string) $request->query('search', ''));
        $tab = $request->query('tab', 'pending_registration');
        if (! in_array($tab, ['pending_registration', 'factory_stock', 'stock', 'school_owned', 'maintenance', 'decommissioned'], true)) {
            $tab = 'pending_registration';
        }
        $status = $request->query('status');
        $batch = $request->query('batch');
        $schoolId = $request->query('school_id');
        $warrantyStatus = $request->query('warranty_status');

        $query = TrainerKitInventory::with(['school', 'device', 'registeredBy', 'latestSaleRecord.school', 'handover']);

        // Smart Search Filter
        if (! empty($search)) {
            $tokens = array_filter(preg_split('/\s+/', trim($search)));

            foreach ($tokens as $token) {
                $lowerToken = mb_strtolower($token, 'UTF-8');
                $like = "%{$lowerToken}%";

                $query->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(serial_number) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(model_name, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(batch_number, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(notes, \'\')) LIKE ?', [$like])
                        ->orWhereHas('school', function ($sq) use ($like) {
                            $sq->whereRaw('LOWER(name) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(COALESCE(npsn, \'\')) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(COALESCE(city, \'\')) LIKE ?', [$like]);
                        })
                        ->orWhereHas('device', function ($dq) use ($like) {
                            $dq->whereRaw('LOWER(code) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(name) LIKE ?', [$like]);
                        })
                        ->orWhereHas('saleRecords', function ($sq) use ($like) {
                            $sq->whereRaw('LOWER(sale_reference) LIKE ?', [$like]);
                        })
                        ->orWhereHas('handovers', function ($hq) use ($like) {
                            $hq->whereRaw('LOWER(bast_number) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(recipient_name) LIKE ?', [$like]);
                        });
                });
            }
        }

        // Operational Tab Filter
        if ($tab === 'pending_registration') {
            $query->where('status', TrainerKitInventory::STATUS_PENDING_REGISTRATION);
        } elseif (in_array($tab, ['factory_stock', 'stock'], true)) {
            $query->where('status', TrainerKitInventory::STATUS_REGISTERED);
        } elseif ($tab === 'school_owned') {
            $query->whereNotNull('school_id');
        } elseif ($tab === 'maintenance') {
            $query->where('status', TrainerKitInventory::STATUS_MAINTENANCE);
        } elseif ($tab === 'decommissioned') {
            $query->where('status', TrainerKitInventory::STATUS_DECOMMISSIONED);
        }

        // Lifecycle Status Filter
        if (! empty($status)) {
            $query->where('status', $status);
        }

        if (! empty($batch)) {
            $query->where('batch_number', $batch);
        }

        if (! empty($schoolId)) {
            $query->where('school_id', $schoolId);
        }

        if (! empty($warrantyStatus)) {
            $today = now()->toDateString();
            if ($warrantyStatus === 'active') {
                $query->whereNotNull('warranty_expiration_date')
                    ->where('warranty_expiration_date', '>=', $today);
            } elseif ($warrantyStatus === 'expired') {
                $query->whereNotNull('warranty_expiration_date')
                    ->where('warranty_expiration_date', '<', $today);
            } elseif ($warrantyStatus === 'not_recorded') {
                $query->whereNull('warranty_expiration_date');
            }
        }

        $inventories = $query->orderByDesc('id')->paginate($this->resolvePerPage($request, 10))->withQueryString();

        // Accurate Business KPIs (Semantically Non-Disjoint Metrics)
        $totalCount = TrainerKitInventory::count();
        $pendingRegistrationCount = TrainerKitInventory::where('status', TrainerKitInventory::STATUS_PENDING_REGISTRATION)->count();
        $registeredStockCount = TrainerKitInventory::where('status', TrainerKitInventory::STATUS_REGISTERED)->count();
        $schoolOwnedCount = TrainerKitInventory::whereNotNull('school_id')->count();
        $workstationLinkedCount = TrainerKitInventory::whereNotNull('device_id')->count();
        $activatedCount = TrainerKitInventory::where('status', TrainerKitInventory::STATUS_ACTIVATED)->count();

        // Legacy/additive lifecycle breakdown counters for test compatibility
        $soldCount = TrainerKitInventory::where('status', TrainerKitInventory::STATUS_SOLD)->count();
        $assignedCount = TrainerKitInventory::where('status', TrainerKitInventory::STATUS_ASSIGNED)->count();

        $lifecycleDistribution = [
            'pending_registration' => $pendingRegistrationCount,
            'registered' => $registeredStockCount,
            'sold' => $soldCount,
            'assigned' => $assignedCount,
            'activated' => $activatedCount,
            'maintenance' => TrainerKitInventory::where('status', TrainerKitInventory::STATUS_MAINTENANCE)->count(),
            'decommissioned' => TrainerKitInventory::where('status', TrainerKitInventory::STATUS_DECOMMISSIONED)->count(),
        ];

        $schools = School::orderBy('name')->get(['id', 'name', 'npsn', 'slug']);
        $batches = TrainerKitInventory::whereNotNull('batch_number')
            ->distinct()
            ->orderBy('batch_number')
            ->pluck('batch_number');

        $configService = app(TrainerKitConfigService::class);
        $trainerKitConfig = $configService->get();
        $suggestedSerialNumber = $configService->suggestNextSerialNumber();

        $currentYear = now()->year;
        $currentQuarter = (int) ceil(now()->month / 3);
        $suggestedBatchNumber = sprintf('BATCH-%d-Q%d', $currentYear, $currentQuarter);
        $suggestedBastNumber = app(TrainerKitBastNumberGenerator::class)->generate();
        $suggestedSaleReference = app(TrainerKitSaleReferenceGenerator::class)->generate();

        $existingSerials = TrainerKitInventory::pluck('serial_number');

        return view('pages.master.trainer-kits.index', compact(
            'inventories',
            'search',
            'tab',
            'status',
            'batch',
            'schoolId',
            'warrantyStatus',
            'totalCount',
            'pendingRegistrationCount',
            'registeredStockCount',
            'schoolOwnedCount',
            'workstationLinkedCount',
            'activatedCount',
            'soldCount',
            'assignedCount',
            'lifecycleDistribution',
            'schools',
            'batches',
            'trainerKitConfig',
            'suggestedSerialNumber',
            'suggestedBatchNumber',
            'suggestedBastNumber',
            'suggestedSaleReference',
            'existingSerials'
        ));
    }

    /**
     * Store a newly registered physical trainer kit serial in central inventory.
     */
    public function store(Request $request, RegisterTrainerKitInventoryAction $action): RedirectResponse
    {
        Gate::authorize('create', TrainerKitInventory::class);

        if (empty($request->input('serial_number'))) {
            $configService = app(TrainerKitConfigService::class);
            $request->merge([
                'serial_number' => $configService->suggestNextSerialNumber(),
            ]);
        }

        $validated = $request->validate([
            'serial_number' => ['required', 'string', 'max:100', 'unique:trainer_kit_inventories,serial_number'],
            'model_name' => ['nullable', 'string', 'max:100'],
            'hardware_revision' => ['nullable', 'string', 'max:50'],
            'batch_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $validated['registered_by'] = Auth::id();
        $inventory = $action->execute($validated);

        $user = Auth::user();
        AuditLog::create([
            'school_id' => null,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Super Administrator',
            'actor_role' => $user?->role ?? 'superuser',
            'action' => 'inventory.created',
            'target_type' => 'trainer_kit_inventory',
            'target_id' => (string) $inventory->id,
            'diff' => [
                'serial_number' => $inventory->serial_number,
                'batch_number' => $inventory->batch_number,
                'model_name' => $inventory->model_name,
            ],
            'correlation_id' => (string) Str::uuid(),
            'details' => "Mendaftarkan unit hardware baru: {$inventory->serial_number} ({$inventory->model_name})",
            'ip_address' => $request->ip(),
        ]);

        return redirect()->route('master.trainer-kits.index', ['tab' => 'pending_registration'])
            ->with('status', "Nomor seri unit '{$inventory->serial_number}' berhasil dibuat. Cetak QR Code dan lakukan scan registrasi melalui Bitanic Scanner.");
    }

    /**
     * Store multiple newly registered physical trainer kit serials sequentially in central inventory.
     */
    public function storeBatch(Request $request, RegisterBatchTrainerKitInventoryAction $action): RedirectResponse
    {
        Gate::authorize('create', TrainerKitInventory::class);

        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'model_name' => ['nullable', 'string', 'max:100'],
            'hardware_revision' => ['nullable', 'string', 'max:50'],
            'batch_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $validated['registered_by'] = Auth::id();
        $inventories = $action->execute($validated);

        return redirect()->route('master.trainer-kits.index', ['tab' => 'pending_registration'])
            ->with('status', "Sebanyak {$inventories->count()} unit nomor seri baru berhasil dibuat ({$inventories->first()?->serial_number} s/d {$inventories->last()?->serial_number}) dan menunggu scan registrasi QR via Bitanic Scanner.");
    }

    /**
     * Display the specified trainer kit inventory details, ownership, and audit trail.
     */
    public function show(
        TrainerKitInventory $inventory,
        TrainerKitSaleReferenceGenerator $references,
        TrainerKitBastNumberGenerator $bastGenerator,
        SchoolLicenseResolver $licenseResolver
    ): View {
        Gate::authorize('view', $inventory);

        $inventory->load([
            'school.license.terms',
            'device',
            'registeredBy',
            'saleRecords.school',
            'saleRecords.soldBy',
            'handovers.recordedBy',
            'handover.recordedBy',
            'warrantyLogs.user',
            'lifecycleLogs.user',
            'lifecycleLogs.fromSchool',
            'lifecycleLogs.toSchool',
            'lifecycleLogs.fromDevice',
            'lifecycleLogs.toDevice',
        ]);

        $schools = School::orderBy('name')->get(['id', 'name', 'npsn', 'slug']);

        // Devices available for assignment within the kit's assigned school
        $availableDevices = collect();
        if ($inventory->school_id) {
            $availableDevices = Device::where('school_id', $inventory->school_id)
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'bench_location']);
        }

        $suggestedSaleReference = $references->generate();
        $suggestedBastNumber = $bastGenerator->generate($inventory);

        $schoolLicense = $inventory->school?->license;
        $licenseResolution = $schoolLicense ? $licenseResolver->resolve($schoolLicense) : null;
        $trainerKitConfig = app(TrainerKitConfigService::class)->get();

        return view('pages.master.trainer-kits.show', compact(
            'inventory',
            'schools',
            'availableDevices',
            'suggestedSaleReference',
            'suggestedBastNumber',
            'schoolLicense',
            'licenseResolution',
            'trainerKitConfig'
        ));
    }

    /**
     * Update the specification metadata of the trainer kit.
     */
    public function update(Request $request, TrainerKitInventory $inventory, UpdateTrainerKitMetadataAction $action): RedirectResponse
    {
        Gate::authorize('update', $inventory);

        $validated = $request->validate([
            'model_name' => ['required', 'string', 'max:100'],
            'hardware_revision' => ['nullable', 'string', 'max:50'],
            'batch_number' => ['nullable', 'string', 'max:100'],
            'status' => ['required', 'string', Rule::in([
                TrainerKitInventory::STATUS_PENDING_REGISTRATION,
                TrainerKitInventory::STATUS_REGISTERED,
                TrainerKitInventory::STATUS_SOLD,
                TrainerKitInventory::STATUS_ASSIGNED,
                TrainerKitInventory::STATUS_ACTIVATED,
                TrainerKitInventory::STATUS_MAINTENANCE,
                TrainerKitInventory::STATUS_DECOMMISSIONED,
            ])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $validated['user_id'] = Auth::id();
        $updated = $action->execute($inventory, $validated);

        $user = Auth::user();
        AuditLog::create([
            'school_id' => $updated->school_id,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Super Administrator',
            'actor_role' => $user?->role ?? 'superuser',
            'action' => 'inventory.updated',
            'target_type' => 'trainer_kit_inventory',
            'target_id' => (string) $updated->id,
            'diff' => $validated,
            'correlation_id' => (string) Str::uuid(),
            'details' => "Memperbarui metadata unit trainer kit: {$updated->serial_number}",
            'ip_address' => $request->ip(),
        ]);

        return redirect()->route('master.trainer-kits.show', $updated)
            ->with('status', 'Metadata spesifikasi unit berhasil diperbarui.');
    }

    /**
     * Record a sale or transfer of the kit to an educational tenant school.
     */
    public function recordSale(
        Request $request,
        TrainerKitInventory $inventory,
        RecordTrainerKitSaleAction $action,
        TrainerKitSaleReferenceGenerator $references
    ): RedirectResponse {
        Gate::authorize('recordSale', $inventory);

        if (blank($request->input('sale_reference'))) {
            $request->merge(['sale_reference' => $references->generate()]);
        }

        $validated = $request->validate([
            'school_id' => ['required', 'exists:schools,id'],
            'sale_reference' => ['required', 'string', 'max:100'],
            'sold_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $validated['sold_by'] = Auth::id();
        $updated = $action->execute($inventory, $validated);

        $user = Auth::user();
        AuditLog::create([
            'school_id' => $updated->school_id,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Super Administrator',
            'actor_role' => $user?->role ?? 'superuser',
            'action' => 'inventory.sold',
            'target_type' => 'trainer_kit_inventory',
            'target_id' => (string) $updated->id,
            'diff' => $validated,
            'correlation_id' => (string) Str::uuid(),
            'details' => "Mencatat penjualan unit {$updated->serial_number} ke sekolah {$updated->school?->name} (Ref: {$validated['sale_reference']})",
            'ip_address' => $request->ip(),
        ]);

        return redirect()->route('master.trainer-kits.show', $updated)
            ->with('status', "Kepemilikan unit berhasil ditetapkan ke sekolah '{$updated->school?->name}'.");
    }

    /**
     * Record a batch sale of multiple trainer kits to an educational tenant school under a single PO.
     */
    public function recordBatchSale(
        Request $request,
        RecordBatchTrainerKitSaleAction $action
    ): RedirectResponse {
        Gate::authorize('viewAny', TrainerKitInventory::class);

        $validated = $request->validate([
            'inventory_ids' => ['required', 'array', 'min:1'],
            'inventory_ids.*' => ['required', 'integer', 'exists:trainer_kit_inventories,id'],
            'school_id' => ['required', 'integer', 'exists:schools,id'],
            'sale_reference' => ['required', 'string', 'max:100'],
            'sold_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $validated['sold_by'] = Auth::id();
        $soldInventories = $action->execute($validated['inventory_ids'], $validated);

        $schoolName = $soldInventories->first()?->school?->name ?? 'sekolah';

        return redirect()->route('master.trainer-kits.index')
            ->with('status', "Kepemilikan {$soldInventories->count()} unit trainer kit berhasil ditetapkan ke '{$schoolName}' (Ref: {$validated['sale_reference']}).");
    }

    /**
     * Assign the kit to an operational workstation device in the school.
     */
    public function assignDevice(Request $request, TrainerKitInventory $inventory, AssignTrainerKitDeviceAction $action): RedirectResponse
    {
        Gate::authorize('assignDevice', $inventory);

        $validated = $request->validate([
            'device_id' => ['nullable', 'exists:devices,id'],
        ]);

        $validated['user_id'] = Auth::id();
        $updated = $action->execute($inventory, $validated);

        $deviceName = $updated->device ? "{$updated->device->name} ({$updated->device->code})" : 'Dilepas';

        $user = Auth::user();
        AuditLog::create([
            'school_id' => $updated->school_id,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Super Administrator',
            'actor_role' => $user?->role ?? 'superuser',
            'action' => 'inventory.device_assigned',
            'target_type' => 'trainer_kit_inventory',
            'target_id' => (string) $updated->id,
            'diff' => $validated,
            'correlation_id' => (string) Str::uuid(),
            'details' => "Pengaitan unit operasional untuk {$updated->serial_number}: {$deviceName}",
            'ip_address' => $request->ip(),
        ]);

        return redirect()->route('master.trainer-kits.show', $updated)
            ->with('status', 'Pengaitan Unit Trainer Kit sekolah berhasil diperbarui.');
    }

    /**
     * Activate the trainer kit for school deployment and instructional IoT use.
     */
    public function activate(Request $request, TrainerKitInventory $inventory, ActivateTrainerKitAction $action): RedirectResponse
    {
        Gate::authorize('activate', $inventory);

        $notes = $request->input('notes');
        $updated = $action->execute($inventory, [
            'user_id' => Auth::id(),
            'notes' => $notes,
        ]);

        $user = Auth::user();
        AuditLog::create([
            'school_id' => $updated->school_id,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Super Administrator',
            'actor_role' => $user?->role ?? 'superuser',
            'action' => 'inventory.activated',
            'target_type' => 'trainer_kit_inventory',
            'target_id' => (string) $updated->id,
            'diff' => [
                'status' => $updated->status,
                'device_id' => $updated->device_id,
            ],
            'correlation_id' => (string) Str::uuid(),
            'details' => "Aktivasi registri platform unit trainer kit: {$updated->serial_number}",
            'ip_address' => $request->ip(),
        ]);

        return redirect()->route('master.trainer-kits.show', $updated)
            ->with('status', "Unit '{$updated->serial_number}' telah berhasil diaktivasi pada registri platform.");
    }

    /**
     * Record physical handover (BAST) and configure 1-year hardware warranty for the kit.
     */
    public function recordHandover(
        Request $request,
        TrainerKitInventory $inventory,
        RecordTrainerKitHandoverAction $action
    ): RedirectResponse {
        Gate::authorize('recordHandover', $inventory);

        $validated = $request->validate([
            'bast_number' => ['required', 'string', 'max:100'],
            'handover_date' => ['required', 'date'],
            'recipient_name' => ['required', 'string', 'max:150'],
            'recipient_title' => ['nullable', 'string', 'max:150'],
            'recipient_phone' => ['nullable', 'string', 'max:50'],
            'start_warranty_now' => ['nullable', 'boolean'],
            'warranty_start_date' => ['nullable', 'date'],
            'auto_activate_license' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $validated['recorded_by'] = Auth::id();
        $action->execute($inventory, $validated);

        return redirect()->route('master.trainer-kits.show', $inventory)
            ->with('status', 'Berita Acara Serah Terima (BAST) dan garansi 1 tahun berhasil dicatat.');
    }

    /**
     * Record physical handover (BAST) for multiple trainer kit units belonging to the same school.
     */
    public function recordBatchHandover(
        Request $request,
        RecordBatchTrainerKitHandoverAction $action
    ): RedirectResponse {
        Gate::authorize('viewAny', TrainerKitInventory::class);

        $validated = $request->validate([
            'inventory_ids' => ['required', 'array', 'min:1'],
            'inventory_ids.*' => ['required', 'integer', 'exists:trainer_kit_inventories,id'],
            'bast_number' => ['required', 'string', 'max:100'],
            'handover_date' => ['required', 'date'],
            'recipient_name' => ['required', 'string', 'max:150'],
            'recipient_title' => ['nullable', 'string', 'max:150'],
            'recipient_phone' => ['nullable', 'string', 'max:50'],
            'start_warranty_now' => ['nullable', 'boolean'],
            'warranty_start_date' => ['nullable', 'date'],
            'auto_activate_license' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $validated['recorded_by'] = Auth::id();
        $handovers = $action->execute($validated['inventory_ids'], $validated);

        return redirect()->back()
            ->with('status', 'Berita Acara Serah Terima (BAST) kolektif untuk '.$handovers->count().' unit berhasil dicatat.');
    }

    /**
     * Correct warranty commencement date with mandatory audit reason.
     */
    public function correctWarranty(
        Request $request,
        TrainerKitInventory $inventory,
        CorrectTrainerKitWarrantyAction $action
    ): RedirectResponse {
        Gate::authorize('correctWarranty', $inventory);

        $validated = $request->validate([
            'warranty_start_date' => ['required', 'date'],
            'correction_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $validated['recorded_by'] = Auth::id();
        $action->execute($inventory, $validated);

        return redirect()->route('master.trainer-kits.show', $inventory)
            ->with('status', 'Tanggal mulai dan berakhir garansi berhasil dikoreksi.');
    }

    /**
     * Remove an unassigned factory inventory unit from the catalog.
     */
    public function destroy(TrainerKitInventory $inventory): RedirectResponse
    {
        Gate::authorize('delete', $inventory);

        if (! in_array($inventory->status, [TrainerKitInventory::STATUS_PENDING_REGISTRATION, TrainerKitInventory::STATUS_REGISTERED], true) || $inventory->saleRecords()->exists()) {
            return redirect()->route('master.trainer-kits.show', $inventory)
                ->with('error', 'Unit yang telah memiliki catatan penjualan atau dalam siklus aktif tidak dapat dihapus.');
        }

        $serial = $inventory->serial_number;
        $inventoryId = $inventory->id;
        $inventory->delete();

        $user = Auth::user();
        AuditLog::create([
            'school_id' => null,
            'user_id' => $user?->id,
            'actor_name' => $user?->name ?? 'Super Administrator',
            'actor_role' => $user?->role ?? 'superuser',
            'action' => 'inventory.deleted',
            'target_type' => 'trainer_kit_inventory',
            'target_id' => (string) $inventoryId,
            'diff' => ['serial_number' => $serial],
            'correlation_id' => (string) Str::uuid(),
            'details' => "Menghapus unit stok pabrik tak terpakai: {$serial}",
            'ip_address' => request()->ip(),
        ]);

        return redirect()->route('master.trainer-kits.index')
            ->with('status', "Unit nomor seri '{$serial}' berhasil dihapus dari inventaris.");
    }

    /**
     * Update the default hardware model, revision, and serial number prefix configuration.
     */
    public function updateConfig(Request $request, UpdateTrainerKitConfigAction $action): RedirectResponse
    {
        Gate::authorize('create', TrainerKitInventory::class);

        $validated = $request->validate([
            'model_name' => ['nullable', 'string', 'max:100'],
            'hardware_revision' => ['nullable', 'string', 'max:50'],
            'serial_prefix' => ['nullable', 'string', 'max:100'],
            'serial_digits' => ['nullable', 'integer', 'min:2', 'max:6'],
            'reset_to_default' => ['nullable', 'boolean'],
            'sticker_layout' => ['nullable', 'string', Rule::in(['landscape', 'compact'])],
            'sticker_accent_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'sticker_header_title' => ['nullable', 'string', 'max:60'],
            'sticker_header_badge' => ['nullable', 'string', 'max:40'],
            'sticker_show_specs' => ['nullable', 'boolean'],
            'sticker_spec_sensor' => ['nullable', 'string', 'max:60'],
            'sticker_spec_comm' => ['nullable', 'string', 'max:60'],
            'sticker_spec_actuator' => ['nullable', 'string', 'max:60'],
            'sticker_spec_power' => ['nullable', 'string', 'max:60'],
            'sticker_footer_text' => ['nullable', 'string', 'max:80'],
            'sticker_size' => ['nullable', 'string', Rule::in(['70x45', '85x54', '100x60'])],
        ]);

        $action->execute($validated, Auth::user(), $request->ip());

        $message = ! empty($validated['reset_to_default'])
            ? 'Pengaturan format dan model Trainer Kit berhasil direset ke standar pabrik.'
            : 'Pengaturan format penomoran seri dan model default Trainer Kit berhasil diperbarui.';

        $returnTab = $request->input('return_tab');
        $redirectParams = is_string($returnTab) && $returnTab !== '' ? ['tab' => $returnTab] : [];

        return redirect()->route('master.trainer-kits.index', $redirectParams)
            ->with('status', $message);
    }

    /**
     * Render the installable Web PWA Bitanic Scanner page for superuser QR unit registration.
     */
    public function scanner(): View
    {
        Gate::authorize('create', TrainerKitInventory::class);

        return view('pages.master.trainer-kits.scanner');
    }

    /**
     * Manually register a single pending_registration unit without camera scanning.
     */
    public function manualRegister(
        Request $request,
        TrainerKitInventory $inventory,
        VerifyQrRegistrationAction $action
    ): RedirectResponse {
        Gate::authorize('create', TrainerKitInventory::class);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $action->execute($inventory->serial_number, [
            'registered_by' => Auth::id(),
            'notes' => $validated['notes'] ?? null,
            'method' => VerifyQrRegistrationAction::METHOD_MANUAL_WEB,
        ]);

        return redirect()->back()
            ->with('status', "Unit '{$updated->serial_number}' berhasil diregistrasikan secara manual ke Stok Pabrik.");
    }

    /**
     * Manually register multiple pending_registration units in batch from the inventory table.
     */
    public function batchManualRegister(
        Request $request,
        VerifyQrRegistrationAction $action
    ): RedirectResponse {
        Gate::authorize('create', TrainerKitInventory::class);

        $validated = $request->validate([
            'inventory_ids' => ['required', 'array', 'min:1'],
            'inventory_ids.*' => ['required', 'integer', 'exists:trainer_kit_inventories,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $registered = $action->executeBatch($validated['inventory_ids'], [
            'registered_by' => Auth::id(),
            'notes' => $validated['notes'] ?? null,
        ]);

        return redirect()->route('master.trainer-kits.index', ['tab' => 'factory_stock'])
            ->with('status', "Sebanyak {$registered->count()} unit berhasil diregistrasikan ke Stok Pabrik dan siap dijual.");
    }

    /**
     * Lookup unit status by scanned QR URL or raw serial number before confirmation.
     */
    public function scannerLookup(Request $request, VerifyQrRegistrationAction $action): JsonResponse
    {
        Gate::authorize('create', TrainerKitInventory::class);

        $validated = $request->validate([
            'qr_payload' => ['required', 'string', 'max:500'],
        ]);

        $serial = $action->extractSerial($validated['qr_payload']);
        if ($serial === '') {
            return response()->json([
                'found' => false,
                'serial' => '',
                'message' => 'Format QR Code atau nomor seri tidak valid.',
            ], 422);
        }

        $inventory = TrainerKitInventory::with('school:id,name')
            ->where('serial_number', $serial)
            ->first();

        if (! $inventory) {
            return response()->json([
                'found' => false,
                'serial' => $serial,
                'message' => "Unit '{$serial}' tidak ditemukan pada registri pabrik.",
            ], 404);
        }

        return response()->json([
            'found' => true,
            'serial' => $inventory->serial_number,
            'unit' => $this->formatScannerUnit($inventory),
        ]);
    }

    /**
     * Verify scanned QR unit and transition pending_registration -> registered.
     */
    public function scannerRegister(Request $request, VerifyQrRegistrationAction $action): JsonResponse
    {
        Gate::authorize('create', TrainerKitInventory::class);

        $validated = $request->validate([
            'qr_payload' => ['required', 'string', 'max:500'],
            'hardware_revision' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $inventory = $action->execute($validated['qr_payload'], [
            'registered_by' => Auth::id(),
            'hardware_revision' => $validated['hardware_revision'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        $inventory->load('school:id,name');

        return response()->json([
            'ok' => true,
            'message' => "Unit '{$inventory->serial_number}' berhasil diregistrasikan dan siap dijual.",
            'unit' => $this->formatScannerUnit($inventory),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatScannerUnit(TrainerKitInventory $inventory): array
    {
        $statusLabels = [
            TrainerKitInventory::STATUS_PENDING_REGISTRATION => 'Belum Diregistrasi',
            TrainerKitInventory::STATUS_REGISTERED => 'Stok Pabrik (Siap Jual)',
            TrainerKitInventory::STATUS_SOLD => 'Terjual',
            TrainerKitInventory::STATUS_ASSIGNED => 'Terhubung Unit Aktif',
            TrainerKitInventory::STATUS_ACTIVATED => 'Aktif Operasional',
            TrainerKitInventory::STATUS_MAINTENANCE => 'Dalam Perawatan',
            TrainerKitInventory::STATUS_DECOMMISSIONED => 'Dipensiunkan',
        ];

        return [
            'id' => $inventory->id,
            'serial_number' => $inventory->serial_number,
            'model_name' => $inventory->model_name,
            'hardware_revision' => $inventory->hardware_revision,
            'batch_number' => $inventory->batch_number,
            'status' => $inventory->status,
            'status_label' => $statusLabels[$inventory->status] ?? ucfirst($inventory->status),
            'can_register' => $inventory->isPendingRegistration(),
            'registered_at' => $inventory->registered_at?->translatedFormat('d M Y, H:i'),
            'school_name' => $inventory->school?->name,
            'spec_url' => route('kit.spec', ['serial' => $inventory->serial_number]),
            'show_url' => route('master.trainer-kits.show', $inventory),
        ];
    }
}
