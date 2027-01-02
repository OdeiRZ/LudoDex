<?php

namespace App\Http\Controllers\Friends;

use App\Http\Controllers\Controller;
use App\Http\Resources\FriendResource;
use App\Http\Resources\PlayResource;
use App\Services\Friends\FriendshipService;
use App\Services\Games\PlayStatsCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FriendPlayController extends Controller
{
    public function __construct(
        private readonly FriendshipService $friendshipService,
        private readonly PlayStatsCalculator $playStatsCalculator,
    ) {}

    /**
     * Same query/pagination/search shape as PlayController::index(), just
     * scoped to the friend's plays() instead of the authenticated user's -
     * see that method's own docblock for why it's paginated and
     * server-side searched. Route param is a plain int, not an
     * implicitly-bound User - see
     * FriendshipService::resolveAcceptedFriend()'s own docblock for why.
     */
    public function index(Request $request, int $friend): AnonymousResourceCollection
    {
        // Sin esto, ?search[]=x llegaba como lista y acababa en un 500.
        $request->validate(['search' => ['sometimes', 'nullable', 'string', 'max:255']]);

        $friendUser = $this->friendshipService->resolveAcceptedFriend($request->user(), $friend);

        // See FriendCollectionController::index()'s own comment for why
        // this is a 403, not a 404.
        abort_if(! $friendUser->share_activity, 403, __('friends.activity_not_shared'));

        $plays = $friendUser->plays()
            ->with('game.baseGame')
            ->when(
                $request->filled('search'),
                fn ($query) => $query->whereHas(
                    'game',
                    // lower() en ambos lados: ver PlayController (`like` distingue
                    // mayúsculas en PostgreSQL, no en SQLite).
                    fn ($gameQuery) => $gameQuery->whereRaw('lower(name) like ? escape \'\\\'', ['%'.addcslashes(mb_strtolower($request->string('search')->toString()), '%_\\').'%']),
                ),
            )
            ->orderByDesc('played_at')
            // played_at es una fecha y hay muchas partidas por día: sin desempate, las
            // páginas de PostgreSQL podían repetir o saltarse partidas.
            ->orderByDesc('id')
            ->paginate(20);

        // additional() adds `friend` as a sibling of `data`/`links`/`meta`
        // (data here is the paginated plays array itself) - lets the view
        // show whose plays these are without a second round trip.
        return PlayResource::collection($plays)->additional(['friend' => new FriendResource($friendUser)]);
    }

    public function stats(Request $request, int $friend): JsonResponse
    {
        $friendUser = $this->friendshipService->resolveAcceptedFriend($request->user(), $friend);

        abort_if(! $friendUser->share_activity, 403, __('friends.activity_not_shared'));

        return response()->json([
            'data' => $this->playStatsCalculator->calculate($friendUser),
            'friend' => new FriendResource($friendUser),
        ]);
    }
}
