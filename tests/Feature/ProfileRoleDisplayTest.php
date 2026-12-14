<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileRoleDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_superuser_sees_platform_summary_without_gender_or_school_placeholder(): void
    {
        $school = School::factory()->create(['status' => 'active']);
        Device::factory()->create(['school_id' => $school->id, 'is_active' => true]);

        $superuser = User::factory()->create([
            'role' => User::ROLE_SUPERUSER,
            'school_id' => null,
        ]);

        $expectedSchools = School::where('status', 'active')->count().' / '.School::count().' sekolah';
        $expectedDevices = Device::count().' unit';

        $this->actingAs($superuser)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Administrator Pusat')
            ->assertSee('Platform Pusat (Nasional)')
            ->assertSee($expectedSchools)
            ->assertSee($expectedDevices)
            ->assertDontSee('Jenis Kelamin');

        $this->actingAs($superuser)
            ->put(route('profile.update'), [
                'name' => 'Operator Pusat',
                'email' => $superuser->email,
                'phone' => '081234567890',
            ])
            ->assertRedirect(route('profile.edit'));

        $profile = UserProfile::where('user_id', $superuser->id)->first();
        $this->assertNotNull($profile);
        $this->assertSame('081234567890', $profile->phone);
    }

    public function test_school_admin_sees_school_and_license_summary_without_gender(): void
    {
        $school = School::factory()->create(['name' => 'SMK Negeri 1 Subang', 'status' => 'active']);
        SchoolLicense::create([
            'school_id' => $school->id,
            'license_number' => 'LIC-TEST-01',
            'status' => SchoolLicense::STATUS_ACTIVE,
            'entitlement_type' => SchoolLicense::ENTITLEMENT_STANDARD,
            'start_date' => now()->subMonth()->toDateString(),
            'expiration_date' => now()->addMonths(6)->toDateString(),
        ]);

        $admin = User::factory()->create([
            'role' => User::ROLE_ADMIN_SEKOLAH,
            'school_id' => $school->id,
        ]);

        $this->actingAs($admin)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Admin Sekolah')
            ->assertSee('SMK Negeri 1 Subang')
            ->assertSee('Status Lisensi')
            ->assertDontSee('Jenis Kelamin');
    }

    public function test_guru_and_siswa_see_academic_context_without_gender(): void
    {
        $school = School::factory()->create(['name' => 'SMK Pertanian 1', 'status' => 'active']);

        $guru = User::factory()->create([
            'role' => User::ROLE_GURU,
            'school_id' => $school->id,
        ]);
        UserProfile::create([
            'user_id' => $guru->id,
            'type' => 'guru',
            'identifier_number' => '198801012015021001',
            'department' => 'ATPH',
        ]);

        $this->actingAs($guru)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Guru Pengampu')
            ->assertSee('NIP / NUPTK')
            ->assertSee('198801012015021001')
            ->assertDontSee('Jenis Kelamin');

        $siswa = User::factory()->create([
            'role' => User::ROLE_SISWA,
            'school_id' => $school->id,
        ]);
        UserProfile::create([
            'user_id' => $siswa->id,
            'type' => 'siswa',
            'identifier_number' => '0099887766',
            'assigned_kit_id' => 'TK-S1-01',
        ]);

        $this->actingAs($siswa)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Siswa Praktikum')
            ->assertSee('NIS / NISN')
            ->assertSee('0099887766')
            ->assertSee('TK-S1-01')
            ->assertDontSee('Jenis Kelamin');
    }
}
