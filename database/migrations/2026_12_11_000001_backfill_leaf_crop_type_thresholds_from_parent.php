<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Backfill any NULL threshold/growing_days columns on child CropTypes from their parent category
     * before removing runtime parent fallback in sensor evaluation services.
     */
    public function up(): void
    {
        $columns = [
            'growing_days',
            'optimal_ph_min',
            'optimal_ph_max',
            'optimal_ec_min',
            'optimal_ec_max',
            'optimal_temp_min',
            'optimal_temp_max',
            'optimal_moisture_min',
            'optimal_moisture_max',
            'optimal_n_min',
            'optimal_n_max',
            'optimal_p_min',
            'optimal_p_max',
            'optimal_k_min',
            'optimal_k_max',
        ];

        $children = DB::table('crop_types')
            ->whereNotNull('parent_id')
            ->get();

        if ($children->isEmpty()) {
            return;
        }

        $parents = DB::table('crop_types')
            ->whereIn('id', $children->pluck('parent_id')->unique()->all())
            ->get()
            ->keyBy('id');

        foreach ($children as $child) {
            $parent = $parents->get($child->parent_id);
            if (! $parent) {
                continue;
            }

            $updates = [];
            foreach ($columns as $col) {
                if ($child->{$col} === null && $parent->{$col} !== null) {
                    $updates[$col] = $parent->{$col};
                }
            }

            if ($updates !== []) {
                DB::table('crop_types')
                    ->where('id', $child->id)
                    ->update($updates);
            }
        }
    }

    public function down(): void
    {
        // Additive data backfill — intentionally non-destructive.
    }
};
