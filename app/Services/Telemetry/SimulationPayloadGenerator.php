<?php

namespace App\Services\Telemetry;

use App\Models\Device;
use App\Models\TelemetryReading;
use App\Services\Agronomy\AgronomicThresholdResolver;
use App\Services\PlantConditionEvaluator;

class SimulationPayloadGenerator
{
    public function __construct(
        private readonly PlantConditionEvaluator $plantEvaluator,
        private readonly AgronomicThresholdResolver $thresholdResolver,
    ) {}

    /**
     * Generate a realistic, smoothly-drifting 7-in-1 Modbus payload anchored to the active crop's ideal thresholds,
     * with gradual momentum and bounded moderate anomalies.
     *
     * @return array{soilrs485: array<string, float|int>}
     */
    public function generate(
        Device $device,
        ?TelemetryReading $previous = null,
        ?TelemetryReading $beforePrevious = null,
    ): array {
        $activeSlot = $device->active_media_slot ? (int) $device->active_media_slot : null;
        $activeMedia = $this->plantEvaluator->resolveActiveMediaForDevice($device, null, $activeSlot)['media'] ?? null;
        $thresholds = $this->thresholdResolver->resolveForContext($device->school_id, $activeMedia);

        $relays = (array) ($device->relays_state ?? []);
        $pumpActive = ! empty($relays['waterPump']) || ! empty($relays['irrigationPump']);

        $specs = [
            'ph' => [
                'column' => 'ph',
                'payloadKey' => 'Ph',
                'minSpan' => 0.4,
                'minMargin' => 0.4,
                'step' => 0.09,
                'precision' => 1,
                'scaleMin' => 0.0,
                'scaleMax' => 14.0,
            ],
            'moisture' => [
                'column' => 'humidity',
                'payloadKey' => 'Humidity',
                'minSpan' => 10.0,
                'minMargin' => 7.0,
                'step' => $pumpActive ? 1.8 : 1.1,
                'precision' => 1,
                'scaleMin' => 0.0,
                'scaleMax' => 100.0,
            ],
            'ec' => [
                'column' => 'ec',
                'payloadKey' => 'Ec',
                'minSpan' => 300.0,
                'minMargin' => 220.0,
                'step' => 35.0,
                'precision' => 0,
                'scaleMin' => 0.0,
                'scaleMax' => 5000.0,
            ],
            'temperature' => [
                'column' => 'temperature',
                'payloadKey' => 'Temperature',
                'minSpan' => 3.0,
                'minMargin' => 2.0,
                'step' => 0.25,
                'precision' => 1,
                'scaleMin' => 5.0,
                'scaleMax' => 50.0,
            ],
            'nitrogen' => [
                'column' => 'nitrogen',
                'payloadKey' => 'Nitrogen',
                'minSpan' => 20.0,
                'minMargin' => 15.0,
                'step' => 4.0,
                'precision' => 0,
                'scaleMin' => 0.0,
                'scaleMax' => 500.0,
            ],
            'phosphorus' => [
                'column' => 'phosphorus',
                'payloadKey' => 'Phosporus',
                'minSpan' => 15.0,
                'minMargin' => 10.0,
                'step' => 2.5,
                'precision' => 0,
                'scaleMin' => 0.0,
                'scaleMax' => 300.0,
            ],
            'potassium' => [
                'column' => 'potassium',
                'payloadKey' => 'Kalium',
                'minSpan' => 30.0,
                'minMargin' => 20.0,
                'step' => 6.0,
                'precision' => 0,
                'scaleMin' => 0.0,
                'scaleMax' => 600.0,
            ],
        ];

        $soilPayload = [];

        foreach ($specs as $thresholdKey => $spec) {
            $threshold = $thresholds[$thresholdKey] ?? [];
            $idealMin = (float) ($threshold['ideal_min'] ?? $spec['scaleMin']);
            $idealMax = (float) ($threshold['ideal_max'] ?? $spec['scaleMax']);
            if ($idealMax < $idealMin) {
                [$idealMin, $idealMax] = [$idealMax, $idealMin];
            }

            $scaleMin = (float) ($threshold['scale_min'] ?? $spec['scaleMin']);
            $scaleMax = (float) ($threshold['scale_max'] ?? $spec['scaleMax']);

            $span = max($idealMax - $idealMin, $spec['minSpan']);
            $margin = max($span * 0.45, $spec['minMargin']);

            $hardMin = max($scaleMin, $idealMin - $margin);
            $hardMax = min($scaleMax, $idealMax + $margin);
            $mid = ($idealMin + $idealMax) / 2.0;

            $col = $spec['column'];
            $prevVal = ($previous && $previous->{$col} !== null) ? (float) $previous->{$col} : null;
            $prevBeforeVal = ($beforePrevious && $beforePrevious->{$col} !== null) ? (float) $beforePrevious->{$col} : null;

            $nextVal = $this->stepValue(
                prevVal: $prevVal,
                prevBeforeVal: $prevBeforeVal,
                mid: $mid,
                idealMin: $idealMin,
                idealMax: $idealMax,
                hardMin: $hardMin,
                hardMax: $hardMax,
                step: (float) $spec['step'],
                precision: (int) $spec['precision'],
                biasUp: $pumpActive && $thresholdKey === 'moisture',
            );

            $soilPayload[$spec['payloadKey']] = $spec['precision'] === 0 ? (int) $nextVal : $nextVal;
        }

        $prevFlow = ($previous && $previous->flow_rate !== null) ? (float) $previous->flow_rate : null;
        if ($pumpActive) {
            $flowStep = ((mt_rand(-10, 10) / 10) * 0.3);
            $flow = max(1.4, min(3.8, ($prevFlow ?? 2.4) + $flowStep));
            $soilPayload['FlowRate'] = round($flow, 1);
        } else {
            $soilPayload['FlowRate'] = round(mt_rand(0, 2) / 10, 1);
        }

        return ['soilrs485' => $soilPayload];
    }

