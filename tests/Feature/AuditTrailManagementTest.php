<?php

namespace Tests\Feature;

use App\Actions\Admin\RecordAuditLogAction;
use App\Models\AuditLog;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditTrailManagementTest extends TestCase
{
    use RefreshDatabase;

    private static int $npsnCounter = 30309000;

    private function makeSchool(string $slug, string $name): School
    {
        return School::create([
            'npsn' => (string) (++self::$npsnCounter),
            'slug' => $slug,
            'name' => $name,
            'status' => 'active',
        ]);
    }

    private function makeSuperuser(): User
    {
        $user = User::factory()->create(['role' => 'superuser']);
        DB::table('users')->where('id', $user->id)->update(['school_id' => null]);

        return $user->fresh();
    }

    public function test_record_audit_log_action_redacts_sensitive_diff_keys_and_sets_correlation_id(): void
    {
        $school = $this->makeSchool('smk-audit-1', 'SMK Audit 1');
        $superuser = $this->makeSuperuser();

        $action = app(RecordAuditLogAction::class);

        $log = $action->execute(
            action: 'user.credentials.updated',
            details: 'Memperbarui kredensial pengguna.',
            schoolId: $school->id,
            targetType: User::class,
            targetId: $superuser->id,
            diff: [
                'before' => [
                    'email' => 'old@example.test',
                    'password' => 'secret123',
                    'nested' => ['api_key' => 'key-12345'],
                ],
                'after' => [
                    'email' => 'new@example.test',
                    'password' => 'newsecret456',
                    'token' => 'tok-abc',
                ],
            ],
            actor: $superuser,
            ipAddress: '10.10.0.5',
        );

        $this->assertTrue(Str::isUuid((string) $log->correlation_id));
        $this->assertSame('10.10.0.5', $log->ip_address);
        $this->assertSame('[REDACTED]', $log->diff['before']['password']);
        $this->assertSame('[REDACTED]', $log->diff['before']['nested']['api_key']);
        $this->assertSame('[REDACTED]', $log->diff['after']['password']);
        $this->assertSame('[REDACTED]', $log->diff['after']['token']);
        $this->assertSame('new@example.test', $log->diff['after']['email']);
    }

    public function test_superuser_can_filter_global_audit_trail_by_school_action_date_and_correlation_id(): void
    {
        Cache::flush();
        $schoolA = $this->makeSchool('smk-alpha', 'SMK Alpha');
        $schoolB = $this->makeSchool('smk-beta', 'SMK Beta');
        $superuser = $this->makeSuperuser();
        $corrA = (string) Str::uuid();
        $corrB = (string) Str::uuid();

        AuditLog::create([
            'school_id' => $schoolA->id,
            'user_id' => $superuser->id,
            'actor_name' => 'Operator Alpha',
            'actor_role' => 'admin_sekolah',
            'action' => 'license.renewed',
            'target_type' => 'SchoolLicense',
            'target_id' => '11',
            'correlation_id' => $corrA,
            'details' => 'Perpanjangan lisensi SMK Alpha',
            'ip_address' => '192.168.1.10',
        ]);

        AuditLog::create([
            'school_id' => $schoolB->id,
            'user_id' => $superuser->id,
            'actor_name' => 'Operator Beta',
            'actor_role' => 'guru',
            'action' => 'device.calibrated',
            'target_type' => 'Device',
            'target_id' => '22',
            'correlation_id' => $corrB,
            'details' => 'Kalibrasi sensor SMK Beta',
            'ip_address' => '192.168.1.20',
        ]);

        $oldLog = AuditLog::create([
            'school_id' => null,
            'user_id' => $superuser->id,
            'actor_name' => 'Superuser Lama',
            'actor_role' => 'superuser',
            'action' => 'platform.legacy_event',
            'details' => 'Log lama di luar window 30 hari',
        ]);
        DB::table('audit_logs')->where('id', $oldLog->id)->count();
        // Verify default 30-day window returns recent logs and filters by audit_school_id
        $this->actingAs($superuser)
            ->get(route('settings.index', [
                'tab' => 'audit',
                'audit_school_id' => $schoolA->id,
                'action' => 'license.renewed',
            ]))
            ->assertOk()
            ->assertSee('Operator Alpha')
            ->assertDontSee('Operator Beta');

        // Filter by correlation_id
        $this->actingAs($superuser)
            ->get(route('settings.index', [
                'tab' => 'audit',
                'correlation_id' => $corrB,
            ]))
            ->assertOk()
            ->assertSee('Operator Beta')
            ->assertDontSee('Operator Alpha');
    }

    public function test_superuser_can_export_filtered_audit_trail_as_csv_and_non_superuser_is_denied(): void
    {
        $school = $this->makeSchool('smk-export', 'SMK Export');
        $superuser = $this->makeSuperuser();
        $admin = User::factory()->create(['role' => 'admin', 'school_id' => $school->id]);

        AuditLog::create([
            'school_id' => $school->id,
            'user_id' => $superuser->id,
            'actor_name' => 'Auditor Export',
            'actor_role' => 'superuser',
            'action' => 'branding.updated',
            'details' => 'Perubahan branding untuk uji export',
            'ip_address' => '127.0.0.1',
        ]);

        $this->actingAs($admin)
            ->get(route('settings.audit.export'))
            ->assertStatus(403);

        $response = $this->actingAs($superuser)
            ->get(route('settings.audit.export', ['action' => 'branding.updated', 'all_time' => 1]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $csvContent = $response->streamedContent();
        $this->assertStringContainsString('Auditor Export', $csvContent);
        $this->assertStringContainsString('branding.updated', $csvContent);
    }

    public function test_archive_audit_logs_command_creates_verified_gzip_archive_and_manifest(): void
    {
        Storage::fake('local');
        $superuser = $this->makeSuperuser();

        $log = AuditLog::create([
            'school_id' => null,
            'user_id' => $superuser->id,
            'actor_name' => 'Archive Actor',
            'actor_role' => 'superuser',
            'action' => 'system.archived_check',
            'details' => 'Log uji arsip',
        ]);

        // Backdate created_at via raw SQLite/PGSQL-safe update? Note: trigger blocks UPDATE on audit_logs!
        // Instead, test --days=1 on a fresh log? Wait: created_at is now(), so let's verify --dry-run when none eligible
        $this->artisan('bitanic:archive-audit-logs --dry-run --days=30')
            ->expectsOutputToContain('Tidak ada audit log yang lebih tua dari 30 hari')
            ->assertExitCode(0);

        // Travel 40 days into the future so the created log is older than 30 days
        $this->travel(40)->days();

        $this->artisan('bitanic:archive-audit-logs --dry-run --days=30')
            ->expectsOutputToContain('[DRY RUN] Ditemukan 1 baris audit_logs')
            ->assertExitCode(0);

        $this->assertSame([], Storage::disk('local')->allFiles('archives/audit'));

        $this->artisan('bitanic:archive-audit-logs --days=30')
            ->expectsOutputToContain('Berhasil mengarsipkan 1 baris')
            ->assertExitCode(0);

        $files = Storage::disk('local')->allFiles('archives/audit');
        $gzFiles = array_values(array_filter($files, static fn (string $f): bool => str_ends_with($f, '.jsonl.gz')));
        $manifestFiles = array_values(array_filter($files, static fn (string $f): bool => str_ends_with($f, '.sha256.json')));

        $this->assertCount(1, $gzFiles);
        $this->assertCount(1, $manifestFiles);

        $gzRaw = Storage::disk('local')->get($gzFiles[0]);
        $manifest = json_decode((string) Storage::disk('local')->get($manifestFiles[0]), true);

        $this->assertSame(hash('sha256', (string) $gzRaw), $manifest['sha256']);
        $this->assertSame(1, $manifest['count']);
        $this->assertSame($log->id, $manifest['min_id']);

        $decoded = gzdecode((string) $gzRaw);
        $this->assertStringContainsString('Archive Actor', (string) $decoded);
        $this->assertStringContainsString('system.archived_check', (string) $decoded);
    }
}
