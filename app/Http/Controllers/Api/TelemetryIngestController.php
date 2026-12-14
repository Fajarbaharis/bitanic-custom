<?php

namespace App\Http\Controllers\Api;

use App\Actions\Hardware\IngestManualHexFrameAction;
use App\Actions\Telemetry\IngestTelemetryAction;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\SerialDebugLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelemetryIngestController extends Controller
{
    public function store(Request $request, IngestTelemetryAction $action, IngestManualHexFrameAction $serialAction): JsonResponse
    {
        $validated = $request->validate([
            'soilrs485' => 'required|array',
            'soilrs485.Nitrogen' => 'nullable|numeric',
            'soilrs485.Phosporus' => 'nullable|numeric',
            'soilrs485.Phosphorus' => 'nullable|numeric',
            'soilrs485.Kalium' => 'nullable|numeric',
            'soilrs485.Potassium' => 'nullable|numeric',
            'soilrs485.Ec' => 'nullable|numeric',
            'soilrs485.Ph' => 'nullable|numeric',
            'soilrs485.Temperature' => 'nullable|numeric',
            'soilrs485.Humidity' => 'nullable|numeric',
            'soilrs485.FlowRate' => 'nullable|numeric',
            'soilrs485.flow_rate' => 'nullable|numeric',
            'soilrs485.Debit' => 'nullable|numeric',
            'flow_rate' => 'nullable|numeric',
            'FlowRate' => 'nullable|numeric',
            'debit' => 'nullable|numeric',
            'raw_frame_hex' => 'nullable|string|max:512',
        ]);

        /** @var Device $device */
        $device = $request->attributes->get('device');

        // Security check: if authenticated by key, reject cross-device spoofing attempt
        if ($device && $request->filled('device_id')) {
            $requestedId = (string) $request->input('device_id');
            if ($requestedId !== (string) $device->id && $requestedId !== (string) $device->code) {
                return response()->json([
                    'success' => false,
                    'message' => 'Device ID in payload does not match authenticated device key.',
                ], 403);
            }
        }

        // Fallback jika device_id dikirim di body dan cocok (hanya jika device attribute belum di-set)
        if (! $device && $request->filled('device_id')) {
            $device = Device::where('code', $request->device_id)->orWhere('id', $request->device_id)->first();
        }

        if (! $device) {
            return response()->json([
                'success' => false,
                'message' => 'Target device could not be identified.',
            ], 422);
        }

        $reading = $action->execute($device, $validated, provenance: 'hardware');

        if ($request->filled('raw_frame_hex')) {
            $serialAction->execute(
                $device,
                (string) $request->input('raw_frame_hex'),
                null,
                SerialDebugLog::PROVENANCE_HARDWARE,
                'hardware_ingest'
            );
        }

        $formatReading = static fn ($val): ?float => $val !== null ? (float) $val : null;

        return response()->json([
            'success' => true,
            'message' => 'Telemetry reading successfully ingested and evaluated.',
            'data' => [
                'id' => $reading->id,
                'device_code' => $device->code,
                'recorded_at' => $reading->recorded_at->toIso8601String(),
                'readings' => [
                    'nitrogen' => $formatReading($reading->nitrogen),
                    'phosphorus' => $formatReading($reading->phosphorus),
                    'potassium' => $formatReading($reading->potassium),
                    'ec' => $formatReading($reading->ec),
                    'ph' => $formatReading($reading->ph),
                    'temperature' => $formatReading($reading->temperature),
                    'humidity' => $formatReading($reading->humidity),
                    'flow_rate' => $formatReading($reading->flow_rate),
                ],
                'threshold_flags' => $reading->threshold_flags,
            ],
        ], 201);
    }
}
