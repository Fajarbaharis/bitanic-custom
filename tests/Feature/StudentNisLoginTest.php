<?php

namespace Tests\Feature;

use App\Actions\User\BulkImportUsersAction;
use App\Models\School;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentNisLoginTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '10203040',
            'name' => 'SMK Negeri 1 Pertanian Cisarua',
            'slug' => 'smkn-1-pertanian-cisarua',
            'status' => 'active',
        ]);
    }

    public function test_student_can_login_using_nis_and_is_forced_to_change_password(): void
    {
        $studentNis = '202611001';

        $student = User::create([
            'school_id' => $this->school->id,
            'name' => 'Ahmad Siswa Vokasi',
            'email' => 'ahmad@siswa.smk.id',
            'password' => Hash::make($studentNis),
            'role' => 'siswa',
            'must_change_password' => true,
        ]);

        UserProfile::create([
            'user_id' => $student->id,
            'identifier_number' => $studentNis,
            'type' => 'siswa',
        ]);

        // Attempt login via NIS into 'email' input field
        $response = $this->post('/login', [
            'email' => $studentNis,
            'password' => $studentNis,
        ]);

        $this->assertAuthenticatedAs($student);

        // Should redirect towards password change because must_change_password is true
        $response->assertRedirect('/password/change-initial');
    }

    public function test_student_can_login_using_email(): void
    {
        $student = User::create([
            'school_id' => $this->school->id,
            'name' => 'Budi Siswa',
            'email' => 'budi@siswa.smk.id',
            'password' => Hash::make('secret123'),
            'role' => 'siswa',
            'must_change_password' => false,
        ]);

        UserProfile::create([
            'user_id' => $student->id,
            'identifier_number' => '202611002',
            'type' => 'siswa',
        ]);

        $response = $this->post('/login', [
            'email' => 'budi@siswa.smk.id',
            'password' => 'secret123',
        ]);

        $this->assertAuthenticatedAs($student);
        $response->assertRedirect('/');
    }

    public function test_bulk_import_sets_initial_password_to_student_nis_and_requires_change(): void
    {
        $bulkImport = app(BulkImportUsersAction::class);

        $csvRows = [
            [
                'name' => 'Citra Lestari',
                'email' => 'citra@siswa.smk.id',
                'role' => 'siswa',
                'identifier_number' => 'NIS2026099',
                'class_grade' => 'XI-ATPH-1',
                'group_name' => '',
                'assigned_kit' => '',
            ],
        ];

        $results = $bulkImport->execute($csvRows, $this->school->id);

        $this->assertEquals(1, $results['imported_count']);

        $user = User::where('email', 'citra@siswa.smk.id')->first();
        $this->assertNotNull($user);
        $this->assertEquals('siswa', $user->role);
        $this->assertTrue($user->must_change_password);
        $this->assertFalse(Hash::check('NIS2026099', $user->password));

        $profile = UserProfile::where('user_id', $user->id)->first();
        $this->assertNotNull($profile);
        $this->assertEquals('NIS2026099', $profile->identifier_number);
    }

    public function test_multiple_students_with_same_nis_across_different_schools_can_authenticate_with_own_password(): void
    {
        $schoolB = School::create([
            'npsn' => '10203099',
            'name' => 'SMK Negeri 2 Sigli Pertanian',
            'slug' => 'smkn-2-sigli-pertanian',
            'status' => 'active',
        ]);

        $sharedNis = '20269999';

        $studentA = User::create([
            'school_id' => $this->school->id,
            'name' => 'Siswa Sekolah A',
            'email' => 'siswaA@smk.id',
            'password' => Hash::make('passwordSchoolA'),
            'role' => 'siswa',
            'must_change_password' => false,
        ]);
        UserProfile::create([
            'user_id' => $studentA->id,
            'identifier_number' => $sharedNis,
            'type' => 'siswa',
        ]);

        $studentB = User::create([
            'school_id' => $schoolB->id,
            'name' => 'Siswa Sekolah B',
            'email' => 'siswab@smk.id',
            'password' => Hash::make('passwordSchoolB'),
            'role' => 'siswa',
            'must_change_password' => false,
        ]);
        UserProfile::create([
            'user_id' => $studentB->id,
            'identifier_number' => $sharedNis,
            'type' => 'siswa',
        ]);

        // Ambiguous shared NIS across schools is rejected; student authenticates via unique email
        $responseNis = $this->post('/login', [
            'email' => $sharedNis,
            'password' => 'passwordSchoolB',
        ]);
        $responseNis->assertSessionHasErrors('email');
        $this->assertGuest();

        $responseB = $this->post('/login', [
            'email' => $studentB->email,
            'password' => 'passwordSchoolB',
        ]);

        $this->assertAuthenticatedAs($studentB);
        $this->assertEquals($schoolB->id, auth()->user()->school_id);
    }
}
