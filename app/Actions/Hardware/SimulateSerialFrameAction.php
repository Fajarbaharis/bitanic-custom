<?php

namespace App\Actions\Hardware;

use App\Models\Device;
use App\Models\SerialDebugLog;
use App\Services\Hardware\ModbusRtuCodecService;
use Illuminate\Support\Facades\DB;

class SimulateSerialFrameAction
{
    private const MAX_SIMULATION_LOGS_PER_SCHOOL = 200;

    public function __construct(
        private readonly ModbusRtuCodecService $codec,
    ) {}

    /**
     * Generate a realistic Modbus RTU TX/RX debugging cycle in simulation mode.
     *
     * Invariant: Simulation logs never update devices.last_seen_at.
     *
     * @return array{tx: SerialDebugLog, rx: SerialDebugLog}
     */
    public function execute(Device $device, string $scenario = 'normal', ?int $userId = null): array
    {
        return DB::transaction(function () use ($device, $scenario, $userId): array {
            $now = now();
            $txHex = $this->codec->buildReadHoldingRequest(1, 0, 7);
            $txDecoded = $this->codec->decodeFrame($txHex);

            $txLog = SerialDebugLog::create([
                'school_id' => $device->school_id,
                'device_id' => $device->id,
                'user_id' => $userId,
                'device_code' => $device->code,
                'direction' => SerialDebugLog::DIRECTION_TX,
                'provenance' => SerialDebugLog::PROVENANCE_SIMULATION,
                'protocol' => 'Modbus RS485 RTU',
                'slave_id' => 1,
                'function_code' => '03',
                'raw_hex' => $txHex,
                'crc_expected' => $txDecoded['crc_expected'],
                'crc_actual' => $txDecoded['crc_actual'],
                'crc_valid' => true,
                'status' => SerialDebugLog::STATUS_OK,
                'scenario' => $scenario,
                'decoded_registers' => [
                    'byte_count' => null,
                    'diagnostic' => $txDecoded['diagnostic'],
                    'registers' => [],
                ],
                'recorded_at' => $now,
            ]);

            if ($scenario === 'timeout') {
                $rxLog = SerialDebugLog::create([
                    'school_id' => $device->school_id,
                    'device_id' => $device->id,
                    'user_id' => $userId,
                    'device_code' => $device->code,
                    'direction' => SerialDebugLog::DIRECTION_RX,
                    'provenance' => SerialDebugLog::PROVENANCE_SIMULATION,
                    'protocol' => 'Modbus RS485 RTU',
                    'slave_id' => 1,
                    'function_code' => '03',
                    'raw_hex' => null,
                    'crc_expected' => null,
                    'crc_actual' => null,
                    'crc_valid' => false,
                    'status' => SerialDebugLog::STATUS_TIMEOUT,
                    'scenario' => 'timeout',
                    'decoded_registers' => [
                        'byte_count' => null,
                        'diagnostic' => 'Tidak ada respon dari Slave ID 0x01 setelah 1000ms. Periksa kabel A+/B- RS485 atau catu daya probe.',
                        'registers' => [],
                    ],
                    'recorded_at' => $now->copy()->addMilliseconds(100),
                ]);

                $this->pruneOldSimulationLogs((int) $device->school_id);

                return ['tx' => $txLog, 'rx' => $rxLog];
            }

            $sensorValues = $this->generateSampleValues($scenario);
            $corruptCrc = ($scenario === 'crc_error');
            $encoded = $this->codec->encode7in1Response($sensorValues, 1, $corruptCrc);
            $decoded = $this->codec->decodeFrame($encoded['raw_hex']);

            $rxLog = SerialDebugLog::create([
                'school_id' => $device->school_id,
                'device_id' => $device->id,
                'user_id' => $userId,
                'device_code' => $device->code,
                'direction' => SerialDebugLog::DIRECTION_RX,
                'provenance' => SerialDebugLog::PROVENANCE_SIMULATION,
                'protocol' => 'Modbus RS485 RTU',
                'slave_id' => $decoded['slave_id'],
                'function_code' => $decoded['function_code'],
                'raw_hex' => $encoded['raw_hex'],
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
                'recorded_at' => $now->copy()->addMilliseconds(45),
            ]);

            $this->pruneOldSimulationLogs((int) $device->school_id);

            return ['tx' => $txLog, 'rx' => $rxLog];
        });
    }

    /**
     * @return array{humidity: float, temperature: float, ec: int, ph: float, nitrogen: int, phosphorus: int, potassium: int}
     */
    private function generateSampleValues(string $scenario): array
    {
        if ($scenario === 'anomaly') {
            return [
                'humidity' => round(mt_rand(180, 290) / 10, 1),
                'temperature' => round(mt_rand(340, 395) / 10, 1),
                'ec' => mt_rand(2850, 3600),
                'ph' => round(mt_rand(41, 49) / 10, 1),
                'nitrogen' => mt_rand(15, 35),
                'phosphorus' => mt_rand(10, 24),
                'potassium' => mt_rand(40, 75),
            ];
        }

        return [
            'humidity' => round(mt_rand(610, 760) / 10, 1),
            'temperature' => round(mt_rand(235, 275) / 10, 1),
            'ec' => mt_rand(1200, 2100),
            'ph' => round(mt_rand(61, 69) / 10, 1),
            'nitrogen' => mt_rand(75, 130),
            'phosphorus' => mt_rand(40, 85),
            'potassium' => mt_rand(135, 220),
        ];
    }

    private function pruneOldSimulationLogs(int $schoolId): void
    {
        $cutoffIds = SerialDebugLog::where('school_id', $schoolId)
            ->where('provenance', SerialDebugLog::PROVENANCE_SIMULATION)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->skip(self::MAX_SIMULATION_LOGS_PER_SCHOOL)
            ->take(100)
            ->pluck('id');

        if ($cutoffIds->isNotEmpty()) {
            SerialDebugLog::whereIn('id', $cutoffIds)->delete();
        }
    }
}
