<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Play extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'user_id',
        'game_id',
        'bgg_play_id',
        'bgg_username',
        'played_at',
        'quantity',
        'duration_minutes',
    ];

    protected function casts(): array
    {
        return [
            'played_at' => 'date',
        ];
    }

    /** Apuntada en LudoDex, sin partida equivalente en BGG. */
    public function isManual(): bool
    {
        return $this->bgg_play_id === null;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Game, $this>
     */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }
}
