<?php

namespace App\Console\Commands;

use App\Services\System\PlatformSimulationService;
use Illuminate\Console\Command;

class TickPlatformSimulationCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bitanic:tick-simulation';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Kirim telemetri simulasi berkala untuk seluruh Trainer Kit aktif saat Mode Simulasi Global menyala';

    /**
     * Execute the console command.
     */
    public function handle(PlatformSimulationService $simulationService): int
    {
        if (! $simulationService->isEnabled()) {
            $this->line('Mode Simulasi Global tidak aktif; tidak ada telemetri simulasi yang dibuat.');

            return self::SUCCESS;
        }

        $generated = $simulationService->tickAllActiveDevices();
        $this->info("Telemetri simulasi dibuat untuk {$generated} unit Trainer Kit aktif.");

        return self::SUCCESS;
    }
}
