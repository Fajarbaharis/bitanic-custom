<?php

namespace Tests\Feature;

use App\Models\ModulePracticum;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\SchoolLicenseTerm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ModulePdfViewerAndLicenseLockTest extends TestCase
{
    use RefreshDatabase;

    private School $activeSchool;

    private School $expiredSchool;

    private User $teacherActive;

    private User $schoolAdminActive;

    private User $studentActive;

    private User $teacherExpired;

    private User $studentExpired;

    protected function setUp(): void
    {
        parent::setUp();

        config(['license.enforcement_enabled' => true]);

        Storage::fake('public');

        // Active school with valid 365-day license
        $this->activeSchool = School::create([
            'npsn' => '20100001',
            'name' => 'SMK Pertanian Subur',
            'slug' => 'smk-pertanian-subur',
            'status' => 'active',
        ]);

        SchoolLicense::create([
            'school_id' => $this->activeSchool->id,
            'license_number' => 'LIC-ACTIVE-2026-365D',
            'entitlement_type' => SchoolLicense::ENTITLEMENT_FIRST_YEAR,
            'start_date' => now()->subDays(30)->toDateString(),
            'expiration_date' => now()->addDays(335)->toDateString(),
            'status' => SchoolLicense::STATUS_ACTIVE,
        ]);

        $this->teacherActive = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->activeSchool->id,
        ]);

        $this->schoolAdminActive = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->activeSchool->id,
        ]);

        $this->studentActive = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->activeSchool->id,
        ]);

        // Expired school whose 365-day license has lapsed
        $this->expiredSchool = School::create([
            'npsn' => '20100002',
            'name' => 'SMK Pertanian Kedaluwarsa',
            'slug' => 'smk-pertanian-kedaluwarsa',
            'status' => 'active',
        ]);

        SchoolLicense::create([
            'school_id' => $this->expiredSchool->id,
            'license_number' => 'LIC-EXPIRED-2025',
            'entitlement_type' => SchoolLicense::ENTITLEMENT_FIRST_YEAR,
            'start_date' => now()->subDays(400)->toDateString(),
            'expiration_date' => now()->subDays(35)->toDateString(),
            'status' => SchoolLicense::STATUS_EXPIRED,
        ]);

        SchoolLicenseTerm::create([
            'license_id' => $this->expiredSchool->license->id,
            'term_number' => 1,
            'term_type' => SchoolLicenseTerm::TYPE_INITIAL_INCLUDED,
            'start_date' => now()->subDays(400)->toDateString(),
            'expiration_date' => now()->subDays(35)->toDateString(),
            'status' => 'expired',
        ]);

        $this->teacherExpired = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->expiredSchool->id,
        ]);

        $this->studentExpired = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->expiredSchool->id,
        ]);
    }

    public function test_teacher_can_upload_pdf_when_creating_and_updating_module(): void
    {
        $pdfFile = UploadedFile::fake()->create('panduan_praktikum_atph.pdf', 500, 'application/pdf');

        $response = $this->actingAs($this->schoolAdminActive)->post('/modules', [
            'code' => 'MOD-TEST-01',
            'title' => 'Praktikum Sensor Modbus RS485 & Flow Rate',
            'description' => 'Panduan komprehensif praktikum monitoring irigasi presisi.',
            'target_class' => 'XI ATPH',
            'duration_minutes' => 90,
            'badge' => 'Pertanian 4.0',
            'order' => 13,
            'pdf_file' => $pdfFile,
        ]);

        $module = ModulePracticum::where('title', 'Praktikum Sensor Modbus RS485 & Flow Rate')->first();
        $this->assertNotNull($module);
        $response->assertRedirect(route('modules.show', $module->id));
        $this->assertNotNull($module->pdf_path);
        Storage::disk('public')->assertExists($module->pdf_path);

        // View show page and assert PDF viewer elements are present
        $showResponse = $this->actingAs($this->teacherActive)->get("/modules/{$module->id}");
        $showResponse->assertOk();
        $showResponse->assertSee('Materi Modul (PDF Viewer)');
        $showResponse->assertSee('Unduh PDF');
        $showResponse->assertSee(asset('storage/'.$module->pdf_path));
    }

    public function test_expired_school_license_locks_module_and_report_access(): void
    {
        // 1. Student with expired school license cannot access modules
        $responseModule = $this->actingAs($this->studentExpired)->get('/modules');
        $responseModule->assertRedirect(route('school.license.expired'));

        // 2. Teacher with expired school license cannot access reports
        $responseReport = $this->actingAs($this->teacherExpired)->get('/reports');
        $responseReport->assertRedirect(route('school.license.expired'));

        // 3. License expired page renders polite informative alert
        $responseExpiredPage = $this->actingAs($this->teacherExpired)->get(route('school.license.expired'));
        $responseExpiredPage->assertOk();
        $responseExpiredPage->assertSee('Masa Berlaku Lisensi Berakhir');
    }

    public function test_active_school_license_allows_module_and_report_access(): void
    {
        $responseModule = $this->actingAs($this->studentActive)->get('/modules');
        $responseModule->assertOk();

        $responseReport = $this->actingAs($this->teacherActive)->get('/reports');
        $responseReport->assertOk();
    }

    public function test_expired_school_license_locks_report_submission(): void
    {
        $module = ModulePracticum::create([
            'meeting_number' => 1,
            'title' => 'Modul Uji Laporan',
            'duration_minutes' => 60,
            'badge' => 'Uji',
            'is_global' => true,
        ]);

        $response = $this->actingAs($this->studentExpired)->post("/modules/{$module->id}/submit-report", [
            'answers' => ['q1' => 'Jawaban uji'],
        ]);

        $response->assertRedirect(route('school.license.expired'));
    }

    public function test_teacher_can_remove_existing_pdf_when_updating_module(): void
    {
        $pdfFile = UploadedFile::fake()->create('panduan_lama.pdf', 300, 'application/pdf');
        $storedPath = $pdfFile->store('modules', 'public');

        $module = ModulePracticum::create([
            'school_id' => $this->activeSchool->id,
            'is_global' => false,
            'created_by' => $this->teacherActive->id,
            'meeting_number' => 18,
            'title' => 'Modul Dengan PDF',
            'duration_minutes' => 90,
            'badge' => 'Hardware & K3',
            'pdf_path' => $storedPath,
        ]);

        Storage::disk('public')->assertExists($storedPath);

        $response = $this->actingAs($this->schoolAdminActive)->put(route('modules.update', $module->id), [
            'title' => 'Modul Tanpa PDF',
            'duration_minutes' => 90,
            'badge' => 'Hardware & K3',
            'remove_pdf' => '1',
        ]);

        $response->assertRedirect(route('modules.show', $module->id));
        $module->refresh();
        $this->assertNull($module->pdf_path);
        Storage::disk('public')->assertMissing($storedPath);
    }
}
