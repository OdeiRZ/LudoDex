<?php

namespace App\Services\Bgg;

use App\Models\Game;
use App\Models\Play;
use App\Models\User;
use App\Services\GameTaxonomySyncer;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Imports a user's play history from BGG - unlike BggImportService (the
 * collection import, which polls a BggImport row because BGG's /collection
 * export is itself asynchronous), /plays answers synchronously, so this is
 * shaped like BggCsvImportService instead: one method, called directly from
 * the controller, no persisted "import" row at all.
 */
class BggPlaysImportService
{
    public function __construct(
        private readonly BggClient $client,
        private readonly GameTaxonomySyncer $taxonomySyncer,
    ) {}

    /**
     * Overlap window for the incremental fetch below - wide enough to
     * still pick up a play someone edited on BGG a few days after
     * logging it (a corrected duration, a fixed date), without falling
     * all the way back to a full reimport every time. A play backfilled
     * on BGG with an older date - a game logged long after it was
     * actually played - falls outside this window regardless of how
     * many times the same account reimports afterward, since the window
     * is anchored to the latest already-stored play's date, not to when
     * the reimport itself runs; $full below is the escape hatch for
     * exactly that case (reported directly).
     */
    private const INCREMENTAL_OVERLAP_DAYS = 7;

    /**
     * @param  bool  $full  Skips the incremental window entirely and fetches
     *                      the account's whole history, same as a first-ever
     *                      import - see INCREMENTAL_OVERLAP_DAYS above for
     *                      why the incremental fetch alone can't reach an
     *                      old-dated backfilled play no matter how often it
     *                      reruns.
     * @return array{status: 'ready'|'error', message?: string, imported_count?: int, removed_count?: int, complete?: bool}
     */
    public function import(string $username, User $user, bool $full = false): array
    {
        // BGG's rate limit can force fetchPlays() into many retries (up to
        // 40s backoff per page, doubling the between-page pace once any
        // page gets 429'd) - a large account can legitimately take several
        // minutes end to end, past PHP's default 60s max_execution_time.
        // Confirmed fatal locally (storage/logs/laravel.log): once inside
        // Guzzle's curl call, once mid-Sleep::for() backoff wait - the
        // retry logic was working, PHP was just killing the request out
        // from under it. A per-request override, not a php.ini edit, so it
        // holds regardless of what each environment's default happens to be.
        set_time_limit(300);

        $cuenta = mb_strtolower(trim($username));
        $minDate = $full ? null : $this->incrementalMinDate($user, $cuenta);
        $result = $this->client->fetchPlays($username, $minDate);

        if ($result['status'] === 'error') {
            return $result;
        }

        $plays = $result['plays'];
        $bggIds = array_values(array_unique(array_column($plays, 'bgg_id')));

        $gameIdsByBggId = Game::whereIn('bgg_id', $bggIds)->pluck('id', 'bgg_id')->all();
        $missingBggIds = array_values(array_diff($bggIds, array_keys($gameIdsByBggId)));

        $details = $missingBggIds !== [] ? $this->client->fetchGameDetails($missingBggIds) : [];

        $completa = $result['complete'] ?? false;
        $importadas = 0;
        $eliminadas = 0;

        DB::transaction(function () use ($plays, $missingBggIds, $details, &$gameIdsByBggId, $user, $cuenta, $full, $completa, &$importadas, &$eliminadas) {
            if ($missingBggIds !== []) {
                // Array union (+), not spread ([...$a, ...$b]) - both are
                // keyed by bgg_id (an int), and spreading an int-keyed array
                // discards those keys and re-indexes from 0 instead of
                // preserving them the way a string-keyed array would.
                $gameIdsByBggId += $this->createMissingGames($plays, $missingBggIds, $details);
            }

            $importadas = $this->upsertPlays($plays, $gameIdsByBggId, $user, $cuenta);

            if ($full && $completa) {
                $eliminadas = $this->removePlaysGoneFromBgg($plays, $user, $cuenta);
            }
        });

        return [
            'status' => 'ready',
            'imported_count' => $importadas,
            'removed_count' => $eliminadas,
            'complete' => $completa,
        ];
    }

