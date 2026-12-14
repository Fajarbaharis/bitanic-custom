<?php

namespace App\Services\Hardware;

use App\Models\SerialDebugLog;

class ModbusRtuCodecService
{
    /**
     * Register map for the Bitanic 7-in-1 Soil RS485 Sensor (Holding Registers 0x0000 - 0x0006).
     *
     * @var array<int, array{address: string, key: string, label: string, unit: string, scale: float, signed: bool}>
     */
    public const REGISTER_MAP = [
        0 => ['address' => '0x0000', 'key' => 'humidity', 'label' => 'Kelembapan Tanah', 'unit' => '%', 'scale' => 0.1, 'signed' => false],
        1 => ['address' => '0x0001', 'key' => 'temperature', 'label' => 'Suhu Tanah', 'unit' => '°C', 'scale' => 0.1, 'signed' => true],
        2 => ['address' => '0x0002', 'key' => 'ec', 'label' => 'Konduktivitas (EC)', 'unit' => 'µS/cm', 'scale' => 1.0, 'signed' => false],
        3 => ['address' => '0x0003', 'key' => 'ph', 'label' => 'Derajat Keasaman (pH)', 'unit' => 'pH', 'scale' => 0.1, 'signed' => false],
        4 => ['address' => '0x0004', 'key' => 'nitrogen', 'label' => 'Nitrogen (N)', 'unit' => 'mg/kg', 'scale' => 1.0, 'signed' => false],
        5 => ['address' => '0x0005', 'key' => 'phosphorus', 'label' => 'Fosfor (P)', 'unit' => 'mg/kg', 'scale' => 1.0, 'signed' => false],
        6 => ['address' => '0x0006', 'key' => 'potassium', 'label' => 'Kalium (K)', 'unit' => 'mg/kg', 'scale' => 1.0, 'signed' => false],
    ];

    /**
     * Calculate standard 16-bit Modbus RTU CRC (polynomial 0xA001, initial 0xFFFF).
     *
     * @param  array<int, int>  $bytes
     */
    public function calculateCrc16(array $bytes): int
    {
        $crc = 0xFFFF;

        foreach ($bytes as $byte) {
            $crc ^= ($byte & 0xFF);
            for ($bit = 0; $bit < 8; $bit++) {
                if (($crc & 0x0001) !== 0) {
                    $crc = (($crc >> 1) ^ 0xA001) & 0xFFFF;
                } else {
                    $crc = ($crc >> 1) & 0xFFFF;
                }
            }
        }

        return $crc & 0xFFFF;
    }

    /**
     * Format CRC-16 integer as wire-order hex bytes (Low byte first, High byte second).
     */
    public function formatCrcWireHex(int $crc): string
    {
        $low = $crc & 0xFF;
        $high = ($crc >> 8) & 0xFF;

        return sprintf('%02X %02X', $low, $high);
    }

    /**
     * Build standard Modbus RTU Read Holding Registers (0x03) request frame.
     */
    public function buildReadHoldingRequest(int $slaveId = 1, int $startRegister = 0, int $registerCount = 7): string
    {
        $bytes = [
            $slaveId & 0xFF,
            0x03,
            ($startRegister >> 8) & 0xFF,
            $startRegister & 0xFF,
            ($registerCount >> 8) & 0xFF,
            $registerCount & 0xFF,
        ];

        $crc = $this->calculateCrc16($bytes);
        $bytes[] = $crc & 0xFF;
        $bytes[] = ($crc >> 8) & 0xFF;

        return $this->bytesToHex($bytes);
    }

