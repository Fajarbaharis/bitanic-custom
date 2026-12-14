<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsSchoolSelectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_superuser_without_school_context_sees_school_selection_state(): void
    {
        School::create([
            'npsn' => '99000001',
            'name' => 'SMK Pertanian Seleksi A',
            'slug' => 'smk-pertanian-seleksi-a',
            'status' => 'active',
        ]);

        $superuser = User::factory()->create([
            'role' => User::ROLE_SUPERUSER,
            'school_id' => null,
            'is_active' => true,
        ]);

        $response = $this->actingAs($superuser)->get(route('settings.index'));

        $response->assertOk();
        $response->assertSee('Pengaturan Operasional Platform');
        $response->assertSee('Lingkup: Platform Pusat');
        $response->assertDontSee('<span>Simpan Pengaturan</span>', false);
    }

    public function test_superuser_without_school_context_and_no_active_schools_sees_empty_state(): void
    {
        School::query()->update(['status' => 'inactive']);

        $superuser = User::factory()->create([
            'role' => User::ROLE_SUPERUSER,
            'school_id' => null,
            'is_active' => true,
        ]);

        $response = $this->actingAs($superuser)->get(route('settings.index'));

        $response->assertOk();
        $response->assertSee('Pengaturan Operasional Platform');
        $response->assertSee('Lingkup: Platform Pusat');
        $response->assertDontSee('<span>Simpan Pengaturan</span>', false);
    }

    public function test_superuser_can_view_settings_after_selecting_active_school(): void
    {
        $school = School::create([
            'npsn' => '99000002',
            'name' => 'SMK Pertanian Seleksi B',
            'slug' => 'smk-pertanian-seleksi-b',
            'status' => 'active',
        ]);

        $superuser = User::factory()->create([
            'role' => User::ROLE_SUPERUSER,
            'school_id' => null,
            'is_active' => true,
        ]);

        $response = $this->actingAs($superuser)->get(route('settings.index', ['school_id' => $school->id]));

        $response->assertOk();
        $response->assertSee('SMK Pertanian Seleksi B');
        $response->assertSee('Simpan Pengaturan');
        $response->assertDontSee('Pilih sekolah untuk melanjutkan');
    }

    public function test_superuser_with_invalid_school_selection_gets_404(): void
    {
        $superuser = User::factory()->create([
            'role' => User::ROLE_SUPERUSER,
            'school_id' => null,
            'is_active' => true,
        ]);

        $this->actingAs($superuser)
            ->get(route('settings.index', ['school_id' => 999999]))
            ->assertNotFound();

        $this->actingAs($superuser)
            ->get(route('settings.index', ['school_id' => 'abc']))
            ->assertNotFound();
    }

    public function test_superuser_cannot_update_settings_without_selected_school(): void
    {
        $superuser = User::factory()->create([
            'role' => User::ROLE_SUPERUSER,
            'school_id' => null,
            'is_active' => true,
        ]);

        $response = $this->actingAs($superuser)->post(route('settings.update'), [
            'school_name' => 'Sekolah Uji',
            'academic_year' => '2026/2027',
            'semester' => 'Ganjil',
            'course_name' => 'ATPH',
            'lead_teacher' => 'Guru Uji',
            'thresholds' => [
                'minMoisture' => 40,
                'maxMoisture' => 80,
                'minPH' => 6.0,
                'maxPH' => 7.0,
                'minEC' => 1000,
                'maxEC' => 2000,
                'minNitrogen' => 50,
                'maxNitrogen' => 150,
            ],
        ]);

        $response->assertForbidden();
        $this->assertSame(0, SchoolSetting::query()->count());
        $this->assertSame(0, AuditLog::query()->count());
    }

    public function test_tenant_admin_without_school_association_is_rejected_with_clear_message(): void
    {
        $admin = User::factory()->make([
            'role' => User::ROLE_ADMIN_SEKOLAH,
            'school_id' => null,
            'is_active' => true,
        ]);
        $admin->saveQuietly();

        $this->actingAs($admin)
            ->get(route('settings.index'))
            ->assertForbidden()
            ->assertSee('belum terasosiasi ke sekolah aktif', false);
    }
}
