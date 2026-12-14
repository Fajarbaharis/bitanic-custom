<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Classroom extends Model
{
    use HasFactory;

    protected $fillable = [
        'school_id',
        'department_id',
        'name',
        'department',
        'academic_year',
        'homeroom_teacher_id',
        'description',
    ];

    protected static function booted(): void
    {
        static::creating(function (Classroom $classroom) {
            if (empty($classroom->school_id)) {
                $userSchoolId = auth()->user()?->effectiveSchoolId();
                if (! empty($userSchoolId)) {
                    $classroom->school_id = $userSchoolId;
                }
            }

            if (! empty($classroom->department_id) && empty($classroom->department)) {
                $dept = Department::find($classroom->department_id);
                if ($dept) {
                    $classroom->department = $dept->name;
                }
            }
        });

        static::updating(function (Classroom $classroom) {
            if (! empty($classroom->department_id)) {
                $dept = Department::find($classroom->department_id);
                if ($dept) {
                    $classroom->department = $dept->name;
                }
            }
        });
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function departmentProgram(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function homeroomTeacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'homeroom_teacher_id');
    }

    public function groups(): HasMany
    {
        return $this->hasMany(StudentGroup::class);
    }

    public function profiles(): HasMany
    {
        return $this->hasMany(UserProfile::class)->where('type', 'siswa');
    }

    public function allProfiles(): HasMany
    {
        return $this->hasMany(UserProfile::class);
    }
}
