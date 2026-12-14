<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MediaRecipe extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'name',
        'soil_type_id',
        'crop_type_id',
        'plants',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'school_id' => 'integer',
            'soil_type_id' => 'integer',
            'crop_type_id' => 'integer',
            'plants' => 'array',
            'created_by' => 'integer',
        ];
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

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function soilType(): BelongsTo
    {
        return $this->belongsTo(SoilType::class);
    }

    public function cropType(): BelongsTo
    {
        return $this->belongsTo(CropType::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function mediaInstances(): HasMany
    {
        return $this->hasMany(Media::class, 'recipe_id');
    }

    public function activeDrawerInstances(): HasMany
    {
        return $this->hasMany(Media::class, 'recipe_id')
            ->where('status', 'active')
            ->whereNotNull('device_id')
            ->whereNotNull('media_slot');
    }
}
