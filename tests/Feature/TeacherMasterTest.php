<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\School;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeacherMasterTest extends TestCase
{
    use RefreshDatabase;

    private School $schoolA;

    private School $schoolB;

    private User $superuser;

    private User $adminA;

    private User $adminB;

    private User $guruA;

    private User $guruB;

    private User $siswaA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->schoolA = School::create([
            'name' => 'SMK Negeri 1 Pertanian A',
            'slug' => 'smk-negeri-1-pertanian-a',
            'status' => 'active',
        ]);

        $this->schoolB = School::create([
            'name' => 'SMK Negeri 2 Pertanian B',
            'slug' => 'smk-negeri-2-pertanian-b',
            'status' => 'active',
        ]);

        $this->superuser = User::create([
            'name' => 'Global Superuser',
            'email' => 'superuser@bitanic.id',
            'password' => Hash::make('Secret123456!'),
            'role' => 'superuser',
            'school_id' => null,
            'is_active' => true,
        ]);

        $this->adminA = User::create([
            'name' => 'Admin Sekolah A',
            'email' => 'admin.a@smk.id',
            'password' => Hash::make('Secret123456!'),
            'role' => 'admin_sekolah',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);

        $this->adminB = User::create([
            'name' => 'Admin Sekolah B',
            'email' => 'admin.b@smk.id',
            'password' => Hash::make('Secret123456!'),
            'role' => 'admin_sekolah',
            'school_id' => $this->schoolB->id,
            'is_active' => true,
        ]);

        $this->guruA = User::create([
            'name' => 'Guru Pertanian A',
            'email' => 'guru.a@smk.id',
            'password' => Hash::make('Secret123456!'),
            'role' => 'guru',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);
        UserProfile::create([
            'user_id' => $this->guruA->id,
            'type' => 'guru',
            'identifier_number' => '198501012010011001',
            'specialization' => 'Hidroponik IoT',
        ]);

        $this->guruB = User::create([
            'name' => 'Guru Pertanian B',
            'email' => 'guru.b@smk.id',
            'password' => Hash::make('Secret123456!'),
            'role' => 'guru',
            'school_id' => $this->schoolB->id,
            'is_active' => true,
        ]);
        UserProfile::create([
            'user_id' => $this->guruB->id,
            'type' => 'guru',
            'identifier_number' => '199002022015022002',
            'specialization' => 'Sensor Tanah',
        ]);

        $this->siswaA = User::create([
            'name' => 'Siswa Praktikan A',
            'email' => 'siswa.a@smk.id',
            'password' => Hash::make('Secret123456!'),
            'role' => 'siswa',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);
    }

    public function test_admin_sekolah_can_view_teacher_master_page(): void
    {
        $response = $this->actingAs($this->adminA)->get(route('master.teachers.index'));

        $response->assertOk();
        $response->assertSee('Data Guru Pembimbing');
        $response->assertSee($this->guruA->name);
        $response->assertDontSee($this->guruB->name);
    }

    public function test_admin_sekolah_can_create_teacher(): void
    {
        $classroom = Classroom::create([
            'school_id' => $this->schoolA->id,
            'name' => 'XII ATPH 1',
            'department' => 'ATPH',
        ]);

        $response = $this->actingAs($this->adminA)->post(route('master.teachers.store'), [
            'name' => 'Guru Baru Sukses',
            'email' => 'guru.baru@smk.id',
            'identifier_number' => '199501012020011003',
            'phone' => '081234567899',
            'specialization' => 'Fertigasi Presisi',
            'classroom_id' => $classroom->id,
        ]);

        $response->assertRedirect(route('master.teachers.index'));
        $response->assertSessionHas('success');

        $user = User::where('email', 'guru.baru@smk.id')->first();
        $this->assertNotNull($user);
        $this->assertEquals($this->schoolA->id, $user->school_id);
        $this->assertEquals('guru', $user->role);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->is_active);

        $this->assertEquals('Fertigasi Presisi', $user->profile?->specialization);
        $this->assertEquals($classroom->id, $user->profile?->classroom_id);
    }

    public function test_admin_sekolah_cannot_update_teacher_from_another_school(): void
    {
        $response = $this->actingAs($this->adminA)->put(route('master.teachers.update', $this->guruB->id), [
            'name' => 'Hacked Teacher Name',
            'email' => 'guru.b@smk.id',
        ]);

        $response->assertStatus(403);
        $this->guruB->refresh();
        $this->assertEquals('Guru Pertanian B', $this->guruB->name);
    }

    public function test_admin_sekolah_can_update_own_school_teacher(): void
    {
        $response = $this->actingAs($this->adminA)->put(route('master.teachers.update', $this->guruA->id), [
            'name' => 'Guru A Updated',
            'email' => 'guru.a@smk.id',
            'identifier_number' => '198501012010011001',
            'specialization' => 'Aeroponik Modern',
        ]);

        $response->assertRedirect(route('master.teachers.index'));
        $this->guruA->refresh();
        $this->assertEquals('Guru A Updated', $this->guruA->name);
        $this->assertEquals('Aeroponik Modern', $this->guruA->profile->specialization);
    }

    public function test_admin_sekolah_can_toggle_teacher_active_status(): void
    {
        $this->assertTrue($this->guruA->is_active);

        $response = $this->actingAs($this->adminA)->patch(route('master.teachers.toggle-status', $this->guruA->id));
        $response->assertRedirect();
        $this->guruA->refresh();
        $this->assertFalse($this->guruA->is_active);

        $response2 = $this->actingAs($this->adminA)->patch(route('master.teachers.toggle-status', $this->guruA->id));
        $response2->assertRedirect();
        $this->guruA->refresh();
        $this->assertTrue($this->guruA->is_active);
    }

    public function test_admin_sekolah_cannot_toggle_teacher_from_another_school(): void
    {
        $response = $this->actingAs($this->adminA)->patch(route('master.teachers.toggle-status', $this->guruB->id));
        $response->assertStatus(403);
    }

    public function test_guru_and_siswa_cannot_access_teacher_master(): void
    {
        $this->actingAs($this->guruA)->get(route('master.teachers.index'))->assertStatus(403);
        $this->actingAs($this->siswaA)->get(route('master.teachers.index'))->assertStatus(403);
    }

    public function test_admin_sekolah_can_create_teacher_with_redirect_to_hub(): void
    {
        $targetHub = "/master/schools/{$this->schoolA->id}?tab=teachers&subtab=teachers";

        $response = $this->actingAs($this->adminA)->post(route('master.teachers.store'), [
            'name' => 'Guru Redirect Hub',
            'email' => 'guru.redirect@smk.id',
            'identifier_number' => '199101012020011004',
            'redirect_to' => $targetHub,
        ]);

        $response->assertRedirect($targetHub);
        $response->assertSessionHas('success');
    }

    public function test_admin_sekolah_can_create_teacher_with_same_host_absolute_redirect_to(): void
    {
        $targetUrl = "http://localhost:8000/master/schools/{$this->schoolA->id}?tab=teachers&subtab=teachers";

        $response = $this->actingAs($this->adminA)
            ->withServerVariables(['HTTP_HOST' => 'localhost:8000'])
            ->post(route('master.teachers.store', [], false), [
                'name' => 'Guru Localhost Hub',
                'email' => 'guru.localhost@smk.id',
                'identifier_number' => '199101012020011005',
                'redirect_to' => $targetUrl,
            ]);

        $response->assertRedirect($targetUrl);
    }

    public function test_external_open_redirect_is_rejected_on_teacher_create(): void
    {
        $response = $this->actingAs($this->adminA)->post(route('master.teachers.store'), [
            'name' => 'Guru Malicious Redirect',
            'email' => 'guru.malicious@smk.id',
            'identifier_number' => '199101012020011006',
            'redirect_to' => 'https://malicious-attacker.com/evil',
        ]);

        $response->assertRedirect(route('master.teachers.index'));
    }

    public function test_teacher_destroy_respects_redirect_to(): void
    {
        $guruToDelete = User::create([
            'name' => 'Guru Untuk Dihapus',
            'email' => 'guru.hapus@smk.id',
            'password' => Hash::make('Secret123456!'),
            'role' => 'guru',
            'school_id' => $this->schoolA->id,
            'is_active' => true,
        ]);

        $targetHub = "/master/schools/{$this->schoolA->id}?tab=teachers&subtab=teachers";

        $response = $this->actingAs($this->adminA)->delete(route('master.teachers.destroy', $guruToDelete->id), [
            'redirect_to' => $targetHub,
        ]);

        $response->assertRedirect($targetHub);
        $this->assertDatabaseMissing('users', ['id' => $guruToDelete->id]);
    }

    public function test_superuser_can_delete_homeroom_teacher_and_classroom_homeroom_is_unassigned(): void
    {
        $classroom = Classroom::create([
            'school_id' => $this->schoolA->id,
            'name' => 'X ATPH Wali',
            'department' => 'ATPH',
            'homeroom_teacher_id' => $this->guruA->id,
        ]);

        $this->assertEquals($this->guruA->id, $classroom->fresh()->homeroom_teacher_id);

        $response = $this->actingAs($this->superuser)->delete(route('master.teachers.destroy', $this->guruA->id));

        $response->assertRedirect(route('master.teachers.index', ['school_id' => $this->schoolA->id]));
        $this->assertDatabaseMissing('users', ['id' => $this->guruA->id]);
        $this->assertNull($classroom->fresh()->homeroom_teacher_id);
    }

    public function test_admin_sekolah_cannot_delete_homeroom_teacher(): void
    {
        $classroom = Classroom::create([
            'school_id' => $this->schoolA->id,
            'name' => 'X ATPH Wali Tetap',
            'department' => 'ATPH',
            'homeroom_teacher_id' => $this->guruA->id,
        ]);

        $response = $this->actingAs($this->adminA)->delete(route('master.teachers.destroy', $this->guruA->id));

        $response->assertSessionHasErrors('user');
        $this->assertDatabaseHas('users', ['id' => $this->guruA->id]);
        $this->assertEquals($this->guruA->id, $classroom->fresh()->homeroom_teacher_id);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('master.teachers.index'))->assertRedirect(route('login'));
    }

    public function test_admin_can_assign_and_sync_multiple_classrooms_to_one_teacher(): void
    {
        $class1 = Classroom::create([
            'school_id' => $this->schoolA->id,
            'name' => 'X ATPH 1',
            'department' => 'ATPH',
            'academic_year' => '2026/2027',
        ]);
        $class2 = Classroom::create([
            'school_id' => $this->schoolA->id,
            'name' => 'X ATPH 2',
            'department' => 'ATPH',
            'academic_year' => '2026/2027',
        ]);
        $class3 = Classroom::create([
            'school_id' => $this->schoolA->id,
            'name' => 'XI ATPH 1',
            'department' => 'ATPH',
            'academic_year' => '2026/2027',
        ]);

        $storeRes = $this->actingAs($this->adminA)->post(route('master.teachers.store'), [
            'school_id' => $this->schoolA->id,
            'name' => 'Guru Pembimbing Multi',
            'email' => 'pembimbing.multi@smk.id',
            'identifier_number' => '199201012020011007',
            'classroom_ids' => [$class1->id, $class2->id],
        ]);

        $storeRes->assertRedirect();
        $storeRes->assertSessionHasNoErrors();

        $teacher = User::where('email', 'pembimbing.multi@smk.id')->firstOrFail();
        $this->assertEquals($teacher->id, $class1->fresh()->homeroom_teacher_id);
        $this->assertEquals($teacher->id, $class2->fresh()->homeroom_teacher_id);
        $this->assertNull($class3->fresh()->homeroom_teacher_id);

        $updateRes = $this->actingAs($this->adminA)->put(route('master.teachers.update', $teacher->id), [
            'name' => 'Guru Pembimbing Multi',
            'email' => 'pembimbing.multi@smk.id',
            'identifier_number' => '199201012020011007',
            'sync_classrooms' => '1',
            'classroom_ids' => [$class2->id, $class3->id],
        ]);

        $updateRes->assertRedirect();
        $updateRes->assertSessionHasNoErrors();

        $this->assertNull($class1->fresh()->homeroom_teacher_id);
        $this->assertEquals($teacher->id, $class2->fresh()->homeroom_teacher_id);
        $this->assertEquals($teacher->id, $class3->fresh()->homeroom_teacher_id);
    }

    public function test_create_teacher_without_password_generates_random_password_not_equal_to_nip(): void
    {
        $nip = '198805122015011008';

        $response = $this->actingAs($this->adminA)->post(route('master.teachers.store'), [
            'name' => 'Guru Default Aman',
            'email' => 'guru.nip@smk.id',
            'identifier_number' => $nip,
        ]);

        $response->assertRedirect(route('master.teachers.index'));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('new_student_credential');

        $user = User::where('email', 'guru.nip@smk.id')->firstOrFail();
        $this->assertFalse(Hash::check($nip, $user->password));
        $this->assertTrue($user->must_change_password);

        $credential = session('new_student_credential');
        $this->assertSame('Kredensial Awal Guru (Sekali Lihat — Segera Catat/Bagikan)', $credential['title'] ?? null);
        $this->assertSame('NIP/NUPTK', $credential['identifier_label'] ?? null);
        $this->assertTrue(Hash::check((string) ($credential['password'] ?? ''), $user->password));
        $this->assertNotEmpty($credential['download_url'] ?? null);

        $dl = $this->actingAs($this->adminA)->get($credential['download_url']);
        $dl->assertOk();
        $dl->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $dl->getFile()->getContent());

        // One-time download consumed
        $this->actingAs($this->adminA)->get($credential['download_url'])->assertNotFound();
    }

    public function test_teacher_create_and_update_reject_password_matching_nip_or_weak_password(): void
    {
        $nip = '198805122015011099';

        $this->actingAs($this->adminA)->post(route('master.teachers.store'), [
            'name' => 'Guru Password NIP',
            'email' => 'guru.badnip@smk.id',
            'identifier_number' => $nip,
            'password' => $nip,
        ])->assertSessionHasErrors('password');

        $this->actingAs($this->adminA)->post(route('master.teachers.store'), [
            'name' => 'Guru Password Lemah',
            'email' => 'guru.weak@smk.id',
            'identifier_number' => $nip,
            'password' => 'password1',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['email' => 'guru.badnip@smk.id']);
        $this->assertDatabaseMissing('users', ['email' => 'guru.weak@smk.id']);

        $this->actingAs($this->adminA)->put(route('master.teachers.update', $this->guruA->id), [
            'name' => $this->guruA->name,
            'email' => $this->guruA->email,
            'identifier_number' => '198501012010011001',
            'password' => '198501012010011001',
        ])->assertSessionHasErrors('password');

        $this->actingAs($this->adminA)->put(route('master.teachers.update', $this->guruA->id), [
            'name' => $this->guruA->name,
            'email' => $this->guruA->email,
            'identifier_number' => '198501012010011001',
            'password' => 'lemah1234',
        ])->assertSessionHasErrors('password');
    }

    public function test_create_teacher_with_custom_password_uses_custom_password(): void
    {
        $customPassword = 'CustomPassword123!';

        $response = $this->actingAs($this->superuser)->post(route('master.teachers.store'), [
            'school_id' => $this->schoolA->id,
            'name' => 'Guru Custom Password',
            'email' => 'guru.custom@smk.id',
            'identifier_number' => '198905122015011009',
            'password' => $customPassword,
        ]);

        $response->assertRedirect(route('master.teachers.index', ['school_id' => $this->schoolA->id]));
        $response->assertSessionHasNoErrors();

        $user = User::where('email', 'guru.custom@smk.id')->firstOrFail();
        $this->assertTrue(Hash::check($customPassword, $user->password));
        $this->assertFalse(Hash::check('198905122015011009', $user->password));
        $this->assertTrue($user->must_change_password);
    }

    public function test_create_teacher_requires_identifier_number(): void
    {
        $response = $this->actingAs($this->adminA)->post(route('master.teachers.store'), [
            'name' => 'Guru Tanpa NIP',
            'email' => 'guru.nonip@smk.id',
        ]);

        $response->assertSessionHasErrors('identifier_number');
        $this->assertDatabaseMissing('users', ['email' => 'guru.nonip@smk.id']);
    }

    public function test_update_teacher_without_password_preserves_existing_password(): void
    {
        $response = $this->actingAs($this->adminA)->put(route('master.teachers.update', $this->guruA->id), [
            'name' => 'Guru A Tetap Password',
            'email' => 'guru.a@smk.id',
            'identifier_number' => '198501012010011001',
            'password' => '',
        ]);

        $response->assertRedirect(route('master.teachers.index'));
        $response->assertSessionHasNoErrors();

        $this->guruA->refresh();
        $this->assertTrue(Hash::check('Secret123456!', $this->guruA->password));
    }

    public function test_update_teacher_with_new_password_changes_password_and_forces_password_change(): void
    {
        $newPassword = 'NewTeacherPass99!';

        $response = $this->actingAs($this->superuser)->put(route('master.teachers.update', $this->guruA->id), [
            'name' => 'Guru A Password Baru',
            'email' => 'guru.a@smk.id',
            'identifier_number' => '198501012010011001',
            'password' => $newPassword,
        ]);

        $response->assertRedirect(route('master.teachers.index', ['school_id' => $this->schoolA->id]));
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('new_student_credential');

        $this->guruA->refresh();
        $this->assertTrue(Hash::check($newPassword, $this->guruA->password));
        $this->assertFalse(Hash::check('Secret123456!', $this->guruA->password));
        $this->assertTrue($this->guruA->must_change_password);
    }

    public function test_admin_sekolah_can_reset_teacher_password_and_cannot_reset_other_school(): void
    {
        $this->actingAs($this->adminA)
            ->post(route('master.teachers.reset-password', $this->guruB->id))
            ->assertForbidden();

        $response = $this->actingAs($this->adminA)
            ->post(route('master.teachers.reset-password', $this->guruA->id));

        $response->assertRedirect(route('master.teachers.index'));
        $response->assertSessionHas('new_student_credential');

        $this->guruA->refresh();
        $this->assertTrue($this->guruA->must_change_password);
        $this->assertFalse(Hash::check('Secret123456!', $this->guruA->password));

        $credential = session('new_student_credential');
        $this->assertTrue(Hash::check((string) ($credential['password'] ?? ''), $this->guruA->password));
        $this->assertNotEmpty($credential['download_url'] ?? null);

        $dl = $this->actingAs($this->adminA)->get($credential['download_url']);
        $dl->assertOk();
        $this->assertStringStartsWith('PK', $dl->getFile()->getContent());
    }

    public function test_export_pending_teacher_credentials_resets_only_unactivated_teachers_in_school(): void
    {
        $this->guruA->forceFill([
            'password' => Hash::make('TeacherActive1!'),
            'must_change_password' => false,
        ])->save();

        $pendingTeacherA = User::factory()->create([
            'school_id' => $this->schoolA->id,
            'email' => 'pending.guru@smk.id',
            'role' => 'guru',
            'password' => Hash::make('InitTeacher1!'),
            'must_change_password' => true,
        ]);
        UserProfile::create([
            'user_id' => $pendingTeacherA->id,
            'type' => 'guru',
            'identifier_number' => '199101012020011001',
        ]);

        $pendingTeacherB = User::factory()->create([
            'school_id' => $this->schoolB->id,
            'email' => 'pending.guru.b@smk.id',
            'role' => 'guru',
            'password' => Hash::make('InitTeacherB1!'),
            'must_change_password' => true,
        ]);
        UserProfile::create([
            'user_id' => $pendingTeacherB->id,
            'type' => 'guru',
            'identifier_number' => '199101012020011002',
        ]);

        $res = $this->actingAs($this->adminA)
            ->post(route('master.teachers.export-pending-credentials'));

        $res->assertOk();
        $res->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $res->getFile()->getContent());

        $this->guruA->refresh();
        $pendingTeacherA->refresh();
        $pendingTeacherB->refresh();

        $this->assertTrue(Hash::check('TeacherActive1!', $this->guruA->password));
        $this->assertFalse(Hash::check('InitTeacher1!', $pendingTeacherA->password));
        $this->assertTrue(Hash::check('InitTeacherB1!', $pendingTeacherB->password));
    }
}
