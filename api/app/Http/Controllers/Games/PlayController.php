<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlayResource;
use App\Services\Games\PlayStatsCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PlayController extends Controller
{
    public function __construct(private readonly PlayStatsCalculator $playStatsCalculator) {}

    /**
     * Paginated, unlike GET /games: a full collection tops out around what
     * one person can plausibly own, but a full play history routinely runs
     * to thousands of rows once imported (see BggPlaysImportController).
     *
     * Optional ?search= filters by the played game's own name - asked for
     * directly, to answer "when did I last play X" without scrolling a
     * long history for it. Server-side (not the client-side filtering
     * DashboardView/PickerView do over their own already-fully-loaded
     * list) since this one's paginated - filtering only the current page
     * client-side would miss matches sitting on a page not loaded yet.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        // Sin esto, ?search[]=x llegaba como lista y acababa en un 500.
        $request->validate(['search' => ['sometimes', 'nullable', 'string', 'max:255']]);

        $plays = $request->user()
            ->plays()
            ->with('game.baseGame')
            ->when(
                $request->filled('search'),
                fn ($query) => $query->whereHas(
                    'game',
                    // lower() en ambos lados: `like` distingue mayúsculas en PostgreSQL
                    // (producción) pero no en SQLite (tests y local), así que "catan" no
                    // encontraba "Catan" solo en producción.
                    fn ($gameQuery) => $gameQuery->whereRaw('lower(name) like ? escape \'\\\'', ['%'.addcslashes(mb_strtolower($request->string('search')->toString()), '%_\\').'%']),
                ),
            )
            ->orderByDesc('played_at')
            // played_at es una fecha y hay muchas partidas por día: sin desempate, las
            // páginas de PostgreSQL podían repetir o saltarse partidas.
            ->orderByDesc('id')
            ->paginate(20);

        return PlayResource::collection($plays);
    }

    /**
     * The aggregation itself (rollup, ranking, breakdown...) lives in
     * PlayStatsCalculator - shared as-is with FriendPlayController::stats(),
     * which passes the friend User instead of the authenticated one. See
     * that class's own docblock for the "why" behind each field.
     */
    public function stats(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->playStatsCalculator->calculate($request->user())]);
    }
}
