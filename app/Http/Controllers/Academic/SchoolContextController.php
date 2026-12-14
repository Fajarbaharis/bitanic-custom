<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Services\SchoolContextService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SchoolContextController extends Controller
{
    public function __construct(
        private readonly SchoolContextService $schoolContextService
    ) {}

    public function switch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'school_id' => ['required', 'integer', 'exists:schools,id'],
        ]);

        $school = $this->schoolContextService->switchSchool(
            $request->user(),
            (int) $validated['school_id']
        );

        return redirect()->back()->with('success', "Berpindah ke konteks sekolah: {$school->name}");
    }
}
