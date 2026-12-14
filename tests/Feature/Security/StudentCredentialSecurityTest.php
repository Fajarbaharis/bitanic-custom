<?php

namespace Tests\Feature\Security;

use App\Models\Classroom;
use App\Models\School;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\Auth\InitialPasswordGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudentCredentialSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveSchool(string $name, string $npsn): School
    {
        return School::create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.$npsn,
            'npsn' => $npsn,
            'status' => 'active',
        ]);
    }

    private function createSchoolAdmin(School $school, string $email): User
    {
        return User::factory()->create([
            'school_id' => $school->id,
            'email' => $email,
            'role' => 'admin_sekolah',
            'is_active' => true,
            'must_change_password' => false,
        ]);
    }

    public function test_student_master_store_never_uses_nis_as_password_and_flashes_one_time_credential(): void
    {
        $school = $this->createActiveSchool('SMK Negeri 1', '10000001');
        $admin = $this->createSchoolAdmin($school, 'admin@smkn1.test');

        $response = $this->actingAs($admin)->post(route('master.students.store'), [
            'name' => 'Budi Santoso',
            'email' => 'budi@smkn1.test',
            'identifier_number' => '2026001',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('new_student_credential');

        $student = User::where('email', 'budi@smkn1.test')->firstOrFail();
        $this->assertTrue((bool) $student->must_change_password);
        $this->assertFalse(Hash::check('2026001', $student->password));
    }

    public function test_student_master_store_rejects_manual_password_equal_to_nis(): void
    {
        $school = $this->createActiveSchool('SMK Negeri 1', '10000001');
        $admin = $this->createSchoolAdmin($school, 'admin@smkn1.test');

        $response = $this->actingAs($admin)->post(route('master.students.store'), [
            'name' => 'Budi Santoso',
            'email' => 'budi2@smkn1.test',
            'identifier_number' => '20260012',
            'password' => '20260012',
        ]);

        $response->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'budi2@smkn1.test']);
    }

    public function test_classroom_direct_and_user_directory_never_use_nis_as_password(): void
    {
        $school = $this->createActiveSchool('SMK Negeri 2', '10000002');
        $admin = $this->createSchoolAdmin($school, 'admin@smkn2.test');
        $classroom = Classroom::create([
            'school_id' => $school->id,
            'name' => 'XI ATPH 1',
        ]);

        $this->actingAs($admin)->post(route('classes.students.storeDirect', $classroom->id), [
            'name' => 'Siti Aminah',
            'email' => 'siti@smkn2.test',
            'identifier_number' => '2026002',
        ])->assertRedirect()->assertSessionHas('new_student_credential');

        $siti = User::where('email', 'siti@smkn2.test')->firstOrFail();
        $this->assertFalse(Hash::check('2026002', $siti->password));

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Andi Wijaya',
            'email' => 'andi@smkn2.test',
            'role' => 'siswa',
            'identifier_number' => '2026003',
        ])->assertRedirect()->assertSessionHas('new_student_credential');

        $andi = User::where('email', 'andi@smkn2.test')->firstOrFail();
        $this->assertFalse(Hash::check('2026003', $andi->password));
    }

    public function test_bulk_import_generates_random_passwords_and_one_time_xlsx_download(): void
    {
        $school = $this->createActiveSchool('SMK Negeri 3', '10000003');
        $admin = $this->createSchoolAdmin($school, 'admin@smkn3.test');
        $otherAdmin = $this->createSchoolAdmin($school, 'other@smkn3.test');

        $response = $this->actingAs($admin)->postJson(route('users.import.execute'), [
            'default_role' => 'siswa',
            'rows' => [
                [
                    'name' => 'Zaki Pratama',
                    'email' => 'zaki@smkn3.test',
                    'role' => 'siswa',
                    'identifier_number' => '99887766',
                    'class_grade' => 'X ATPH 2',
                ],
                [
                    'name' => 'Ayu Lestari',
                    'email' => 'ayu@smkn3.test',
                    'role' => 'siswa',
                    'identifier_number' => '99887767',
                    'class_grade' => 'X ATPH 1',
                ],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('imported_count', 2);

        $downloadUrl = $response->json('credentials_download_url');
        $this->assertNotEmpty($downloadUrl);

        $zaki = User::where('email', 'zaki@smkn3.test')->firstOrFail();
        $ayu = User::where('email', 'ayu@smkn3.test')->firstOrFail();
        $this->assertFalse(Hash::check('99887766', $zaki->password));
        $this->assertFalse(Hash::check('99887767', $ayu->password));

        // Different admin cannot download someone else's token
        $this->actingAs($otherAdmin)->get($downloadUrl)->assertNotFound();

        // Creator can download once as .xlsx (PKZip header)
        $downloadResponse = $this->actingAs($admin)->get($downloadUrl);
        $downloadResponse->assertOk();
        $downloadResponse->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $binary = $downloadResponse->getFile()->getContent();
        $this->assertStringStartsWith('PK', $binary);

        // Second attempt fails (one-time token consumed)
        $this->actingAs($admin)->get($downloadUrl)->assertNotFound();
    }

    public function test_individual_student_password_reset_is_tenant_scoped_and_flashes_new_credential(): void
    {
        $schoolA = $this->createActiveSchool('SMK A', '10000004');
        $schoolB = $this->createActiveSchool('SMK B', '10000005');
        $adminA = $this->createSchoolAdmin($schoolA, 'admin@smka.test');
        $adminB = $this->createSchoolAdmin($schoolB, 'admin@smkb.test');

        $studentA = User::factory()->create([
            'school_id' => $schoolA->id,
            'email' => 'siswa@smka.test',
            'role' => 'siswa',
            'password' => Hash::make('OldSecret123'),
            'must_change_password' => false,
        ]);

        // Cross-school reset denied
        $this->actingAs($adminB)
            ->post(route('master.students.reset-password', $studentA->id))
            ->assertForbidden();

        // Same-school reset succeeds
        $this->actingAs($adminA)
            ->post(route('master.students.reset-password', $studentA->id))
            ->assertRedirect()
            ->assertSessionHas('new_student_credential');

        $studentA->refresh();
        $this->assertTrue((bool) $studentA->must_change_password);
        $this->assertFalse(Hash::check('OldSecret123', $studentA->password));
    }

    public function test_password_spraying_from_same_ip_is_throttled(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $res = $this->post('/login', [
                'login' => '20260'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'password' => '20260'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
            ]);
            $res->assertSessionHasErrors('email');
        }

        $throttled = $this->post('/login', [
            'login' => '20260999',
            'password' => '20260999',
        ]);
        $throttled->assertSessionHasErrors('email');
        $errors = session('errors')->get('email');
        $this->assertStringContainsString('Terlalu banyak percobaan login', $errors[0]);
    }

    public function test_duplicate_nis_across_schools_is_rejected_for_nis_login(): void
    {
        $schoolA = $this->createActiveSchool('SMK Alpha', '10000006');
        $schoolB = $this->createActiveSchool('SMK Beta', '10000007');

        $studentA = User::factory()->create([
            'school_id' => $schoolA->id,
            'email' => 's1@alpha.test',
            'role' => 'siswa',
            'password' => Hash::make('SharedPass123!'),
            'is_active' => true,
        ]);
        UserProfile::create(['user_id' => $studentA->id, 'type' => 'siswa', 'identifier_number' => '55555']);

        $studentB = User::factory()->create([
            'school_id' => $schoolB->id,
            'email' => 's2@beta.test',
            'role' => 'siswa',
            'password' => Hash::make('SharedPass123!'),
            'is_active' => true,
        ]);
        UserProfile::create(['user_id' => $studentB->id, 'type' => 'siswa', 'identifier_number' => '55555']);

        $response = $this->post('/login', [
            'login' => '55555',
            'password' => 'SharedPass123!',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_reset_default_nis_passwords_command_resets_only_matching_accounts(): void
    {
        $school = $this->createActiveSchool('SMK Command', '10000008');

        $vulnerable = User::factory()->create([
            'school_id' => $school->id,
            'email' => 'vuln@cmd.test',
            'role' => 'siswa',
            'password' => Hash::make('12345678'),
            'must_change_password' => true,
        ]);
        UserProfile::create(['user_id' => $vulnerable->id, 'type' => 'siswa', 'identifier_number' => '12345678']);

        $safe = User::factory()->create([
            'school_id' => $school->id,
            'email' => 'safe@cmd.test',
            'role' => 'siswa',
            'password' => Hash::make('CustomPass99!'),
            'must_change_password' => true,
        ]);
        UserProfile::create(['user_id' => $safe->id, 'type' => 'siswa', 'identifier_number' => '87654321']);

        $this->artisan('bitanic:reset-default-nis-passwords', ['--dry-run' => true])
            ->expectsOutputToContain('Ditemukan 1 akun dengan kata sandi awal masih sama dengan NIS/NIP (siswa: 1).')
            ->assertExitCode(0);

        $this->artisan('bitanic:reset-default-nis-passwords')
            ->expectsOutputToContain('Berhasil mereset 1 akun ke kata sandi acak baru (siswa: 1).')
            ->assertExitCode(0);

        $vulnerable->refresh();
        $safe->refresh();

        $this->assertFalse(Hash::check('12345678', $vulnerable->password));
        $this->assertTrue(Hash::check('CustomPass99!', $safe->password));
    }

    public function test_single_student_creation_provides_one_time_xlsx_download(): void
    {
        $school = $this->createActiveSchool('SMK Single', '10000009');
        $admin = $this->createSchoolAdmin($school, 'admin@single.test');

        $response = $this->actingAs($admin)->post(route('master.students.store'), [
            'name' => 'Rina Kartika',
            'email' => 'rina@single.test',
            'identifier_number' => '2026901',
        ]);

        $response->assertRedirect();
        $credential = session('new_student_credential');
        $this->assertNotEmpty($credential['download_url'] ?? null);

        $dl = $this->actingAs($admin)->get($credential['download_url']);
        $dl->assertOk();
        $dl->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $dl->getFile()->getContent());

        // One-time download consumed
        $this->actingAs($admin)->get($credential['download_url'])->assertNotFound();
    }

    public function test_export_pending_credentials_resets_only_unactivated_students_in_selected_class(): void
    {
        $school = $this->createActiveSchool('SMK Kelas', '10000010');
        $otherSchool = $this->createActiveSchool('SMK Lain', '10000011');
        $admin = $this->createSchoolAdmin($school, 'admin@kelas.test');
        $otherAdmin = $this->createSchoolAdmin($otherSchool, 'admin@lain.test');

        $classA = Classroom::create(['school_id' => $school->id, 'name' => 'XI ATPH 1']);
        $classB = Classroom::create(['school_id' => $school->id, 'name' => 'XI ATPH 2']);

        $pendingA = User::factory()->create([
            'school_id' => $school->id,
            'email' => 'pending-a@kelas.test',
            'role' => 'siswa',
            'password' => Hash::make('InitPassA1'),
            'must_change_password' => true,
        ]);
        UserProfile::create(['user_id' => $pendingA->id, 'type' => 'siswa', 'classroom_id' => $classA->id, 'identifier_number' => '111']);

        $activeA = User::factory()->create([
            'school_id' => $school->id,
            'email' => 'active-a@kelas.test',
            'role' => 'siswa',
            'password' => Hash::make('StudentOwnPass1!'),
            'must_change_password' => false,
        ]);
        UserProfile::create(['user_id' => $activeA->id, 'type' => 'siswa', 'classroom_id' => $classA->id, 'identifier_number' => '112']);

        $pendingB = User::factory()->create([
            'school_id' => $school->id,
            'email' => 'pending-b@kelas.test',
            'role' => 'siswa',
            'password' => Hash::make('InitPassB1'),
            'must_change_password' => true,
        ]);
        UserProfile::create(['user_id' => $pendingB->id, 'type' => 'siswa', 'classroom_id' => $classB->id, 'identifier_number' => '113']);

        // Cross-school classroom export forbidden
        $this->actingAs($otherAdmin)
            ->post(route('master.students.export-pending-credentials'), ['classroom_id' => (string) $classA->id])
            ->assertForbidden();

        // Export only classA
        $res = $this->actingAs($admin)
            ->post(route('master.students.export-pending-credentials'), ['classroom_id' => (string) $classA->id]);
        $res->assertOk();
        $res->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $res->getFile()->getContent());

        $pendingA->refresh();
        $activeA->refresh();
        $pendingB->refresh();

        $this->assertFalse(Hash::check('InitPassA1', $pendingA->password));
        $this->assertTrue(Hash::check('StudentOwnPass1!', $activeA->password));
        $this->assertTrue(Hash::check('InitPassB1', $pendingB->password));
    }

    public function test_reset_default_nis_command_detects_and_resets_guru_and_admin_sekolah_accounts(): void
    {
        $school = $this->createActiveSchool('SMK Multi Role', '10000012');

        $guruDefault = User::factory()->create([
            'school_id' => $school->id,
            'email' => 'guru.default@multi.test',
            'role' => 'guru',
            'password' => Hash::make('198801012015011001'),
            'must_change_password' => true,
        ]);
        UserProfile::create([
            'user_id' => $guruDefault->id,
            'type' => 'guru',
            'identifier_number' => '198801012015011001',
        ]);

        $adminDefault = User::factory()->create([
            'school_id' => $school->id,
            'email' => 'admin.default@multi.test',
            'role' => 'admin_sekolah',
            'password' => Hash::make('ADM-998877'),
            'must_change_password' => true,
        ]);
        UserProfile::create([
            'user_id' => $adminDefault->id,
            'type' => 'guru',
            'identifier_number' => 'ADM-998877',
        ]);

        $this->artisan('bitanic:reset-default-nis-passwords', ['--dry-run' => true])
            ->expectsOutputToContain('Ditemukan 2 akun')
            ->assertExitCode(0);

        $this->artisan('bitanic:reset-default-nis-passwords')
            ->expectsOutputToContain('Berhasil mereset 2 akun')
            ->assertExitCode(0);

        $guruDefault->refresh();
        $adminDefault->refresh();

        $this->assertFalse(Hash::check('198801012015011001', $guruDefault->password));
        $this->assertFalse(Hash::check('ADM-998877', $adminDefault->password));
        $this->assertTrue($guruDefault->must_change_password);
        $this->assertTrue($adminDefault->must_change_password);
    }

    public function test_user_directory_update_rejects_nip_or_weak_password_and_forces_password_change(): void
    {
        $school = $this->createActiveSchool('SMK Dir', '10000013');
        $admin = $this->createSchoolAdmin($school, 'admin@dir.test');

        $teacher = User::factory()->create([
            'school_id' => $school->id,
            'email' => 'guru@dir.test',
            'role' => 'guru',
            'password' => Hash::make('StrongTeacher1!'),
            'must_change_password' => false,
        ]);
        UserProfile::create([
            'user_id' => $teacher->id,
            'type' => 'guru',
            'identifier_number' => '199001012015011002',
        ]);

        $this->actingAs($admin)->put(route('users.update', $teacher->id), [
            'name' => $teacher->name,
            'email' => $teacher->email,
            'role' => 'guru',
            'identifier_number' => '199001012015011002',
            'password' => '199001012015011002',
        ])->assertSessionHasErrors('password');

        $this->actingAs($admin)->put(route('users.update', $teacher->id), [
            'name' => $teacher->name,
            'email' => $teacher->email,
            'role' => 'guru',
            'identifier_number' => '199001012015011002',
            'password' => 'weakpass',
        ])->assertSessionHasErrors('password');

        $this->actingAs($admin)->put(route('users.update', $teacher->id), [
            'name' => $teacher->name,
            'email' => $teacher->email,
            'role' => 'guru',
            'identifier_number' => '199001012015011002',
            'password' => 'RotatedPass99!',
        ])->assertSessionHasNoErrors()
            ->assertSessionHas('new_student_credential');

        $teacher->refresh();
        $this->assertTrue(Hash::check('RotatedPass99!', $teacher->password));
        $this->assertTrue($teacher->must_change_password);
    }

    public function test_one_time_credential_cache_stores_encrypted_payload_with_five_minute_ttl_and_owner_check(): void
    {
        $school = $this->createActiveSchool('SMK Cache Sec', '10000014');
        $owner = $this->createSchoolAdmin($school, 'owner@cache.test');
        $other = $this->createSchoolAdmin($school, 'other@cache.test');

        $secretPassword = 'SecretInitialPass99';
        $url = InitialPasswordGenerator::issueOneTimeDownloadUrl($owner->id, [[
            'classroom' => 'X ATPH 1',
            'name' => 'Siswa Rahasia',
            'email' => 'rahasia@cache.test',
            'identifier_number' => '2026999',
            'role' => 'siswa',
            'initial_password' => $secretPassword,
        ]]);

        $token = basename((string) parse_url($url, PHP_URL_PATH));
        $rawCached = Cache::get('import_credentials_'.$token);

        $this->assertIsString($rawCached);
        $this->assertStringNotContainsString($secretPassword, $rawCached);
        $this->assertStringNotContainsString('rahasia@cache.test', $rawCached);

        $decrypted = json_decode(Crypt::decryptString($rawCached), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($owner->id, $decrypted['user_id'] ?? null);
        $this->assertSame($secretPassword, $decrypted['credentials'][0]['initial_password'] ?? null);

        // Unauthorized user gets 404 without burning owner's token
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->assertNotNull(Cache::get('import_credentials_'.$token));

        // Token expires after 5 minutes
        $this->travel(6)->minutes();
        $this->actingAs($owner)->get($url)->assertNotFound();
    }

    public function test_reset_default_nis_command_export_sets_restrictive_file_permissions(): void
    {
        $school = $this->createActiveSchool('SMK Export Perm', '10000015');

        $vulnerable = User::factory()->create([
            'school_id' => $school->id,
            'email' => 'vuln@perm.test',
            'role' => 'siswa',
            'password' => Hash::make('20261111'),
            'must_change_password' => true,
        ]);
        UserProfile::create([
            'user_id' => $vulnerable->id,
            'type' => 'siswa',
            'identifier_number' => '20261111',
        ]);

        $tempDir = sys_get_temp_dir().'/bitanic_perm_test_'.Str::random(8);
        $exportPath = $tempDir.'/rekap.xlsx';

        try {
            $this->artisan('bitanic:reset-default-nis-passwords', ['--export' => $exportPath])
                ->assertExitCode(0);

            $this->assertFileExists($exportPath);
            $this->assertStringStartsWith('PK', (string) file_get_contents($exportPath));
            $this->assertSame(0600, fileperms($exportPath) & 0777);
        } finally {
            @unlink($exportPath);
            @rmdir($tempDir);
        }
    }

    public function test_known_good_ip_can_still_login_after_distributed_wrong_attempts_from_other_ips(): void
    {
        $school = $this->createActiveSchool('SMK Trusted IP', '10000016');
        $student = User::factory()->create([
            'school_id' => $school->id,
            'email' => 'siswa.trusted@smk.test',
            'role' => 'siswa',
            'password' => Hash::make('TrustedStudent99!'),
            'must_change_password' => false,
            'is_active' => true,
        ]);
        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'identifier_number' => '20267788',
        ]);

        // 1. Legitimate student logs in successfully from school lab IP (becomes known-good IP), then logs out
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->post('/login', [
                'login' => '20267788',
                'password' => 'TrustedStudent99!',
            ])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($student);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        // 2. Attackers from 10 distinct foreign IPs attempt wrong passwords against student's NIS
        for ($i = 1; $i <= 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "198.51.100.{$i}"])
                ->post('/login', [
                    'login' => '20267788',
                    'password' => 'WrongPassword1!',
                ])
                ->assertSessionHasErrors('email');
        }

        // 3. Another untrusted IP is blocked by global identifier limiter (10/15m) and recorded in AuditLog
        $blocked = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.99'])
            ->post('/login', [
                'login' => '20267788',
                'password' => 'TrustedStudent99!',
            ]);
        $blocked->assertSessionHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak percobaan login', session('errors')->get('email')[0]);
        $this->assertGuest();

        $this->assertDatabaseHas('audit_logs', [
            'school_id' => $school->id,
            'user_id' => $student->id,
            'action' => 'auth.login_lockout',
            'ip_address' => '198.51.100.99',
        ]);

        // 4. Legitimate student on known-good IP 203.0.113.10 can still log in seamlessly
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->post('/login', [
                'login' => '20267788',
                'password' => 'TrustedStudent99!',
            ])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($student);
    }

    public function test_excessive_wrong_attempts_even_from_trusted_ip_still_trigger_per_ip_lockout(): void
    {
        $school = $this->createActiveSchool('SMK Trusted Abuse', '10000017');
        $student = User::factory()->create([
            'school_id' => $school->id,
            'email' => 'siswa.abuse@smk.test',
            'role' => 'siswa',
            'password' => Hash::make('TrustedAbuse99!'),
            'must_change_password' => false,
            'is_active' => true,
        ]);
        UserProfile::create([
            'user_id' => $student->id,
            'type' => 'siswa',
            'identifier_number' => '20267799',
        ]);

        // Register 203.0.113.20 as trusted IP first
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.20'])
            ->post('/login', [
                'login' => '20267799',
                'password' => 'TrustedAbuse99!',
            ])
            ->assertRedirect(route('dashboard'));
        $this->post('/logout');

        // 5 wrong attempts from the same trusted IP still trigger per-(identifier|IP) lockout
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.20'])
                ->post('/login', [
                    'login' => '20267799',
                    'password' => 'BadAttempt1!',
                ])
                ->assertSessionHasErrors('email');
        }

        $blocked = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.20'])
            ->post('/login', [
                'login' => '20267799',
                'password' => 'TrustedAbuse99!',
            ]);
        $blocked->assertSessionHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak percobaan login', session('errors')->get('email')[0]);
        $this->assertGuest();

        $this->assertDatabaseHas('audit_logs', [
            'school_id' => $school->id,
            'user_id' => $student->id,
            'action' => 'auth.login_lockout',
            'ip_address' => '203.0.113.20',
        ]);
    }
}
