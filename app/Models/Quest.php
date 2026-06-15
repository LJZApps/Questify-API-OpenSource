<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: "Quest",
    title: "Quest",
    description: "Quest model",
    properties: [
        new OA\Property(property: "id", type: "integer", readOnly: true, example: 1),
        new OA\Property(property: "uuid", type: "string", format: "uuid", example: "018f4a3a-2a4c-7a91-9e7c-0a9b8c7d6e5f"),
        new OA\Property(property: "category_id", type: "integer", example: 1, nullable: true),
        new OA\Property(property: "title", type: "string", example: "Buy groceries"),
        new OA\Property(property: "notes", type: "string", example: "Milk, Bread, Eggs", nullable: true),
        new OA\Property(property: "difficulty", type: "string", example: "EASY"),
        new OA\Property(property: "due_date", type: "string", format: "date-time", nullable: true),
        new OA\Property(property: "lock_deletion", type: "boolean", example: false),
        new OA\Property(property: "done", type: "boolean", example: false),
        new OA\Property(property: "sub_quests", type: "array", items: new OA\Items(ref: "#/components/schemas/SubQuest")),
        new OA\Property(property: "created_at", type: "string", format: "date-time", readOnly: true),
        new OA\Property(property: "updated_at", type: "string", format: "date-time", readOnly: true),
        new OA\Property(property: "deleted_at", type: "string", format: "date-time", readOnly: true, nullable: true)
    ]
)]
class Quest extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'uuid',
        'user_id',
        'category_id',
        'title',
        'notes',
        'difficulty',
        'due_date',
        'lock_deletion',
        'done',
        'never_remind',
        'always_remind',
        'updated_at',
        'deleted_at'
    ];

    protected $casts = [
        'due_date' => 'datetime',
        'lock_deletion' => 'boolean',
        'done' => 'boolean',
        'never_remind' => 'boolean',
        'always_remind' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(QuestCategory::class, 'category_id');
    }

    public function subQuests(): HasMany
    {
        return $this->hasMany(SubQuest::class);
    }
}
