<?php

namespace Tests\Unit\Hardware;

use App\Models\SerialDebugLog;
use App\Services\Hardware\ModbusRtuCodecService;
use PHPUnit\Framework\TestCase;

class ModbusRtuCodecServiceTest extends TestCase
{
    private ModbusRtuCodecService $codec;

    protected function setUp(): void
    {
        parent::setUp();
        $this->codec = new ModbusRtuCodecService;
    }

    public function test_builds_standard_read_holding_registers_request_with_verified_crc16(): void
    {
        $txHex = $this->codec->buildReadHoldingRequest(1, 0, 7);

        $this->assertSame('01 03 00 00 00 07 04 08', $txHex);

        $decoded = $this->codec->decodeFrame($txHex);
        $this->assertSame(SerialDebugLog::STATUS_OK, $decoded['status']);
        $this->assertSame(SerialDebugLog::DIRECTION_TX, $decoded['direction']);
        $this->assertTrue($decoded['crc_valid']);
    }

    public function test_round_trip_encode_and_decode_for_7in1_values_including_negative_temperature(): void
    {
        $input = [
            'humidity' => 68.5,
            'temperature' => -2.4,
            'ec' => 1650,
            'ph' => 6.4,
            'nitrogen' => 112,
            'phosphorus' => 54,
            'potassium' => 185,
        ];

        $encoded = $this->codec->encode7in1Response($input);
        $this->assertTrue($encoded['crc_valid']);

        $decoded = $this->codec->decodeFrame($encoded['raw_hex']);
        $this->assertSame(SerialDebugLog::STATUS_OK, $decoded['status']);
        $this->assertSame(SerialDebugLog::DIRECTION_RX, $decoded['direction']);
        $this->assertTrue($decoded['crc_valid']);
        $this->assertCount(7, $decoded['registers']);

        $byKey = collect($decoded['registers'])->keyBy('key');
        $this->assertEqualsWithDelta(68.5, $byKey['humidity']['value'], 0.01);
        $this->assertEqualsWithDelta(-2.4, $byKey['temperature']['value'], 0.01);
        $this->assertEquals(1650, $byKey['ec']['value']);
        $this->assertEqualsWithDelta(6.4, $byKey['ph']['value'], 0.01);
        $this->assertEquals(112, $byKey['nitrogen']['value']);
        $this->assertEquals(54, $byKey['phosphorus']['value']);
        $this->assertEquals(185, $byKey['potassium']['value']);
    }

    public function test_detects_corrupt_crc_and_invalid_hex_frames(): void
    {
        $corrupt = $this->codec->encode7in1Response([
            'humidity' => 60.0,
            'temperature' => 25.0,
            'ec' => 1200,
            'ph' => 6.5,
            'nitrogen' => 90,
            'phosphorus' => 45,
            'potassium' => 150,
        ], 1, true);

        $decodedCorrupt = $this->codec->decodeFrame($corrupt['raw_hex']);
        $this->assertSame(SerialDebugLog::STATUS_CRC_ERROR, $decodedCorrupt['status']);
        $this->assertFalse($decodedCorrupt['crc_valid']);

        $decodedInvalid = $this->codec->decodeFrame('ZZ XX 1');
        $this->assertSame(SerialDebugLog::STATUS_INVALID_FRAME, $decodedInvalid['status']);
        $this->assertFalse($decodedInvalid['crc_valid']);
    }
}
