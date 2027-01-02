<?php

namespace App\Services\Bgg;

use App\Models\Game;
use App\Models\User;
use App\Models\UserGame;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Imports a user's own collection from BGG's "Export as CSV" file - works
 * even without BGG_APPLICATION_TOKEN configured (or while BGG's
 * application-approval process is still pending), since this file comes
 * from the user's own logged-in BGG session rather than the gated XML API.
 *
 * Deliberately narrower than the XML import: mechanics, categories and
 * image aren't in this export at all. Expansions are only linked to their
 * base game when a token IS available - the CSV itself has no equivalent
 * to the XML API's expansion -> base game link, so getting one means a
 * /thing call BggClient can't make without a token. Without one, expansions
 * are skipped entirely (this importer's original behaviour), since an
 * imported-but-unlinked expansion could never be excluded from the picker
 * the way a properly-linked one is.
 */
class BggCsvImportService
{
    private const MAX_INT = 2_147_483_647;

    private const MAX_SMALLINT = 32_767;

    /**
     * Filas como máximo por archivo. Una colección real rara vez pasa de unos miles; sin
     * tope, un CSV preparado con decenas de miles de expansiones hacía cientos de consultas
     * a BGG en una sola importación (y podía hacer que BGG bloqueara la IP del servidor).
     */
    public const MAX_ROWS = 5000;

    private const REQUIRED_COLUMNS = [
        'objectname', 'objectid', 'itemtype', 'own', 'wishlist', 'privatecomment', 'avgweight',
        'minplaytime', 'maxplaytime', 'yearpublished', 'rank', 'average', 'bggrecagerange',
        'minplayers', 'maxplayers',
    ];

    public function __construct(private readonly BggClient $client) {}

    /**
     * @return array{imported_count: int, skipped_expansions_count: int, skipped_no_status_count: int, warnings: list<string>}
     */
    public function import(UploadedFile $file, User $user): array
    {
        $handle = fopen($file->getRealPath(), 'r');

        // Excel guarda el CSV en UTF-8 con una marca al principio (BOM) que se pegaba al nombre
        // de la primera columna, y el archivo se rechazaba por "formato inválido".
        if (fread($handle, 3) !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $header = fgetcsv($handle);

        if ($header === false || array_diff(self::REQUIRED_COLUMNS, $header) !== []) {
            fclose($handle);

            throw ValidationException::withMessages(['file' => [__('bgg.csv_invalid_format')]]);
        }

        $rows = [];

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) === count($header)) {
                $rows[] = array_combine($header, $row);
            }

            if (count($rows) > self::MAX_ROWS) {
                fclose($handle);

                throw ValidationException::withMessages(['file' => [__('bgg.csv_too_many_rows', ['max' => self::MAX_ROWS])]]);
            }
        }

        fclose($handle);

        // Needs every expansion's bgg_id up front, before processing any
        // row, so the batched /thing lookup (fetchGameDetails already
        // chunks this at BGG's own 20-id-per-request limit) only has to
        // happen once for the whole file instead of once per row.
        $hasToken = filled(config('bgg.application_token'));
        $expansionBggIds = [];

        if ($hasToken) {
            foreach ($rows as $data) {
                $bggId = (int) $data['objectid'];

                if ($data['itemtype'] === 'expansion' && $bggId > 0) {
                    $expansionBggIds[] = $bggId;
                }
            }
        }

        $expansionDetails = $expansionBggIds !== [] ? $this->client->fetchGameDetails($expansionBggIds) : [];

        $importedCount = 0;
        $skippedExpansions = 0;
        $skippedNoStatus = 0;
        $warnings = [];
        $gamesByBggId = [];
        $importedExpansionBggIds = [];

        DB::transaction(function () use (
            $rows, $user, $hasToken, $expansionDetails,
            &$importedCount, &$skippedExpansions, &$skippedNoStatus, &$warnings, &$gamesByBggId, &$importedExpansionBggIds
        ) {
            // Pass 1: parse every row into an in-memory plan first, no DB
            // writes yet - lets the actual writes below be batched instead
            // of one updateOrCreate() (a SELECT + INSERT/UPDATE each) per
            // row, which previously meant ~4 round-trips per game for a
            // few-hundred-row export, the same N+1 pattern already fixed
            // in BggImportService (the XML importer) but that had drifted
            // back in here. $attributes stays sparse (only keys this row
            // actually has data for) - unlike the XML importer, this
            // can't collapse to one uniform upsert() with a fixed column
            // list, because that would overwrite an existing game's
            // already-good field with a blank/null just because this
            // particular CSV row doesn't carry it (see parseMode()'s own
            // docblock on why that must never happen).
            $plans = [];

            foreach ($rows as $data) {
                $isExpansion = $data['itemtype'] === 'expansion';

                if ($isExpansion && ! $hasToken) {
                    $skippedExpansions++;

                    continue;
                }

                $status = $this->resolveStatus($data);

                if ($status === null) {
                    $skippedNoStatus++;

                    continue;
                }

                $bggId = (int) $data['objectid'];

                // Fuera del rango de la columna (int de 32 bits) PostgreSQL abortaba toda la importación.
                if ($bggId <= 0 || $bggId > self::MAX_INT) {
                    continue;
                }

                $attributes = ['name' => mb_substr(trim($data['objectname']), 0, 255)];

                $weight = $this->parsePositiveFloat($data['avgweight'], 9.99);
                if ($weight !== null) {
                    $attributes['weight'] = $weight;
                }

                $rating = $this->parsePositiveFloat($data['average'], 99.99);
                if ($rating !== null) {
                    $attributes['rating'] = $rating;
                }

                $minPlaytime = $this->parsePositiveInt($data['minplaytime'], self::MAX_SMALLINT);
                if ($minPlaytime !== null) {
                    $attributes['min_playtime_minutes'] = $minPlaytime;
                }

                $maxPlaytime = $this->parsePositiveInt($data['maxplaytime'], self::MAX_SMALLINT);
                if ($maxPlaytime !== null) {
                    $attributes['max_playtime_minutes'] = $maxPlaytime;
                }

                $yearPublished = $this->parsePositiveInt($data['yearpublished'], self::MAX_SMALLINT);
                if ($yearPublished !== null) {
                    $attributes['year_published'] = $yearPublished;
                }

                // 0 is BGG's own way of saying "unranked" (too few ratings
                // to place it), not "we don't know" - parsePositiveInt
                // already turns that into null, which is exactly what we
                // want stored.
                $rank = $this->parsePositiveInt($data['rank'], self::MAX_INT);
                if ($rank !== null) {
                    $attributes['bgg_rank'] = $rank;
                }

                $minAge = mb_substr(trim($data['bggrecagerange']), 0, 20);
                if ($minAge !== '') {
                    $attributes['min_age'] = $minAge;
                }

                $minPlayers = $this->parsePositiveInt($data['minplayers'], self::MAX_SMALLINT);
                if ($minPlayers !== null) {
                    $attributes['min_players'] = $minPlayers;
                }

                $maxPlayers = $this->parsePositiveInt($data['maxplayers'], self::MAX_SMALLINT);
                if ($maxPlayers !== null) {
                    $attributes['max_players'] = $maxPlayers;
                }

                $mode = $this->parseMode($data['privatecomment']);
                if ($mode !== null) {
                    $attributes = [...$attributes, ...$mode];
                }

                // The CSV itself has no description column at all (see the
                // class docblock) - only reachable here for an expansion,
                // and only because $expansionDetails already had to fetch
                // its /thing data anyway to resolve base_game_id below.
                $description = $expansionDetails[$bggId]['description'] ?? null;
                if ($description !== null) {
                    $attributes['description'] = $description;
                }

                // Last row for a given bgg_id wins if the file somehow
                // repeats one - same end result the old per-row
                // updateOrCreate() loop already had (each call just
                // updated the same row again), not a new dedup rule.
                $plans[$bggId] = ['attributes' => $attributes, 'status' => $status, 'isExpansion' => $isExpansion];

                if ($isExpansion) {
                    $importedExpansionBggIds[] = $bggId;
                }

                $importedCount++;
            }

            $bggIds = array_keys($plans);
            $existingGames = $bggIds !== []
                ? Game::whereIn('bgg_id', $bggIds)->get()->keyBy('bgg_id')
                : collect();

            $now = Carbon::now();
            $newGameRows = [];

            // El catálogo de juegos es compartido: un CSV (datos que escribe el
            // usuario, no BGG) solo puede actualizar una fila que nadie más tiene,
            // igual que UserGamePolicy::updateGame para el formulario. Si otro
            // usuario ya la tiene, se enlaza tal cual sin tocar nombre, peso,
            // valoración...: eso solo cambia con una reimportación desde BGG.
            $compartidos = $existingGames->isEmpty()
                ? collect()
                : UserGame::whereIn('game_id', $existingGames->pluck('id'))
                    ->where('user_id', '!=', $user->id)
                    ->pluck('game_id')
                    ->flip();

            foreach ($plans as $bggId => $plan) {
                $existing = $existingGames->get($bggId);

                if ($existing !== null) {
                    // Only 1 UPDATE, no wasted SELECT first - $existing is
                    // already the row from the bulk fetch above. Sparse
                    // $attributes means this still only ever touches the
                    // columns this row actually had data for.
                    if (! $compartidos->has($existing->id)) {
                        $existing->update($plan['attributes']);
                    }
                    $gamesByBggId[$bggId] = $existing;

                    continue;
                }

                // A brand new row has nothing existing to preserve, so
                // unlike the update() above, every column is safe to fill
                // with an explicit default - needed anyway for Game::
                // insert() below, which (unlike Eloquent's normal create()
                // path) needs every row to share the exact same set of
                // columns to become one real bulk INSERT statement.
                $newGameRows[$bggId] = [
                    'id' => (string) Str::ulid(),
                    'bgg_id' => $bggId,
                    'name' => $plan['attributes']['name'],
                    'description' => $plan['attributes']['description'] ?? null,
                    'weight' => $plan['attributes']['weight'] ?? null,
                    'rating' => $plan['attributes']['rating'] ?? null,
                    'min_playtime_minutes' => $plan['attributes']['min_playtime_minutes'] ?? null,
                    'max_playtime_minutes' => $plan['attributes']['max_playtime_minutes'] ?? null,
                    'year_published' => $plan['attributes']['year_published'] ?? null,
                    'bgg_rank' => $plan['attributes']['bgg_rank'] ?? null,
                    'min_age' => $plan['attributes']['min_age'] ?? null,
                    'min_players' => $plan['attributes']['min_players'] ?? null,
                    'max_players' => $plan['attributes']['max_players'] ?? null,
                    'is_cooperative' => $plan['attributes']['is_cooperative'] ?? false,
                    'is_competitive' => $plan['attributes']['is_competitive'] ?? false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($newGameRows !== []) {
                // En lotes: 17 columnas por juego, más de 3.855 no caben en una
                // sentencia de PostgreSQL (65.535 parámetros).
                foreach (array_chunk(array_values($newGameRows), 500) as $lote) {
                    Game::insert($lote);
                }

                foreach (Game::whereIn('bgg_id', array_keys($newGameRows))->get() as $game) {
                    $gamesByBggId[$game->bgg_id] = $game;
                }
            }

            // user_games.status is always fully known (never sparse, no
            // "leave it alone" case to worry about) - unlike Game above,
            // this collapses to exactly the same one-batch-upsert pattern
            // BggImportService::syncUserCollection() already uses.
            $userGameRows = [];

            foreach ($plans as $bggId => $plan) {
                $userGameRows[] = [
                    'id' => (string) Str::ulid(),
                    'user_id' => $user->id,
                    'game_id' => $gamesByBggId[$bggId]->id,
                    'status' => $plan['status'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($userGameRows !== []) {
                UserGame::upsert($userGameRows, uniqueBy: ['user_id', 'game_id'], update: ['status', 'updated_at']);
            }

            // Only the candidate base games of expansions that turn out
            // unlinked (below) actually need a name lookup - collected here
            // instead of looking one up per expansion inline, so the whole
            // file costs one Cache::many() call for this instead of one
            // getCachedGameName() round-trip per unlinked expansion.
            $unlinkedExpansions = [];

            foreach ($importedExpansionBggIds as $bggId) {
                // Already linked - either by a previous import, or by the
                // user correcting it by hand afterwards (BGG sometimes lists
                // more than one plausible base game for the same expansion,
                // and the pick below isn't always the one the user actually
                // wants). Re-running this on every import must not silently
                // undo that, and it already has no warning to show either.
                if ($gamesByBggId[$bggId]->base_game_id !== null) {
                    continue;
                }

                // An expansion can list more than one base game (e.g. a deck
                // sold for both a game and a bundled reimplementation of it)
                // - link to whichever candidate is actually in this file,
                // instead of always the first/last one BGG reports, which
                // may not be owned at all.
                $baseBggIds = $expansionDetails[$bggId]['base_game_bgg_ids'] ?? [];

                $ownedBaseBggIds = array_values(array_filter(
                    $baseBggIds,
                    fn (int $baseBggId): bool => isset($gamesByBggId[$baseBggId])
                ));

                if ($ownedBaseBggIds === []) {
                    $unlinkedExpansions[$bggId] = $baseBggIds;

                    continue;
                }

                // More than one owned candidate happens too (e.g. an
                // original edition, a revised edition, and a
                // freshly-announced future one, all sharing the same
                // expansion lineup on BGG) - prefer the most established
                // one (the better/lower BGG rank) instead of whichever
                // order BGG happens to report them in, which is essentially
                // arbitrary. Content keeps shipping for whichever edition
                // the community is actually playing, not for a just-listed
                // edition with barely any ratings yet - a missing rank
                // sorts last, same as a very high (bad) one would.
                usort(
                    $ownedBaseBggIds,
                    fn (int $a, int $b): int => ($gamesByBggId[$a]->bgg_rank ?? PHP_INT_MAX)
                        <=> ($gamesByBggId[$b]->bgg_rank ?? PHP_INT_MAX)
                );

                $gamesByBggId[$bggId]->update(['base_game_id' => $gamesByBggId[$ownedBaseBggIds[0]]->id]);
            }

            // None of these candidate base games are in this file, but one
            // might already be cached from an earlier /thing call (anyone's
            // import or lookup) - if so, name it in the warning instead of
            // the generic message.
            $candidateBaseBggIds = collect($unlinkedExpansions)->flatten()->unique()->values()->all();
            $cachedNamesByBggId = $this->client->getCachedGameNames($candidateBaseBggIds);

            foreach ($unlinkedExpansions as $bggId => $baseBggIds) {
                $baseName = null;

                foreach ($baseBggIds as $baseBggId) {
                    if (isset($cachedNamesByBggId[$baseBggId])) {
                        $baseName = $cachedNamesByBggId[$baseBggId];

                        break;
                    }
                }

                $warnings[] = $baseName !== null
                    ? __('bgg.csv_expansion_not_linked_with_base_name', ['name' => $gamesByBggId[$bggId]->name, 'base_name' => $baseName])
                    : __('bgg.csv_expansion_not_linked', ['name' => $gamesByBggId[$bggId]->name]);
            }
        });

        return [
            'imported_count' => $importedCount,
            'skipped_expansions_count' => $skippedExpansions,
            'skipped_no_status_count' => $skippedNoStatus,
            'warnings' => array_slice($warnings, 0, 20),
        ];
    }

    /** @param  array<string, string>  $data */
    private function resolveStatus(array $data): ?string
    {
        if ($data['own'] === '1') {
            return 'owned';
        }

        if ($data['wishlist'] === '1') {
            return 'wishlist';
        }

        return null;
    }

    // Un valor fuera del rango de su columna (PostgreSQL es estricto; SQLite lo tolera y
    // los tests no lo veían) tumbaba toda la importación con un 500: se ignora ese dato.
    private function parsePositiveFloat(string $raw, float $max): ?float
    {
        $value = (float) $raw;

        return $value > 0 && $value <= $max ? round($value, 2) : null;
    }

    private function parsePositiveInt(string $raw, int $max): ?int
    {
        $value = (int) $raw;

        return $value > 0 && $value <= $max ? $value : null;
    }

    /**
     * Some collections (namely the app author's own) annotate the
     * cooperative/competitive mode in the private comment's first line
     * (e.g. "Cooperativo - 1/4") - a personal convention, not something
     * any BGG export carries in a dedicated column, so unlike player
     * counts (read from BGG's own minplayers/maxplayers columns above)
     * there's no fallback source for this. Returning null when neither
     * keyword is found leaves the flags alone instead of forcing them to
     * false, the same way every other field here avoids overwriting a
     * game's existing good data with blank/default values from a row
     * that simply doesn't carry that information.
     *
     * @return array{is_cooperative: bool, is_competitive: bool}|null
     */
    private function parseMode(string $raw): ?array
    {
        $firstLine = mb_strtolower(trim(strtok($raw, "\n")));

        $isCooperative = str_contains($firstLine, 'cooperativo');
        $isCompetitive = str_contains($firstLine, 'competitivo');

        if (! $isCooperative && ! $isCompetitive) {
            return null;
        }

        return ['is_cooperative' => $isCooperative, 'is_competitive' => $isCompetitive];
    }
}