    /**
     * Encode 7-in-1 soil sensor readings into a Modbus RTU response frame.
     *
     * @param  array{humidity: float|int, temperature: float|int, ec: float|int, ph: float|int, nitrogen: float|int, phosphorus: float|int, potassium: float|int}  $values
     * @return array{raw_hex: string, crc_expected: string, crc_actual: string, crc_valid: bool}
     */
    public function encode7in1Response(array $values, int $slaveId = 1, bool $corruptCrc = false): array
    {
        $bytes = [
            $slaveId & 0xFF,
            0x03,
            14, // 7 registers * 2 bytes = 14 bytes
        ];

        foreach (self::REGISTER_MAP as $spec) {
            $metricValue = (float) ($values[$spec['key']] ?? 0);
            $rawInt = (int) round($metricValue / $spec['scale']);

            if ($spec['signed']) {
                $rawInt = max(-32768, min(32767, $rawInt));
                $uint16 = $rawInt < 0 ? ($rawInt & 0xFFFF) : $rawInt;
            } else {
                $uint16 = max(0, min(65535, $rawInt));
            }

            $bytes[] = ($uint16 >> 8) & 0xFF;
            $bytes[] = $uint16 & 0xFF;
        }

        $expectedCrc = $this->calculateCrc16($bytes);
        $actualCrc = $corruptCrc ? ($expectedCrc ^ 0x00FF) : $expectedCrc;

        $bytes[] = $actualCrc & 0xFF;
        $bytes[] = ($actualCrc >> 8) & 0xFF;

        return [
            'raw_hex' => $this->bytesToHex($bytes),
            'crc_expected' => $this->formatCrcWireHex($expectedCrc),
            'crc_actual' => $this->formatCrcWireHex($actualCrc),
            'crc_valid' => ! $corruptCrc,
        ];
    }

