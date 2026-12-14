<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Media extends Model
{
    use HasFactory;

    protected $table = 'media';

    protected $fillable = [
        'school_id',
        'recipe_id',
        'name',
        'device_id',
        'media_slot',
        'status',
        'planted_at',
        'harvested_at',
        'soil_type_id',
        'crop_type_id',
        'activity_schedule_id',
        'plants',
        'plants_condition',
        'file_path',
        'file_name',
        'file_type',
        'file_size',
        'caption',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'recipe_id' => 'integer',
            'media_slot' => 'integer',
            'planted_at' => 'date',
            'harvested_at' => 'datetime',
            'soil_type_id' => 'integer',
            'crop_type_id' => 'integer',
            'plants' => 'array',
            'plants_condition' => 'array',
            'file_size' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function scopeHarvested(Builder $query): Builder
    {
        return $query->where('status', 'harvested');
    }

    public function getSlotLabelAttribute(): ?string
    {
        return $this->media_slot ? "Media {$this->media_slot}" : null;
    }

    public function getPrimaryPlantNameAttribute(): ?string
    {
        if ($this->relationLoaded('cropType') && $this->cropType) {
            return (string) $this->cropType->name;
        }

        if ($this->crop_type_id) {
            $cropName = $this->cropType()->value('name');
            if ($cropName) {
                return (string) $cropName;
            }
        }

        $plants = is_array($this->plants) ? $this->plants : [];

        return ! empty($plants) ? (string) reset($plants) : null;
    }

    public function getHstAttribute(): ?int
    {
        if (! $this->planted_at) {
            return null;
        }

        return max(0, (int) $this->planted_at->startOfDay()->diffInDays(now()->startOfDay(), false));
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(MediaRecipe::class, 'recipe_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function soilType(): BelongsTo
    {
        return $this->belongsTo(SoilType::class);
    }

    public function cropType(): BelongsTo
    {
        return $this->belongsTo(CropType::class);
    }

    public function activitySchedule(): BelongsTo
    {
        return $this->belongsTo(ActivitySchedule::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
