<?php

namespace Database\Factories;

use App\Models\ProblemReport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProblemReport>
 */
class ProblemReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'body' => fake()->paragraph(),
            'page_url' => fake()->url(),
            'device' => 'Firefox on Linux',
        ];
    }

    public function resolved(): static
    {
        return $this->state(fn () => [
            'resolved_by' => User::factory(),
            'resolved_at' => now(),
        ]);
    }
}
