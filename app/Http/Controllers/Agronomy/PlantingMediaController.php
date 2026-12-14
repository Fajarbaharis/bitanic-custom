<?php

namespace App\Http\Controllers\Agronomy;

use App\Actions\Agronomy\HarvestMediaAction;
use App\Actions\Agronomy\SetActiveSensorSlotAction;
use App\Http\Controllers\Controller;
use App\Models\ActivitySchedule;
use App\Models\AuditLog;
use App\Models\CropType;
use App\Models\Device;
use App\Models\Media;
use App\Models\MediaRecipe;
use App\Models\School;
use App\Models\SoilType;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Services\Academic\ScheduleContextResolver;
use App\Services\Hardware\DeviceAvailabilityResolver;
use App\Services\PlantConditionEvaluator;
use App\Services\Tenancy\ResolvedSchoolContext;
use App\Services\Tenancy\SchoolContextResolver;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PlantingMediaController extends Controller
{
    public function index(
        Request $request,
        PlantConditionEvaluator $evaluator,
        ScheduleContextResolver $scheduleResolver,
        DeviceAvailabilityResolver $availabilityResolver
    ): View {
        $context = $this->resolveContext($request);
        $targetSchoolId = $context->targetSchoolId;
        $selectedSchoolId = $context->selectedSchoolId;
        $schools = $context->schools;
        $isSuperuser = $context->isSuperuser;

        $search = trim((string) $request->query('q', ''));
        $lowerSearch = mb_strtolower($search, 'UTF-8');
        $deviceIdFilter = $request->query('device_id');
        $scheduleIdFilter = $request->query('activity_schedule_id');
        $slotFilter = $request->query('media_slot');
        $placementFilter = (string) $request->query('placement', '');
        $statusFilter = in_array((string) $request->query('status', 'active'), ['active', 'harvested', 'all'], true)
            ? (string) $request->query('status', 'active')
            : 'active';

        $requestedTab = (string) $request->query('tab', session('media_tab', ''));
        $activeTab = in_array($requestedTab, ['placements', 'archive'], true)
            ? $requestedTab
            : ($statusFilter === 'harvested' ? 'archive' : 'placements');

        $medias = Media::with(['device.latestReading', 'uploader', 'soilType', 'cropType.parent', 'school', 'activitySchedule.classroom', 'activitySchedule.modulePracticum'])
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->when($statusFilter === 'active', fn ($q) => $q->active())
            ->when($statusFilter === 'harvested', fn ($q) => $q->harvested())
            ->when($search !== '', function ($q) use ($lowerSearch) {
                $q->where(function ($sub) use ($lowerSearch) {
                    $sub->whereRaw('LOWER(name) LIKE ?', ["%{$lowerSearch}%"])
                        ->orWhereRaw('LOWER(CAST(plants AS TEXT)) LIKE ?', ["%{$lowerSearch}%"])
                        ->orWhereHas('cropType', fn ($cq) => $cq->whereRaw('LOWER(name) LIKE ?', ["%{$lowerSearch}%"]))
                        ->orWhereHas('soilType', fn ($sq) => $sq->whereRaw('LOWER(name) LIKE ?', ["%{$lowerSearch}%"]));
                });
            })
            ->when(! empty($deviceIdFilter), fn ($q) => $q->where('device_id', (int) $deviceIdFilter))
            ->when(! empty($scheduleIdFilter), fn ($q) => $q->where('activity_schedule_id', (int) $scheduleIdFilter))
            ->when(in_array((string) $slotFilter, ['1', '2', '3'], true), fn ($q) => $q->where('media_slot', (int) $slotFilter))
            ->when($placementFilter === 'available', fn ($q) => $q->active()->whereNull('device_id'))
            ->when($placementFilter === 'assigned', fn ($q) => $q->active()->whereNotNull('device_id'))
            ->latest()
            ->paginate($this->resolvePerPage($request, 10))
            ->withQueryString();

        $medias->getCollection()->each(function (Media $media) use ($evaluator): void {
            $isProbedSlot = $media->status === 'active'
                && $media->device?->latestReading
                && $media->device->active_media_slot !== null
                && (int) $media->device->active_media_slot === (int) $media->media_slot;

            if ($isProbedSlot) {
                $media->setAttribute(
                    'live_conditions',
                    $evaluator->evaluateMedia($media, $media->device->latestReading)
                );
            }
        });

        $isGuru = (bool) ($request->user()?->isGuru());
        $allowedTeacherDeviceIds = $isGuru
            ? $scheduleResolver->findActiveSchedulesForTeacher($request->user())
                ->pluck('device_id')
                ->filter()
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all()
            : [];
        $isGuruScheduleLocked = $isGuru && $allowedTeacherDeviceIds === [];

        $devices = Device::with(['latestReading', 'school'])
            ->where('is_active', true)
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->when($isGuru, fn ($q) => $q->whereIn('id', $allowedTeacherDeviceIds !== [] ? $allowedTeacherDeviceIds : [-1]))
            ->orderBy('code')
            ->get();

        $activeSchedulesByDeviceId = $scheduleResolver->findActiveMapForDevices(
            $devices->pluck('id'),
            $targetSchoolId
        );

        $activeMonitoringMediaIds = [];
        $deviceCards = $devices->map(function (Device $dev) use (
            $evaluator,
            $activeSchedulesByDeviceId,
            $availabilityResolver,
            &$activeMonitoringMediaIds
        ): array {
            $sched = $activeSchedulesByDeviceId->get($dev->id);
            $activeSensorSlot = $dev->active_media_slot ? (int) $dev->active_media_slot : null;
            $slots = [];
            $filledSlots = 0;

            foreach ([1, 2, 3] as $slotNumber) {
                $resolved = $evaluator->resolveActiveMediaForDevice($dev, $sched, $slotNumber);
                /** @var Media|null $slotMedia */
                $slotMedia = $resolved['media'];

                if ($slotMedia) {
                    $filledSlots++;
                    $activeMonitoringMediaIds[] = (int) $slotMedia->id;

                    $isSensorProbed = $activeSensorSlot === $slotNumber;
                    $liveConds = null;
                    if ($isSensorProbed && $dev->latestReading) {
                        $liveConds = $evaluator->evaluateMedia($slotMedia, $dev->latestReading);
                    }
                    $displayConds = $liveConds ?? $slotMedia->plants_condition ?? [];
                    $firstCond = is_array($displayConds) && ! empty($displayConds) ? $displayConds[0] : null;
                    $primaryPlant = $slotMedia->primary_plant_name;

                    $slots[$slotNumber] = [
                        'slot' => $slotNumber,
                        'media' => $slotMedia,
                        'primary_plant' => $primaryPlant,
                        'plant_count' => is_array($slotMedia->plants) ? count($slotMedia->plants) : ($primaryPlant ? 1 : 0),
                        'resolution_mode' => $resolved['resolution_mode'],
                        'status' => $firstCond['status'] ?? 'pending',
                        'summary' => $firstCond['kondisi'] ?? null,
                        'is_sensor_probed' => $isSensorProbed,
                        'is_live' => $liveConds !== null,
                        'growth_progress' => $evaluator->resolveGrowthProgress($slotMedia, $slotMedia->school_id),
                    ];
                } else {
                    $slots[$slotNumber] = [
                        'slot' => $slotNumber,
                        'media' => null,
                        'primary_plant' => null,
                        'plant_count' => 0,
                        'resolution_mode' => null,
                        'status' => null,
                        'summary' => null,
                        'is_sensor_probed' => $activeSensorSlot === $slotNumber,
                        'is_live' => false,
                        'growth_progress' => null,
                    ];
                }
            }

            $defaultId = $evaluator->resolveActiveMediaForDevice($dev, $sched, $activeSensorSlot)['media']?->id;
            if ($defaultId) {
                $activeMonitoringMediaIds[] = (int) $defaultId;
            }

            return [
                'device' => $dev,
                'is_online' => $availabilityResolver->isOnline($dev),
                'active_sensor_slot' => $activeSensorSlot,
                'filled_slots' => $filledSlots,
                'slots' => $slots,
                'active_schedule' => $sched,
            ];
        })->values();

        $activeMonitoringMediaIds = array_values(array_unique($activeMonitoringMediaIds));

        $iotConnectedCount = Media::query()
            ->active()
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->whereNotNull('device_id')
            ->count();

        $totalMediaCatalogCount = Media::query()
            ->active()
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->count();

        $optimalPlotCount = 0;
        $attentionPlotCount = 0;
        foreach ($medias->getCollection() as $mediaItem) {
            $conds = $mediaItem->live_conditions ?? $mediaItem->plants_condition ?? [];
            if (empty($conds)) {
                continue;
            }
            $statuses = array_column($conds, 'status');
            if (in_array('critical', $statuses, true) || in_array('warning', $statuses, true)) {
                $attentionPlotCount++;
            } elseif (in_array('optimal', $statuses, true)) {
                $optimalPlotCount++;
            }
        }

        $schedules = $this->schedulesForSchool($targetSchoolId);

        $createTargetSchoolId = $targetSchoolId
            ?? $request->user()?->effectiveSchoolId()
            ?? School::query()->where('status', 'active')->orderBy('id')->value('id');
        $cropTypes = $this->selectableCropsForSchool($createTargetSchoolId);
        $cropCategories = $this->cropCategoryPresets();
        $soilTypes = SoilType::forSchool($createTargetSchoolId)->orderBy('is_global', 'desc')->orderBy('name')->get();
        $deviceSlotSummaries = $this->buildDeviceSlotSummaries($devices, $targetSchoolId);

        $recipes = MediaRecipe::with(['soilType', 'cropType.parent', 'school', 'creator'])
            ->withCount('activeDrawerInstances')
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->when($search !== '', function ($q) use ($lowerSearch): void {
                $q->where(function ($sub) use ($lowerSearch): void {
                    $sub->whereRaw('LOWER(name) LIKE ?', ["%{$lowerSearch}%"])
                        ->orWhereRaw('LOWER(CAST(plants AS TEXT)) LIKE ?', ["%{$lowerSearch}%"])
                        ->orWhereHas('cropType', fn ($cq) => $cq->whereRaw('LOWER(name) LIKE ?', ["%{$lowerSearch}%"]))
                        ->orWhereHas('soilType', fn ($sq) => $sq->whereRaw('LOWER(name) LIKE ?', ["%{$lowerSearch}%"]));
                });
            })
            ->latest()
            ->paginate($this->resolvePerPage($request, 10), ['*'], 'recipes_page')
            ->withQueryString();

        $totalRecipeCount = MediaRecipe::query()
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->count();

        $assignableRecipes = MediaRecipe::with(['soilType:id,name,is_global', 'cropType:id,name'])
            ->withCount('activeDrawerInstances')
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->latest()
            ->get()
            ->map(function (MediaRecipe $recipe): array {
                $plantsList = is_array($recipe->plants) ? array_values($recipe->plants) : [];

                return [
                    'id' => (int) $recipe->id,
                    'school_id' => (int) $recipe->school_id,
                    'name' => (string) $recipe->name,
                    'crop_type_id' => $recipe->crop_type_id ? (int) $recipe->crop_type_id : null,
                    'primary_plant' => $recipe->primary_plant_name ?? 'Tanpa Tanaman (Uji Substrat)',
                    'plants' => $plantsList,
                    'soil_name' => $recipe->soilType?->name ?? 'Standar Umum',
                    'active_slots_count' => (int) ($recipe->active_drawer_instances_count ?? 0),
                ];
            })
            ->values()
            ->all();

        $archivedMedias = Media::with(['device:id,code,name', 'soilType', 'cropType.parent', 'school'])
            ->harvested()
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->when($search !== '', function ($q) use ($lowerSearch): void {
                $q->where(function ($sub) use ($lowerSearch): void {
                    $sub->whereRaw('LOWER(name) LIKE ?', ["%{$lowerSearch}%"])
                        ->orWhereRaw('LOWER(CAST(plants AS TEXT)) LIKE ?', ["%{$lowerSearch}%"])
                        ->orWhereHas('cropType', fn ($cq) => $cq->whereRaw('LOWER(name) LIKE ?', ["%{$lowerSearch}%"]));
                });
            })
            ->when(! empty($deviceIdFilter), fn ($q) => $q->where('device_id', (int) $deviceIdFilter))
            ->latest('harvested_at')
            ->paginate($this->resolvePerPage($request, 10), ['*'], 'archive_page')
            ->withQueryString();

        $archivedCount = Media::harvested()
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->count();

        $assignableMedias = $isGuru
            ? Media::with(['device:id,code,name', 'soilType:id,name,is_global', 'cropType:id,name'])
                ->active()
                ->whereNull('device_id')
                ->where('uploaded_by', $request->user()->id)
                ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
                ->latest()
                ->get()
                ->map(function (Media $item): array {
                    $plantsList = is_array($item->plants) ? array_values($item->plants) : [];

                    return [
                        'id' => (int) $item->id,
                        'school_id' => (int) $item->school_id,
                        'name' => (string) $item->name,
                        'crop_type_id' => $item->crop_type_id ? (int) $item->crop_type_id : null,
                        'primary_plant' => $item->primary_plant_name ?? 'Tanpa Tanaman (Uji Substrat)',
                        'plants' => $plantsList,
                        'soil_name' => $item->soilType?->name ?? 'Standar Umum',
                        'days_since_planted' => $item->days_since_planted,
                        'planted_at_formatted' => $item->planted_at?->format('d/m/Y'),
                        'device_id' => null,
                        'device_code' => null,
                        'media_slot' => null,
                        'slot_label' => null,
                    ];
                })
                ->values()
                ->all()
            : [];

        return view('pages.media.index', compact(
            'medias',
            'recipes',
            'totalRecipeCount',
            'assignableRecipes',
            'archivedMedias',
            'archivedCount',
            'devices',
            'deviceCards',
            'assignableMedias',
            'schedules',
            'schools',
            'selectedSchoolId',
            'isSuperuser',
            'search',
            'deviceIdFilter',
            'scheduleIdFilter',
            'slotFilter',
            'placementFilter',
            'statusFilter',
            'activeTab',
            'targetSchoolId',
            'createTargetSchoolId',
            'cropTypes',
            'cropCategories',
            'soilTypes',
            'deviceSlotSummaries',
            'activeMonitoringMediaIds',
            'iotConnectedCount',
            'totalMediaCatalogCount',
            'optimalPlotCount',
            'attentionPlotCount',
            'isGuru',
            'isGuruScheduleLocked'
        ));
    }

    public function create(Request $request): View
    {
        $this->authorize('manage', Media::class);
        $user = $request->user();
        $requestedDeviceId = $request->query('device_id');
        $requestedScheduleId = $request->query('activity_schedule_id');
        $context = $this->resolveContext($request);
        $targetSchoolId = $context->targetSchoolId;

        if ($user->isSuperuser() && ! $targetSchoolId && $requestedDeviceId) {
            $devSchoolId = Device::where('is_active', true)->whereKey((int) $requestedDeviceId)->value('school_id');
            if ($devSchoolId) {
                $targetSchoolId = (int) $devSchoolId;
            }
        }
        if ($user->isSuperuser() && ! $targetSchoolId && $requestedScheduleId) {
            $schedSchoolId = ActivitySchedule::whereKey((int) $requestedScheduleId)->value('school_id');
            if ($schedSchoolId) {
                $targetSchoolId = (int) $schedSchoolId;
            }
        }

        $targetSchoolId = $targetSchoolId ?? $user?->effectiveSchoolId() ?? School::query()->where('status', 'active')->orderBy('id')->value('id');
        $schools = $context->schools;
        $isSuperuser = $context->isSuperuser;

        $devices = $this->devicesForSchool($targetSchoolId);
        $schedules = $this->schedulesForSchool($targetSchoolId);
        $cropTypes = $this->selectableCropsForSchool($targetSchoolId);
        $cropCategories = $this->cropCategoryPresets();
        $soilTypes = SoilType::forSchool($targetSchoolId)->orderBy('is_global', 'desc')->orderBy('name')->get();
        $deviceSlotSummaries = $this->buildDeviceSlotSummaries($devices, $targetSchoolId);
        $preselectedScheduleId = $requestedScheduleId
            ? $schedules->first(fn ($s) => (string) $s->id === (string) $requestedScheduleId)?->id
            : null;
        $preselectedDeviceId = $requestedDeviceId
            ? $devices->first(fn ($d) => (string) $d->id === (string) $requestedDeviceId)?->id
            : null;
        if (! $preselectedDeviceId && $preselectedScheduleId) {
            $scheduleDeviceId = $schedules->firstWhere('id', $preselectedScheduleId)?->device_id;
            if ($scheduleDeviceId) {
                $preselectedDeviceId = $devices->first(fn ($d) => (string) $d->id === (string) $scheduleDeviceId)?->id;
            }
        }

        return view('pages.media.create', compact(
            'devices',
            'schedules',
            'cropTypes',
            'cropCategories',
            'soilTypes',
            'deviceSlotSummaries',
            'schools',
            'isSuperuser',
            'targetSchoolId',
            'preselectedDeviceId',
            'preselectedScheduleId'
        ));
    }

    public function store(Request $request, PlantConditionEvaluator $evaluator): RedirectResponse
    {
        $this->authorize('manage', Media::class);
        $this->ensureTeacherActiveScheduleForMedia(
            $request,
            $request->filled('device_id') ? (int) $request->input('device_id') : null
        );
        $context = $this->resolveContext($request);
        $user = $request->user();

        if ($user->isSuperuser() && $request->filled('school_id')) {
            $schoolId = (int) $request->input('school_id');
        } else {
            $schoolId = $context->targetSchoolId ?? (int) $user->effectiveSchoolId();
        }

        $plantingMode = (string) $request->input('planting_mode', 'crop');
        $cropSelectionMode = (string) $request->input('crop_selection_mode', 'catalog');

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'planting_mode' => ['nullable', 'string', 'in:crop,substrate_only'],
            'crop_selection_mode' => ['nullable', 'string', 'in:catalog,custom_new'],
            'crop_type_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($schoolId): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    if (! CropType::forSchool($schoolId)->whereKey((int) $value)->exists()) {
                        $fail('Komoditas tanaman tidak ditemukan atau bukan milik sekolah Anda.');
                    }
                },
            ],
            'plants' => ['nullable', 'array', 'max:20'],
            'plants.*' => ['nullable', 'string', 'max:100'],
            'school_id' => [
                'nullable',
                'integer',
                Rule::exists('schools', 'id')->where('status', 'active'),
            ],
            'device_id' => [
                'nullable',
                'integer',
                Rule::exists('devices', 'id')->where('school_id', $schoolId)->where('is_active', true),
            ],
            'media_slot' => [
                'nullable',
                'integer',
                'in:1,2,3',
            ],
            'soil_type_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($schoolId): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    if (! SoilType::forSchool($schoolId)->whereKey((int) $value)->exists()) {
                        $fail('Jenis tanah tidak ditemukan atau bukan milik sekolah Anda.');
                    }
                },
            ],
            'activity_schedule_id' => [
                'nullable',
                'integer',
                Rule::exists('activity_schedules', 'id')->where('school_id', $schoolId),
            ],
            'planted_at' => ['nullable', 'date'],
        ];

        if ($plantingMode === 'crop' && $cropSelectionMode === 'custom_new') {
            $rules = array_merge($rules, $this->customCropValidationRules());
        }

        $validated = $request->validate($rules, array_merge([
            'name.required' => 'Nama media tanam wajib diisi.',
            'plants.array' => 'Daftar tanaman harus berupa array.',
            'device_id.exists' => 'Perangkat tidak ditemukan atau bukan milik sekolah Anda.',
            'media_slot.in' => 'Slot laci media harus berupa Media 1, Media 2, atau Media 3.',
            'activity_schedule_id.exists' => 'Jadwal praktikum tidak ditemukan atau bukan milik sekolah Anda.',
        ], $this->customCropValidationMessages()));

        $deviceId = $validated['device_id'] ?? null;
        $mediaSlot = ($deviceId && ! empty($validated['media_slot'])) ? (int) $validated['media_slot'] : null;
        $soilTypeId = ! empty($validated['soil_type_id']) ? (int) $validated['soil_type_id'] : null;
        $scheduleId = ! empty($validated['activity_schedule_id']) ? (int) $validated['activity_schedule_id'] : null;
        $soilType = $soilTypeId ? SoilType::forSchool($schoolId)->find($soilTypeId) : null;
        $latestReading = $this->latestReadingForSchool($schoolId, $deviceId);

        if ($plantingMode === 'substrate_only') {
            $commodity = ['crop_type_id' => null, 'crop_type' => null, 'plants' => []];
        } elseif ($cropSelectionMode === 'custom_new') {
            $commodity = $this->resolveOrCreateCustomCrop($schoolId, $validated, $user);
        } else {
            $commodity = $this->resolveCommoditySelection(
                $schoolId,
                ! empty($validated['crop_type_id']) ? (int) $validated['crop_type_id'] : null,
                is_array($validated['plants'] ?? null) ? $validated['plants'] : []
            );
        }

        if ($soilTypeId === null && $commodity['crop_type_id'] === null && empty($commodity['plants'])) {
            throw ValidationException::withMessages([
                'soil_type_id' => $plantingMode === 'substrate_only'
                    ? 'Pilih Jenis Tanah / Substrat untuk mode Uji Substrat.'
                    : 'Pilih minimal Substrat / Jenis Tanah atau 1 Komoditas Tanaman.',
            ]);
        }

        $previewMedia = new Media([
            'school_id' => $schoolId,
            'soil_type_id' => $soilTypeId,
            'crop_type_id' => $commodity['crop_type_id'],
            'plants' => $commodity['plants'],
        ]);
        $previewMedia->setRelation('soilType', $soilType);
        $previewMedia->setRelation('cropType', $commodity['crop_type']);
        $conditions = $evaluator->evaluateMedia($previewMedia, $latestReading);

        Media::create([
            'school_id' => $schoolId,
            'name' => $validated['name'],
            'device_id' => $deviceId,
            'media_slot' => $mediaSlot,
            'planted_at' => ! empty($validated['planted_at']) ? $validated['planted_at'] : null,
            'soil_type_id' => $soilTypeId,
            'crop_type_id' => $commodity['crop_type_id'],
            'activity_schedule_id' => $scheduleId,
            'plants' => $commodity['plants'],
            'plants_condition' => $conditions,
            'uploaded_by' => $user->id,
        ]);

        $redirectParams = $user->isSuperuser() ? ['school_id' => $schoolId] : [];
        $redirectTab = in_array($request->input('_redirect_tab'), ['placements', 'catalog'], true)
            ? $request->input('_redirect_tab')
            : 'catalog';

        return redirect()
            ->route('media.index', $redirectParams)
            ->with('media_tab', $redirectTab)
            ->with('success', 'Media tanam baru berhasil ditambahkan.');
    }

    public function edit(Request $request, int $id): View
    {
        $media = Media::findOrFail($id);
        $this->authorize('manage', $media);

        $schoolId = (int) $media->school_id;
        $devices = $this->devicesForSchool($schoolId);
        $schedules = $this->schedulesForSchool($schoolId);
        $cropTypes = $this->selectableCropsForSchool($schoolId);
        $cropCategories = $this->cropCategoryPresets();
        $soilTypes = SoilType::forSchool($schoolId)->orderBy('is_global', 'desc')->orderBy('name')->get();
        $deviceSlotSummaries = $this->buildDeviceSlotSummaries($devices, $schoolId);

        return view('pages.media.edit', compact('media', 'devices', 'schedules', 'cropTypes', 'cropCategories', 'soilTypes', 'deviceSlotSummaries'));
    }

    public function update(Request $request, int $id, PlantConditionEvaluator $evaluator): RedirectResponse
    {
        $media = Media::findOrFail($id);
        $this->authorize('manage', $media);
        $this->ensureTeacherActiveScheduleForMedia(
            $request,
            $request->filled('device_id') ? (int) $request->input('device_id') : $media->device_id
        );
        $schoolId = (int) $media->school_id;
        $user = $request->user();

        $plantingMode = (string) $request->input('planting_mode', 'crop');
        $cropSelectionMode = (string) $request->input('crop_selection_mode', 'catalog');

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'planting_mode' => ['nullable', 'string', 'in:crop,substrate_only'],
            'crop_selection_mode' => ['nullable', 'string', 'in:catalog,custom_new'],
            'crop_type_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($schoolId): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    if (! CropType::forSchool($schoolId)->whereKey((int) $value)->exists()) {
                        $fail('Komoditas tanaman tidak ditemukan atau bukan milik sekolah Anda.');
                    }
                },
            ],
            'plants' => ['nullable', 'array', 'max:20'],
            'plants.*' => ['nullable', 'string', 'max:100'],
            'device_id' => [
                'nullable',
                'integer',
                Rule::exists('devices', 'id')->where('school_id', $schoolId)->where('is_active', true),
            ],
            'media_slot' => [
                'nullable',
                'integer',
                'in:1,2,3',
            ],
            'soil_type_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($schoolId): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    if (! SoilType::forSchool($schoolId)->whereKey((int) $value)->exists()) {
                        $fail('Jenis tanah tidak ditemukan atau bukan milik sekolah Anda.');
                    }
                },
            ],
            'activity_schedule_id' => [
                'nullable',
                'integer',
                Rule::exists('activity_schedules', 'id')->where('school_id', $schoolId),
            ],
            'planted_at' => ['nullable', 'date'],
        ];

        if ($plantingMode === 'crop' && $cropSelectionMode === 'custom_new') {
            $rules = array_merge($rules, $this->customCropValidationRules());
        }

        $validated = $request->validate($rules, array_merge([
            'name.required' => 'Nama media tanam wajib diisi.',
            'plants.array' => 'Daftar tanaman harus berupa array.',
            'device_id.exists' => 'Perangkat tidak ditemukan atau bukan milik sekolah Anda.',
            'media_slot.in' => 'Slot laci media harus berupa Media 1, Media 2, atau Media 3.',
            'activity_schedule_id.exists' => 'Jadwal praktikum tidak ditemukan atau bukan milik sekolah Anda.',
        ], $this->customCropValidationMessages()));

        if ($request->boolean('preserve_placement') && ! $request->has('device_id')) {
            $deviceId = $media->device_id ? (int) $media->device_id : null;
            $mediaSlot = $media->media_slot ? (int) $media->media_slot : null;
            $scheduleId = $media->activity_schedule_id ? (int) $media->activity_schedule_id : null;
        } else {
            $deviceId = $validated['device_id'] ?? null;
            $mediaSlot = ($deviceId && ! empty($validated['media_slot'])) ? (int) $validated['media_slot'] : null;
            $scheduleId = ! empty($validated['activity_schedule_id']) ? (int) $validated['activity_schedule_id'] : null;
        }

        $soilTypeId = ! empty($validated['soil_type_id']) ? (int) $validated['soil_type_id'] : null;
        $soilType = $soilTypeId ? SoilType::forSchool($schoolId)->find($soilTypeId) : null;
        $latestReading = $this->latestReadingForSchool($schoolId, $deviceId);

        if ($plantingMode === 'substrate_only') {
            $commodity = ['crop_type_id' => null, 'crop_type' => null, 'plants' => []];
        } elseif ($cropSelectionMode === 'custom_new') {
            $commodity = $this->resolveOrCreateCustomCrop($schoolId, $validated, $user);
        } else {
            $commodity = $this->resolveCommoditySelection(
                $schoolId,
                ! empty($validated['crop_type_id']) ? (int) $validated['crop_type_id'] : null,
                is_array($validated['plants'] ?? null) ? $validated['plants'] : []
            );
        }

        if ($soilTypeId === null && $commodity['crop_type_id'] === null && empty($commodity['plants'])) {
            throw ValidationException::withMessages([
                'soil_type_id' => $plantingMode === 'substrate_only'
                    ? 'Pilih Jenis Tanah / Substrat untuk mode Uji Substrat.'
                    : 'Pilih minimal Substrat / Jenis Tanah atau 1 Komoditas Tanaman.',
            ]);
        }

        $previewMedia = new Media([
            'school_id' => $schoolId,
            'soil_type_id' => $soilTypeId,
            'crop_type_id' => $commodity['crop_type_id'],
            'plants' => $commodity['plants'],
        ]);
        $previewMedia->setRelation('soilType', $soilType);
        $previewMedia->setRelation('cropType', $commodity['crop_type']);
        $conditions = $evaluator->evaluateMedia($previewMedia, $latestReading);

        $media->update([
            'name' => $validated['name'],
            'device_id' => $deviceId,
            'media_slot' => $mediaSlot,
            'planted_at' => $request->has('planted_at')
                ? (! empty($validated['planted_at']) ? $validated['planted_at'] : null)
                : $media->planted_at,
            'soil_type_id' => $soilTypeId,
            'crop_type_id' => $commodity['crop_type_id'],
            'activity_schedule_id' => $scheduleId,
            'plants' => $commodity['plants'],
            'plants_condition' => $conditions,
        ]);

        $redirectParams = $request->user()->isSuperuser() ? ['school_id' => $schoolId] : [];
        $redirectTab = in_array($request->input('_redirect_tab'), ['placements', 'catalog'], true)
            ? $request->input('_redirect_tab')
            : 'catalog';

        return redirect()
            ->route('media.index', $redirectParams)
            ->with('media_tab', $redirectTab)
            ->with('success', 'Media tanam berhasil diperbarui.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $media = Media::findOrFail($id);
        $this->authorize('manage', $media);
        $this->ensureTeacherActiveScheduleForMedia($request, $media->device_id);
        $schoolId = (int) $media->school_id;

        $media->delete();

        $redirectParams = $request->user()->isSuperuser() ? ['school_id' => $schoolId] : [];
        $redirectTab = in_array($request->input('_redirect_tab'), ['placements', 'catalog', 'archive'], true)
            ? $request->input('_redirect_tab')
            : 'archive';

        return redirect()
            ->route('media.index', $redirectParams)
            ->with('media_tab', $redirectTab)
            ->with('success', 'Siklus media tanam berhasil dihapus.');
    }

    public function storeRecipe(Request $request): RedirectResponse
    {
        $this->authorize('manage', Media::class);
        $this->ensureTeacherActiveScheduleForMedia($request);
        $user = $request->user();
        $context = $this->resolveContext($request);

        $schoolId = ($user->isSuperuser() && $request->filled('school_id'))
            ? (int) $request->input('school_id')
            : ($context->targetSchoolId ?? (int) $user->effectiveSchoolId());

        if (! $schoolId) {
            abort(403, 'Akun Anda belum terasosiasi dengan sekolah aktif.');
        }

        $data = $this->validateAndResolveRecipeData($request, $schoolId, $user);

        MediaRecipe::create([
            'school_id' => $schoolId,
            'name' => $data['name'],
            'soil_type_id' => $data['soil_type_id'],
            'crop_type_id' => $data['crop_type_id'],
            'plants' => $data['plants'],
            'created_by' => $user->id,
        ]);

        $redirectParams = $user->isSuperuser() ? ['school_id' => $schoolId] : [];

        return redirect()
            ->route('media.index', $redirectParams)
            ->with('media_tab', 'catalog')
            ->with('success', 'Racikan media tanam berhasil ditambahkan ke Master Racikan dan siap dipasang di laci mana saja.');
    }

    public function updateRecipe(Request $request, MediaRecipe $recipe): RedirectResponse
    {
        $this->authorize('manage', Media::class);
        $this->ensureTeacherActiveScheduleForMedia($request);
        $user = $request->user();
        if (! $user->isSuperuser() && (int) $recipe->school_id !== (int) $user->effectiveSchoolId()) {
            abort(403, 'Akses ditolak: Racikan media ini bukan milik sekolah Anda.');
        }

        $schoolId = (int) $recipe->school_id;
        $data = $this->validateAndResolveRecipeData($request, $schoolId, $user);

        $recipe->update([
            'name' => $data['name'],
            'soil_type_id' => $data['soil_type_id'],
            'crop_type_id' => $data['crop_type_id'],
            'plants' => $data['plants'],
        ]);

        $redirectParams = $user->isSuperuser() ? ['school_id' => $schoolId] : [];

        return redirect()
            ->route('media.index', $redirectParams)
            ->with('media_tab', 'catalog')
            ->with('success', 'Racikan media tanam berhasil diperbarui.');
    }

    public function destroyRecipe(Request $request, MediaRecipe $recipe): RedirectResponse
    {
        $this->authorize('manage', Media::class);
        $this->ensureTeacherActiveScheduleForMedia($request);
        $user = $request->user();
        if (! $user->isSuperuser() && (int) $recipe->school_id !== (int) $user->effectiveSchoolId()) {
            abort(403, 'Akses ditolak: Racikan media ini bukan milik sekolah Anda.');
        }

        $schoolId = (int) $recipe->school_id;
        $recipe->delete();

        $redirectParams = $user->isSuperuser() ? ['school_id' => $schoolId] : [];

        return redirect()
            ->route('media.index', $redirectParams)
            ->with('media_tab', 'catalog')
            ->with('success', 'Racikan berhasil dihapus dari Master Racikan. Laci aktif dan arsip panen tidak terpengaruh.');
    }

    /**
     * Validate and resolve soil/crop attributes shared by recipe store & update.
     *
     * @return array{name: string, soil_type_id: int|null, crop_type_id: int|null, plants: array<int, string>}
     */
    private function validateAndResolveRecipeData(Request $request, int $schoolId, $user): array
    {
        $plantingMode = (string) $request->input('planting_mode', 'crop');
        $cropSelectionMode = (string) $request->input('crop_selection_mode', 'catalog');

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'planting_mode' => ['nullable', 'string', 'in:crop,substrate_only'],
            'crop_selection_mode' => ['nullable', 'string', 'in:catalog,custom_new'],
            'crop_type_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($schoolId): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    if (! CropType::forSchool($schoolId)->whereKey((int) $value)->exists()) {
                        $fail('Komoditas tanaman tidak ditemukan atau bukan milik sekolah Anda.');
                    }
                },
            ],
            'plants' => ['nullable', 'array', 'max:20'],
            'plants.*' => ['nullable', 'string', 'max:100'],
            'soil_type_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($schoolId): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    if (! SoilType::forSchool($schoolId)->whereKey((int) $value)->exists()) {
                        $fail('Jenis tanah tidak ditemukan atau bukan milik sekolah Anda.');
                    }
                },
            ],
        ];

        if ($plantingMode === 'crop' && $cropSelectionMode === 'custom_new') {
            $rules = array_merge($rules, $this->customCropValidationRules());
        }

        $validated = $request->validate($rules, array_merge([
            'name.required' => 'Nama racikan media wajib diisi.',
        ], $this->customCropValidationMessages()));

        $soilTypeId = ! empty($validated['soil_type_id']) ? (int) $validated['soil_type_id'] : null;

        if ($plantingMode === 'substrate_only') {
            $commodity = ['crop_type_id' => null, 'crop_type' => null, 'plants' => []];
        } elseif ($cropSelectionMode === 'custom_new') {
            $commodity = $this->resolveOrCreateCustomCrop($schoolId, $validated, $user);
        } else {
            $commodity = $this->resolveCommoditySelection(
                $schoolId,
                ! empty($validated['crop_type_id']) ? (int) $validated['crop_type_id'] : null,
                is_array($validated['plants'] ?? null) ? $validated['plants'] : []
            );
        }

        if ($soilTypeId === null && $commodity['crop_type_id'] === null && empty($commodity['plants'])) {
            throw ValidationException::withMessages([
                'soil_type_id' => $plantingMode === 'substrate_only'
                    ? 'Pilih Jenis Tanah / Substrat untuk mode Uji Substrat.'
                    : 'Pilih minimal Substrat / Jenis Tanah atau 1 Komoditas Tanaman.',
            ]);
        }

        return [
            'name' => trim((string) $validated['name']),
            'soil_type_id' => $soilTypeId,
            'crop_type_id' => $commodity['crop_type_id'],
            'plants' => $commodity['plants'],
        ];
    }

    public function assignSlot(Request $request, PlantConditionEvaluator $evaluator): RedirectResponse
    {
        $this->authorize('manage', Media::class);
        $this->ensureTeacherActiveScheduleForMedia(
            $request,
            $request->filled('device_id') ? (int) $request->input('device_id') : null
        );
        $user = $request->user();
        $context = $this->resolveContext($request);

        if ($user->isSuperuser() && $request->filled('school_id')) {
            $schoolId = (int) $request->input('school_id');
        } else {
            $schoolId = (int) ($context->targetSchoolId ?? $user->effectiveSchoolId());
        }

        $assignMode = (string) $request->input('assign_mode', 'quick_create');
        if ($assignMode === 'recipe' || ($assignMode === 'existing' && ! $user->isGuru())) {
            abort(403, 'Mode penempatan media ini tidak tersedia. Daftarkan media tanam baru langsung ke laci.');
        }

        $plantingMode = (string) $request->input('planting_mode', 'crop');
        $cropSelectionMode = (string) $request->input('crop_selection_mode', 'catalog');

        $rules = [
            'device_id' => [
                'required',
                'integer',
                Rule::exists('devices', 'id')->where('school_id', $schoolId)->where('is_active', true),
            ],
            'media_slot' => ['required', 'integer', 'in:1,2,3'],
            'assign_mode' => ['nullable', 'string', Rule::in($user->isGuru() ? ['quick_create', 'existing'] : ['quick_create'])],
            'planting_mode' => ['nullable', 'string', 'in:crop,substrate_only'],
            'crop_selection_mode' => ['nullable', 'string', 'in:catalog,custom_new'],
            'planted_at' => ['nullable', 'date'],
            'save_as_recipe' => ['nullable', 'boolean'],
        ];

        if ($assignMode === 'quick_create') {
            $rules['name'] = ['required', 'string', 'max:255'];
            $rules['crop_type_id'] = [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($schoolId): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    if (! CropType::forSchool($schoolId)->whereKey((int) $value)->exists()) {
                        $fail('Komoditas tanaman tidak ditemukan atau bukan milik sekolah Anda.');
                    }
                },
            ];
            $rules['plant'] = ['nullable', 'string', 'max:100'];
            $rules['soil_type_id'] = [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($schoolId): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    if (! SoilType::forSchool($schoolId)->whereKey((int) $value)->exists()) {
                        $fail('Jenis tanah tidak ditemukan atau bukan milik sekolah Anda.');
                    }
                },
            ];
            if ($plantingMode === 'crop' && $cropSelectionMode === 'custom_new') {
                $rules = array_merge($rules, $this->customCropValidationRules());
            }
        } else {
            $rules['media_id'] = [
                'required',
                'integer',
                Rule::exists('media', 'id')
                    ->where('school_id', $schoolId)
                    ->where('status', 'active')
                    ->where('uploaded_by', $user->id)
                    ->whereNull('device_id'),
            ];
        }

        $validated = $request->validate($rules, array_merge([
            'device_id.required' => 'Unit Trainer Kit wajib dipilih.',
            'device_id.exists' => 'Perangkat tidak ditemukan atau bukan milik sekolah Anda.',
            'media_slot.required' => 'Slot laci media wajib dipilih.',
            'media_slot.in' => 'Slot laci media harus berupa Media 1, Media 2, atau Media 3.',
            'media_id.required' => 'Pilih media tanam tersimpan yang akan dipasang kembali ke laci.',
            'media_id.exists' => 'Media tanam tersimpan tidak ditemukan, sedang terpasang di laci lain, atau bukan milik Anda.',
            'name.required' => 'Nama media tanam wajib diisi.',
        ], $this->customCropValidationMessages()));

        if ($assignMode === 'quick_create') {
            $hasSoil = ! empty($validated['soil_type_id']);
            $hasCrop = ! empty($validated['crop_type_id']);
            $hasPlantText = trim((string) ($validated['plant'] ?? '')) !== '';
            $hasCustomNew = $plantingMode === 'crop' && $cropSelectionMode === 'custom_new';
            if ($plantingMode === 'substrate_only' && ! $hasSoil) {
                throw ValidationException::withMessages([
                    'soil_type_id' => 'Pilih Jenis Tanah / Substrat untuk mode Uji Substrat.',
                ]);
            }
            if (! $hasSoil && ! $hasCrop && ! $hasPlantText && ! $hasCustomNew) {
                throw ValidationException::withMessages([
                    'soil_type_id' => 'Pilih minimal Substrat / Jenis Tanah atau 1 Komoditas Tanaman.',
                ]);
            }
        }

        $device = Device::where('school_id', $schoolId)
            ->where('is_active', true)
            ->findOrFail((int) $validated['device_id']);
        $mediaSlot = (int) $validated['media_slot'];
        $plantedAt = ! empty($validated['planted_at']) ? $validated['planted_at'] : null;
        $saveAsRecipe = false;
        $latestReading = $this->latestReadingForSchool($schoolId, (int) $device->id);

        DB::transaction(function () use ($assignMode, $plantingMode, $cropSelectionMode, $validated, $schoolId, $device, $mediaSlot, $plantedAt, $saveAsRecipe, $latestReading, $evaluator, $user): void {
            // Lepas penghuni laci tujuan sebelumnya tanpa mengganggu racikan atau laci lain.
            Media::query()
                ->where('school_id', $schoolId)
                ->where('device_id', $device->id)
                ->where('media_slot', $mediaSlot)
                ->when($assignMode === 'existing', fn ($q) => $q->where('id', '!=', (int) $validated['media_id']))
                ->update([
                    'device_id' => null,
                    'media_slot' => null,
                ]);

            if ($assignMode === 'quick_create') {
                $soilTypeId = ! empty($validated['soil_type_id']) ? (int) $validated['soil_type_id'] : null;
                $soilType = $soilTypeId ? SoilType::forSchool($schoolId)->find($soilTypeId) : null;

                if ($plantingMode === 'substrate_only') {
                    $commodity = ['crop_type_id' => null, 'crop_type' => null, 'plants' => []];
                } elseif ($cropSelectionMode === 'custom_new') {
                    $commodity = $this->resolveOrCreateCustomCrop($schoolId, $validated, $user);
                } else {
                    $plantList = trim((string) ($validated['plant'] ?? '')) !== '' ? [trim((string) $validated['plant'])] : [];
                    $commodity = $this->resolveCommoditySelection(
                        $schoolId,
                        ! empty($validated['crop_type_id']) ? (int) $validated['crop_type_id'] : null,
                        $plantList
                    );
                }

                $recipeId = null;
                if ($saveAsRecipe) {
                    $createdRecipe = MediaRecipe::create([
                        'school_id' => $schoolId,
                        'name' => $validated['name'],
                        'soil_type_id' => $soilTypeId,
                        'crop_type_id' => $commodity['crop_type_id'],
                        'plants' => $commodity['plants'],
                        'created_by' => $user->id,
                    ]);
                    $recipeId = $createdRecipe->id;
                }

                $previewMedia = new Media([
                    'school_id' => $schoolId,
                    'soil_type_id' => $soilTypeId,
                    'crop_type_id' => $commodity['crop_type_id'],
                    'plants' => $commodity['plants'],
                ]);
                $previewMedia->setRelation('soilType', $soilType);
                $previewMedia->setRelation('cropType', $commodity['crop_type']);
                $conditions = $evaluator->evaluateMedia($previewMedia, $latestReading);

                Media::create([
                    'school_id' => $schoolId,
                    'recipe_id' => $recipeId,
                    'name' => $validated['name'],
                    'device_id' => $device->id,
                    'media_slot' => $mediaSlot,
                    'status' => 'active',
                    'planted_at' => $plantedAt ?? now()->toDateString(),
                    'soil_type_id' => $soilTypeId,
                    'crop_type_id' => $commodity['crop_type_id'],
                    'plants' => $commodity['plants'],
                    'plants_condition' => $conditions,
                    'uploaded_by' => $user->id,
                ]);
            } else {
                // Mode 'existing' khusus Guru: pasang ulang media tersimpan milik Guru dengan HST (planted_at) yang terus berjalan.
                $targetMedia = Media::where('school_id', $schoolId)
                    ->where('uploaded_by', $user->id)
                    ->whereNull('device_id')
                    ->active()
                    ->with(['soilType', 'cropType.parent'])
                    ->findOrFail((int) $validated['media_id']);
                $conditions = $evaluator->evaluateMedia($targetMedia, $latestReading);

                $targetMedia->update([
                    'device_id' => $device->id,
                    'media_slot' => $mediaSlot,
                    'plants_condition' => $conditions,
                ]);
            }

            if ($device->active_media_slot === null) {
                $device->update(['active_media_slot' => $mediaSlot]);
            }
        });

        $redirectParams = $user->isSuperuser() ? ['school_id' => $schoolId] : [];

        return redirect()
            ->route('media.index', $redirectParams)
            ->with('media_tab', 'placements')
            ->with('success', "Racikan media berhasil dipasang ke {$device->code} (Media {$mediaSlot}).");
    }

    public function unassignSlot(Request $request): RedirectResponse
    {
        $this->authorize('manage', Media::class);
        $user = $request->user();
        $context = $this->resolveContext($request);

        if ($user->isSuperuser() && $request->filled('school_id')) {
            $schoolId = (int) $request->input('school_id');
        } else {
            $schoolId = (int) ($context->targetSchoolId ?? $user->effectiveSchoolId());
        }

        $validated = $request->validate([
            'device_id' => [
                'required',
                'integer',
                Rule::exists('devices', 'id')->where('school_id', $schoolId)->where('is_active', true),
            ],
            'media_slot' => ['required', 'integer', 'in:1,2,3'],
        ], [
            'device_id.required' => 'Perangkat Trainer Kit wajib ditentukan.',
            'device_id.exists' => 'Perangkat tidak ditemukan atau bukan milik sekolah Anda.',
            'media_slot.in' => 'Slot laci media harus berupa Media 1, Media 2, atau Media 3.',
        ]);

        $device = Device::where('school_id', $schoolId)->findOrFail((int) $validated['device_id']);
        $this->ensureTeacherActiveScheduleForMedia($request, (int) $device->id);
        $mediaSlot = (int) $validated['media_slot'];

        Media::query()
            ->where('school_id', $schoolId)
            ->where('device_id', $device->id)
            ->where('media_slot', $mediaSlot)
            ->update([
                'device_id' => null,
                'media_slot' => null,
            ]);

        if ((int) $device->active_media_slot === $mediaSlot) {
            $device->update(['active_media_slot' => null]);
        }

        $redirectParams = $user->isSuperuser() ? ['school_id' => $schoolId] : [];

        $savedMessage = $user->isGuru()
            ? "Laci Media {$mediaSlot} pada {$device->code} telah dikosongkan. Data tanaman tetap tersimpan dengan HST berjalan dan dapat dipasang kembali."
            : "Laci Media {$mediaSlot} pada {$device->code} telah dikosongkan.";

        return redirect()
            ->route('media.index', $redirectParams)
            ->with('media_tab', 'placements')
            ->with('success', $savedMessage);
    }

    public function activateSensorSlot(Request $request, SetActiveSensorSlotAction $action): RedirectResponse
    {
        $this->authorize('manage', Media::class);
        $user = $request->user();
        if (! in_array($user->role, ['superuser', 'admin', 'admin_sekolah', 'super_admin_sekolah'], true)) {
            abort(403, 'Perubahan laci aktif sensor fisik hanya dapat dilakukan melalui Mode Kiosk (PIN) atau Admin.');
        }

        $context = $this->resolveContext($request);

        if ($user->isSuperuser() && $request->filled('school_id')) {
            $schoolId = (int) $request->input('school_id');
        } else {
            $schoolId = (int) ($context->targetSchoolId ?? $user->effectiveSchoolId());
        }

        $validated = $request->validate([
            'device_id' => [
                'required',
                'integer',
                Rule::exists('devices', 'id')->where('school_id', $schoolId)->where('is_active', true),
            ],
            'media_slot' => ['nullable', 'integer', 'in:1,2,3'],
        ], [
            'device_id.required' => 'Perangkat Trainer Kit wajib ditentukan.',
            'device_id.exists' => 'Perangkat tidak ditemukan atau bukan milik sekolah Anda.',
            'media_slot.in' => 'Slot laci media harus berupa Media 1, Media 2, atau Media 3.',
        ]);

        $mediaSlot = ! empty($validated['media_slot']) ? (int) $validated['media_slot'] : null;
        $device = $action->execute($schoolId, (int) $validated['device_id'], $mediaSlot);

        $redirectParams = $user->isSuperuser() ? ['school_id' => $schoolId] : [];
        $message = $mediaSlot
            ? "Probe sensor {$device->code} kini diarahkan ke Media {$mediaSlot}. Pembacaan sensor live akan mengevaluasi laci ini."
            : "Penanda probe sensor pada {$device->code} telah dilepas.";

        return redirect()
            ->route('media.index', $redirectParams)
            ->with('media_tab', 'placements')
            ->with('success', $message);
    }

    public function harvest(Request $request, int $id, HarvestMediaAction $action): RedirectResponse
    {
        $media = Media::findOrFail($id);
        $this->authorize('manage', $media);
        $this->ensureTeacherActiveScheduleForMedia($request, $media->device_id);

        $schoolId = (int) $media->school_id;
        $action->execute($media);

        $redirectParams = $request->user()->isSuperuser() ? ['school_id' => $schoolId] : [];
        $redirectTab = in_array($request->input('_redirect_tab'), ['placements', 'catalog'], true)
            ? $request->input('_redirect_tab')
            : 'placements';

        return redirect()
            ->route('media.index', $redirectParams)
            ->with('media_tab', $redirectTab)
            ->with('success', "Siklus \"{$media->name}\" ditandai selesai / panen dan disimpan ke Arsip Siklus.");
    }

    private function resolveContext(Request $request): ResolvedSchoolContext
    {
        /** @var SchoolContextResolver $resolver */
        $resolver = app(SchoolContextResolver::class);

        return $resolver->resolve($request, $request->user());
    }

    private function resolveSchoolId(Request $request): int
    {
        $context = $this->resolveContext($request);

        if ($context->targetSchoolId !== null) {
            return (int) $context->targetSchoolId;
        }

        return (int) ($request->user()?->effectiveSchoolId() ?? School::query()->where('status', 'active')->orderBy('id')->value('id') ?? -1);
    }

    /** @return Collection<int, Device> */
    private function devicesForSchool(?int $schoolId)
    {
        if ($schoolId === null) {
            return Device::where('is_active', true)->orderBy('code')->get();
        }

        return Device::where('school_id', $schoolId)
            ->where('is_active', true)
            ->orderBy('code')
            ->get();
    }

    /** @return Collection<int, ActivitySchedule> */
    private function schedulesForSchool(?int $schoolId): Collection
    {
        return ActivitySchedule::with(['classroom:id,name', 'modulePracticum:id,meeting_number,title'])
            ->when($schoolId !== null, fn ($q) => $q->where('school_id', $schoolId))
            ->orderByDesc('activity_date')
            ->orderBy('start_time')
            ->limit(60)
            ->get();
    }

    private function latestReadingForSchool(int $schoolId, ?int $deviceId): ?TelemetryReading
    {
        if ($deviceId === null) {
            return null;
        }

        // Defense in depth: validate the device's tenant again before reading its telemetry.
        $device = Device::whereKey($deviceId)
            ->where('school_id', $schoolId)
            ->where('is_active', true)
            ->firstOrFail();

        return $device->telemetryReadings()->latest('recorded_at')->first();
    }

    /**
     * Build per-device and per-slot (1..3) occupancy summaries for media creation/editing dropdowns.
     *
     * @param  Collection<int, Device>  $devices
     * @return array<string, array<string, mixed>>
     */
    private function buildDeviceSlotSummaries(Collection $devices, ?int $schoolId): array
    {
        if ($devices->isEmpty()) {
            return [];
        }

        $deviceIds = $devices->pluck('id')->map(fn ($id) => (int) $id)->all();

        $plots = Media::query()
            ->active()
            ->whereIn('device_id', $deviceIds)
            ->when($schoolId !== null, fn ($q) => $q->where('school_id', $schoolId))
            ->orderByDesc('id')
            ->get(['id', 'device_id', 'media_slot', 'name', 'plants']);

        $byDevice = $plots->groupBy('device_id');
        $summaries = [];

        foreach ($devices as $device) {
            $devPlots = $byDevice->get($device->id, collect());
            $slots = [];
            $filledCount = 0;

            foreach ([1, 2, 3] as $slotNum) {
                $slotPlots = $devPlots->where('media_slot', $slotNum);
                $latest = $slotPlots->first();

                if ($latest) {
                    $filledCount++;
                    $plantsList = is_array($latest->plants) ? array_values($latest->plants) : [];
                    $plantsSummary = implode(', ', array_slice($plantsList, 0, 2));
                    if (count($plantsList) > 2) {
                        $plantsSummary .= ' +'.(count($plantsList) - 2);
                    }

                    $slots[(string) $slotNum] = [
                        'occupied' => true,
                        'media_id' => (int) $latest->id,
                        'media_name' => (string) $latest->name,
                        'plants_summary' => $plantsSummary,
                        'count' => $slotPlots->count(),
                    ];
                } else {
                    $slots[(string) $slotNum] = [
                        'occupied' => false,
                        'media_id' => null,
                        'media_name' => null,
                        'plants_summary' => null,
                        'count' => 0,
                    ];
                }
            }

            $generalCount = $devPlots->whereNull('media_slot')->count();

            if ($filledCount === 0 && $generalCount === 0) {
                $summaryLabel = 'Kosong (0/3 laci terisi)';
            } elseif ($filledCount === 0) {
                $summaryLabel = "0/3 laci · {$generalCount} plot umum";
            } elseif ($filledCount === 3) {
                $summaryLabel = 'Penuh (3/3 laci terisi)';
            } else {
                $emptyCount = 3 - $filledCount;
                $summaryLabel = "{$filledCount}/3 laci terisi ({$emptyCount} kosong)";
            }

            $summaries[(string) $device->id] = [
                'slots' => $slots,
                'general_count' => $generalCount,
                'filled_slots_count' => $filledCount,
                'summary_label' => $summaryLabel,
            ];
        }

        return $summaries;
    }

    /**
     * Return flat list of selectable CropType commodities for a school (global + school-specific, excluding category container groups).
     *
     * @return Collection<int, CropType>
     */
    private function selectableCropsForSchool(?int $schoolId): Collection
    {
        $containerIds = CropType::global()
            ->groups()
            ->get()
            ->filter(function (CropType $grp): bool {
                if ($grp->children()->exists()) {
                    return true;
                }

                return mb_strtolower(trim((string) $grp->name), 'UTF-8') === mb_strtolower(trim((string) $grp->category), 'UTF-8');
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return CropType::forSchool($schoolId)
            ->with('parent:id,name,category')
            ->when(! empty($containerIds), fn ($q) => $q->whereNotIn('id', $containerIds))
            ->orderBy('category')
            ->orderBy('is_global', 'desc')
            ->orderBy('name')
            ->get();
    }

    /**
     * Return category list with default sensor presets for 2-step Category -> Crop selection & "Lainnya" auto-fill.
     *
     * @return array<int, array<string, mixed>>
     */
    private function cropCategoryPresets(): array
    {
        $groups = CropType::global()
            ->groups()
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        $allCategories = $groups->pluck('category')
            ->merge(CropType::query()->distinct()->pluck('category'))
            ->map(fn ($c) => trim((string) $c))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $groupsByCategory = $groups->groupBy('category');

        return $allCategories->map(function (string $catName) use ($groupsByCategory): array {
            /** @var CropType|null $grp */
            $grp = $groupsByCategory->get($catName)?->first();

            return [
                'category' => $catName,
                'group_id' => $grp ? (int) $grp->id : null,
                'growing_days' => $grp?->growing_days ? (int) $grp->growing_days : 60,
                'optimal_ph_min' => (float) ($grp?->optimal_ph_min ?? 6.0),
                'optimal_ph_max' => (float) ($grp?->optimal_ph_max ?? 6.8),
                'optimal_moisture_min' => (float) ($grp?->optimal_moisture_min ?? 55),
                'optimal_moisture_max' => (float) ($grp?->optimal_moisture_max ?? 75),
                'optimal_ec_min' => (float) ($grp?->optimal_ec_min ?? 1500),
                'optimal_ec_max' => (float) ($grp?->optimal_ec_max ?? 2500),
                'optimal_temp_min' => (float) ($grp?->optimal_temp_min ?? 22),
                'optimal_temp_max' => (float) ($grp?->optimal_temp_max ?? 30),
                'optimal_n_min' => (float) ($grp?->optimal_n_min ?? 100),
                'optimal_n_max' => (float) ($grp?->optimal_n_max ?? 180),
                'optimal_p_min' => (float) ($grp?->optimal_p_min ?? 40),
                'optimal_p_max' => (float) ($grp?->optimal_p_max ?? 80),
                'optimal_k_min' => (float) ($grp?->optimal_k_min ?? 120),
                'optimal_k_max' => (float) ($grp?->optimal_k_max ?? 220),
            ];
        })->all();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function customCropValidationRules(): array
    {
        return [
            'custom_crop_name' => ['required', 'string', 'max:255'],
            'custom_crop_category' => ['required', 'string', 'max:100'],
            'custom_growing_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'custom_ph_min' => ['required', 'numeric', 'min:0', 'max:14'],
            'custom_ph_max' => ['required', 'numeric', 'min:0', 'max:14', 'gte:custom_ph_min'],
            'custom_moisture_min' => ['required', 'numeric', 'min:0', 'max:100'],
            'custom_moisture_max' => ['required', 'numeric', 'min:0', 'max:100', 'gte:custom_moisture_min'],
            'custom_ec_min' => ['required', 'numeric', 'min:0'],
            'custom_ec_max' => ['required', 'numeric', 'min:0', 'gte:custom_ec_min'],
            'custom_temp_min' => ['required', 'numeric'],
            'custom_temp_max' => ['required', 'numeric', 'gte:custom_temp_min'],
            'custom_n_min' => ['nullable', 'numeric', 'min:0'],
            'custom_n_max' => ['nullable', 'numeric', 'min:0'],
            'custom_p_min' => ['nullable', 'numeric', 'min:0'],
            'custom_p_max' => ['nullable', 'numeric', 'min:0'],
            'custom_k_min' => ['nullable', 'numeric', 'min:0'],
            'custom_k_max' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function customCropValidationMessages(): array
    {
        return [
            'custom_crop_name.required' => 'Nama tanaman baru wajib diisi.',
            'custom_crop_category.required' => 'Kategori tanaman wajib dipilih.',
            'custom_ph_max.gte' => 'Batas maksimal pH harus lebih besar atau sama dengan batas minimal.',
            'custom_moisture_max.gte' => 'Batas maksimal kelembapan harus lebih besar atau sama dengan batas minimal.',
            'custom_ec_max.gte' => 'Batas maksimal EC harus lebih besar atau sama dengan batas minimal.',
            'custom_temp_max.gte' => 'Batas maksimal suhu harus lebih besar atau sama dengan batas minimal.',
        ];
    }

    /**
     * Create (or reuse existing school-scoped) custom CropType when user selects "Lainnya (Tambah Tanaman Baru)".
     * Always sets is_global = false and school_id = $schoolId so Standar Nasional is never modified.
     *
     * @param  array<string, mixed>  $validated
     * @return array{crop_type_id: int|null, crop_type: CropType|null, plants: array<int, string>}
     */
    private function resolveOrCreateCustomCrop(int $schoolId, array $validated, ?User $user = null): array
    {
        $cropName = trim((string) ($validated['custom_crop_name'] ?? ''));
        $categoryName = trim((string) ($validated['custom_crop_category'] ?? 'Sayuran Buah'));

        $existingSchoolCrop = CropType::query()
            ->with('parent')
            ->where('is_global', false)
            ->where('school_id', $schoolId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($cropName, 'UTF-8')])
            ->first();

        if ($existingSchoolCrop) {
            return [
                'crop_type_id' => (int) $existingSchoolCrop->id,
                'crop_type' => $existingSchoolCrop,
                'plants' => [$existingSchoolCrop->name],
            ];
        }

        $parent = CropType::global()
            ->groups()
            ->where('category', $categoryName)
            ->first();

        $cropType = CropType::create([
            'parent_id' => $parent?->id,
            'school_id' => $schoolId,
            'is_global' => false,
            'name' => $cropName,
            'category' => $categoryName,
            'growing_days' => ! empty($validated['custom_growing_days']) ? (int) $validated['custom_growing_days'] : ($parent?->growing_days ?? 60),
            'optimal_ph_min' => $validated['custom_ph_min'],
            'optimal_ph_max' => $validated['custom_ph_max'],
            'optimal_moisture_min' => $validated['custom_moisture_min'],
            'optimal_moisture_max' => $validated['custom_moisture_max'],
            'optimal_ec_min' => $validated['custom_ec_min'],
            'optimal_ec_max' => $validated['custom_ec_max'],
            'optimal_temp_min' => $validated['custom_temp_min'],
            'optimal_temp_max' => $validated['custom_temp_max'],
            'optimal_n_min' => $validated['custom_n_min'] ?? $parent?->optimal_n_min ?? 100.0,
            'optimal_n_max' => $validated['custom_n_max'] ?? $parent?->optimal_n_max ?? 180.0,
            'optimal_p_min' => $validated['custom_p_min'] ?? $parent?->optimal_p_min ?? 40.0,
            'optimal_p_max' => $validated['custom_p_max'] ?? $parent?->optimal_p_max ?? 80.0,
            'optimal_k_min' => $validated['custom_k_min'] ?? $parent?->optimal_k_min ?? 120.0,
            'optimal_k_max' => $validated['custom_k_max'] ?? $parent?->optimal_k_max ?? 220.0,
        ]);

        if ($user) {
            AuditLog::create([
                'user_id' => $user->id,
                'actor_name' => $user->name,
                'actor_role' => $user->role,
                'action' => 'CROP_TYPE_CREATED',
                'details' => "Menambahkan varietas tanaman kustom sekolah melalui penempatan media: {$cropType->name} ({$cropType->category})",
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);
        }

        $cropType->setRelation('parent', $parent);

        return [
            'crop_type_id' => (int) $cropType->id,
            'crop_type' => $cropType,
            'plants' => [$cropType->name],
        ];
    }

    /**
     * Resolve explicit crop_type_id or legacy plants[] input into normalized 1-commodity attributes.
     *
     * @param  array<int, mixed>  $plantsInput
     * @return array{crop_type_id: int|null, crop_type: CropType|null, plants: array<int, string>}
     */
    private function resolveCommoditySelection(int $schoolId, ?int $cropTypeId, array $plantsInput): array
    {
        if ($cropTypeId) {
            $cropType = CropType::with('parent')
                ->forSchool($schoolId)
                ->findOrFail($cropTypeId);

            return [
                'crop_type_id' => (int) $cropType->id,
                'crop_type' => $cropType,
                'plants' => [$cropType->name],
            ];
        }

        $cleanPlants = array_values(array_unique(array_filter(array_map(
            static fn ($item) => trim((string) $item),
            $plantsInput
        ))));

        if (empty($cleanPlants)) {
            return [
                'crop_type_id' => null,
                'crop_type' => null,
                'plants' => [],
            ];
        }

        $firstPlant = $cleanPlants[0];
        $matchedCrop = CropType::with('parent')
            ->forSchool($schoolId)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($firstPlant, 'UTF-8')])
            ->orderByRaw('CASE WHEN is_global = false THEN 0 ELSE 1 END')
            ->first();

        return [
            'crop_type_id' => $matchedCrop ? (int) $matchedCrop->id : null,
            'crop_type' => $matchedCrop,
            'plants' => $cleanPlants,
        ];
    }

    /**
     * Ensure a guru has a currently running practicum schedule (and owns the scheduled device) before mutating media/slots.
     *
     * @return array<int, int>
     */
    private function ensureTeacherActiveScheduleForMedia(Request $request, ?int $deviceId = null): array
    {
        $user = $request->user();
        if (! $user || ! $user->isGuru()) {
            return [];
        }

        $allowedDeviceIds = app(ScheduleContextResolver::class)
            ->findActiveSchedulesForTeacher($user)
            ->pluck('device_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($allowedDeviceIds === []) {
            abort(403, 'Pengaturan media tanam pada laci hanya tersedia saat jadwal praktikum kelas Anda sedang berlangsung.');
        }

        if ($deviceId !== null && ! in_array($deviceId, $allowedDeviceIds, true)) {
            abort(403, 'Perangkat Trainer Kit ini tidak memiliki jadwal praktikum aktif untuk kelas bimbingan Anda.');
        }

        return $allowedDeviceIds;
    }
}
