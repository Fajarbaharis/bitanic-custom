<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'school_name',
        'academic_year',
        'semester',
        'course_name',
        'lead_teacher',
        'use_national_modules',
        'sensor_thresholds',
        'audio_alarm_enabled',
        'auto_sync_interval_sec',
        'kiosk_pin_hash',
    ];

    protected $hidden = [
        'kiosk_pin_hash',
    ];

    protected function casts(): array
    {
        return [
            'use_national_modules' => 'boolean',
            'sensor_thresholds' => 'array',
            'audio_alarm_enabled' => 'boolean',
            'auto_sync_interval_sec' => 'integer',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
