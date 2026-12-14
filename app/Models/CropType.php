<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class CropType extends Model
{
    use HasFactory;

    protected $fillable = [
        'parent_id',
        'school_id',
        'is_global',
        'name',
        'scientific_name',
        'category',
        'photo_path',
        'description',
        'growing_days',
        'optimal_ph_min',
        'optimal_ph_max',
        'optimal_ec_min',
        'optimal_ec_max',
        'optimal_temp_min',
        'optimal_temp_max',
        'optimal_moisture_min',
        'optimal_moisture_max',
        'optimal_n_min',
        'optimal_n_max',
        'optimal_p_min',
        'optimal_p_max',
        'optimal_k_min',
        'optimal_k_max',
    ];

    protected $appends = [
        'photo_url',
    ];

    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'school_id' => 'integer',
            'is_global' => 'boolean',
            'growing_days' => 'integer',
            'optimal_ph_min' => 'decimal:2',
            'optimal_ph_max' => 'decimal:2',
            'optimal_ec_min' => 'decimal:2',
            'optimal_ec_max' => 'decimal:2',
            'optimal_temp_min' => 'decimal:2',
            'optimal_temp_max' => 'decimal:2',
            'optimal_moisture_min' => 'decimal:2',
            'optimal_moisture_max' => 'decimal:2',
            'optimal_n_min' => 'decimal:2',
            'optimal_n_max' => 'decimal:2',
            'optimal_p_min' => 'decimal:2',
            'optimal_p_max' => 'decimal:2',
            'optimal_k_min' => 'decimal:2',
            'optimal_k_max' => 'decimal:2',
        ];
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function scopeGroups(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    public function scopeVarieties(Builder $query): Builder
    {
        return $query->whereNotNull('parent_id');
    }

    public function scopeGlobal(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('is_global', true)->orWhereNull('school_id');
        });
    }

    public function scopeForSchool(Builder $query, ?int $schoolId): Builder
    {
        if (! $schoolId) {
            return $query->where(function (Builder $q) {
                $q->where('is_global', true)->orWhereNull('school_id');
            });
        }

        return $query->where(function (Builder $q) use ($schoolId) {
            $q->where('is_global', true)
                ->orWhereNull('school_id')
                ->orWhere('school_id', $schoolId);
        });
    }
}
