<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
use App\Models\Game;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Kept permanently (originally a one-off, since Render's Shell/One-Off
 * Jobs are a paid feature this is the only free way to copy Spanish
 * translations already sitting in a local dev database into production
 * without re-spending DeepL quota re-translating the same games) - now
 * the standing counterpart `php artisan translations:sync` calls on
 * every run, not something meant to be deleted after a single use.
 *
 * Writes to the shared games catalog rather than anything scoped to the
 * caller's own data, so plain auth:sanctum isn't enough on its own - any
 * authenticated account (there's more than one on this deployment) could
 * otherwise overwrite other games' translations. Restricted to the one
 * account configured as the app's owner (see config('app.owner_email')).
 *
 * `index()` es el sentido contrario: lista las traducciones que ya hay
 * (bgg_id + description_es) para que `translations:sync` las traiga a la base
 * local. `GET /games` ya no lleva descripciones (las pide aparte el modal de
 * detalle), así que el comando no podía leerlas de ahí.
 */
class GameTranslationBackfillController extends Controller
{
    public const MAX_PER_REQUEST = 200;

    public function index(Request $request): JsonResponse
    {
        $this->authorizeOwner($request);

        // toBase(): plain rows, without hydrating one Eloquent model per game.
        return response()->json(['data' => Game::translated()
            ->orderBy('bgg_id')
            ->toBase()
            ->get(['bgg_id', 'description_es'])
            ->map(fn (object $row) => ['bgg_id' => $row->bgg_id, 'description_es' => $row->description_es])
            ->values()]);
    }

    public function __invoke(Request $request): JsonResponse
    {
        $this->authorizeOwner($request);

        $validated = $request->validate([
            // The command sends them in chunks of this size; the cap keeps one request bounded.
            'games' => ['required', 'array', 'max:'.self::MAX_PER_REQUEST],
            'games.*.bgg_id' => ['required', 'integer'],
            'games.*.description_es' => ['required', 'string', 'max:20000'],
        ]);

        $updated = 0;

        foreach ($validated['games'] as $entry) {
            $updated += Game::where('bgg_id', $entry['bgg_id'])
                ->whereNull('description_es')
                ->update(['description_es' => $entry['description_es']]);
        }

        return response()->json(['updated' => $updated]);
    }

    private function authorizeOwner(Request $request): void
    {
        abort_unless(
            $request->user()->email === config('app.owner_email'),
            403,
        );
    }
}
