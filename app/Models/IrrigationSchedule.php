<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IrrigationSchedule extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'device_id',
        'media_slot',
        'name',
        'schedule_type',
        'duration_seconds',
        'run_at',
        'interval_hours',
        'anchor_time',
        'daily_times',
        'is_active',
        'last_run_at',
        'next_run_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'media_slot' => 'integer',
            'duration_seconds' => 'integer',
            'run_at' => 'datetime',
            'interval_hours' => 'integer',
            'daily_times' => 'array',
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
            'next_run_at' => 'datetime',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(IrrigationLog::class);
    }

    /**
     * Compute the next execution timestamp based on schedule_type (one_time, interval, daily_fixed).
     */
    public function computeNextRunAt(?Carbon $reference = null): ?Carbon
    {
        if (! $this->is_active) {
            return null;
        }

        $now = ($reference ?? now())->copy()->timezone('Asia/Jakarta');

        if ($this->schedule_type === 'one_time') {
            if (! $this->run_at) {
                return null;
            }
            $target = $this->run_at->copy()->timezone('Asia/Jakarta');

            return $target->greaterThan($now) ? $target->utc() : null;
        }

        if ($this->schedule_type === 'interval') {
            $hours = max(1, (int) ($this->interval_hours ?? 1));

            if ($this->last_run_at) {
                $candidate = $this->last_run_at->copy()->timezone('Asia/Jakarta')->addHours($hours);
                while ($candidate->lessThanOrEqualTo($now)) {
                    $candidate->addHours($hours);
                }

                return $candidate->utc();
            }

            $anchor = $this->anchor_time ?: '07:00';
            [$h, $m] = array_pad(explode(':', $anchor), 2, '0');
            $candidate = $now->copy()->setTime((int) $h, (int) $m, 0);
            while ($candidate->lessThanOrEqualTo($now)) {
                $candidate->addHours($hours);
            }

            return $candidate->utc();
        }

        if ($this->schedule_type === 'daily_fixed') {
            $times = collect($this->daily_times ?? [])
                ->filter(fn ($t) => is_string($t) && preg_match('/^\d{2}:\d{2}$/', $t))
                ->unique()
                ->sort()
                ->values();

            if ($times->isEmpty()) {
                return null;
            }

            foreach ($times as $timeStr) {
                [$h, $m] = explode(':', $timeStr);
                $candidate = $now->copy()->setTime((int) $h, (int) $m, 0);
                if ($candidate->greaterThan($now)) {
                    return $candidate->utc();
                }
            }

            [$firstH, $firstM] = explode(':', $times->first());

            return $now->copy()->addDay()->setTime((int) $firstH, (int) $firstM, 0)->utc();
        }

        return null;
    }

    public function getScheduleSummaryAttribute(): string
    {
        return match ($this->schedule_type) {
            'one_time' => $this->run_at
                ? 'Sekali pada '.$this->run_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y, H:i').' WIB'
                : 'Sekali saja',
            'interval' => 'Setiap '.($this->interval_hours ?? 1).' jam sekali (mulai '.($this->anchor_time ?: '07:00').' WIB)',
            'daily_fixed' => 'Setiap hari jam '.implode(', ', (array) ($this->daily_times ?? [])).' WIB',
            default => '-',
        };
    }
}
