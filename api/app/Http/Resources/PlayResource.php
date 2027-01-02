<?php

namespace App\Http\Resources;

use App\Models\Play;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Play
 */
class PlayResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'played_at' => $this->played_at->toDateString(),
            'quantity' => $this->quantity,
            'duration_minutes' => $this->duration_minutes,
            // Apuntada aquí, y no importada: la única que se puede corregir o borrar.
            'is_manual' => $this->isManual(),
            'game' => [
                'id' => $this->game->id,
                'bgg_id' => $this->game->bgg_id,
                'name' => $this->game->name,
                'image_url' => $this->game->image_url,
                'thumbnail_url' => $this->game->thumbnail_url,
                // Sin sinopsis: el modal de detalle la pide al abrirse (ver GameResource).
                'base_game_name' => $this->game->baseGame?->name,
            ],
        ];
    }
}
