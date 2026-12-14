<?php

namespace App\Actions\Agronomy;

use App\Models\Device;

class SetActiveSensorSlotAction
{
    /**
     * Mark which physical drawer slot (1..3, or null to clear) is currently probed by the 7-in-1 sensor.
     */
    public function execute(int $schoolId, int $deviceId, ?int $mediaSlot): Device
    {
        $device = Device::query()
            ->where('school_id', $schoolId)
            ->where('is_active', true)
            ->findOrFail($deviceId);

        $device->update([
            'active_media_slot' => $mediaSlot,
        ]);

        return $device->refresh();
    }
}
