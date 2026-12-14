<?php

namespace App\Services\Hardware;

use App\Models\TrainerKitHandover;
use App\Models\TrainerKitInventory;
use Carbon\Carbon;

class TrainerKitBastNumberGenerator
{
    private const PREFIX = 'BAST';

    /**
     * Suggest the next official BAST document number for the given transaction date/year.
     * Follows the vocational administrative format: BAST/{YEAR}/{SEQUENCE} (e.g. BAST/2026/0001).
     * Numbers already used by manual references are safely skipped.
     */
    public function generate(?TrainerKitInventory $inventory = null, ?Carbon $date = null): string
    {
        $year = ($date ?? now())->year;
        $prefix = sprintf('%s/%d/', self::PREFIX, $year);

        $usedNumbers = TrainerKitHandover::query()
            ->where('bast_number', 'like', $prefix.'%')
            ->pluck('bast_number')
            ->map(fn ($number) => (string) $number)
            ->all();

        $sequence = 1;
        foreach ($usedNumbers as $number) {
            if (preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', $number, $matches) === 1) {
                $sequence = max($sequence, (int) $matches[1] + 1);
            }
        }

        do {
            $candidate = sprintf('%s%04d', $prefix, $sequence++);
        } while (in_array($candidate, $usedNumbers, true));

        return $candidate;
    }
}
