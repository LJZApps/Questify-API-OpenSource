<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Quest>
 */
class QuestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) \Illuminate\Support\Str::uuid7(),
            'user_id' => \App\Models\User::factory(),
            'category_id' => null,
            'title' => $this->faker->sentence(),
            'notes' => $this->faker->paragraph(),
            'difficulty' => $this->faker->randomElement(['EASY', 'MEDIUM', 'HARD']),
            'due_date' => $this->faker->optional()->dateTimeBetween('now', '+1 month'),
            'lock_deletion' => false,
            'done' => false,
        ];
    }
}
