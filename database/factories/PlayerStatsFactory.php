<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\PlayerStats>
 */
class PlayerStatsFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => \App\Models\User::factory(),
            'level' => 1,
            'xp' => 0,
            'points' => 0,
            'current_hp' => 100,
            'max_hp' => 100,
            'status' => 'NORMAL',
        ];
    }
}
