<?php

namespace App\Services\Games;

use App\Models\User;
use App\Models\UserGame;
use Illuminate\Support\Collection;

/**
 * Cuántas veces y cuándo por última vez ha jugado alguien a cada juego de su colección
 * (`plays_count`, `last_played_at`), para ordenar y filtrar la colección por ello.
 */
class PlayTotals
{
    /**
     * Las partidas de una expansión cuentan también para su juego base, como en las estadísticas
     * (ver PlayStatsCalculator): jugar a la expansión es jugar al juego. Una sola consulta para
     * todos, con una fila por juego jugado.
     *
     * @param  Collection<int, UserGame>  $userGames
     */
    public function attachTo(Collection $userGames, User $user): void
    {
        $rows = $user->plays()->toBase()
            ->join('games', 'games.id', '=', 'plays.game_id')
            ->groupBy('plays.game_id', 'games.base_game_id')
            ->select('plays.game_id', 'games.base_game_id')
            ->selectRaw('SUM(plays.quantity) as plays_count, MAX(plays.played_at) as last_played_at')
            ->get();

        $totals = [];

        foreach ($rows as $row) {
            // substr(): SQLite guarda la fecha con hora.
            $last = substr((string) $row->last_played_at, 0, 10);

            foreach (array_filter([$row->game_id, $row->base_game_id]) as $gameId) {
                $previous = $totals[$gameId] ?? ['count' => 0, 'last' => ''];
                $totals[$gameId] = [
                    'count' => $previous['count'] + (int) $row->plays_count,
                    'last' => max($previous['last'], $last),
                ];
            }
        }

        foreach ($userGames as $userGame) {
            $userGame->playsCount = $totals[$userGame->game_id]['count'] ?? 0;
            $userGame->lastPlayedAt = $totals[$userGame->game_id]['last'] ?? null;
        }
    }
}
