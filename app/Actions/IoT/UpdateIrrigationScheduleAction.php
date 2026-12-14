<?php

namespace App\Actions\IoT;

use App\Models\IrrigationSchedule;

class UpdateIrrigationScheduleAction
{
    public function __construct(
        private readonly CreateIrrigationScheduleAction $creator
    ) {}

    /**
     * Update an existing irrigation schedule with conflict detection and next_run_at recalculation.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(IrrigationSchedule $schedule, array $data): IrrigationSchedule
    {
        $slot = (int) $data['media_slot'];
        $attributes = $this->creator->normalizePayload($data);

        if ($schedule->is_active) {
            $this->creator->assertNoConflict($schedule->device, $slot, $attributes, $schedule->id);
        }

        $schedule->fill(array_merge($attributes, [
            'media_slot' => $slot,
        ]));

        $schedule->next_run_at = $schedule->is_active ? $schedule->computeNextRunAt() : null;
        $schedule->save();

        return $schedule;
    }
}
