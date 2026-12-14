<?php

namespace App\Actions\Hardware;

use App\Models\Device;
use App\Models\SerialDebugLog;
use App\Services\Hardware\ModbusRtuCodecService;

class IngestManualHexFrameAction
{
    public function __construct(
        private readonly ModbusRtuCodecService $codec,
    ) {}

    /**
     * Decode and record a manually supplied hex frame for protocol inspection/training.
     *
     * Invariant: Provenance stays 'simulation' and never alters devices.last_seen_at.
     */
    public function execute(
        Device $device,
        string $rawHex,
        ?int $userId = null,
        string $provenance = SerialDebugLog::PROVENANCE_SIMULATION,
        string $scenario = 'manual_decode'
    ): SerialDebugLog {
        $decoded = $this->codec->decodeFrame($rawHex);

        return SerialDebugLog::create([
            'school_id' => $device->school_id,
            'device_id' => $device->id,
            'user_id' => $userId,
            'device_code' => $device->code,
            'direction' => $decoded['direction'],
            'provenance' => $provenance,
            'protocol' => 'Modbus RS485 RTU',
            'slave_id' => $decoded['slave_id'],
            'function_code' => $decoded['function_code'],
            'raw_hex' => $decoded['raw_hex'],
            'crc_expected' => $decoded['crc_expected'],
            'crc_actual' => $decoded['crc_actual'],
            'crc_valid' => $decoded['crc_valid'],
            'status' => $decoded['status'],
            'scenario' => $scenario,
            'decoded_registers' => [
                'byte_count' => $decoded['byte_count'],
                'diagnostic' => $decoded['diagnostic'],
                'registers' => $decoded['registers'],
            ],
            'recorded_at' => now(),
        ]);
    }
}
