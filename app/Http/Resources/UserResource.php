<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'real_name' => $this->when($this->id === $request->user()?->id, $this->real_name),
            'avatar_url' => $this->avatar_url,
            'level' => $this->playerStats->level ?? 1,
            'xp' => $this->playerStats->xp ?? 0,
            'bio' => $this->bio,
            'joined_at' => $this->created_at->format('Y-m-d'),
        ];
    }
}