    /**
     * Solo en una importación completa, que es la única que ve el historial entero: quita las
     * partidas que se borraron en BGG, que antes se quedaban aquí para siempre contando en las
     * estadísticas.
     *
     * Solo las de ESTA cuenta de BGG (ver playsOfAccount): quien importa dos cuentas no pierde
     * las de una al reimportar la otra. Si BGG no devuelve ni una partida no se borra nada: un
     * historial vacío de golpe es más probable que sea un nombre equivocado.
     *
     * @param  list<array{bgg_play_id: int}>  $plays
     */
    private function removePlaysGoneFromBgg(array $plays, User $user, string $cuenta): int
    {
        if ($plays === []) {
            return 0;
        }

        $enBgg = array_fill_keys(array_column($plays, 'bgg_play_id'), true);
        $sobrantes = $this->playsOfAccount($user, $cuenta)
            ->pluck('bgg_play_id', 'id')
            ->reject(fn (int $bggPlayId) => isset($enBgg[$bggPlayId]))
            ->keys();

        foreach ($sobrantes->chunk(self::UPSERT_CHUNK) as $lote) {
            $user->plays()->whereIn('id', $lote->all())->delete();
        }

        return $sobrantes->count();
    }

    /**
     * Las partidas guardadas que vienen de esa cuenta de BGG (plays.bgg_username). Las
     * anteriores a esa columna no dicen de quién son; se dan por suyas si es la cuenta guardada
     * en el perfil y no hay partidas de ninguna otra. Con $sinPerfilTambien basta con que el
     * perfil no diga otra: vale para decidir desde cuándo pedir, no para borrar.
     *
     * @return HasMany<Play, User>
     */
    private function playsOfAccount(User $user, string $cuenta, bool $sinPerfilTambien = false): HasMany
    {
        $delPerfil = mb_strtolower(trim((string) $user->bgg_username));
        $sinCuentaSonSuyas = ($delPerfil === $cuenta || ($sinPerfilTambien && $delPerfil === ''))
            && $user->plays()->whereNotNull('bgg_username')->where('bgg_username', '!=', $cuenta)->doesntExist();

        // Nunca las apuntadas a mano (sin id de BGG): ni se borran ni deciden desde cuándo pedir.
        return $user->plays()->whereNotNull('bgg_play_id')->where(fn ($query) => $query
            ->where('bgg_username', $cuenta)
            ->when($sinCuentaSonSuyas, fn ($q) => $q->orWhereNull('bgg_username')));
    }

    /**
     * Null for the first-ever import of that BGG account (nothing stored
     * yet to filter from - BggClient::fetchPlays() then fetches the full
     * history). Otherwise the latest played_at already stored for it,
     * minus the overlap window above. Por cuenta y no por usuario: con las
     * partidas de una cuenta ya importadas, la segunda solo traía la última
     * semana de su historial.
     *
     * Las fechas futuras no cuentan: BGG las admite, y una sola partida apuntada
     * por error en 2030 hacía que todas las importaciones siguientes pidieran
     * solo de 2030 en adelante, sin traer nunca nada nuevo.
     */
    private function incrementalMinDate(User $user, string $cuenta): ?string
    {
        $latestPlayedAt = $this->playsOfAccount($user, $cuenta, sinPerfilTambien: true)
            ->where('played_at', '<', Carbon::tomorrow()->addDay()->toDateString())
            ->max('played_at');

        if ($latestPlayedAt === null) {
            return null;
        }

        return Carbon::parse($latestPlayedAt)->subDays(self::INCREMENTAL_OVERLAP_DAYS)->toDateString();
    }

