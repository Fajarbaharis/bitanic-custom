<?php

namespace App\Actions\Telemetry;

use App\Models\Device;
use App\Models\TelemetryReading;
use App\Services\Telemetry\SimulationPayloadGenerator;
use Illuminate\Support\Collection;

class SimulateBatchTelemetryAction
{
    public function __construct(
        private readonly IngestTelemetryAction $ingestAction,
        private readonly SimulationPayloadGenerator $payloadGenerator,
    ) {}

    /**
     * Generate a batch of realistic 7-in-1 sensor readings with 'simulation' provenance.
     *
     * Invariant: IngestTelemetryAction with provenance='simulation' never updates devices.last_seen_at.
     *
     * @param  Collection<int, Device>  $devices
     */
    public function execute(Collection $devices, int $count = 10): int
    {
        if ($devices->isEmpty() || $count <= 0) {
            return 0;
        }

        $created = 0;
        /** @var array<int, array{prev: ?TelemetryReading, beforePrev: ?TelemetryReading}> $historyByDevice */
        $historyByDevice = [];

        for ($i = 0; $i < $count; $i++) {
            $device = $devices->random();
            $deviceId = (int) $device->id;
            $history = $historyByDevice[$deviceId] ?? ['prev' => null, 'beforePrev' => null];

            $payload = $this->payloadGenerator->generate($device, $history['prev'], $history['beforePrev']);
            $reading = $this->ingestAction->execute($device, $payload, provenance: 'simulation');

            $historyByDevice[$deviceId] = [
                'prev' => $reading,
                'beforePrev' => $history['prev'],
            ];
            $created++;
        }

        return $created;
    }
}
