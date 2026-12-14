<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SchoolReference extends Model
{
    use HasFactory;

    protected $fillable = [
        'npsn',
        'name',
        'normalized_name',
        'level',
        'status',
        'province_name',
        'regency_name',
        'district_name',
        'address',
        'latitude',
        'longitude',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }
}
