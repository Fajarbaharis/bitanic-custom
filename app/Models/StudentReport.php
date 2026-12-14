<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StudentReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'student_group_id',
        'module_id',
        'activity_schedule_id',
        'device_id',
        'evidence_reading_id',
        'lks_answers',
        'safety_checked_items',
        'log_entries',
        'conclusion_data',
        'observation_notes',
        'telemetry_snapshot',
        'evidence_files',
        'status',
        'attempt_count',
        'rubric_scores',
        'final_grade',
        'k3_passed',
        'competency_status',
        'teacher_feedback',
        'revision_notes',
        'graded_by',
    ];

    protected function casts(): array
    {
        return [
            'student_group_id' => 'integer',
            'lks_answers' => 'array',
            'safety_checked_items' => 'array',
            'log_entries' => 'array',
            'conclusion_data' => 'array',
            'telemetry_snapshot' => 'array',
            'evidence_files' => 'array',
            'rubric_scores' => 'array',
            'final_grade' => 'decimal:2',
            'k3_passed' => 'boolean',
            'attempt_count' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function studentGroup(): BelongsTo
    {
        return $this->belongsTo(StudentGroup::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(ModulePracticum::class, 'module_id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ActivitySchedule::class, 'activity_schedule_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function evidenceReading(): BelongsTo
    {
        return $this->belongsTo(TelemetryReading::class, 'evidence_reading_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(StudentReportAttempt::class, 'student_report_id')->orderBy('attempt_number');
    }

    public function latestAttempt(): HasOne
    {
        return $this->hasOne(StudentReportAttempt::class, 'student_report_id')->latestOfMany('attempt_number');
    }

    public function gradeHistory(): HasMany
    {
        return $this->hasMany(GradeHistory::class, 'student_report_id')->orderByDesc('graded_at');
    }
}
