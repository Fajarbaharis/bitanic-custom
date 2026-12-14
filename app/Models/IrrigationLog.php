<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IrrigationLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'device_id',
        'media_slot',
        'irrigation_schedule_id',
        'trigger_source',
        'action',
        'duration_seconds',
        'status',
        'notes',
        'triggered_by',
        'started_at',
        'planned_end_at',
        'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'media_slot' => 'integer',
            'duration_seconds' => 'integer',
            'started_at' => 'datetime',
            'planned_end_at' => 'datetime',
            'ended_at' => 'datetime',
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

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(IrrigationSchedule::class, 'irrigation_schedule_id');
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
