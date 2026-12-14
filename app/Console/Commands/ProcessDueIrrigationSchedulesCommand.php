<?php

namespace App\Console\Commands;

use App\Models\IrrigationLog;
use App\Models\IrrigationSchedule;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProcessDueIrrigationSchedulesCommand extends Command
{
    protected $signature = 'irrigation:process-due';

    protected $description = 'Close expired manual safety timers and process due irrigation schedules for Trainer Kit drawers.';

    public function handle(): int
    {
        $now = now();
        $closedManual = $this->closeExpiredManualSessions($now);

        $dueSchedules = IrrigationSchedule::with('device')
            ->where('is_active', true)
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', $now)
            ->orderBy('next_run_at')
            ->get();

        $processed = 0;

        foreach ($dueSchedules as $schedule) {
            $device = $schedule->device;
            if (! $device || ! $device->is_active) {
                continue;
            }

            DB::transaction(function () use ($schedule, $device, $now, &$processed): void {
                $slot = (int) $schedule->media_slot;
                $switchMode = $device->getDrawerSwitchMode($slot);

                if ($switchMode !== 'auto') {
                    IrrigationLog::create([
                        'school_id' => $schedule->school_id,
                        'device_id' => $device->id,
                        'media_slot' => $slot,
                        'irrigation_schedule_id' => $schedule->id,
                        'trigger_source' => 'schedule',
                        'action' => 'blocked',
                        'duration_seconds' => $schedule->duration_seconds,
                        'status' => 'blocked_manual',
                        'notes' => "Jadwal \"{$schedule->name}\" dilewati: saklar Media {$slot} di meja berada di mode ".strtoupper($switchMode).'.',
                        'started_at' => $now,
                        'ended_at' => $now,
                    ]);
                } elseif ($this->isSlotBusy($device->id, $slot, $now)) {
                    IrrigationLog::create([
                        'school_id' => $schedule->school_id,
                        'device_id' => $device->id,
                        'media_slot' => $slot,
                        'irrigation_schedule_id' => $schedule->id,
                        'trigger_source' => 'schedule',
                        'action' => 'blocked',
                        'duration_seconds' => $schedule->duration_seconds,
                        'status' => 'blocked_manual',
                        'notes' => "Jadwal \"{$schedule->name}\" dilewati: Media {$slot} sedang aktif menyiram.",
                        'started_at' => $now,
                        'ended_at' => $now,
                    ]);
                } else {
                    IrrigationLog::create([
                        'school_id' => $schedule->school_id,
                        'device_id' => $device->id,
                        'media_slot' => $slot,
                        'irrigation_schedule_id' => $schedule->id,
                        'trigger_source' => 'schedule',
                        'action' => 'start',
                        'duration_seconds' => $schedule->duration_seconds,
                        'status' => 'simulated',
                        'notes' => "Jadwal \"{$schedule->name}\" dieksekusi untuk Media {$slot} ({$schedule->duration_seconds} detik — Mode Simulasi / Menunggu ACK Kit).",
                        'started_at' => $now,
                        'ended_at' => $now->copy()->addSeconds((int) $schedule->duration_seconds),
                    ]);
                }

                $schedule->last_run_at = $now;

                if ($schedule->schedule_type === 'one_time') {
                    $schedule->is_active = false;
                    $schedule->next_run_at = null;
                } else {
                    $schedule->next_run_at = $schedule->computeNextRunAt($now);
                }

                $schedule->save();
                $processed++;
            });
        }

        $this->info("Closed {$closedManual} expired manual session(s) and processed {$processed} due irrigation schedule(s).");

        return self::SUCCESS;
    }

    private function closeExpiredManualSessions(CarbonInterface $now): int
    {
        $expired = IrrigationLog::query()
            ->where('trigger_source', 'manual_web')
            ->where('action', 'start')
            ->whereNull('ended_at')
            ->whereNotNull('planned_end_at')
            ->where('planned_end_at', '<=', $now)
            ->get();

        $count = 0;

        foreach ($expired as $log) {
            DB::transaction(function () use ($log, &$count): void {
                $endTime = $log->planned_end_at;
                $duration = max(1, (int) $log->started_at->diffInSeconds($endTime));

                $log->update([
                    'ended_at' => $endTime,
                    'duration_seconds' => $duration,
                ]);

                IrrigationLog::create([
                    'school_id' => $log->school_id,
                    'device_id' => $log->device_id,
                    'media_slot' => $log->media_slot,
                    'trigger_source' => 'manual_web',
                    'action' => 'stop',
                    'duration_seconds' => $duration,
                    'status' => 'simulated',
                    'notes' => "Auto-cutoff timer pengaman Media {$log->media_slot} selesai ({$duration} detik — Mode Simulasi).",
                    'triggered_by' => $log->triggered_by,
                    'started_at' => $endTime,
                    'ended_at' => $endTime,
                ]);

                $count++;
            });
        }

        return $count;
    }

    private function isSlotBusy(int $deviceId, int $slot, CarbonInterface $now): bool
    {
        $openManual = IrrigationLog::query()
            ->where('device_id', $deviceId)
            ->where('media_slot', $slot)
            ->where('trigger_source', 'manual_web')
            ->where('action', 'start')
            ->whereNull('ended_at')
            ->where(function ($q) use ($now): void {
                $q->whereNull('planned_end_at')
                    ->orWhere('planned_end_at', '>', $now);
            })
            ->exists();

        if ($openManual) {
            return true;
        }

        return IrrigationLog::query()
            ->where('device_id', $deviceId)
            ->where('media_slot', $slot)
            ->where('trigger_source', 'schedule')
            ->where('action', 'start')
            ->where('started_at', '<=', $now)
            ->whereNotNull('ended_at')
            ->where('ended_at', '>', $now)
            ->exists();
    }
}
