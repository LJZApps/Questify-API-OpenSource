<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReminderEvent extends Model
{
    use HasFactory;
    protected $fillable = [
        'user_id',
        'quest_id',
        'quest_uuid',
        'trigger_type',
        'score',
        'scheduled_for',
        'delivered_at',
        'status',
        'dedupe_key',
        'parent_event_id',
        'payload_json',
    ];

    protected $casts = [
        'score' => 'float',
        'scheduled_for' => 'datetime',
        'delivered_at' => 'datetime',
        'payload_json' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function quest(): BelongsTo
    {
        return $this->belongsTo(Quest::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ReminderDeliveryLog::class);
    }
}
