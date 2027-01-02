<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Play;
use App\Models\User;
use App\Models\UserGame;
use App\Services\Friends\FriendshipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Todo lo que LudoDex guarda de una persona, en un JSON legible: la copia que la página de
 * privacidad ofrecía pedir por correo. De los demás solo sale el nombre de sus amigos.
 */
class DataExportController extends Controller
{
    public function __invoke(Request $request, FriendshipService $friendships): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'exported_at' => now()->toIso8601String(),
            'account' => [
                ...$user->only(['name', 'email', 'bgg_username', 'avatar_url', 'discoverable', 'share_activity', 'interaction_feedback_enabled', 'locale']),
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'collection' => $user->games()->with(['game.mechanics', 'game.categories', 'game.baseGame'])->oldest()->get()
                ->map(fn (UserGame $entry) => [
                    'status' => $entry->status,
                    'added_at' => $entry->created_at?->toIso8601String(),
                    ...$entry->game->only([
                        'name', 'bgg_id', 'year_published', 'min_age', 'min_players', 'max_players',
                        'min_playtime_minutes', 'max_playtime_minutes', 'weight', 'rating', 'bgg_rank',
                        'is_cooperative', 'is_competitive', 'has_campaign',
                    ]),
                    'base_game' => $entry->game->baseGame?->name,
                    'mechanics' => $entry->game->mechanics->pluck('name'),
                    'categories' => $entry->game->categories->pluck('name'),
                ]),
            'plays' => $user->plays()->with('game:id,name,bgg_id')->orderBy('played_at')->orderBy('id')->get()
                ->map(fn (Play $play) => [
                    'game' => $play->game->name,
                    'bgg_id' => $play->game->bgg_id,
                    'played_at' => $play->played_at->toDateString(),
                    'quantity' => $play->quantity,
                    'duration_minutes' => $play->duration_minutes,
                    'source' => $play->isManual() ? 'ludodex' : 'boardgamegeek',
                ]),
            'friends' => $friendships->friendsFor($user)
                ->map(fn ($friendship) => $friendship->otherUserFor($user)->name)
                ->sort()->values(),
            'share_link' => $user->shareLink === null ? null : [
                'created_at' => $user->shareLink->created_at?->toIso8601String(),
                'expires_at' => $user->shareLink->expires_at?->toIso8601String(),
                'views_count' => $user->shareLink->views_count,
            ],
        ], options: JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ->header('Cache-Control', 'no-store');
    }
}
