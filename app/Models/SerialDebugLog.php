<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SerialDebugLog extends Model
{
    use HasFactory;

    public const DIRECTION_TX = 'TX';

    public const DIRECTION_RX = 'RX';

    public const PROVENANCE_SIMULATION = 'simulation';

    public const PROVENANCE_HARDWARE = 'hardware';

    public const STATUS_OK = 'OK';

    public const STATUS_CRC_ERROR = 'CRC_ERROR';

    public const STATUS_TIMEOUT = 'TIMEOUT';

    public const STATUS_INVALID_FRAME = 'INVALID_FRAME';

    protected $fillable = [
        'school_id',
        'device_id',
        'user_id',
        'device_code',
        'direction',
        'provenance',
        'protocol',
        'slave_id',
        'function_code',
        'raw_hex',
        'crc_expected',
        'crc_actual',
        'crc_valid',
        'status',
        'scenario',
        'decoded_registers',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'slave_id' => 'integer',
            'crc_valid' => 'boolean',
            'decoded_registers' => 'array',
            'recorded_at' => 'datetime',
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeForSchool(Builder $query, int $schoolId): Builder
    {
        return $query->where('school_id', $schoolId);
    }
}
