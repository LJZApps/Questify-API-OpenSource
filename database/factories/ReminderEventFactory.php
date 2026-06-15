<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ReminderEvent>
 */
class ReminderEventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'quest_id' => null,
            'quest_uuid' => (string) Str::uuid(),
            'trigger_type' => $this->faker->randomElement(['deadline_proximity', 'quest_due', 'quest_overdue_escalation', 'morning_briefing']),
            'score' => 0.5,
            'scheduled_for' => now()->addHour(),
            'delivered_at' => null,
            'status' => 'pending',
            'dedupe_key' => (string) Str::uuid(),
            'parent_event_id' => null,
            'payload_json' => [],
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => 'pending']);
    }

    public function delivered(): static
    {
        return $this->state(['status' => 'delivered', 'delivered_at' => now()]);
    }

    public function cancelled(): static
    {
        return $this->state(['status' => 'cancelled']);
    }
}
