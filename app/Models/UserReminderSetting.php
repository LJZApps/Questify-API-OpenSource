<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserReminderSetting extends Model
{
    use HasFactory;
    protected $fillable = [
        'user_id',
        'quiet_hours_start',
        'quiet_hours_end',
        'briefing_hour',
        'timezone',
        'ignored_inactivity_count',
        'escalation_paused_until',
        'settings_json',
    ];

    protected $casts = [
        'escalation_paused_until' => 'datetime',
        'settings_json' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
