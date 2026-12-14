<?php

namespace Tests\Unit;

use App\Services\Geo\SmartQueryNormalizer;
use PHPUnit\Framework\TestCase;

class SmartQueryNormalizerTest extends TestCase
{
    public function test_normalizes_school_abbreviations(): void
    {
        $this->assertEquals('SMK Negeri 1 Cibadak', SmartQueryNormalizer::normalize('smkn 1 cibadak'));
        $this->assertEquals('SMK 2 Berdikari', SmartQueryNormalizer::normalize('smks 2 berdikari'));
        $this->assertEquals('SMA Negeri 1 Sukaraja', SmartQueryNormalizer::normalize('sman 1 sukaraja'));
    }

    public function test_cleans_excess_spaces_and_punctuation(): void
    {
        $this->assertEquals('SMK Negeri 1 Cibadak', SmartQueryNormalizer::normalize('  smkn   1,  cibadak  '));
    }

    public function test_detects_eight_digit_npsn(): void
    {
        $this->assertTrue(SmartQueryNormalizer::isNpsn('20202283'));
        $this->assertTrue(SmartQueryNormalizer::isNpsn(' 20202283 '));
        $this->assertFalse(SmartQueryNormalizer::isNpsn('12345'));
        $this->assertFalse(SmartQueryNormalizer::isNpsn('smkn1cibadak'));
    }

    public function test_extracts_tokens_cleanly(): void
    {
        $tokens = SmartQueryNormalizer::extractTokens('smkn 1 cibadak kab sukabumi');
        $this->assertContains('smkn', $tokens);
        $this->assertContains('1', $tokens);
        $this->assertContains('cibadak', $tokens);
        $this->assertContains('sukabumi', $tokens);
        $this->assertNotContains('kab', $tokens);
    }
}
