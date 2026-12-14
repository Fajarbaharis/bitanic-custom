<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleBasedNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected School $school;

    protected function setUp(): void
    {
        parent::setUp();

        $this->school = School::create([
            'npsn' => '20207777',
            'name' => 'SMK Negeri 1 Pertanian Navigasi',
            'slug' => 'smk-negeri-1-pertanian-navigasi',
            'city' => 'Bogor',
            'province' => 'Jawa Barat',
            'status' => 'active',
        ]);
    }

    public function test_siswa_sidebar_is_clean_learning_portal_without_administrative_clutter(): void
    {
        $siswa = User::factory()->create([
            'role' => 'siswa',
            'school_id' => $this->school->id,
        ]);

        $response = $this->actingAs($siswa)->get(url('/'));

        $response->assertOk();

        // Learning items present
        $response->assertSee('Dashboard');
        $response->assertSee('Monitoring IoT');
        $response->assertSee('Kegiatan Praktikum');
        $response->assertSee('Laporan Praktikum Saya');
        $response->assertDontSee('Jadwal Praktikum');
        $response->assertDontSee('Rapor Saya');

        // Administrative / Teacher-only items absent from Siswa sidebar
        $response->assertDontSee('href="'.url('/analytics').'"', false);
        $response->assertDontSee('href="'.url('/telemetry/history').'"', false);
        $response->assertDontSee('href="'.url('/media').'"', false);
        $response->assertDontSee('href="'.url('/trainer-kits').'"', false);
        $response->assertDontSee('href="'.url('/users-data').'"', false);
        $response->assertDontSee('href="'.url('/settings').'"', false);
        $response->assertDontSee('Inventaris Trainer Kit');
        $response->assertDontSee('Sekolah Mitra');
    }

    public function test_guru_sidebar_shows_only_dashboard_and_logout_during_redesign(): void
    {
        $guru = User::factory()->create([
            'role' => 'guru',
            'school_id' => $this->school->id,
        ]);

        $response = $this->actingAs($guru)->get(url('/'));

        $response->assertOk();

        // Final redesigned Guru navigation
        $response->assertSee('Dashboard');
        $response->assertSee('Kelas Saya');
        $response->assertSee('Jadwal Praktikum');
        $response->assertSee('Modul Praktikum');
        $response->assertSee('Monitoring IoT');
        $response->assertSee('Laporan Praktikum');
        $response->assertSee('Media Tanam');
        $response->assertSee('Logout');
        $response->assertDontSee('Workspace Guru Sedang Dirancang Ulang');

        // Items outside Guru scope remain hidden
        $response->assertDontSee('Jenis Tanah');
        $response->assertDontSee('Jenis Tanaman');
        $response->assertDontSee('Manajemen Kelas');
        $response->assertDontSee('Analitik Agronomi');
        $response->assertDontSee('Riwayat Telemetri');
        $response->assertDontSee('Rapor Kompetensi');
        $response->assertDontSee('Armada Trainer Kit');
        $response->assertDontSee('href="'.url('/users-data').'"', false);

        // Superuser-only macro items absent
        $response->assertDontSee('Dashboard Pusat');
        $response->assertDontSee('Sekolah Mitra');
        $response->assertDontSee('Inventaris Trainer Kit');
    }

    public function test_admin_sekolah_sidebar_includes_license_and_institutional_management(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin_sekolah',
            'school_id' => $this->school->id,
        ]);

        $response = $this->actingAs($admin)->get(url('/'));

        $response->assertOk();

        $response->assertSee('Master Data');
        $response->assertSee('Data Guru &amp; Siswa', false);
        $response->assertSee('Administrasi &amp; Lisensi', false);
        $response->assertSee('Status Lisensi');
        $response->assertSee(route('school.license.show'));
        $response->assertSee('Armada Trainer Kit');
        $response->assertSee('Pengaturan');
    }

    public function test_superuser_sidebar_is_macro_platform_view_without_single_school_operations(): void
    {
        $superuser = User::factory()->create([
            'role' => 'superuser',
        ]);

        $response = $this->actingAs($superuser)->get(url('/'));

        $response->assertOk();

        // Macro platform navigation
        $response->assertSee('Platform Pusat');
        $response->assertSee('Dashboard');
        $response->assertSee('Kemitraan &amp; Wilayah', false);
        $response->assertSee('Sekolah Mitra');
        $response->assertSee('Lisensi &amp; Aset Kit', false);
        $response->assertSee('Lisensi LMS');
        $response->assertSee('Inventaris Trainer Kit');
        $response->assertSee('Standar Agronomi');
        $response->assertSee('Jenis Tanaman');
        $response->assertSee('Jenis Tanah');
        $response->assertSee('Tata Kelola Sistem');
        $response->assertSee('Pengaturan &amp; Audit', false);

        // Single-school operational items absent from primary sidebar
        $response->assertDontSee('Jadwal Praktikum');
        $response->assertDontSee('Laporan Praktikum');
        $response->assertDontSee('Rapor Kompetensi');
    }
}
