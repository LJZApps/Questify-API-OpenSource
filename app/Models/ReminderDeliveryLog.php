<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReminderDeliveryLog extends Model
{
    protected $fillable = [
        'reminder_event_id',
        'channel',
        'status',
        'token_count',
        'success_count',
        'failure_count',
        'error_message',
        'sent_at',
        'interaction_type',
        'interacted_at',
    ];

    protected $casts = [
        'sent_at'       => 'datetime',
        'interacted_at' => 'datetime',
    ];

    public function reminderEvent(): BelongsTo
    {
        return $this->belongsTo(ReminderEvent::class);
    }
}