    private function stepValue(
        ?float $prevVal,
        ?float $prevBeforeVal,
        float $mid,
        float $idealMin,
        float $idealMax,
        float $hardMin,
        float $hardMax,
        float $step,
        int $precision,
        bool $biasUp = false,
    ): float {
        if ($prevVal === null) {
            $jitter = ((mt_rand(-100, 100) / 100) * (($idealMax - $idealMin) * 0.25));
            $initial = max($hardMin, min($hardMax, $mid + $jitter));

            return round($initial, $precision);
        }

        $idealSpan = max($idealMax - $idealMin, 0.0001);
        $edgeBuffer = $idealSpan * 0.20;
        $inIdeal = ($prevVal >= $idealMin && $prevVal <= $idealMax);

        // Determine direction using mean-reversion outside ideal bounds, comfort-zone pull near edges, and gentle momentum inside.
        if ($prevVal < $idealMin) {
            $direction = mt_rand(1, 100) <= 80 ? 1 : -1;
        } elseif ($prevVal > $idealMax) {
            $direction = mt_rand(1, 100) <= 80 ? -1 : 1;
        } elseif ($biasUp) {
            $direction = mt_rand(1, 100) <= 75 ? 1 : -1;
        } elseif ($prevVal <= ($idealMin + $edgeBuffer)) {
            $direction = mt_rand(1, 100) <= 78 ? 1 : -1;
        } elseif ($prevVal >= ($idealMax - $edgeBuffer)) {
            $direction = mt_rand(1, 100) <= 78 ? -1 : 1;
        } else {
            $prevDelta = $prevBeforeVal !== null ? ($prevVal - $prevBeforeVal) : 0.0;
            if (abs($prevDelta) > 0.0001) {
                $sameSign = $prevDelta > 0 ? 1 : -1;
                $direction = mt_rand(1, 100) <= 60 ? $sameSign : -$sameSign;
            } else {
                $direction = mt_rand(0, 1) === 1 ? 1 : -1;
            }
        }

        $magnitude = $inIdeal && ! $biasUp
            ? (mt_rand(20, 55) / 100) * $step
            : (mt_rand(35, 85) / 100) * $step;

        $next = max($hardMin, min($hardMax, $prevVal + ($direction * $magnitude)));

        return round($next, $precision);
    }
}
