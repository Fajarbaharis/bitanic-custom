<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('bitanic:check-license-reminders')
    ->dailyAt('07:00')
    ->timezone('Asia/Jakarta')
    ->description('Periksa dan kirim email pengingat H-14 lisensi LMS sekolah');

Schedule::command('irrigation:process-due')
    ->everyMinute()
    ->timezone('Asia/Jakarta')
    ->description('Proses jadwal penyiraman otomatis Trainer Kit yang jatuh tempo');

Schedule::command('bitanic:archive-audit-logs --prune')
    ->monthlyOn(1, '02:00')
    ->timezone('Asia/Jakarta')
    ->description('Arsipkan audit_logs yang melewati masa retensi ke cold archive (.jsonl.gz) dan bersihkan tabel aktif');

Schedule::command('bitanic:tick-simulation')
    ->everyMinute()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->description('Kirim telemetri simulasi berkala untuk seluruh Trainer Kit aktif saat Mode Simulasi Global menyala');
