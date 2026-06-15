<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\SubQuest>
 */
class SubQuestFactory extends Factory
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
            'quest_id' => \App\Models\Quest::factory(),
            'text' => $this->faker->sentence(),
            'is_done' => false,
            'order_index' => 0,
        ];
    }
}
