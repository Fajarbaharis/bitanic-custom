<?php

namespace App\Actions\IoT;

use App\Models\Device;
use App\Models\IrrigationSchedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateIrrigationScheduleAction
{
    /**
     * Create an automated irrigation schedule for a single Trainer Kit drawer.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(Device $device, array $data, ?User $user = null): IrrigationSchedule
    {
        $slot = (int) $data['media_slot'];
        $attributes = $this->normalizePayload($data);
        $this->assertNoConflict($device, $slot, $attributes);

        $schedule = new IrrigationSchedule(array_merge($attributes, [
            'school_id' => $device->school_id,
            'device_id' => $device->id,
            'media_slot' => $slot,
            'is_active' => true,
            'created_by' => $user?->id,
        ]));

        $schedule->next_run_at = $schedule->computeNextRunAt();
        $schedule->save();

        return $schedule;
    }

    /**
     * Create identical automated irrigation schedules across multiple drawer slots (1..3) atomically.
     *
     * @param  array<int, int>  $slots
     * @param  array<string, mixed>  $data
     * @return Collection<int, IrrigationSchedule>
     */
    public function executeForSlots(Device $device, array $slots, array $data, ?User $user = null): Collection
    {
        $cleanSlots = array_values(array_unique(array_filter(
            array_map('intval', $slots),
            fn (int $s) => in_array($s, [1, 2, 3], true)
        )));

        $attributes = $this->normalizePayload($data);

        return DB::transaction(function () use ($device, $cleanSlots, $attributes, $user): Collection {
            $created = collect();

            foreach ($cleanSlots as $slot) {
                $this->assertNoConflict($device, $slot, $attributes);

                $schedule = new IrrigationSchedule(array_merge($attributes, [
                    'school_id' => $device->school_id,
                    'device_id' => $device->id,
                    'media_slot' => $slot,
                    'is_active' => true,
                    'created_by' => $user?->id,
                ]));

                $schedule->next_run_at = $schedule->computeNextRunAt();
                $schedule->save();
                $created->push($schedule);
            }

            return $created;
        });
    }

    /**
     * Normalize incoming schedule attributes.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function normalizePayload(array $data): array
    {
        $type = (string) $data['schedule_type'];

        $runAt = null;
        if ($type === 'one_time' && ! empty($data['run_at'])) {
            $runAt = Carbon::parse((string) $data['run_at'], 'Asia/Jakarta')->utc();
        }

        $dailyTimes = null;
        if ($type === 'daily_fixed') {
            $rawTimes = is_array($data['daily_times'] ?? null) ? $data['daily_times'] : [];
            $dailyTimes = collect($rawTimes)
                ->map(fn ($t) => trim((string) $t))
                ->filter(fn ($t) => preg_match('/^\d{2}:\d{2}$/', $t))
                ->unique()
                ->sort()
                ->values()
                ->all();
        }

        return [
            'name' => trim((string) $data['name']),
            'schedule_type' => $type,
            'duration_seconds' => (int) ($data['duration_seconds'] ?? 15),
            'run_at' => $runAt,
            'interval_hours' => $type === 'interval' ? (int) ($data['interval_hours'] ?? 10) : null,
            'anchor_time' => $type === 'interval' ? (string) ($data['anchor_time'] ?: '07:00') : null,
            'daily_times' => $dailyTimes,
        ];
    }

    /**
     * Ensure no identical active schedule exists on the target slot.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function assertNoConflict(
        Device $device,
        int $slot,
        array $attributes,
        ?int $excludeScheduleId = null
    ): void {
        $existing = IrrigationSchedule::query()
            ->where('school_id', $device->school_id)
            ->where('device_id', $device->id)
            ->where('media_slot', $slot)
            ->where('is_active', true)
            ->when($excludeScheduleId !== null, fn ($q) => $q->where('id', '!=', $excludeScheduleId))
            ->get();

        $type = $attributes['schedule_type'];

        foreach ($existing as $other) {
            if ($type === 'daily_fixed' && $other->schedule_type === 'daily_fixed') {
                $overlap = array_intersect(
                    (array) ($attributes['daily_times'] ?? []),
                    (array) ($other->daily_times ?? [])
                );
                if (! empty($overlap)) {
                    $timesStr = implode(', ', $overlap);
                    throw ValidationException::withMessages([
                        'daily_times' => "Konflik jadwal pada Media {$slot}: jam {$timesStr} WIB sudah dipakai oleh jadwal \"{$other->name}\".",
                    ]);
                }
            }

            if ($type === 'one_time' && $other->schedule_type === 'one_time' && $attributes['run_at'] && $other->run_at) {
                if ($attributes['run_at']->format('Y-m-d H:i') === $other->run_at->format('Y-m-d H:i')) {
                    throw ValidationException::withMessages([
                        'run_at' => "Konflik jadwal pada Media {$slot}: waktu yang sama sudah dipakai oleh jadwal \"{$other->name}\".",
                    ]);
                }
            }

            if ($type === 'interval' && $other->schedule_type === 'interval') {
                if (
                    (int) $attributes['interval_hours'] === (int) $other->interval_hours
                    && (string) $attributes['anchor_time'] === (string) ($other->anchor_time ?: '07:00')
                ) {
                    throw ValidationException::withMessages([
                        'interval_hours' => "Konflik jadwal pada Media {$slot}: interval {$attributes['interval_hours']} jam (mulai {$attributes['anchor_time']}) sudah aktif di \"{$other->name}\".",
                    ]);
                }
            }
        }
    }
}
