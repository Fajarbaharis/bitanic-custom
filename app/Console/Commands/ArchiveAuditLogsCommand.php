<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ArchiveAuditLogsCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'bitanic:archive-audit-logs
                            {--days= : Minimum age in days before logs are archived (default from config/audit.php)}
                            {--prune : Delete archived rows from audit_logs after archive checksum verification}
                            {--dry-run : Simulate archival without writing files or deleting rows}';

    /**
     * The console command description.
     */
    protected $description = 'Archive old audit_logs into compressed .jsonl.gz files with SHA-256 checksums and optional retention pruning.';

    public function handle(): int
    {
        $daysOpt = $this->option('days');
        $days = $daysOpt !== null ? (int) $daysOpt : (int) config('audit.retention_days', 365);

        if ($days < 1) {
            $this->error('Parameter --days harus minimal 1 hari.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $prune = (bool) $this->option('prune');
        $cutoff = now()->subDays($days);

        $totalEligible = AuditLog::where('created_at', '<', $cutoff)->count();

        if ($totalEligible === 0) {
            $this->info("Tidak ada audit log yang lebih tua dari {$days} hari (cutoff: {$cutoff->toDateTimeString()} UTC).");

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info("[DRY RUN] Ditemukan {$totalEligible} baris audit_logs sebelum {$cutoff->toDateTimeString()} UTC yang siap diarsipkan.");

            return self::SUCCESS;
        }

        $diskName = (string) config('audit.archive_disk', 'local');
        $basePath = trim((string) config('audit.archive_path', 'archives/audit'), '/');
        $disk = Storage::disk($diskName);

        $timestamp = now('UTC')->format('Ymd_His');
        $archiveFile = "{$basePath}/audit_logs_before_{$cutoff->format('Ymd')}_{$timestamp}.jsonl.gz";
        $manifestFile = "{$archiveFile}.sha256.json";

        $archivedIds = [];
        $jsonlLines = [];
        $minId = null;
        $maxId = null;

        AuditLog::where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(1000, function ($logs) use (&$archivedIds, &$jsonlLines, &$minId, &$maxId): void {
                foreach ($logs as $log) {
                    $archivedIds[] = $log->id;
                    $minId = $minId === null ? $log->id : min($minId, $log->id);
                    $maxId = $maxId === null ? $log->id : max($maxId, $log->id);

                    $jsonlLines[] = json_encode([
                        'id' => $log->id,
                        'school_id' => $log->school_id,
                        'user_id' => $log->user_id,
                        'actor_name' => $log->actor_name,
                        'actor_role' => $log->actor_role,
                        'action' => $log->action,
                        'target_type' => $log->target_type,
                        'target_id' => $log->target_id,
                        'diff' => $log->diff,
                        'correlation_id' => $log->correlation_id,
                        'details' => $log->details,
                        'ip_address' => $log->ip_address,
                        'created_at' => $log->created_at?->toIso8601String(),
                        'updated_at' => $log->updated_at?->toIso8601String(),
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            });

        $compressed = gzencode(implode("\n", $jsonlLines)."\n", 9);
        if ($compressed === false) {
            $this->error('Gagal mengompresi payload arsip audit log.');

            return self::FAILURE;
        }

        $sha256 = hash('sha256', $compressed);
        $disk->put($archiveFile, $compressed);

        $stored = $disk->get($archiveFile);
        if ($stored === null || hash('sha256', $stored) !== $sha256) {
            $this->error('Verifikasi checksum arsip gagal. Proses dibatalkan tanpa menghapus data.');

            return self::FAILURE;
        }

        $manifest = json_encode([
            'archive_file' => $archiveFile,
            'sha256' => $sha256,
            'count' => count($archivedIds),
            'min_id' => $minId,
            'max_id' => $maxId,
            'cutoff_utc' => $cutoff->toIso8601String(),
            'created_at_utc' => now('UTC')->toIso8601String(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $disk->put($manifestFile, (string) $manifest);

        $this->info('Berhasil mengarsipkan '.count($archivedIds)." baris ke [{$diskName}]:{$archiveFile} (SHA-256: {$sha256}).");

        if ($prune) {
            try {
                DB::transaction(function () use ($archivedIds): void {
                    if (DB::getDriverName() === 'pgsql') {
                        DB::statement("SET LOCAL app.allow_audit_mutation = 'on'");
                    }

                    foreach (array_chunk($archivedIds, 1000) as $chunk) {
                        DB::table('audit_logs')->whereIn('id', $chunk)->delete();
                    }
                });

                Cache::forget('superuser.audit_stats');
                Cache::forget('superuser.audit_action_options');
                $this->info('Prune selesai: '.count($archivedIds).' baris lama telah dihapus dari tabel aktif audit_logs.');
            } catch (QueryException $e) {
                $this->warn('Arsip tersimpan aman, tetapi prune database ditolak oleh trigger append-only (memerlukan role PostgreSQL superuser): '.$e->getMessage());

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
