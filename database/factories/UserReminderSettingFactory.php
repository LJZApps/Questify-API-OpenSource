<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\UserReminderSetting>
 */
class UserReminderSettingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'quiet_hours_start' => 22,
            'quiet_hours_end' => 7,
            'briefing_hour' => 8,
            'timezone' => 'Europe/Berlin',
            'settings_json' => [],
        ];
    }
}
