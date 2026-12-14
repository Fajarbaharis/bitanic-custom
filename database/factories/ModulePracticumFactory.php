<?php

namespace Database\Factories;

use App\Models\ModulePracticum;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModulePracticum>
 */
class ModulePracticumFactory extends Factory
{
    protected $model = ModulePracticum::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => null,
            'is_global' => false,
            'meeting_number' => fake()->numberBetween(1, 16),
            'title' => 'Modul '.fake()->words(3, true),
            'subtitle' => fake()->sentence(),
            'duration_minutes' => 90,
            'activity_mode' => 'sensor',
            'submission_mode' => 'individual',
            'k3_gate_enabled' => false,
            'badge' => 'ATPH',
            'theory_summary' => fake()->paragraph(),
            'steps' => [
                ['stepNumber' => 1, 'title' => 'Persiapan Alat dan Bahan', 'instruction' => 'Siapkan alat ukur dan media tanam.'],
                ['stepNumber' => 2, 'title' => 'Pengukuran dan Pencatatan', 'instruction' => 'Catat hasil pembacaan sensor pada LKS.'],
            ],
            'rubric' => [
                ['id' => 'pemahaman', 'name' => 'Pemahaman Konsep', 'weight' => 100],
            ],
            'lks_questions' => [
                ['id' => 'q1', 'question' => 'Catat hasil pengamatan Anda.'],
            ],
        ];
    }
}
