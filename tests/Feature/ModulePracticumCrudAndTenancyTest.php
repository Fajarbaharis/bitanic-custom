<?php

namespace Tests\Feature;

use App\Models\ActivitySchedule;
use App\Models\ModulePracticum;
use App\Models\School;
use App\Models\StudentReport;
use App\Models\User;
use Database\Seeders\ModulePracticumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModulePracticumCrudAndTenancyTest extends TestCase
{
    use RefreshDatabase;

    private School $schoolA;

    private School $schoolB;

    private User $adminA;

    private User $adminB;

    private User $teacherA;

    private User $teacherB;

    private User $studentA;

    private User $studentB;

    private User $superuser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ModulePracticumSeeder::class);

        $this->schoolA = School::create([
            'npsn' => '20201111',
            'name' => 'SMK Pertanian A',
            'slug' => 'smk-pertanian-a',
            'status' => 'active',
        ]);

        $this->schoolB = School::create([
            'npsn' => '20202222',
            'name' => 'SMK Pertanian B',
            'slug' => 'smk-pertanian-b',
            'status' => 'active',
        ]);

        $this->adminA = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->schoolA->id,
            'name' => 'Admin Sekolah A',
            'email' => 'admin.a@smk-a.sch.id',
        ]);

        $this->adminB = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->schoolB->id,
            'name' => 'Admin Sekolah B',
            'email' => 'admin.b@smk-b.sch.id',
        ]);

        $this->teacherA = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->schoolA->id,
            'name' => 'Guru A',
            'email' => 'guru.a@smk-a.sch.id',
        ]);

        $this->teacherB = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->schoolB->id,
            'name' => 'Guru B',
            'email' => 'guru.b@smk-b.sch.id',
        ]);

        $this->studentA = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->schoolA->id,
            'name' => 'Siswa A',
            'email' => 'siswa.a@smk-a.sch.id',
        ]);

        $this->studentB = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->schoolB->id,
            'name' => 'Siswa B',
            'email' => 'siswa.b@smk-b.sch.id',
        ]);

        $this->superuser = User::factory()->create([
            'role' => 'superuser',
            'name' => 'Super User',
            'email' => 'super@bitanic.id',
        ]);
    }

    public function test_guest_is_redirected_to_login_from_modules_catalog_and_detail(): void
    {
        $response = $this->get(route('modules.index'));
        $response->assertRedirect(route('login'));

        $globalModule = ModulePracticum::where('is_global', true)->firstOrFail();
        $detailResponse = $this->get(route('modules.show', $globalModule->id));
        $detailResponse->assertRedirect(route('login'));
    }

    public function test_guest_cannot_access_create_form_or_submit_custom_module(): void
    {
        $createResponse = $this->get(route('modules.create'));
        $createResponse->assertRedirect(route('login'));

        $storeResponse = $this->post(route('modules.store'), [
            'title' => 'Modul Ilegal Guest',
            'duration_minutes' => 120,
            'badge' => 'Ilegal',
        ]);
        $storeResponse->assertRedirect(route('login'));
    }

    public function test_school_admin_can_create_custom_module_for_own_school_and_guru_is_read_only(): void
    {
        $this->actingAs($this->teacherA)->get(route('modules.create'))->assertStatus(403);
        $this->actingAs($this->teacherA)->post(route('modules.store'), [
            'title' => 'Modul Guru Ditolak',
            'duration_minutes' => 120,
            'badge' => 'Agronomi',
        ])->assertStatus(403);

        $response = $this->actingAs($this->adminA)->post(route('modules.store'), [
            'title' => 'Eksperimen Pemupukan Organik Cair Lokal',
            'subtitle' => 'Pembuatan POC Berbasis Limbah Pasar dan Uji EC Terukur',
            'meeting_number' => 13,
            'duration_minutes' => 180,
            'badge' => 'Agronomi & Pupuk',
            'capaian_pembelajaran' => 'Peserta didik mampu meracik POC dan mengukur kenaikan EC tanah.',
            'tujuan_pembelajaran' => ['Membuat starter fermentasi', 'Mengukur nilai EC larutan POC'],
            'alat_bahan' => ['Ember fermentasi 20L', 'BITANIC Trainer Kit Probe EC'],
            'theory_summary' => 'Fermentasi anaerobik melepaskan ion mineral terlarut yang terbaca sebagai konduktivitas listrik.',
            'wiring_pinout' => [
                ['pin' => 'RS485_A', 'port' => 'TB2', 'component' => 'MAX485', 'functionDesc' => 'Komunikasi data'],
            ],
            'steps' => [
                ['stepNumber' => 1, 'title' => 'Pencampuran Bahan', 'instruction' => 'Campurkan EM4, tetes tebu, dan limbah sayur.'],
            ],
            'rubric' => [
                [
                    'id' => 'r1',
                    'name' => 'Presisi Takaran Formula',
                    'weight' => 100,
                    'criteria' => [
                        'score4' => 'Formula presisi dan higienis',
                        'score3' => 'Formula tepat dengan bimbingan',
                        'score2' => 'Takaran kurang presisi',
                        'score1' => 'Gagal fermentasi',
                    ],
                ],
            ],
            'lks_questions' => [
                ['id' => 'q1', 'question' => 'Berapa nilai EC larutan POC pada hari ke-3?'],
            ],
        ]);

        $customModule = ModulePracticum::where('title', 'Eksperimen Pemupukan Organik Cair Lokal')->first();
        $this->assertNotNull($customModule);
        $this->assertEquals($this->schoolA->id, $customModule->school_id);
        $this->assertFalse($customModule->is_global);
        $this->assertEquals($this->adminA->id, $customModule->created_by);
        $this->assertEquals(13, $customModule->meeting_number);

        $response->assertRedirect(route('modules.show', $customModule->id));
        $response->assertSessionHas('success');
    }

    public function test_student_and_teacher_from_other_school_cannot_access_custom_module_idor(): void
    {
        // Buat modul kustom milik Sekolah A
        $moduleA = ModulePracticum::create([
            'school_id' => $this->schoolA->id,
            'is_global' => false,
            'created_by' => $this->adminA->id,
            'meeting_number' => 14,
            'title' => 'Modul Rahasia Sekolah A',
            'duration_minutes' => 120,
            'badge' => 'Kustom A',
        ]);

        // Siswa A (sekolah yang sama) bisa melihat
        $this->actingAs($this->studentA)->get(route('modules.show', $moduleA->id))->assertOk();

        // Siswa B (sekolah beda) DITOLAK 403 (IDOR)
        $this->actingAs($this->studentB)->get(route('modules.show', $moduleA->id))->assertStatus(403);

        // Guru B (sekolah beda) DITOLAK 403 (IDOR)
        $this->actingAs($this->teacherB)->get(route('modules.show', $moduleA->id))->assertStatus(403);

        // Admin Sekolah B mencoba edit/hapus modul milik Sekolah A DITOLAK 403
        $this->actingAs($this->adminB)->get(route('modules.edit', $moduleA->id))->assertStatus(403);
        $this->actingAs($this->adminB)->put(route('modules.update', $moduleA->id), [
            'title' => 'Hacked Title',
            'duration_minutes' => 90,
            'badge' => 'Hacked',
        ])->assertStatus(403);
        $this->actingAs($this->adminB)->delete(route('modules.destroy', $moduleA->id))->assertStatus(403);
    }

    public function test_teacher_cannot_edit_or_delete_global_core_module(): void
    {
        $globalModule = ModulePracticum::where('is_global', true)->firstOrFail();

        // Guru A tidak boleh membuka form edit modul standar nasional (403)
        $this->actingAs($this->teacherA)->get(route('modules.edit', $globalModule->id))->assertStatus(403);

        // Guru A tidak boleh mengupdate modul standar nasional (403)
        $this->actingAs($this->teacherA)->put(route('modules.update', $globalModule->id), [
            'title' => 'Mencoba Mengubah Modul Standar',
            'duration_minutes' => 100,
            'badge' => 'Ubah',
        ])->assertStatus(403);

        // Guru A tidak boleh menghapus modul standar nasional (403)
        $this->actingAs($this->teacherA)->delete(route('modules.destroy', $globalModule->id))->assertStatus(403);
    }

    public function test_student_cannot_create_or_edit_or_delete_modules(): void
    {
        $moduleA = ModulePracticum::create([
            'school_id' => $this->schoolA->id,
            'is_global' => false,
            'created_by' => $this->adminA->id,
            'meeting_number' => 15,
            'title' => 'Modul Uji Siswa',
            'duration_minutes' => 120,
            'badge' => 'Uji',
        ]);

        $this->actingAs($this->studentA)->get(route('modules.create'))->assertStatus(403);
        $this->actingAs($this->studentA)->post(route('modules.store'), ['title' => 'Fail'])->assertStatus(403);
        $this->actingAs($this->studentA)->get(route('modules.edit', $moduleA->id))->assertStatus(403);
        $this->actingAs($this->studentA)->put(route('modules.update', $moduleA->id), ['title' => 'Fail'])->assertStatus(403);
        $this->actingAs($this->studentA)->delete(route('modules.destroy', $moduleA->id))->assertStatus(403);
    }

    public function test_school_admin_can_clone_global_module_into_own_school_custom_module(): void
    {
        $globalModule = ModulePracticum::where('meeting_number', 1)->where('is_global', true)->firstOrFail();

        $this->actingAs($this->teacherA)->post(route('modules.clone', $globalModule->id))->assertStatus(403);

        $response = $this->actingAs($this->adminA)->post(route('modules.clone', $globalModule->id));

        $clonedModule = ModulePracticum::where('school_id', $this->schoolA->id)
            ->where('title', 'like', '%(Kustom)%')
            ->first();

        $this->assertNotNull($clonedModule);
        $this->assertEquals($this->schoolA->id, $clonedModule->school_id);
        $this->assertFalse($clonedModule->is_global);
        $this->assertEquals($this->adminA->id, $clonedModule->created_by);
        $this->assertEquals($globalModule->duration_minutes, $clonedModule->duration_minutes);

        $response->assertRedirect(route('modules.edit', $clonedModule->id));
        $response->assertSessionHas('success');
    }

    public function test_school_admin_cannot_delete_custom_module_if_student_reports_exist(): void
    {
        $moduleA = ModulePracticum::create([
            'school_id' => $this->schoolA->id,
            'is_global' => false,
            'created_by' => $this->adminA->id,
            'meeting_number' => 16,
            'title' => 'Modul Terpakai',
            'duration_minutes' => 120,
            'badge' => 'Terpakai',
        ]);

        // Simulasikan siswa sudah mengumpulkan laporan pada modul ini
        StudentReport::create([
            'user_id' => $this->studentA->id,
            'module_id' => $moduleA->id,
            'status' => 'submitted',
            'lks_answers' => ['q1' => 'Hasil praktikum siswa A'],
        ]);

        $response = $this->actingAs($this->adminA)->delete(route('modules.destroy', $moduleA->id));

        // Harus gagal hapus karena ada laporan siswa aktif
        $this->assertDatabaseHas('module_practicums', ['id' => $moduleA->id]);
        $response->assertSessionHasErrors('module');
    }

    public function test_school_admin_can_delete_unused_custom_module(): void
    {
        $moduleA = ModulePracticum::create([
            'school_id' => $this->schoolA->id,
            'is_global' => false,
            'created_by' => $this->adminA->id,
            'meeting_number' => 17,
            'title' => 'Modul Siap Hapus',
            'duration_minutes' => 120,
            'badge' => 'Draft',
        ]);

        $response = $this->actingAs($this->adminA)->delete(route('modules.destroy', $moduleA->id));

        $this->assertDatabaseMissing('module_practicums', ['id' => $moduleA->id]);
        $response->assertRedirect(route('modules.index'));
        $response->assertSessionHas('success');
    }

    public function test_superuser_can_manage_global_and_any_school_custom_modules(): void
    {
        $globalModule = ModulePracticum::where('is_global', true)->firstOrFail();

        // Superuser boleh edit modul global
        $editResponse = $this->actingAs($this->superuser)->get(route('modules.edit', $globalModule->id));
        $editResponse->assertOk();

        // Superuser boleh update modul global
        $updateResponse = $this->actingAs($this->superuser)->put(route('modules.update', $globalModule->id), [
            'title' => 'Pengenalan Trainer Kit BITANIC (Edisi Revisi Nasional)',
            'duration_minutes' => 180,
            'badge' => 'Hardware & K3 Nasional',
            'is_global' => 1,
        ]);
        $updateResponse->assertRedirect(route('modules.show', $globalModule->id));
        $this->assertDatabaseHas('module_practicums', [
            'id' => $globalModule->id,
            'title' => 'Pengenalan Trainer Kit BITANIC (Edisi Revisi Nasional)',
        ]);
    }

    public function test_superuser_can_create_and_switch_between_national_and_school_custom_modes(): void
    {
        // 1. Superuser membuat modul Kustom Sekolah tanpa memilih school_id -> gagal validasi
        $invalidResponse = $this->actingAs($this->superuser)->post(route('modules.store'), [
            'title' => 'Modul Kustom Tanpa Sekolah',
            'duration_minutes' => 120,
            'badge' => 'Kustom',
            'is_global' => '0',
            'school_id' => '',
        ]);
        $invalidResponse->assertSessionHasErrors('school_id');

        // 2. Superuser membuat modul Kustom Sekolah dengan school_id valid
        $createCustom = $this->actingAs($this->superuser)->post(route('modules.store'), [
            'title' => 'Modul Kustom Khusus SMK A',
            'duration_minutes' => 150,
            'badge' => 'Agronomi & Pupuk',
            'is_global' => '0',
            'school_id' => $this->schoolA->id,
        ]);
        $customModule = ModulePracticum::where('title', 'Modul Kustom Khusus SMK A')->firstOrFail();
        $createCustom->assertRedirect(route('modules.show', $customModule->id));
        $this->assertFalse($customModule->is_global);
        $this->assertEquals($this->schoolA->id, $customModule->school_id);

        // 3. Superuser mengubah modul Kustom Sekolah menjadi Standar Nasional
        $toNational = $this->actingAs($this->superuser)->put(route('modules.update', $customModule->id), [
            'title' => 'Modul Naik Tingkat Nasional',
            'duration_minutes' => 180,
            'badge' => 'Hardware & K3',
            'is_global' => '1',
            'school_id' => $this->schoolA->id, // harus otomatis di-null-kan
        ]);
        $toNational->assertRedirect(route('modules.show', $customModule->id));
        $customModule->refresh();
        $this->assertTrue($customModule->is_global);
        $this->assertNull($customModule->school_id);

        // 4. Superuser mengubah modul Standar Nasional kembali menjadi Kustom Sekolah B
        $toSchool = $this->actingAs($this->superuser)->put(route('modules.update', $customModule->id), [
            'title' => 'Modul Dialihkan ke SMK B',
            'duration_minutes' => 180,
            'badge' => 'Hardware & K3',
            'is_global' => '0',
            'school_id' => $this->schoolB->id,
        ]);
        $toSchool->assertRedirect(route('modules.show', $customModule->id));
        $customModule->refresh();
        $this->assertFalse($customModule->is_global);
        $this->assertEquals($this->schoolB->id, $customModule->school_id);

        // 5. Superuser dapat melihat tab Modul Kustom Sekolah di /modules?tab=school
        $indexSchool = $this->actingAs($this->superuser)->get(route('modules.index', [
            'tab' => 'school',
            'school_id' => $this->schoolB->id,
        ]));
        $indexSchool->assertOk();
        $indexSchool->assertSee('Modul Dialihkan ke SMK B');
    }

    public function test_school_admin_cannot_forge_global_flag_or_other_school_id_on_create(): void
    {
        $response = $this->actingAs($this->adminA)->post(route('modules.store'), [
            'title' => 'Modul Percobaan Forge',
            'duration_minutes' => 120,
            'badge' => 'Hardware & K3',
            'is_global' => '1',
            'school_id' => $this->schoolB->id,
        ]);

        $created = ModulePracticum::where('title', 'Modul Percobaan Forge')->firstOrFail();
        $response->assertRedirect(route('modules.show', $created->id));
        $this->assertFalse($created->is_global);
        $this->assertEquals($this->schoolA->id, $created->school_id);
    }

    public function test_module_validates_rubric_total_weight_100_percent_and_preserves_existing_ids_on_update(): void
    {
        // Gagal jika bobot rubrik aktif tidak 100%
        $invalidWeight = $this->actingAs($this->adminA)->post(route('modules.store'), [
            'title' => 'Modul Bobot Salah',
            'duration_minutes' => 120,
            'badge' => 'Agronomi',
            'rubric' => [
                ['id' => 'r1', 'name' => 'Aspek 1', 'weight' => 40],
                ['id' => 'r2', 'name' => 'Aspek 2', 'weight' => 40],
            ],
        ]);
        $invalidWeight->assertSessionHasErrors('rubric');

        // Berhasil jika total 100% dan ID khusus dipertahankan saat update
        $module = ModulePracticum::create([
            'school_id' => $this->schoolA->id,
            'is_global' => false,
            'created_by' => $this->adminA->id,
            'meeting_number' => 20,
            'title' => 'Modul Uji ID Stabil',
            'duration_minutes' => 120,
            'badge' => 'Agronomi',
            'rubric' => [
                ['id' => 'aspek_k3', 'name' => 'K3 Lab', 'weight' => 100, 'criteria' => ['score4' => 'A', 'score3' => 'B', 'score2' => 'C', 'score1' => 'D']],
            ],
            'lks_questions' => [
                ['id' => 'lks-20-1', 'question' => 'Pertanyaan awal'],
            ],
        ]);

        $updateResponse = $this->actingAs($this->adminA)->put(route('modules.update', $module->id), [
            'title' => 'Modul Uji ID Stabil (Revisi)',
            'duration_minutes' => 120,
            'badge' => 'Agronomi',
            'rubric' => [
                ['id' => 'aspek_k3', 'name' => 'K3 Lab Revisi', 'weight' => 60, 'criteria' => ['score4' => 'A', 'score3' => 'B', 'score2' => 'C', 'score1' => 'D']],
                ['id' => 'r2', 'name' => 'Analisis Data', 'weight' => 40, 'criteria' => ['score4' => 'A', 'score3' => 'B', 'score2' => 'C', 'score1' => 'D']],
            ],
            'lks_questions' => [
                ['id' => 'lks-20-1', 'question' => 'Pertanyaan awal yang diperbarui'],
            ],
        ]);

        $updateResponse->assertRedirect(route('modules.show', $module->id));
        $module->refresh();
        $this->assertEquals('aspek_k3', $module->rubric[0]['id']);
        $this->assertEquals('lks-20-1', $module->lks_questions[0]['id']);
    }

    public function test_module_persists_activity_mode_and_safety_checklist_on_create_and_update(): void
    {
        $storeResponse = $this->actingAs($this->adminA)->post(route('modules.store'), [
            'title' => 'Modul K3 & Agronomi Kustom',
            'duration_minutes' => 135,
            'activity_mode' => 'Praktikum agronomi',
            'badge' => 'Agronomi',
            'safety_checklist' => [
                'Tempat kerja rapi dan jalur air terpisah dari listrik.',
                'Manual perangkat sudah dibaca.',
            ],
        ]);

        $module = ModulePracticum::where('title', 'Modul K3 & Agronomi Kustom')->firstOrFail();
        $storeResponse->assertRedirect(route('modules.show', $module->id));
        $this->assertEquals('Praktikum agronomi', $module->activity_mode);
        $this->assertCount(2, $module->safety_checklist);

        $updateResponse = $this->actingAs($this->adminA)->put(route('modules.update', $module->id), [
            'title' => 'Modul K3 & Agronomi Kustom (Revisi)',
            'duration_minutes' => 135,
            'activity_mode' => 'Simulasi logika + pengujian',
            'badge' => 'Agronomi',
            'safety_checklist' => [
                'Tempat kerja rapi dan jalur air terpisah dari listrik.',
            ],
        ]);

        $updateResponse->assertRedirect(route('modules.show', $module->id));
        $module->refresh();
        $this->assertEquals('Simulasi logika + pengujian', $module->activity_mode);
        $this->assertCount(1, $module->safety_checklist);
    }

    public function test_school_can_disable_national_modules_only_when_having_custom_module_and_syncs_catalog_and_dropdown_scope(): void
    {
        $adminA = User::factory()->create([
            'role' => 'admin',
            'school_id' => $this->schoolA->id,
            'name' => 'Admin Sekolah A',
        ]);

        $thresholdPayload = [
            'minMoisture' => 45,
            'maxMoisture' => 65,
            'minPH' => 6.0,
            'maxPH' => 7.2,
            'minEC' => 800,
            'maxEC' => 2000,
            'minNitrogen' => 20,
            'maxNitrogen' => 150,
        ];

        // 1. Sekolah A belum punya modul kustom -> gagal menonaktifkan modul nasional
        $failResponse = $this->actingAs($adminA)->post(route('settings.update'), [
            'school_name' => $this->schoolA->name,
            'academic_year' => '2026/2027',
            'semester' => 'Ganjil',
            'course_name' => 'ATPH',
            'lead_teacher' => 'Guru A',
            'use_national_modules' => '0',
            'thresholds' => $thresholdPayload,
        ]);
        $failResponse->assertSessionHasErrors('use_national_modules');

        // 2. Buat 1 modul kustom untuk Sekolah A -> auto meeting_number tetap berjalan & sekarang boleh nonaktifkan
        $customA = ModulePracticum::create([
            'school_id' => $this->schoolA->id,
            'is_global' => false,
            'created_by' => $adminA->id,
            'meeting_number' => 1,
            'title' => 'Modul Mandiri Sekolah A',
            'duration_minutes' => 135,
            'badge' => 'Agronomi Lokal',
        ]);

        $okResponse = $this->actingAs($adminA)->post(route('settings.update'), [
            'school_name' => $this->schoolA->name,
            'academic_year' => '2026/2027',
            'semester' => 'Ganjil',
            'course_name' => 'ATPH',
            'lead_teacher' => 'Guru A',
            'use_national_modules' => '0',
            'thresholds' => $thresholdPayload,
        ]);
        $okResponse->assertRedirect(route('settings.index'));

        // 3. Katalog /modules untuk Sekolah A menyembunyikan tab Standar Nasional dan hanya menampilkan modul kustom A
        $catalogA = $this->actingAs($this->teacherA)->get(route('modules.index'));
        $catalogA->assertOk();
        $catalogA->assertDontSee('Standar Nasional (12 Inti)');
        $catalogA->assertSee('Modul Mandiri Sekolah A');

        // 4. scopeForSchool (yang dipakai dropdown /schedules & /reports) hanya mengembalikan modul Sekolah A
        $scopedA = ModulePracticum::forSchool($this->schoolA->id)->get();
        $this->assertCount(1, $scopedA);
        $this->assertEquals($customA->id, $scopedA->first()->id);

        // 5. Sekolah B tetap menggunakan modul nasional secara default
        $scopedB = ModulePracticum::forSchool($this->schoolB->id)->get();
        $this->assertGreaterThanOrEqual(12, $scopedB->count());
    }

    public function test_module_cannot_be_deleted_when_active_or_upcoming_schedule_exists_but_can_be_deleted_after_schedule_passes(): void
    {
        $moduleUpcoming = ModulePracticum::create([
            'school_id' => $this->schoolA->id,
            'is_global' => false,
            'created_by' => $this->adminA->id,
            'meeting_number' => 21,
            'title' => 'Modul Jadwal Mendatang',
            'duration_minutes' => 135,
            'badge' => 'Agronomi',
        ]);

        ActivitySchedule::create([
            'school_id' => $this->schoolA->id,
            'module_practicum_id' => $moduleUpcoming->id,
            'title' => 'Jadwal Praktikum Besok',
            'activity_date' => now()->addDay()->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '10:15:00',
        ]);

        $blockedResponse = $this->actingAs($this->adminA)->delete(route('modules.destroy', $moduleUpcoming->id));
        $blockedResponse->assertSessionHasErrors('module');
        $blockedResponse->assertSessionHas('error');
        $this->assertDatabaseHas('module_practicums', ['id' => $moduleUpcoming->id]);

        // Modul dengan jadwal yang sudah lewat boleh dihapus tanpa menghapus riwayat jadwal
        $modulePast = ModulePracticum::create([
            'school_id' => $this->schoolA->id,
            'is_global' => false,
            'created_by' => $this->adminA->id,
            'meeting_number' => 22,
            'title' => 'Modul Jadwal Lampau',
            'duration_minutes' => 135,
            'badge' => 'Agronomi',
        ]);

        $pastSchedule = ActivitySchedule::create([
            'school_id' => $this->schoolA->id,
            'module_practicum_id' => $modulePast->id,
            'title' => 'Jadwal Praktikum Kemarin',
            'activity_date' => now()->subDay()->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '10:15:00',
        ]);

        $allowedResponse = $this->actingAs($this->adminA)->delete(route('modules.destroy', $modulePast->id));
        $allowedResponse->assertRedirect(route('modules.index'));
        $allowedResponse->assertSessionHas('success');
        $this->assertDatabaseMissing('module_practicums', ['id' => $modulePast->id]);
        $this->assertDatabaseHas('activity_schedules', [
            'id' => $pastSchedule->id,
            'title' => 'Jadwal Praktikum Kemarin',
            'module_practicum_id' => null,
        ]);
    }
}
