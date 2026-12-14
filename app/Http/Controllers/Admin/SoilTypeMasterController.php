<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\School;
use App\Models\SoilType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SoilTypeMasterController extends Controller
{
    /**
     * Display a listing of soil types in master data.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', SoilType::class);

        $user = $request->user() ?? Auth::user();
        if (! $user) {
            abort(401);
        }

        $search = trim((string) $request->query('q', ''));
        $tab = $request->query('tab', $request->query('origin') === 'school' ? 'school' : 'national');
        if (! in_array($tab, ['national', 'school'], true)) {
            $tab = 'national';
        }

        $schoolFilter = $request->query('school_id');

        // Tab counts
        $nationalCount = SoilType::query()
            ->where(fn (Builder $q) => $q->where('is_global', true)->orWhereNull('school_id'))
            ->count();

        $schoolCountQuery = SoilType::query()->where('is_global', false);
        if ($user->isSuperuser()) {
            $schoolCountQuery->whereNotNull('school_id');
            if (! empty($schoolFilter)) {
                $schoolCountQuery->where('school_id', (int) $schoolFilter);
            }
        } else {
            $schoolCountQuery->where('school_id', $user->effectiveSchoolId());
        }
        $schoolCount = $schoolCountQuery->count();

        // Main Query
        $query = SoilType::query()->with('school')->orderBy('name');

        if ($tab === 'national') {
            $query->where(function (Builder $q) {
                $q->where('is_global', true)->orWhereNull('school_id');
            });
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

        if ($search !== '') {
            $tokens = array_filter(preg_split('/\s+/', $search));
            foreach ($tokens as $token) {
                $lowerToken = mb_strtolower($token, 'UTF-8');
                $like = "%{$lowerToken}%";
                $query->where(function ($q) use ($like) {
                    $q->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(code, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(description, \'\')) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(COALESCE(characteristics, \'\')) LIKE ?', [$like]);
                });
            }
        }

        $viewMode = $request->query('view') === 'table' ? 'table' : 'card';
        $defaultPerPage = $viewMode === 'table' ? 10 : 12;

        $soilTypes = $query->paginate($this->resolvePerPage($request, $defaultPerPage))->withQueryString();

        $schools = $user->isSuperuser()
            ? School::orderBy('name')->get(['id', 'name'])
            : collect();

        return view('pages.master.soil-types.index', [
            'soilTypes' => $soilTypes,
            'search' => $search,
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
     * Store a newly created soil type in master data.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', SoilType::class);

        $user = $request->user() ?? Auth::user();
        if (! $user) {
            abort(401);
        }

        $isGlobal = $user->isSuperuser() && $request->input('target_scope', 'national') === 'national';
        $schoolId = $isGlobal ? null : (int) ($user->isSuperuser() ? $request->input('school_id') : $user->effectiveSchoolId());

        $codeRule = Rule::unique('soil_types', 'code');
        if ($isGlobal) {
            $codeRule->where(fn ($q) => $q->where('is_global', true)->orWhereNull('school_id'));
        } else {
            $codeRule->where(fn ($q) => $q->where('school_id', $schoolId));
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50', $codeRule],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp,jpg', 'max:2048'],
            'description' => ['nullable', 'string', 'max:1000'],
            'characteristics' => ['nullable', 'string', 'max:1000'],
            'ideal_ph_min' => ['required', 'numeric', 'min:0', 'max:14'],
            'ideal_ph_max' => ['required', 'numeric', 'min:0', 'max:14', 'gte:ideal_ph_min'],
            'ideal_ec_min' => ['required', 'numeric', 'min:0'],
            'ideal_ec_max' => ['required', 'numeric', 'min:0', 'gte:ideal_ec_min'],
            'ideal_moisture_min' => ['required', 'numeric', 'min:0', 'max:100'],
            'ideal_moisture_max' => ['required', 'numeric', 'min:0', 'max:100', 'gte:ideal_moisture_min'],
        ]);

        $photoPath = null;
        if ($request->hasFile('photo') && $request->file('photo')->isValid()) {
            $photoPath = $request->file('photo')->store('master-data/soil-types', 'public');
        }

        $soilType = SoilType::create([
            'school_id' => $schoolId,
            'is_global' => $isGlobal,
            'name' => trim($validated['name']),
            'code' => ! empty($validated['code']) ? trim($validated['code']) : null,
            'photo_path' => $photoPath,
            'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
            'characteristics' => ! empty($validated['characteristics']) ? trim($validated['characteristics']) : null,
            'ideal_ph_min' => $validated['ideal_ph_min'],
            'ideal_ph_max' => $validated['ideal_ph_max'],
            'ideal_ec_min' => $validated['ideal_ec_min'],
            'ideal_ec_max' => $validated['ideal_ec_max'],
            'ideal_moisture_min' => $validated['ideal_moisture_min'],
            'ideal_moisture_max' => $validated['ideal_moisture_max'],
        ]);

        AuditLog::create([
            'user_id' => $user->id,
            'actor_name' => $user->name,
            'actor_role' => $user->role,
            'action' => 'SOIL_TYPE_CREATED',
            'details' => ($isGlobal ? 'Menambahkan master data jenis tanah standar nasional: ' : 'Menambahkan racikan media tanam/tanah kustom sekolah: ')
                ."{$soilType->name} ({$soilType->code})",
            'ip_address' => request()->ip() ?? '127.0.0.1',
        ]);

        $msg = $isGlobal
            ? "Master data jenis tanah '{$soilType->name}' berhasil ditambahkan ke Standar Nasional."
            : "Data jenis tanah '{$soilType->name}' berhasil ditambahkan ke koleksi sekolah Anda.";

        return redirect()->route('master.soil-types.index', ['tab' => $isGlobal ? 'national' : 'school'])->with('success', $msg);
    }

    /**
     * Update an existing soil type.
     */
    public function update(Request $request, SoilType $soilType): RedirectResponse
    {
        $this->authorize('update', $soilType);

        $codeRule = Rule::unique('soil_types', 'code')->ignore($soilType->id);
        if ($soilType->is_global || empty($soilType->school_id)) {
            $codeRule->where(fn ($q) => $q->where('is_global', true)->orWhereNull('school_id'));
        } else {
            $codeRule->where(fn ($q) => $q->where('school_id', $soilType->school_id));
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50', $codeRule],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp,jpg', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            'characteristics' => ['nullable', 'string', 'max:1000'],
            'ideal_ph_min' => ['required', 'numeric', 'min:0', 'max:14'],
            'ideal_ph_max' => ['required', 'numeric', 'min:0', 'max:14', 'gte:ideal_ph_min'],
            'ideal_ec_min' => ['required', 'numeric', 'min:0'],
            'ideal_ec_max' => ['required', 'numeric', 'min:0', 'gte:ideal_ec_min'],
            'ideal_moisture_min' => ['required', 'numeric', 'min:0', 'max:100'],
            'ideal_moisture_max' => ['required', 'numeric', 'min:0', 'max:100', 'gte:ideal_moisture_min'],
        ]);

        $photoPath = $soilType->photo_path;

        if ($request->boolean('remove_photo')) {
            if ($soilType->photo_path && Storage::disk('public')->exists($soilType->photo_path)) {
                Storage::disk('public')->delete($soilType->photo_path);
            }
            $photoPath = null;
        }

        if ($request->hasFile('photo') && $request->file('photo')->isValid()) {
            if ($soilType->photo_path && Storage::disk('public')->exists($soilType->photo_path)) {
                Storage::disk('public')->delete($soilType->photo_path);
            }
            $photoPath = $request->file('photo')->store('master-data/soil-types', 'public');
        }

        $soilType->update([
            'name' => trim($validated['name']),
            'code' => ! empty($validated['code']) ? trim($validated['code']) : null,
            'photo_path' => $photoPath,
            'description' => ! empty($validated['description']) ? trim($validated['description']) : null,
            'characteristics' => ! empty($validated['characteristics']) ? trim($validated['characteristics']) : null,
            'ideal_ph_min' => $validated['ideal_ph_min'],
            'ideal_ph_max' => $validated['ideal_ph_max'],
            'ideal_ec_min' => $validated['ideal_ec_min'],
            'ideal_ec_max' => $validated['ideal_ec_max'],
            'ideal_moisture_min' => $validated['ideal_moisture_min'],
            'ideal_moisture_max' => $validated['ideal_moisture_max'],
        ]);

        $tab = ($soilType->is_global || empty($soilType->school_id)) ? 'national' : 'school';

        return redirect()->route('master.soil-types.index', ['tab' => $tab])
            ->with('success', "Master data jenis tanah '{$soilType->name}' berhasil diperbarui.");
    }

    /**
     * Delete a soil type from master data.
     */
    public function destroy(SoilType $soilType): RedirectResponse
    {
        $this->authorize('delete', $soilType);

        if ($soilType->photo_path && Storage::disk('public')->exists($soilType->photo_path)) {
            Storage::disk('public')->delete($soilType->photo_path);
        }

        $tab = ($soilType->is_global || empty($soilType->school_id)) ? 'national' : 'school';
        $name = $soilType->name;
        $soilType->delete();

        return redirect()->route('master.soil-types.index', ['tab' => $tab])
            ->with('success', "Jenis tanah '{$name}' berhasil dihapus.");
    }
}
