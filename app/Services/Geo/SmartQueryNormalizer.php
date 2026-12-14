<?php

namespace App\Services\Geo;

class SmartQueryNormalizer
{
    /**
     * Common Indonesian educational and administrative abbreviations dictionary.
     *
     * @var array<string, string>
     */
    protected static array $abbreviations = [
        'smkn' => 'SMK Negeri',
        'smks' => 'SMK',
        'smk' => 'SMK',
        'sman' => 'SMA Negeri',
        'smas' => 'SMA',
        'sma' => 'SMA',
        'smpn' => 'SMP Negeri',
        'smps' => 'SMP',
        'smp' => 'SMP',
        'sdn' => 'SD Negeri',
        'sds' => 'SD',
        'sd' => 'SD',
        'stmn' => 'STM Negeri',
        'stm' => 'STM',
        'matsan' => 'MTs Negeri',
        'mtsn' => 'MTs Negeri',
        'man' => 'MA Negeri',
        'kec' => 'Kecamatan',
        'kec.' => 'Kecamatan',
        'kab' => 'Kabupaten',
        'kab.' => 'Kabupaten',
        'prov' => 'Provinsi',
        'prov.' => 'Provinsi',
    ];

    /**
     * Clean and normalize a search query string.
     */
    public static function normalize(string $query): string
    {
        $raw = trim($query);
        if ($raw === '') {
            return '';
        }

        // 1. Remove redundant punctuation and replace multiple spaces
        $clean = preg_replace('/[,\/\\_]+/', ' ', $raw);
        $clean = preg_replace('/\s+/', ' ', (string) $clean);
        $clean = trim((string) $clean);

        // 2. Expand known abbreviations word by word
        $words = explode(' ', $clean);
        $expanded = [];

        foreach ($words as $word) {
            $lower = mb_strtolower($word, 'UTF-8');
            if (isset(self::$abbreviations[$lower])) {
                $expanded[] = self::$abbreviations[$lower];
            } else {
                $expanded[] = mb_convert_case($word, MB_CASE_TITLE, 'UTF-8');
            }
        }

        $result = implode(' ', $expanded);

        return trim((string) preg_replace('/\s+/', ' ', $result));
    }

    /**
     * Extract the core distinctive keywords by stripping generic school prefixes.
     * E.g. "smks wikrama bogor" -> "wikrama bogor"
     */
    public static function extractCoreKeywords(string $query): string
    {
        $lower = mb_strtolower(trim($query), 'UTF-8');
        $clean = preg_replace('/\b(smks|smkn|smk|smas|sman|sma|smpn|smps|smp|sdn|sds|sd|stmn|stm|swasta|negeri|sekolah|menengah|kejuruan|atas)\b/i', ' ', $lower);
        $clean = preg_replace('/\s+/', ' ', (string) $clean);

        return trim((string) $clean);
    }

    /**
     * Check if query is an 8-digit NPSN code.
     */
    public static function isNpsn(string $query): bool
    {
        $digitsOnly = preg_replace('/\D/', '', $query);

        return strlen((string) $digitsOnly) === 8 && strlen(trim($query)) <= 10;
    }

    /**
     * Extract clean lowercase alphanumeric tokens without stop words.
     *
     * @return array<int, string>
     */
    public static function extractTokens(string $query): array
    {
        $lower = mb_strtolower(trim($query), 'UTF-8');
        $rawTokens = preg_split('/[^a-z0-9]+/i', $lower);

        $tokens = [];
        $stopwords = ['di', 'ke', 'dari', 'yang', 'dan', 'pada', 'untuk', 'kab', 'kec', 'prov', 'kota'];

        foreach ((array) $rawTokens as $t) {
            if ((mb_strlen($t, 'UTF-8') >= 2 || is_numeric($t)) && ! in_array($t, $stopwords, true)) {
                $tokens[] = $t;
            }
        }

        return array_values(array_unique($tokens));
    }
}
