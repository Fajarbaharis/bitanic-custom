<?php

namespace App\Actions\Agronomy;

use App\Models\Device;
use App\Models\Media;
use Illuminate\Support\Facades\DB;

class HarvestMediaAction
{
    /**
     * Complete/harvest a planting media cycle, archiving it while freeing the Trainer Kit drawer.
     */
    public function execute(Media $media): Media
    {
        return DB::transaction(function () use ($media): Media {
            $deviceId = $media->device_id;
            $slot = $media->media_slot;

            $media->update([
                'status' => 'harvested',
                'harvested_at' => now(),
                'device_id' => null,
                'media_slot' => null,
            ]);

            if ($deviceId && $slot) {
                Device::query()
                    ->whereKey($deviceId)
                    ->where('active_media_slot', $slot)
                    ->update(['active_media_slot' => null]);
            }

            return $media->refresh();
        });
    }
}