    /**
     * Creates a Game row for every bgg_id a play references that isn't in
     * the local catalog yet - name always comes from the play's own <item>
     * (present even when the /thing fetch for that id failed), the rest
     * only when $details has it, same graceful-degradation as
     * BggImportService::upsertGames().
     *
     * @param  list<array{bgg_id: int, name: string}>  $plays
     * @param  list<int>  $missingBggIds
     * @param  array<int, array<string, mixed>>  $details
     * @return array<int, string> bgg_id => game id
     */
    private function createMissingGames(array $plays, array $missingBggIds, array $details): array
    {
        $missing = array_fill_keys($missingBggIds, true);
        $nameByBggId = [];

        foreach ($plays as $play) {
            if (isset($missing[$play['bgg_id']]) && ! isset($nameByBggId[$play['bgg_id']])) {
                $nameByBggId[$play['bgg_id']] = $play['name'];
            }
        }

        $now = Carbon::now();
        $rows = [];
        $tagsByBggId = [];

        foreach ($missingBggIds as $bggId) {
            $detail = $details[$bggId] ?? null;
            $mechanics = $detail['mechanics'] ?? [];
            $categories = $detail['categories'] ?? [];
            $mode = Game::inferModeFromTags($mechanics, $categories);

            $rows[] = [
                'id' => (string) Str::ulid(),
                'bgg_id' => $bggId,
                'name' => $nameByBggId[$bggId],
                'image_url' => $detail['image_url'] ?? null,
                'thumbnail_url' => $detail['thumbnail_url'] ?? null,
                'description' => $detail['description'] ?? null,
                'min_players' => $detail['min_players'] ?? null,
                'max_players' => $detail['max_players'] ?? null,
                'min_playtime_minutes' => $detail['min_playtime_minutes'] ?? null,
                'max_playtime_minutes' => $detail['max_playtime_minutes'] ?? null,
                'weight' => $detail['weight'] ?? null,
                'year_published' => $detail['year_published'] ?? null,
                'min_age' => $detail['min_age'] ?? null,
                'bgg_rank' => $detail['bgg_rank'] ?? null,
                'rating' => $detail['rating'] ?? null,
                'is_cooperative' => $mode['is_cooperative'],
                'is_competitive' => $mode['is_competitive'],
                'has_campaign' => $mode['has_campaign'],
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $tagsByBggId[$bggId] = ['mechanics' => $mechanics, 'categories' => $categories];
        }

        foreach (array_chunk($rows, self::UPSERT_CHUNK) as $lote) {
            Game::upsert($lote, uniqueBy: ['bgg_id'], update: [
                'name', 'image_url', 'thumbnail_url', 'description', 'min_players', 'max_players', 'min_playtime_minutes',
                'max_playtime_minutes', 'weight', 'year_published', 'min_age', 'bgg_rank',
                'rating', 'is_cooperative', 'is_competitive', 'has_campaign', 'updated_at',
            ]);
        }

        $gameIdsByBggId = Game::whereIn('bgg_id', $missingBggIds)->pluck('id', 'bgg_id')->all();

        $tagsByGameId = [];

        foreach ($tagsByBggId as $bggId => $tags) {
            $tagsByGameId[$gameIdsByBggId[$bggId]] = $tags;
        }

        $this->taxonomySyncer->syncManyFromBgg($tagsByGameId);

        return $gameIdsByBggId;
    }

    private const SMALLINT_MAX = 32767;

    private const UPSERT_CHUNK = 1000;

    /**
     * One batched upsert for every play instead of an updateOrCreate() per
     * play - a real play history is easily thousands of rows, and this app
     * already had to fix exactly this kind of per-row-loop performance
     * problem once for the collection import (see BggImportService).
     *
     * @param  list<array{bgg_play_id: int, bgg_id: int, played_at: string, quantity: int, duration_minutes: ?int}>  $plays
     * @param  array<int, string>  $gameIdsByBggId
     * @return int las partidas guardadas (sin repetidas ni las de fecha inválida)
     */
    private function upsertPlays(array $plays, array $gameIdsByBggId, User $user, string $cuenta): int
    {
        $now = Carbon::now();

        // Por bgg_play_id: BGG pagina /plays por desplazamiento durante minutos y,
        // si se registra o borra una partida entretanto, una puede salir en dos
        // páginas. PostgreSQL rechaza un ON CONFLICT DO UPDATE que toca la misma
        // fila dos veces (SQLite no), y se perdía toda la importación.
        $unicas = [];

        foreach ($plays as $play) {
            // Una fecha que no es una fecha real (vacía, 0000-00-00...) rompería el
            // lote entero en PostgreSQL; esa partida se salta.
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $play['played_at'], $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                continue;
            }

            $unicas[$play['bgg_play_id']] = [
                'id' => (string) Str::ulid(),
                'user_id' => $user->id,
                'game_id' => $gameIdsByBggId[$play['bgg_id']],
                'bgg_play_id' => $play['bgg_play_id'],
                'bgg_username' => $cuenta,
                'played_at' => $play['played_at'],
                // smallint en la base: un valor absurdo de BGG no debe tumbar el lote.
                'quantity' => min($play['quantity'], self::SMALLINT_MAX),
                'duration_minutes' => $play['duration_minutes'] !== null && $play['duration_minutes'] <= self::SMALLINT_MAX
                    ? $play['duration_minutes']
                    : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // En lotes: PostgreSQL admite 65.535 parámetros por sentencia y con 10 columnas
        // por partida una cuenta de más de 6.553 partidas no cabía en una sola.
        foreach (array_chunk(array_values($unicas), self::UPSERT_CHUNK) as $lote) {
            Play::upsert($lote, uniqueBy: ['user_id', 'bgg_play_id'], update: [
                'game_id', 'bgg_username', 'played_at', 'quantity', 'duration_minutes', 'updated_at',
            ]);
        }

        return count($unicas);
    }
}
