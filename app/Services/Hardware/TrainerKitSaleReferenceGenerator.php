<?php

namespace App\Services\Hardware;

use App\Models\TrainerKitSaleRecord;
use Carbon\Carbon;

class TrainerKitSaleReferenceGenerator
{
    private const PREFIX = 'PO';

    /**
     * Suggest the next PO reference for the given transaction year.
     * Numbers already used by manual references are skipped.
     */
    public function generate(?Carbon $date = null): string
    {
        $prefix = sprintf('%s-%d-', self::PREFIX, ($date ?? now())->year);

        $usedReferences = TrainerKitSaleRecord::query()
            ->where('sale_reference', 'like', $prefix.'%')
            ->pluck('sale_reference')
            ->map(fn ($reference) => (string) $reference)
            ->all();

        $sequence = 1;
        foreach ($usedReferences as $reference) {
            if (preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', $reference, $matches) === 1) {
                $sequence = max($sequence, (int) $matches[1] + 1);
            }
        }

        do {
            $candidate = sprintf('%s%04d', $prefix, $sequence++);
        } while (in_array($candidate, $usedReferences, true));

        return $candidate;
    }
}
