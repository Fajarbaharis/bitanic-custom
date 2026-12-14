<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CropType;
use App\Models\School;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CropTypeMasterController extends Controller
{
    /**
     * Display a listing of crop categories (Level 1) or crop varieties within a category (Level 2).
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', CropType::class);

        $user = $request->user() ?? Auth::user();
        if (! $user) {
            abort(401);
        }

        $search = trim((string) $request->query('q', ''));
        $category = trim((string) $request->query('category', ''));
        $tab = $request->query('tab', $request->query('origin') === 'school' ? 'school' : 'national');
        if (! in_array($tab, ['national', 'school'], true)) {
            $tab = 'national';
        }

        $schoolFilter = $request->query('school_id');

        // Identify category container rows (parent groups seeded or created as category containers)
        $cropGroups = CropType::query()
            ->global()
            ->groups()
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        $categoryContainerIds = $cropGroups
            ->filter(function (CropType $grp): bool {
                if ($grp->children()->exists()) {
                    return true;
                }

                return mb_strtolower(trim((string) $grp->name), 'UTF-8') === mb_strtolower(trim((string) $grp->category), 'UTF-8');
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $baseLeafQuery = function () use ($categoryContainerIds): Builder {
            return CropType::query()
                ->when(! empty($categoryContainerIds), fn (Builder $q) => $q->whereNotIn('id', $categoryContainerIds));
        };

        // Tab counts (leaf commodities only)
        $nationalCount = $baseLeafQuery()
            ->global()
            ->count();

        $schoolCountQuery = $baseLeafQuery()
            ->where('is_global', false);
        if ($user->isSuperuser()) {
            $schoolCountQuery->whereNotNull('school_id');
            if (! empty($schoolFilter)) {
                $schoolCountQuery->where('school_id', (int) $schoolFilter);
            }
        } else {
            $schoolCountQuery->where('school_id', $user->effectiveSchoolId());
        }
        $schoolCount = $schoolCountQuery->count();

        // Build all available categories & presets from global groups + any custom categories in leaf rows
        $allCategories = $cropGroups->pluck('category')
            ->merge($baseLeafQuery()->distinct()->pluck('category'))
            ->map(fn ($c) => trim((string) $c))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        // Category counts for the active tab
        $tabCountQuery = $baseLeafQuery();
        if ($tab === 'national') {
            $tabCountQuery->global();
        } else {
            $tabCountQuery->where('is_global', false);
            if ($user->isSuperuser()) {
                $tabCountQuery->whereNotNull('school_id');
                if (! empty($schoolFilter)) {
                    $tabCountQuery->where('school_id', (int) $schoolFilter);
                }
            } else {
                $tabCountQuery->where('school_id', $user->effectiveSchoolId());
            }
        }

        $countsByCategory = (clone $tabCountQuery)
            ->selectRaw('category, COUNT(*) as total')
            ->groupBy('category')
            ->pluck('total', 'category');

        $groupsByCategory = $cropGroups->groupBy('category');

        $categoryCards = $allCategories->map(function (string $catName) use ($countsByCategory, $groupsByCategory): array {
            /** @var CropType|null $primaryGroup */
            $primaryGroup = $groupsByCategory->get($catName)?->first();

            return [
                'category' => $catName,
                'group_id' => $primaryGroup ? (int) $primaryGroup->id : null,
                'group_name' => $primaryGroup?->name ?? $catName,
                'photo_url' => $primaryGroup?->photo_url,
                'count' => (int) ($countsByCategory->get($catName) ?? 0),
                'growing_days' => $primaryGroup?->growing_days ? (int) $primaryGroup->growing_days : 60,
                'ph_min' => (float) ($primaryGroup?->optimal_ph_min ?? 6.0),
                'ph_max' => (float) ($primaryGroup?->optimal_ph_max ?? 6.8),
                'ec_min' => (float) ($primaryGroup?->optimal_ec_min ?? 1500),
                'ec_max' => (float) ($primaryGroup?->optimal_ec_max ?? 2500),
                'temp_min' => (float) ($primaryGroup?->optimal_temp_min ?? 22),
                'temp_max' => (float) ($primaryGroup?->optimal_temp_max ?? 30),
                'moisture_min' => (float) ($primaryGroup?->optimal_moisture_min ?? 60),
                'moisture_max' => (float) ($primaryGroup?->optimal_moisture_max ?? 80),
                'n_min' => (float) ($primaryGroup?->optimal_n_min ?? 100),
                'n_max' => (float) ($primaryGroup?->optimal_n_max ?? 180),
                'p_min' => (float) ($primaryGroup?->optimal_p_min ?? 40),
                'p_max' => (float) ($primaryGroup?->optimal_p_max ?? 80),
                'k_min' => (float) ($primaryGroup?->optimal_k_min ?? 120),
                'k_max' => (float) ($primaryGroup?->optimal_k_max ?? 220),
                'description' => $primaryGroup?->description,
            ];
        })->values();

        // Level 1 = Category cards only; Level 2 = Crop items inside a selected category.
        $isLevel2 = $category !== '';

        if (! $isLevel2 && $search !== '') {
            $searchLower = mb_strtolower($search, 'UTF-8');
            $categoryCards = $categoryCards
                ->filter(function (array $card) use ($searchLower): bool {
                    $haystack = mb_strtolower(
                        implode(' ', [
                            (string) ($card['category'] ?? ''),
                            (string) ($card['group_name'] ?? ''),
                            (string) ($card['description'] ?? ''),
                        ]),
                        'UTF-8'
                    );

                    foreach (array_filter(preg_split('/\s+/', $searchLower)) as $token) {
                        if (! str_contains($haystack, $token)) {
                            return false;
                        }
                    }

                    return true;
                })
                ->values();
        }

        $viewMode = $request->query('view') === 'table' ? 'table' : 'card';
        $defaultPerPage = $viewMode === 'table' ? 10 : 12;

        // Main flat query for Level 2
        $query = $baseLeafQuery()
            ->with(['school', 'parent'])
            ->orderBy('category')
            ->orderBy('name');

        if ($tab === 'national') {
            $query->global();
        } else {
            if ($user->isSuperuser()) {
                $query->where('is_global', false)->whereNotNull('school_id');
                if (! empty($schoolFilter)) {
                    $query->where('school_id', (int) $schoolFilter);
                }
            } else {
                $query->where('is_global', false)->where('school_id', $user->effectiveSchoolId());
            }
        }

        if ($category !== '') {
            $query->where('category', $category);
        }

        if ($isLevel2 && $search !== '') {
            $tokens = array_filter(preg_split('/\s+/', $search));
            foreach ($tokens as $token) {
                $lowerToken = mb_strtolower($token, 'UTF-8');
                $like = "%{$lowerToken}%";
                $query->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(scientific_name, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(description, \'\')) LIKE ?', [$like]);
                });
            }
        }

        $cropTypes = $query->paginate($this->resolvePerPage($request, $defaultPerPage))->withQueryString();

        $schools = $user->isSuperuser()
            ? School::orderBy('name')->get(['id', 'name'])
            : collect();

        return view('pages.master.crop-types.index', [
            'cropTypes' => $cropTypes,
            'nationalGroups' => collect(),
            'cropGroups' => $cropGroups,
            'categoryCards' => $categoryCards,
            'isLevel2' => $isLevel2,
            'search' => $search,
            'selectedCategory' => $category,
            'categories' => $allCategories,
            'tab' => $tab,
            'nationalCount' => $nationalCount,
            'schoolCount' => $schoolCount,
            'schoolFilter' => $schoolFilter,
            'schools' => $schools,
            'user' => $user,
            'viewMode' => $viewMode,
        ]);
    }

    /**
     * Store a newly created crop type (or national category container) in master data.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', CropType::class);

        $user = $request->user() ?? Auth::user();
        if (! $user) {
            abort(401);
        }

        $isCategoryCreate = $user->isSuperuser() && $request->input('create_mode') === 'category';
        $isGlobal = $user->isSuperuser() && ($isCategoryCreate || $request->input('target_scope', 'national') === 'national');
        $schoolId = $isGlobal ? null : (int) ($user->isSuperuser() ? $request->input('school_id') : $user->effectiveSchoolId());

        if ($isCategoryCreate) {
            $validatedCat = $request->validate([
                'category_name' => [
                    'required',
                    'string',
                    'max:100',
                    Rule::unique('crop_types', 'name')->where(fn ($q) => $q->where('is_global', true)->orWhereNull('school_id')),
                ],
                'description' => ['nullable', 'string', 'max:1000'],
                'growing_days' => ['nullable', 'integer', 'min:1', 'max:365'],
                'optimal_ph_min' => ['nullable', 'numeric', 'min:0', 'max:14'],
                'optimal_ph_max' => ['nullable', 'numeric', 'min:0', 'max:14', 'gte:optimal_ph_min'],
                'optimal_ec_min' => ['nullable', 'numeric', 'min:0'],
                'optimal_ec_max' => ['nullable', 'numeric', 'min:0', 'gte:optimal_ec_min'],
                'optimal_temp_min' => ['nullable', 'numeric'],
                'optimal_temp_max' => ['nullable', 'numeric', 'gte:optimal_temp_min'],
                'optimal_moisture_min' => ['nullable', 'numeric', 'min:0', 'max:100'],
                'optimal_moisture_max' => ['nullable', 'numeric', 'min:0', 'max:100', 'gte:optimal_moisture_min'],
                'optimal_n_min' => ['nullable', 'numeric', 'min:0'],
                'optimal_n_max' => ['nullable', 'numeric', 'min:0'],
                'optimal_p_min' => ['nullable', 'numeric', 'min:0'],
                'optimal_p_max' => ['nullable', 'numeric', 'min:0'],
                'optimal_k_min' => ['nullable', 'numeric', 'min:0'],
                'optimal_k_max' => ['nullable', 'numeric', 'min:0'],
            ], [
                'category_name.required' => 'Nama kategori tanaman wajib diisi.',
                'category_name.unique' => 'Kategori dengan nama tersebut sudah tersedia.',
            ]);

            $catName = trim($validatedCat['category_name']);
            $catGroup = CropType::create([
                'parent_id' => null,
                'school_id' => null,
                'is_global' => true,
                'name' => $catName,
                'category' => $catName,
                'description' => ! empty($validatedCat['description']) ? trim($validatedCat['description']) : null,
                'growing_days' => ! empty($validatedCat['growing_days']) ? (int) $validatedCat['growing_days'] : 60,
                'optimal_ph_min' => $validatedCat['optimal_ph_min'] ?? 6.0,
                'optimal_ph_max' => $validatedCat['optimal_ph_max'] ?? 6.8,
                'optimal_ec_min' => $validatedCat['optimal_ec_min'] ?? 1500.0,
                'optimal_ec_max' => $validatedCat['optimal_ec_max'] ?? 2500.0,
                'optimal_temp_min' => $validatedCat['optimal_temp_min'] ?? 22.0,
                'optimal_temp_max' => $validatedCat['optimal_temp_max'] ?? 30.0,
                'optimal_moisture_min' => $validatedCat['optimal_moisture_min'] ?? 60.0,
                'optimal_moisture_max' => $validatedCat['optimal_moisture_max'] ?? 80.0,
                'optimal_n_min' => $validatedCat['optimal_n_min'] ?? 100.0,
                'optimal_n_max' => $validatedCat['optimal_n_max'] ?? 180.0,
                'optimal_p_min' => $validatedCat['optimal_p_min'] ?? 40.0,
                'optimal_p_max' => $validatedCat['optimal_p_max'] ?? 80.0,
                'optimal_k_min' => $validatedCat['optimal_k_min'] ?? 120.0,
                'optimal_k_max' => $validatedCat['optimal_k_max'] ?? 220.0,
            ]);

            AuditLog::create([
                'user_id' => $user->id,
                'actor_name' => $user->name,
                'actor_role' => $user->role,
                'action' => 'CROP_CATEGORY_CREATED',
                'details' => "Menambahkan kategori standar nasional tanaman: {$catGroup->category}",
                'ip_address' => request()->ip() ?? '127.0.0.1',
            ]);

            return redirect()
                ->route('master.crop-types.index', ['tab' => 'national'])
                ->with('success', "Kategori standar nasional '{$catGroup->category}' berhasil ditambahkan.");
        }

        // Name uniqueness rule scoped to tenancy
        $nameRule = Rule::unique('crop_types', 'name');
        if ($isGlobal) {
            $nameRule->where(fn ($q) => $q->where('is_global', true)->orWhereNull('school_id'));
        } else {
            $nameRule->where(fn ($q) => $q->where('school_id', $schoolId));
        }

        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer', Rule::exists('crop_types', 'id')->whereNull('parent_id')],
            'name' => ['required', 'string', 'max:255', $nameRule],
            'scientific_name' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:100'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp,jpg', 'max:2048'],
            'description' => ['nullable', 'string', 'max:1000'],
            'growing_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'optimal_ph_min' => ['nullable', 'numeric', 'min:0', 'max:14'],
            'optimal_ph_max' => ['nullable', 'numeric', 'min:0', 'max:14', 'gte:optimal_ph_min'],
            'optimal_ec_min' => ['nullable', 'numeric', 'min:0'],
            'optimal_ec_max' => ['nullable', 'numeric', 'min:0', 'gte:optimal_ec_min'],
            'optimal_temp_min' => ['nullable', 'numeric'],
            'optimal_temp_max' => ['nullable', 'numeric', 'gte:optimal_temp_min'],
            'optimal_moisture_min' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'optimal_moisture_max' => ['nullable', 'numeric', 'min:0', 'max:100', 'gte:optimal_moisture_min'],
            'optimal_n_min' => ['nullable', 'numeric', 'min:0'],
            'optimal_n_max' => ['nullable', 'numeric', 'min:0'],
            'optimal_p_min' => ['nullable', 'numeric', 'min:0'],
            'optimal_p_max' => ['nullable', 'numeric', 'min:0'],
            'optimal_k_min' => ['nullable', 'numeric', 'min:0'],
            'optimal_k_max' => ['nullable', 'numeric', 'min:0'],
        ]);

        $categoryName = trim((string) ($validated['category'] ?? ''));
        $parent = ! empty($validated['parent_id'])
            ? CropType::forSchool($schoolId)->groups()->find((int) $validated['parent_id'])
            : ($categoryName !== '' ? CropType::global()->groups()->where('category', $categoryName)->first() : null);

        $photoPath = null;
        if ($request->hasFile('photo') && $request->file('photo')->isValid()) {
            $photoPath = $request->file('photo')->store('master-data/crop-types', 'public');
        }

        $finalCategory = $categoryName !== '' ? $categoryName : (string) ($parent?->category ?? 'Sayuran Buah');

        $cropType = CropType::create([
            'parent_id' => $parent?->id,
            'school_id' => $schoolId,
            'is_global' => $isGlobal,
            'name' => trim($validated['name']),
            'scientific_name' => ! empty($validated['scientific_name']) ? trim($validated['scientific_name']) : null,
            'category' => $finalCategory,
            'photo_path' => $photoPath,
            'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
            'growing_days' => ! empty($validated['growing_days']) ? (int) $validated['growing_days'] : $parent?->growing_days,
            'optimal_ph_min' => $validated['optimal_ph_min'] ?? $parent?->optimal_ph_min ?? 6.0,
            'optimal_ph_max' => $validated['optimal_ph_max'] ?? $parent?->optimal_ph_max ?? 6.8,
            'optimal_ec_min' => $validated['optimal_ec_min'] ?? $parent?->optimal_ec_min ?? 1200.0,
            'optimal_ec_max' => $validated['optimal_ec_max'] ?? $parent?->optimal_ec_max ?? 2200.0,
            'optimal_temp_min' => $validated['optimal_temp_min'] ?? $parent?->optimal_temp_min ?? 20.0,
            'optimal_temp_max' => $validated['optimal_temp_max'] ?? $parent?->optimal_temp_max ?? 30.0,
            'optimal_moisture_min' => $validated['optimal_moisture_min'] ?? $parent?->optimal_moisture_min ?? 55.0,
            'optimal_moisture_max' => $validated['optimal_moisture_max'] ?? $parent?->optimal_moisture_max ?? 75.0,
            'optimal_n_min' => $validated['optimal_n_min'] ?? $parent?->optimal_n_min ?? 50.0,
            'optimal_n_max' => $validated['optimal_n_max'] ?? $parent?->optimal_n_max ?? 150.0,
            'optimal_p_min' => $validated['optimal_p_min'] ?? $parent?->optimal_p_min ?? 20.0,
            'optimal_p_max' => $validated['optimal_p_max'] ?? $parent?->optimal_p_max ?? 60.0,
            'optimal_k_min' => $validated['optimal_k_min'] ?? $parent?->optimal_k_min ?? 80.0,
            'optimal_k_max' => $validated['optimal_k_max'] ?? $parent?->optimal_k_max ?? 200.0,
        ]);

        AuditLog::create([
            'user_id' => $user->id,
            'actor_name' => $user->name,
            'actor_role' => $user->role,
            'action' => 'CROP_TYPE_CREATED',
            'details' => ($isGlobal ? 'Menambahkan master data tanaman standar nasional: ' : 'Menambahkan varietas tanaman kustom sekolah: ')
                ."{$cropType->name} ({$cropType->scientific_name})",
            'ip_address' => request()->ip() ?? '127.0.0.1',
        ]);

        $msg = $isGlobal
            ? "Master data jenis tanaman '{$cropType->name}' berhasil ditambahkan ke Standar Nasional."
            : "Varietas tanaman '{$cropType->name}' berhasil ditambahkan ke koleksi sekolah Anda.";

        $redirectParams = ['tab' => $isGlobal ? 'national' : 'school'];
        if ($request->filled('return_category')) {
            $redirectParams['category'] = $request->input('return_category');
        } else {
            $redirectParams['category'] = $cropType->category;
        }

        return redirect()->route('master.crop-types.index', $redirectParams)->with('success', $msg);
    }

    /**
     * Update an existing crop type.
     */
    public function update(Request $request, CropType $cropType): RedirectResponse
    {
        $this->authorize('update', $cropType);

        $nameRule = Rule::unique('crop_types', 'name')->ignore($cropType->id);
        if ($cropType->is_global || empty($cropType->school_id)) {
            $nameRule->where(fn ($q) => $q->where('is_global', true)->orWhereNull('school_id'));
        } else {
            $nameRule->where(fn ($q) => $q->where('school_id', $cropType->school_id));
        }

        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer', Rule::exists('crop_types', 'id')->whereNull('parent_id')],
            'name' => ['required', 'string', 'max:255', $nameRule],
            'scientific_name' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:100'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp,jpg', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            'growing_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'optimal_ph_min' => ['required', 'numeric', 'min:0', 'max:14'],
            'optimal_ph_max' => ['required', 'numeric', 'min:0', 'max:14', 'gte:optimal_ph_min'],
            'optimal_ec_min' => ['required', 'numeric', 'min:0'],
            'optimal_ec_max' => ['required', 'numeric', 'min:0', 'gte:optimal_ec_min'],
            'optimal_temp_min' => ['required', 'numeric'],
            'optimal_temp_max' => ['required', 'numeric', 'gte:optimal_temp_min'],
            'optimal_moisture_min' => ['required', 'numeric', 'min:0', 'max:100'],
            'optimal_moisture_max' => ['required', 'numeric', 'min:0', 'max:100', 'gte:optimal_moisture_min'],
            'optimal_n_min' => ['nullable', 'numeric', 'min:0'],
            'optimal_n_max' => ['nullable', 'numeric', 'min:0'],
            'optimal_p_min' => ['nullable', 'numeric', 'min:0'],
            'optimal_p_max' => ['nullable', 'numeric', 'min:0'],
            'optimal_k_min' => ['nullable', 'numeric', 'min:0'],
            'optimal_k_max' => ['nullable', 'numeric', 'min:0'],
        ]);

        $parentId = $request->has('parent_id')
            ? (! empty($validated['parent_id']) && (int) $validated['parent_id'] !== (int) $cropType->id ? (int) $validated['parent_id'] : null)
            : $cropType->parent_id;
        $parent = $parentId ? CropType::groups()->find($parentId) : null;

        $photoPath = $cropType->photo_path;

        if ($request->boolean('remove_photo')) {
            if ($cropType->photo_path && Storage::disk('public')->exists($cropType->photo_path)) {
                Storage::disk('public')->delete($cropType->photo_path);
            }
            $photoPath = null;
        }

        if ($request->hasFile('photo') && $request->file('photo')->isValid()) {
            if ($cropType->photo_path && Storage::disk('public')->exists($cropType->photo_path)) {
                Storage::disk('public')->delete($cropType->photo_path);
            }
            $photoPath = $request->file('photo')->store('master-data/crop-types', 'public');
        }

        $cropType->update([
            'parent_id' => $parent?->id,
            'name' => trim($validated['name']),
            'scientific_name' => ! empty($validated['scientific_name']) ? trim($validated['scientific_name']) : null,
            'category' => trim((string) ($validated['category'] ?? $parent?->category ?? $cropType->category)),
            'photo_path' => $photoPath,
            'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
            'growing_days' => ! empty($validated['growing_days']) ? (int) $validated['growing_days'] : null,
            'optimal_ph_min' => $validated['optimal_ph_min'],
            'optimal_ph_max' => $validated['optimal_ph_max'],
            'optimal_ec_min' => $validated['optimal_ec_min'],
            'optimal_ec_max' => $validated['optimal_ec_max'],
            'optimal_temp_min' => $validated['optimal_temp_min'],
            'optimal_temp_max' => $validated['optimal_temp_max'],
            'optimal_moisture_min' => $validated['optimal_moisture_min'],
            'optimal_moisture_max' => $validated['optimal_moisture_max'],
            'optimal_n_min' => $validated['optimal_n_min'] ?? $cropType->optimal_n_min,
            'optimal_n_max' => $validated['optimal_n_max'] ?? $cropType->optimal_n_max,
            'optimal_p_min' => $validated['optimal_p_min'] ?? $cropType->optimal_p_min,
            'optimal_p_max' => $validated['optimal_p_max'] ?? $cropType->optimal_p_max,
            'optimal_k_min' => $validated['optimal_k_min'] ?? $cropType->optimal_k_min,
            'optimal_k_max' => $validated['optimal_k_max'] ?? $cropType->optimal_k_max,
        ]);

        $tab = ($cropType->is_global || empty($cropType->school_id)) ? 'national' : 'school';
        $redirectParams = ['tab' => $tab];
        if (! $request->boolean('stay_level1')) {
            $redirectParams['category'] = $cropType->category;
        }

        return redirect()->route('master.crop-types.index', $redirectParams)
            ->with('success', "Data jenis tanaman '{$cropType->name}' berhasil diperbarui.");
    }

    /**
     * Delete a crop type from master data.
     */
    public function destroy(CropType $cropType): RedirectResponse
    {
        $this->authorize('delete', $cropType);

        if ($cropType->photo_path && Storage::disk('public')->exists($cropType->photo_path)) {
            Storage::disk('public')->delete($cropType->photo_path);
        }

        $tab = ($cropType->is_global || empty($cropType->school_id)) ? 'national' : 'school';
        $category = $cropType->category;
        $name = $cropType->name;
        $cropType->delete();

        $redirectParams = ['tab' => $tab];
        if (! empty($category)) {
            $redirectParams['category'] = $category;
        }

        return redirect()->route('master.crop-types.index', $redirectParams)
            ->with('success', "Jenis tanaman '{$name}' berhasil dihapus.");
    }

    /**
     * Upload, replace, or remove the photo of a Level-1 CropType category container.
     */
    public function updateCategoryPhoto(Request $request, CropType $cropType): RedirectResponse
    {
        $this->authorize('update', $cropType);

        $validated = $request->validate([
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp,jpg', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
            'tab' => ['nullable', 'string'],
        ]);

        $photoPath = $cropType->photo_path;

        if ($request->boolean('remove_photo')) {
            if ($cropType->photo_path && Storage::disk('public')->exists($cropType->photo_path)) {
                Storage::disk('public')->delete($cropType->photo_path);
            }
            $photoPath = null;
        }

        if ($request->hasFile('photo') && $request->file('photo')->isValid()) {
            if ($cropType->photo_path && Storage::disk('public')->exists($cropType->photo_path)) {
                Storage::disk('public')->delete($cropType->photo_path);
            }
            $photoPath = $request->file('photo')->store('master-data/crop-types', 'public');
        }

        $cropType->update(['photo_path' => $photoPath]);

        $tab = in_array($validated['tab'] ?? 'national', ['national', 'school'], true)
            ? $validated['tab']
            : 'national';

        return redirect()->route('master.crop-types.index', ['tab' => $tab])
            ->with('success', "Foto kategori '{$cropType->category}' berhasil diperbarui.");
    }
}