    /**
     * Parse and validate any raw Modbus RTU hex frame (TX request or 7-in-1 RX response).
     *
     * @return array{
     *     status: string,
     *     direction: string,
     *     slave_id: int,
     *     function_code: string,
     *     byte_count: int|null,
     *     raw_hex: string,
     *     crc_expected: string|null,
     *     crc_actual: string|null,
     *     crc_valid: bool,
     *     registers: array<int, array<string, mixed>>,
     *     diagnostic: string|null
     * }
     */
    public function decodeFrame(string $rawHex): array
    {
        $cleaned = strtoupper(preg_replace('/\s+/', '', trim($rawHex)) ?? '');

        if ($cleaned === '' || ! preg_match('/^[0-9A-F]+$/', $cleaned) || strlen($cleaned) % 2 !== 0) {
            return [
                'status' => SerialDebugLog::STATUS_INVALID_FRAME,
                'direction' => SerialDebugLog::DIRECTION_RX,
                'slave_id' => 1,
                'function_code' => '03',
                'byte_count' => null,
                'raw_hex' => trim($rawHex),
                'crc_expected' => null,
                'crc_actual' => null,
                'crc_valid' => false,
                'registers' => [],
                'diagnostic' => 'Format hex tidak valid: pastikan hanya berisi karakter 0-9/A-F dengan panjang byte genap.',
            ];
        }

        $bytes = array_map(static fn (string $hexPair): int => (int) hexdec($hexPair), str_split($cleaned, 2));
        $normalizedHex = $this->bytesToHex($bytes);

        if (count($bytes) < 5) {
            return [
                'status' => SerialDebugLog::STATUS_INVALID_FRAME,
                'direction' => SerialDebugLog::DIRECTION_RX,
                'slave_id' => $bytes[0] ?? 1,
                'function_code' => sprintf('%02X', $bytes[1] ?? 0),
                'byte_count' => null,
                'raw_hex' => $normalizedHex,
                'crc_expected' => null,
                'crc_actual' => null,
                'crc_valid' => false,
                'registers' => [],
                'diagnostic' => 'Panjang frame terlalu pendek untuk paket Modbus RTU (minimal 5 byte termasuk CRC-16).',
            ];
        }

        $payloadBytes = array_slice($bytes, 0, -2);
        $crcLow = $bytes[count($bytes) - 2];
        $crcHigh = $bytes[count($bytes) - 1];
        $actualCrc = ($crcHigh << 8) | $crcLow;
        $expectedCrc = $this->calculateCrc16($payloadBytes);
        $crcValid = ($actualCrc === $expectedCrc);

        $slaveId = $bytes[0];
        $functionCode = sprintf('%02X', $bytes[1]);

        // Detect standard 8-byte Master Request frame (TX)
        if (count($bytes) === 8 && $bytes[1] === 0x03) {
            $startAddr = ($bytes[2] << 8) | $bytes[3];
            $regCount = ($bytes[4] << 8) | $bytes[5];

            return [
                'status' => $crcValid ? SerialDebugLog::STATUS_OK : SerialDebugLog::STATUS_CRC_ERROR,
                'direction' => SerialDebugLog::DIRECTION_TX,
                'slave_id' => $slaveId,
                'function_code' => $functionCode,
                'byte_count' => null,
                'raw_hex' => $normalizedHex,
                'crc_expected' => $this->formatCrcWireHex($expectedCrc),
                'crc_actual' => $this->formatCrcWireHex($actualCrc),
                'crc_valid' => $crcValid,
                'registers' => [],
                'diagnostic' => $crcValid
                    ? sprintf('Permintaan baca %d holding register mulai alamat 0x%04X ke Slave %d.', $regCount, $startAddr, $slaveId)
                    : 'Checksum CRC-16 pada frame permintaan (TX) tidak cocok.',
            ];
        }

        // Standard 7-in-1 Response frame (RX): [Slave][0x03][ByteCount=14][14 bytes data][CRC_L][CRC_H]
        $byteCount = $bytes[2];
        $expectedPayloadLength = 3 + $byteCount + 2;

        if ($bytes[1] !== 0x03 || count($bytes) !== $expectedPayloadLength || $byteCount % 2 !== 0) {
            return [
                'status' => $crcValid ? SerialDebugLog::STATUS_INVALID_FRAME : SerialDebugLog::STATUS_CRC_ERROR,
                'direction' => SerialDebugLog::DIRECTION_RX,
                'slave_id' => $slaveId,
                'function_code' => $functionCode,
                'byte_count' => $byteCount,
                'raw_hex' => $normalizedHex,
                'crc_expected' => $this->formatCrcWireHex($expectedCrc),
                'crc_actual' => $this->formatCrcWireHex($actualCrc),
                'crc_valid' => $crcValid,
                'registers' => [],
                'diagnostic' => $crcValid
                    ? sprintf('Struktur respon tidak sesuai standar Function Code 0x03 (Byte Count=%d, Total=%d byte).', $byteCount, count($bytes))
                    : 'CRC-16 tidak valid dan panjang frame tidak sesuai standar paket respon 7-in-1.',
            ];
        }

        $registers = [];
        $registerCount = (int) ($byteCount / 2);

        for ($i = 0; $i < $registerCount; $i++) {
            $hi = $bytes[3 + ($i * 2)];
            $lo = $bytes[4 + ($i * 2)];
            $uint16 = ($hi << 8) | $lo;
            $spec = self::REGISTER_MAP[$i] ?? null;

            $decimal = $uint16;
            if ($spec && $spec['signed'] && $uint16 >= 0x8000) {
                $decimal = $uint16 - 0x10000;
            }

            $converted = $spec ? round($decimal * $spec['scale'], 2) : $decimal;

            $registers[] = [
                'index' => $i,
                'address' => $spec['address'] ?? sprintf('0x%04X', $i),
                'key' => $spec['key'] ?? "reg_{$i}",
                'label' => $spec['label'] ?? "Register {$i}",
                'raw_hex' => sprintf('%02X %02X', $hi, $lo),
                'decimal' => $decimal,
                'value' => $converted,
                'unit' => $spec['unit'] ?? 'raw',
            ];
        }

        return [
            'status' => $crcValid ? SerialDebugLog::STATUS_OK : SerialDebugLog::STATUS_CRC_ERROR,
            'direction' => SerialDebugLog::DIRECTION_RX,
            'slave_id' => $slaveId,
            'function_code' => $functionCode,
            'byte_count' => $byteCount,
            'raw_hex' => $normalizedHex,
            'crc_expected' => $this->formatCrcWireHex($expectedCrc),
            'crc_actual' => $this->formatCrcWireHex($actualCrc),
            'crc_valid' => $crcValid,
            'registers' => $registers,
            'diagnostic' => $crcValid
                ? 'Frame valid. Seluruh register berhasil didekode dan CRC-16 cocok.'
                : 'CRC-16 Mismatch! Data register berisiko korup akibat interferensi kabel RS485 atau baud rate tidak sinkron.',
        ];
    }

    /**
     * @param  array<int, int>  $bytes
     */
    private function bytesToHex(array $bytes): string
    {
        return implode(' ', array_map(static fn (int $b): string => sprintf('%02X', $b & 0xFF), $bytes));
    }
}
