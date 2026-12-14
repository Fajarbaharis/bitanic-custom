<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use App\Services\SchoolContextService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolContextPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private function createLicensedSchool(string $npsn, string $name, string $slug): School
    {
        $school = School::create([
            'npsn' => $npsn,
            'name' => $name,
            'slug' => $slug,
            'status' => 'active',
        ]);

        SchoolLicense::create([
            'school_id' => $school->id,
            'license_number' => 'LIC-'.strtoupper($npsn),
            'status' => 'active',
            'activation_date' => now()->subMonth()->toDateString(),
            'expiration_date' => now()->addYear()->toDateString(),
        ]);

        return $school;
    }

    public function test_super_admin_sekolah_falls_back_to_first_school_then_remembers_last_active_school_after_relogin(): void
    {
        $schoolA = $this->createLicensedSchool('10100001', 'SMK A Pertanian', 'smk-a-pertanian');
        $schoolB = $this->createLicensedSchool('10100002', 'SMK B Pertanian', 'smk-b-pertanian');

        $superSchoolAdmin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN_SEKOLAH,
            'school_id' => null,
        ]);

        $service = app(SchoolContextService::class);

        // Before any prior switch, falls back to first active licensed school alphabetically (SMK A)
        $this->assertSame($schoolA->id, $service->getActiveSchoolId($superSchoolAdmin));

        // Switch to SMK B via endpoint
        $this->actingAs($superSchoolAdmin)
            ->post('/school-context/switch', ['school_id' => $schoolB->id])
            ->assertRedirect();

        $this->assertSame($schoolB->id, $superSchoolAdmin->fresh()->last_active_school_id);

        // Simulate logout / fresh session login
        session()->forget(SchoolContextService::SESSION_KEY);
        $superSchoolAdmin->refresh();

        $this->assertSame($schoolB->id, $service->getActiveSchoolId($superSchoolAdmin));
        $this->assertSame($schoolB->id, session(SchoolContextService::SESSION_KEY));
    }

    public function test_super_admin_sekolah_falls_back_when_last_active_school_becomes_inactive(): void
    {
        $schoolA = $this->createLicensedSchool('10100011', 'SMK A Aktif', 'smk-a-aktif');
        $schoolB = $this->createLicensedSchool('10100012', 'SMK B Nonaktif', 'smk-b-nonaktif');

        $superSchoolAdmin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN_SEKOLAH,
            'school_id' => null,
        ]);
        $superSchoolAdmin->forceFill(['last_active_school_id' => $schoolB->id])->save();

        // Deactivate SMK B
        $schoolB->update(['status' => 'inactive']);
        session()->forget(SchoolContextService::SESSION_KEY);

        $service = app(SchoolContextService::class);
        $this->assertSame($schoolA->id, $service->getActiveSchoolId($superSchoolAdmin->fresh()));
    }

    public function test_regular_admin_sekolah_cannot_switch_school_and_stays_locked_to_own_school(): void
    {
        $schoolA = $this->createLicensedSchool('10100021', 'SMK A Lock', 'smk-a-lock');
        $schoolB = $this->createLicensedSchool('10100022', 'SMK B Lock', 'smk-b-lock');

        $adminA = User::factory()->create([
            'role' => User::ROLE_ADMIN_SEKOLAH,
            'school_id' => $schoolA->id,
        ]);

        $this->actingAs($adminA)
            ->post('/school-context/switch', ['school_id' => $schoolB->id])
            ->assertForbidden();

        $this->assertNull($adminA->fresh()->last_active_school_id);
        $this->assertSame($schoolA->id, app(SchoolContextService::class)->getActiveSchoolId($adminA));
    }
}
