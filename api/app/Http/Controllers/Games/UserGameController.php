<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
use App\Http\Requests\Games\StoreUserGameRequest;
use App\Http\Requests\Games\UpdateUserGameRequest;
use App\Http\Resources\UserGameResource;
use App\Models\Game;
use App\Models\UserGame;
use App\Services\Bgg\BggClient;
use App\Services\Games\PlayTotals;
use App\Services\GameTaxonomySyncer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserGameController extends Controller
{
    /** Campos del catálogo que, con un bgg_id, se toman de BGG y no de lo que escriba el usuario. */
    private const BGG_FIELDS = [
        'name', 'image_url', 'thumbnail_url', 'description', 'year_published', 'min_age', 'bgg_rank', 'rating',
        'min_players', 'max_players', 'min_playtime_minutes', 'max_playtime_minutes', 'weight',
    ];

    /**
     * Cooperativo, competitivo o de campaña según las etiquetas de BGG, como en las
     * importaciones: la ficha es la que heredan los demás y, sin esto, un alta con "Rellenar
     * desde BGG" se guardaba sin modo y no salía en ningún filtro. Lo que la persona marque a
     * mano se respeta.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $mechanics
     * @param  list<string>  $categories
     * @return array<string, mixed>
     */
    private function withInferredMode(array $attributes, array $mechanics, array $categories): array
    {
        $marcado = ($attributes['is_cooperative'] ?? false) || ($attributes['is_competitive'] ?? false);
        $mode = Game::inferModeFromTags($mechanics, $categories);

        if (! $marcado) {
            $attributes['is_cooperative'] = $mode['is_cooperative'];
            $attributes['is_competitive'] = $mode['is_competitive'];
        }

        $attributes['has_campaign'] = ($attributes['has_campaign'] ?? false) || $mode['has_campaign'];

        return $attributes;
    }

    public function __construct(
        private readonly GameTaxonomySyncer $taxonomySyncer,
        private readonly BggClient $bggClient,
        private readonly PlayTotals $playTotals,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $userGames = $request->user()
            ->games()
            ->with(['game.mechanics', 'game.categories', 'game.baseGame'])
            ->latest()
            ->get();
        $this->playTotals->attachTo($userGames, $request->user());

        return UserGameResource::collection($userGames);
    }

    public function store(StoreUserGameRequest $request): UserGameResource
    {
        // El catálogo es compartido: la primera persona que da de alta un bgg_id fija
        // la ficha que heredan las demás. Con los datos tal cual los escribía el
        // usuario, un alta manual podía dejar un juego real con nombre o datos
        // inventados para todos. Ahora, en un alta nueva con bgg_id, la ficha sale de
        // BGG (normalmente ya en caché por "Rellenar desde BGG", sin otra llamada).
        // Fuera de la transacción: no se espera a una petición HTTP con la base bloqueada.
        $bggId = $request->validated('bgg_id');
        $bggGame = null;
        $keepBggId = true;

        if ($bggId !== null && ! Game::where('bgg_id', $bggId)->exists()) {
            $lookup = $this->bggClient->fetchGameByBggId($bggId);

            if ($lookup['status'] === 'ready') {
                $bggGame = $lookup['game'] ?? null;
            } elseif (($lookup['transient'] ?? true) === false) {
                throw ValidationException::withMessages(['bgg_id' => [__('bgg.game_not_found')]]);
            } else {
                // BGG no responde: se guarda igual, pero como ficha propia sin bgg_id,
                // para no fijar en el catálogo compartido datos sin comprobar.
                $keepBggId = false;
            }
        }

        try {
            $userGame = $this->createEntry($request, $bggGame, $keepBggId);
        } catch (UniqueConstraintViolationException $e) {
            // Dos altas del mismo juego a la vez (doble clic, reintento por una red lenta): las dos
            // pasan la comprobación de duplicados y la segunda choca con el índice único.
            $duplicated = $bggId !== null
                && $request->user()->games()->whereRelation('game', 'bgg_id', $bggId)->exists();

            throw_unless($duplicated, $e);

            throw ValidationException::withMessages(['bgg_id' => [__('games.bgg_id_already_in_collection')]]);
        }

        return $this->resource($userGame, $request);
    }

    /**
     * La ficha (la del catálogo, si ya existe) y su entrada en la colección, o ninguna de las dos.
     *
     * @param  array<string, mixed>|null  $bggGame
     */
    private function createEntry(StoreUserGameRequest $request, ?array $bggGame, bool $keepBggId): UserGame
    {
        return DB::transaction(function () use ($request, $bggGame, $keepBggId) {
            // bgg_id is unique on games (has been since the very first
            // migration), so two different accounts manually adding the
            // same real BGG game - reachable any time "Rellenar desde BGG"
            // is used, not just an edge case - used to crash the second one
            // with a raw 500 (unhandled unique-constraint violation) instead
            // of either account ending up with a working collection entry.
            // Reuses the existing shared row instead of trying to insert a
            // duplicate; a game with no bgg_id (hand-typed, not looked up)
            // still always gets its own row, same as before.
            $bggId = $keepBggId ? $request->validated('bgg_id') : null;
            $game = $bggId !== null ? Game::where('bgg_id', $bggId)->first() : null;

            if ($game !== null) {
                if ($request->user()->games()->where('game_id', $game->id)->exists()) {
                    throw ValidationException::withMessages([
                        'bgg_id' => [__('games.bgg_id_already_in_collection')],
                    ]);
                }
            } else {
                try {
                    // Propia transacción: en PostgreSQL una violación única aborta la actual.
                    $game = DB::transaction(function () use ($request, $bggGame, $bggId) {
                        $attributes = [...$request->safe()->except(['mechanics', 'categories', 'status']), 'bgg_id' => $bggId];
                        $mechanics = $request->validated('mechanics', []);
                        $categories = $request->validated('categories', []);

                        if ($bggGame !== null) {
                            foreach (self::BGG_FIELDS as $field) {
                                $attributes[$field] = $bggGame[$field] ?? $attributes[$field] ?? null;
                            }
                            $mechanics = $bggGame['mechanics'] !== [] ? $bggGame['mechanics'] : $mechanics;
                            $categories = $bggGame['categories'] !== [] ? $bggGame['categories'] : $categories;
                            $attributes = $this->withInferredMode($attributes, $mechanics, $categories);
                        }

                        $created = Game::create($attributes);
                        $this->taxonomySyncer->sync($created, $mechanics, $categories);

                        return $created;
                    });
                } catch (UniqueConstraintViolationException $e) {
                    // Otra petición simultánea creó ese bgg_id entre el exists() y el create():
                    // se reutiliza su fila, igual que en el caso normal de arriba.
                    $game = $bggId !== null ? Game::where('bgg_id', $bggId)->first() : null;

                    if ($game === null) {
                        throw $e;
                    }
                }
            }

            return $request->user()->games()->create([
                'game_id' => $game->id,
                'status' => $request->validated('status'),
            ]);
        });
    }

    public function update(UpdateUserGameRequest $request, UserGame $userGame): UserGameResource
    {
        $this->authorize('update', $userGame);

        // Cambiar el bgg_id a otro juego de BGG: la ficha pasa a ser la de BGG, igual
        // que en el alta (ver store()). Aquí no se guarda sin comprobar: es una edición
        // y se puede reintentar.
        $bggGame = null;
        $newBggId = $request->validated('bgg_id');
        if ($request->has('bgg_id') && $newBggId !== null && $newBggId !== $userGame->game->bgg_id) {
            $lookup = $this->bggClient->fetchGameByBggId($newBggId);

            if ($lookup['status'] !== 'ready') {
                $message = ($lookup['transient'] ?? true) ? __('bgg.unreachable') : __('bgg.game_not_found');

                throw ValidationException::withMessages(['bgg_id' => [$message]]);
            }

            $bggGame = $lookup['game'] ?? null;
        }

        DB::transaction(function () use ($request, $userGame, $bggGame) {
            // The edit form always resubmits every field, changed or not (it
            // has no per-field dirty tracking), so checking presence alone
            // - the previous behaviour - flagged a untouched save as
            // "touching" the shared Game row just as much as a real edit,
            // gating it behind updateGame even when nothing would actually
            // change. Reported live: opening the very first game in a
            // collection and hitting "Save" with zero edits threw "This
            // action is unauthorized." as soon as a second account also had
            // that game - the updateGame policy (see its own docblock) was
            // correctly blocking catalog edits from a non-sole owner, but a
            // no-op resubmission isn't an edit. Comparing against the
            // current values instead means only a genuine change triggers
            // the gate.
            $gameAttributes = $request->safe()->except(['mechanics', 'categories', 'status']);
            $requestedMechanics = $request->validated('mechanics');
            $requestedCategories = $request->validated('categories');

            if ($bggGame !== null) {
                foreach (self::BGG_FIELDS as $field) {
                    $gameAttributes[$field] = $bggGame[$field] ?? $gameAttributes[$field] ?? null;
                }
                $requestedMechanics = $bggGame['mechanics'] !== [] ? $bggGame['mechanics'] : $requestedMechanics;
                $requestedCategories = $bggGame['categories'] !== [] ? $bggGame['categories'] : $requestedCategories;
                $gameAttributes = $this->withInferredMode($gameAttributes, $requestedMechanics ?? [], $requestedCategories ?? []);
            }
            $changedGameAttributes = collect($gameAttributes)
                ->reject(fn ($value, $key) => $this->sameValue($userGame->game->{$key}, $value))
                ->all();

            $currentMechanics = $userGame->game->mechanics->pluck('name')->all();
            $currentCategories = $userGame->game->categories->pluck('name')->all();
            $mechanicsChanged = $requestedMechanics !== null
                && $this->namesDiffer($requestedMechanics, $currentMechanics);
            $categoriesChanged = $requestedCategories !== null
                && $this->namesDiffer($requestedCategories, $currentCategories);

            $touchesGame = $changedGameAttributes !== [] || $mechanicsChanged || $categoriesChanged;

            if ($touchesGame) {
                $this->authorize('updateGame', $userGame);
            }

            if ($changedGameAttributes !== []) {
                $userGame->game->update($changedGameAttributes);
            }

            if ($mechanicsChanged || $categoriesChanged) {
                $this->taxonomySyncer->sync(
                    $userGame->game,
                    $requestedMechanics ?? $currentMechanics,
                    $requestedCategories ?? $currentCategories,
                );
            }

            $userGame->update($request->safe()->only(['status']));
        });

        return $this->resource($userGame, $request);
    }

    private function resource(UserGame $userGame, Request $request): UserGameResource
    {
        $userGame->load(['game.mechanics', 'game.categories', 'game.baseGame']);
        $this->playTotals->attachTo(collect([$userGame]), $request->user());

        return new UserGameResource($userGame);
    }

    public function destroy(UserGame $userGame): Response
    {
        $this->authorize('delete', $userGame);

        $userGame->delete();

        return response()->noContent();
    }

    /**
     * Wipes the current user's entire collection in one go - a reset for
     * whoever wants to start over (e.g. before a clean re-import) rather
     * than removing each entry by hand. Only deletes the user_games rows
     * that link this user to a game and its status; the underlying
     * Game rows are a catalog shared across every user, so other people's
     * collections and the game data itself (mechanics, categories, BGG
     * metadata...) are untouched.
     */
    public function clear(Request $request): Response
    {
        $request->user()->games()->delete();

        return response()->noContent();
    }

    /**
     * Igual a efectos de "¿ha cambiado algo?": weight y rating son `float` en el modelo
     * (3.0) y el JSON de la web manda el entero (3), y `3.0 === 3` es falso, así que un
     * guardado sin cambios de un juego compartido se tomaba por una edición del catálogo
     * y daba 403.
     */
    private function sameValue(mixed $actual, mixed $nuevo): bool
    {
        if (is_numeric($actual) && is_numeric($nuevo) && ! is_string($actual)) {
            return (float) $actual === (float) $nuevo;
        }

        return $actual === $nuevo;
    }

    /**
     * Order-independent comparison - the form re-sends the tag list in
     * whatever order TagInput currently holds it, which needn't match
     * insertion order in the pivot table, so a plain array/order-sensitive
     * compare would flag an unchanged set as "changed" just as easily as
     * the bug this whole diff-before-touching approach is fixing for the
     * plain Game columns above.
     *
     * @param  array<int, string>  $incoming
     * @param  array<int, string>  $current
     */
    private function namesDiffer(array $incoming, array $current): bool
    {
        sort($incoming);
        sort($current);

        return $incoming !== $current;
    }
}
