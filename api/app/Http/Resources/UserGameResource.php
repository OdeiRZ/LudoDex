<?php

namespace App\Http\Resources;

use App\Models\UserGame;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UserGame
 */
class UserGameResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'plays_count' => $this->playsCount,
            'last_played_at' => $this->lastPlayedAt,
            'game' => new GameResource($this->whenLoaded('game')),
        ];
    }
}
