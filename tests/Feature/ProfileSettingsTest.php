<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\School;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_when_accessing_profile(): void
    {
        $this->get('/profile')->assertRedirect('/login');
        $this->put('/profile', [])->assertRedirect('/login');
        $this->put('/profile/password', [])->assertRedirect('/login');
    }

    public function test_guru_can_view_and_update_own_profile_and_specialization(): void
    {
        $school = School::where('slug', 'smk-ppn-1-sukaraja')->firstOrFail();

        $guru = User::factory()->create([
            'school_id' => $school->id,
            'name' => 'Budi Santoso',
            'email' => 'budi@smk.test',
            'role' => User::ROLE_GURU,
        ]);

        UserProfile::create([
            'user_id' => $guru->id,
            'type' => 'guru',
            'identifier_number' => '198501012010011001',
            'department' => 'ATPH',
            'specialization' => 'Agribisnis',
            'trainer_certified' => true,
        ]);

        Classroom::create([
            'school_id' => $school->id,
            'name' => 'XI ATPH 1',
            'grade_level' => 'XI',
            'major' => 'ATPH',
            'academic_year' => '2026/2027',
            'homeroom_teacher_id' => $guru->id,
            'is_active' => true,
        ]);

        $response = $this->actingAs($guru)->get('/profile');
        $response->assertOk()
            ->assertSee('Pengaturan Profil')
            ->assertSee('198501012010011001')
            ->assertSee('XI ATPH 1')
            ->assertDontSee('Sertifikasi Trainer')
            ->assertDontSee('Bidang Keahlian');

        $updateResponse = $this->actingAs($guru)->put('/profile', [
            'name' => 'Budi Santoso, S.P.',
            'email' => 'budi.baru@smk.test',
            'current_password' => 'password',
            'phone' => '081234567890',
            'gender' => 'L',
        ]);

        $updateResponse->assertRedirect('/profile')
            ->assertSessionHas('success');

        $guru->refresh();
        $guru->load('profile');

        $this->assertSame('Budi Santoso, S.P.', $guru->name);
        $this->assertSame('budi.baru@smk.test', $guru->email);
        $this->assertSame('081234567890', $guru->profile->phone);
    }

    public function test_siswa_can_view_and_update_own_profile_without_privileged_escalation(): void
    {
        $school = School::where('slug', 'smk-ppn-1-sukaraja')->firstOrFail();

        $otherSchool = School::create([
            'npsn' => '20200099',
            'name' => 'SMK Lain',
            'slug' => 'smk-lain',
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'status' => 'active',
        ]);

        $siswa = User::factory()->create([
            'school_id' => $school->id,
            'name' => 'Siti Aminah',
            'email' => 'siti@smk.test',
            'role' => User::ROLE_SISWA,
        ]);

        UserProfile::create([
            'user_id' => $siswa->id,
            'type' => 'siswa',
            'identifier_number' => '0091122334',
            'class_grade' => 'XII ATPH 1',
            'assigned_kit_id' => 'BITANIC-TK-01',
        ]);

        $this->actingAs($siswa)->get('/profile')
            ->assertOk()
            ->assertSee('0091122334')
            ->assertSee('XII ATPH 1')
            ->assertSee('BITANIC-TK-01')
            ->assertDontSee('Bidang Keahlian / Spesialisasi');

        $response = $this->actingAs($siswa)->put('/profile', [
            'name' => 'Siti Aminah Putri',
            'email' => 'siti.putri@smk.test',
            'current_password' => 'password',
            'phone' => '085511223344',
            'gender' => 'P',
            // Attempt to tamper protected fields
            'role' => User::ROLE_SUPERUSER,
            'school_id' => $otherSchool->id,
            'identifier_number' => 'HACKED-999',
        ]);

        $response->assertRedirect('/profile')
            ->assertSessionHas('success');

        $siswa->refresh();
        $siswa->load('profile');

        $this->assertSame('Siti Aminah Putri', $siswa->name);
        $this->assertSame('siti.putri@smk.test', $siswa->email);
        $this->assertSame('085511223344', $siswa->profile->phone);
        // Protected fields must remain unchanged
        $this->assertSame(User::ROLE_SISWA, $siswa->role);
        $this->assertSame($school->id, $siswa->school_id);
        $this->assertSame('0091122334', $siswa->profile->identifier_number);
    }

    public function test_email_must_be_unique_across_users(): void
    {
        User::factory()->create([
            'email' => 'taken@smk.test',
            'role' => User::ROLE_GURU,
        ]);

        $siswa = User::factory()->create([
            'email' => 'siswa1@smk.test',
            'role' => User::ROLE_SISWA,
        ]);

        $response = $this->actingAs($siswa)->from('/profile')->put('/profile', [
            'name' => 'Siswa Satu',
            'email' => 'taken@smk.test',
        ]);

        $response->assertRedirect('/profile')
            ->assertSessionHasErrors('email');

        $this->assertSame('siswa1@smk.test', $siswa->fresh()->email);
    }

    public function test_user_can_update_own_password_with_valid_current_password(): void
    {
        $guru = User::factory()->create([
            'role' => User::ROLE_GURU,
            'password' => Hash::make('OldPass123'),
            'must_change_password' => false,
        ]);

        $wrongResponse = $this->actingAs($guru)->from('/profile')->put('/profile/password', [
            'current_password' => 'WrongPass123',
            'password' => 'NewPass456',
            'password_confirmation' => 'NewPass456',
        ]);

        $wrongResponse->assertRedirect('/profile')
            ->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('OldPass123', $guru->fresh()->password));

        $okResponse = $this->actingAs($guru)->from('/profile')->put('/profile/password', [
            'current_password' => 'OldPass123',
            'password' => 'NewPass456',
            'password_confirmation' => 'NewPass456',
        ]);

        $okResponse->assertRedirect('/profile')
            ->assertSessionHas('success');

        $guru->refresh();
        $this->assertTrue(Hash::check('NewPass456', $guru->password));
        $this->assertFalse($guru->must_change_password);
        $this->assertNotNull($guru->password_changed_at);
    }
}
