<?php

namespace App\Services\Bgg;

use App\Models\Game;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use SimpleXMLElement;

class BggClient
{
    private const BASE_URL = 'https://boardgamegeek.com/xmlapi2';

    private const SMALLINT_MAX = 32_767;

    private const TEXT_MAX = 255;

    private const SEARCH_MAX = 20;

    /** Juegos por petición de /thing (BGG no admite más). */
    private const THING_CHUNK = 20;

    /** Esperas antes de cada intento de un trozo de /thing. */
    private const THING_BACKOFF_SECONDS = [0, 2, 5, 10];

    /**
     * BGG's collection export is itself asynchronous: the first request
     * queues it and answers 202 until it's ready. `subtype` only accepts one
     * value per request and defaults to boardgame-only, so expansions need a
     * second call - done here so callers don't have to know that.
     *
     * @return array{status: 'pending'|'error'|'ready', message?: string, transient?: bool, items?: list<array{bgg_id: int, name: string, image_url: ?string, thumbnail_url: ?string, is_expansion: bool, min_players: ?int, max_players: ?int, min_playtime_minutes: ?int, max_playtime_minutes: ?int, collection_status: 'owned'|'wishlist'}>}
     */
    public function fetchCollection(string $username): array
    {
        if (blank(config('bgg.application_token'))) {
            return [
                'status' => 'error',
                'message' => __('bgg.token_missing'),
                'transient' => false,
            ];
        }

        $boardgames = $this->fetchCollectionBySubtype($username, 'boardgame');

        if ($boardgames['status'] !== 'ready') {
            return $boardgames;
        }

        $expansions = $this->fetchCollectionBySubtype($username, 'boardgameexpansion');

        if ($expansions['status'] !== 'ready') {
            return $expansions;
        }

        return [
            'status' => 'ready',
            'items' => [...$boardgames['items'], ...$expansions['items']],
        ];
    }

    /**
     * @return array{status: 'pending'|'error'|'ready', message?: string, transient?: bool, items?: list<array<string, mixed>>}
     */
    private function fetchCollectionBySubtype(string $username, string $subtype): array
    {
        try {
            $response = $this->httpClient()->get(self::BASE_URL.'/collection', [
                'username' => $username,
                'subtype' => $subtype,
                'stats' => 1,
            ]);
        } catch (ConnectionException $e) {
            Log::warning('BGG collection request failed to connect', ['subtype' => $subtype, 'exception' => $e->getMessage()]);

            return ['status' => 'error', 'message' => __('bgg.unreachable'), 'transient' => true];
        }

        if ($response->status() === 202) {
            return ['status' => 'pending'];
        }

        // A non-2xx response or garbled body is BGG (or the network) having
        // a bad moment, not evidence the request itself is wrong - worth
        // retrying. A well-formed <errors> response (bad username) below is
        // not: retrying it would just get the same answer.
        if (! $response->successful()) {
            return ['status' => 'error', 'message' => __('bgg.unreachable'), 'transient' => true];
        }

        $xml = @simplexml_load_string($response->body());

        if ($xml === false) {
            return ['status' => 'error', 'message' => __('bgg.unexpected_response'), 'transient' => true];
        }

        if ($xml->getName() === 'errors') {
            $message = isset($xml->error->message)
                ? (string) $xml->error->message
                : __('bgg.user_not_found');

            return ['status' => 'error', 'message' => $message, 'transient' => false];
        }

        $items = [];

        foreach ($xml->item as $item) {
            $status = $item->status;
            $isOwned = (string) $status['own'] === '1';
            $isWishlisted = (string) $status['wishlist'] === '1';

            if (! $isOwned && ! $isWishlisted) {
                continue;
            }

            $stats = $item->stats;

            $items[] = [
                'bgg_id' => (int) $item['objectid'],
                'name' => $this->shortText((string) $item->name),
                'image_url' => $this->imageUrlOrNull($item->image ?? null),
                'thumbnail_url' => $this->imageUrlOrNull($item->thumbnail ?? null),
                'is_expansion' => (string) $item['subtype'] === 'boardgameexpansion',
                'min_players' => $this->positiveIntOrNull($stats['minplayers'] ?? null),
                'max_players' => $this->positiveIntOrNull($stats['maxplayers'] ?? null),
                'min_playtime_minutes' => $this->positiveIntOrNull($stats['minplaytime'] ?? null),
                'max_playtime_minutes' => $this->positiveIntOrNull($stats['maxplaytime'] ?? null),
                'collection_status' => $isOwned ? 'owned' : 'wishlist',
            ];
        }

        return ['status' => 'ready', 'items' => $items];
    }

    /**
     * A user's play history, paginated internally - BGG caps /plays at 100
     * <play> elements per page. Unlike /collection, this answers
     * synchronously (no 202-while-queued state to poll), same as /thing.
     * Never cached: unlike game metadata, a user's plays change constantly
     * (new ones logged, old ones edited), so caching would just mean
     * serving stale history.
     *
     * $minDate (Y-m-d) asks BGG itself to only return plays on or after
     * that date (its own `mindate` filter) - BggPlaysImportService passes
     * the latest played_at already stored for this user here (minus a
     * few days' overlap), so a reimport only re-fetches recent history
     * instead of the whole thing every time. Left null for a first-ever
     * import (nothing stored yet to filter from). The overlap is what
     * still catches an edit to an older play made on BGG (e.g. a
     * corrected duration) as long as it falls within it - one further
     * back than that would need a full reimport to pick up, same
     * trade-off as any other incremental sync.
     *
     * @return array{status: 'ready'|'error', message?: string, transient?: bool, plays?: list<array{bgg_play_id: int, bgg_id: int, name: string, played_at: string, quantity: int, duration_minutes: ?int}>, complete?: bool}
     */
    public function fetchPlays(string $username, ?string $minDate = null): array
    {
        if (blank(config('bgg.application_token'))) {
            return [
                'status' => 'error',
                'message' => __('bgg.token_missing'),
                'transient' => false,
            ];
        }

        $plays = [];
        // El total que anuncia BGG (el mayor visto: puede cambiar si se registra o borra una
        // partida a media descarga) y las partidas distintas recibidas de verdad.
        $total = null;
        $seenIds = [];
        $emptyPages = 0;

        // Starts at 1s, doubled (capped at 10s) every time a page actually
        // gets rate-limited - not just a fixed guess. Reproduced directly
        // against a real 7250-play account twice: hammering /plays with no
        // delay at all got a 429 at page 15; with a flat 1s delay and a
        // few retries per page it succeeded once, then failed again on a
        // second attempt shortly after (BGG's own window hadn't cleared
        // from the first run yet) - a single fixed delay can't account for
        // how sensitive BGG happens to be right now, so this backs off
        // harder for the rest of the run the moment it sees any sign of
        // that, instead of assuming the same pace will keep working.
        $pageDelayMicroseconds = 1_000_000;

        // Defensive cap, not an expected limit - a real account's history
        // paginates out well before 500 pages (50,000 plays). Guards
        // against looping forever on a malformed response that never
        // reports fewer than 100 plays.
        for ($page = 1; $page <= 500; $page++) {
            if ($page > 1) {
                Sleep::usleep($pageDelayMicroseconds);
            }

            ['response' => $response, 'rate_limited' => $rateLimited] = $this->fetchPlaysPage($username, $page, $minDate);

            if ($rateLimited) {
                $pageDelayMicroseconds = min($pageDelayMicroseconds * 2, 10_000_000);
            }

            if ($response === null) {
                return ['status' => 'error', 'message' => __('bgg.unreachable'), 'transient' => true];
            }

            if (! $response->successful()) {
                return ['status' => 'error', 'message' => __('bgg.unreachable'), 'transient' => true];
            }

            $xml = @simplexml_load_string($response->body());

            if ($xml === false) {
                return ['status' => 'error', 'message' => __('bgg.unexpected_response'), 'transient' => true];
            }

            if ($xml->getName() === 'errors') {
                $message = isset($xml->error->message)
                    ? (string) $xml->error->message
                    : __('bgg.user_not_found');

                return ['status' => 'error', 'message' => $message, 'transient' => false];
            }

            if (isset($xml['total'])) {
                $total = max($total ?? 0, (int) $xml['total']);
            }

            foreach ($xml->play as $play) {
                $seenIds[(int) $play['id']] = true;

                if (! isset($play->item)) {
                    continue;
                }

                $plays[] = [
                    'bgg_play_id' => (int) $play['id'],
                    'bgg_id' => (int) $play->item['objectid'],
                    'name' => $this->shortText((string) $play->item['name']),
                    'played_at' => (string) $play['date'],
                    'quantity' => $this->positiveIntOrNull($play['quantity'] ?? null, PHP_INT_MAX) ?? 1,
                    'duration_minutes' => $this->positiveIntOrNull($play['length'] ?? null),
                ];
            }

            // Una página corta solo es la última si BGG no anuncia más: a veces devuelve una vacía
            // o cortada a mitad del historial, y darla por el final hacía que la importación
            // completa borrase todas las partidas que venían detrás. Se sigue con la siguiente;
            // dos vacías seguidas ya no son un tropiezo.
            $count = $xml->play->count();
            $emptyPages = $count === 0 ? $emptyPages + 1 : 0;

            if (($count < 100 && $page * 100 >= ($total ?? 0)) || $emptyPages >= 2) {
                return [
                    'status' => 'ready',
                    'plays' => $plays,
                    // Solo está completo si han llegado tantas partidas distintas como decía BGG.
                    'complete' => $total !== null && count($seenIds) >= $total,
                ];
            }
        }

        // Cortado por el tope de páginas: quien lo use no puede dar el historial por entero.
        return ['status' => 'ready', 'plays' => $plays, 'complete' => false];
    }

    /**
     * A 429 here is BGG's own rate limit, observed directly to be
     * short-lived most of the time (a plain request a little later
     * succeeded again with no special handling) but not reliably so - a
     * second full run shortly after a first successful one hit it harder,
     * presumably because BGG's own window hadn't cleared yet. Retried
     * several times with a longer backoff than that alone would need,
     * rather than failing the whole import outright over one throttled
     * page and discarding every page already fetched successfully before
     * it. `rate_limited` tells the caller a 429 showed up at all (even if
     * this same call went on to recover from it) so it can slow the rest
     * of the run down too, not just this one page.
     *
     * @return array{response: ?Response, rate_limited: bool}
     */
    private function fetchPlaysPage(string $username, int $page, ?string $minDate): array
    {
        $backoffSecondsByAttempt = [0, 3, 6, 12, 24, 40];
        $response = null;
        $rateLimited = false;

        foreach ($backoffSecondsByAttempt as $attempt => $delaySeconds) {
            if ($delaySeconds > 0) {
                Sleep::for($delaySeconds)->seconds();
            }

            try {
                $response = $this->httpClient()->get(self::BASE_URL.'/plays', array_filter([
                    'username' => $username,
                    'page' => $page,
                    'mindate' => $minDate,
                ]));
            } catch (ConnectionException $e) {
                Log::warning('BGG /plays request failed to connect', ['page' => $page, 'exception' => $e->getMessage()]);

                return ['response' => null, 'rate_limited' => $rateLimited];
            }

            if ($response->status() !== 429) {
                return ['response' => $response, 'rate_limited' => $rateLimited];
            }

            $rateLimited = true;
            Log::info('BGG /plays rate-limited, retrying', ['page' => $page, 'attempt' => $attempt + 1]);
        }

        return ['response' => $response, 'rate_limited' => true];
    }

    /**
     * @param  list<int>  $bggIds
     * @return array<int, array{name: string, image_url: ?string, thumbnail_url: ?string, description: ?string, mechanics: list<string>, categories: list<string>, weight: ?float, base_game_bgg_ids: list<int>, year_published: ?int, min_age: ?string, bgg_rank: ?int, rating: ?float, min_players: ?int, max_players: ?int, min_playtime_minutes: ?int, max_playtime_minutes: ?int}>
     */
    public function fetchGameDetails(array $bggIds): array
    {
        $details = [];
        $idsToFetch = [];

        // One query for the whole batch instead of one per id - with
        // CACHE_STORE=database (Neon in production), a ~100-game collection
        // otherwise meant ~100 individual round trips just to find out
        // what's already cached, each paying the connection's own network
        // latency - the actual cause of imports going from seconds to
        // minutes once caching was added, not BGG itself being slower.
        $cached = Cache::many(array_map($this->cacheKey(...), $bggIds));

        foreach ($bggIds as $bggId) {
            $value = $cached[$this->cacheKey($bggId)] ?? null;

            if ($value !== null) {
                $details[$bggId] = $value;
            } else {
                $idsToFetch[] = $bggId;
            }
        }

        $retry = true;

        foreach (array_chunk($idsToFetch, self::THING_CHUNK) as $chunk) {
            $xml = $this->fetchThingChunk($chunk, $retry);

            // Un trozo perdido (hasta 20 juegos) deja esos juegos sin peso, valoración ni
            // etiquetas; quien llama da la importación por buena igual. Si ni reintentando ha
            // llegado, BGG no está para más: los siguientes se piden una sola vez cada uno.
            if ($xml === null) {
                $retry = false;

                continue;
            }

            $toCache = [];

            foreach ($xml->item as $item) {
                $id = (int) $item['id'];
                $detail = $this->parseGameDetail($item);

                $toCache[$this->cacheKey($id)] = $detail;
                $details[$id] = $detail;
            }

            // Trozo a trozo (una consulta cada uno, no una por juego): si la petición se corta a
            // media colección, el siguiente intento sigue desde aquí en vez de empezar de cero.
            if ($toCache !== []) {
                Cache::putMany($toCache, $this->cacheTtl());
            }
        }

        return $details;
    }

    /**
     * Un trozo de /thing, reintentado si BGG limita (429) o falla (5xx, corte, respuesta ilegible):
     * con una colección grande es fácil que alguno de los 20 o 30 trozos tropiece, y antes esos
     * juegos se quedaban sin detalle hasta la siguiente importación.
     *
     * @param  list<int>  $ids
     */
    private function fetchThingChunk(array $ids, bool $retry): ?SimpleXMLElement
    {
        $problem = [];

        foreach ($retry ? self::THING_BACKOFF_SECONDS : [0] as $delaySeconds) {
            if ($delaySeconds > 0) {
                Sleep::for($delaySeconds)->seconds();
            }

            try {
                $response = $this->httpClient()->get(self::BASE_URL.'/thing', [
                    'id' => implode(',', $ids),
                    'stats' => 1,
                ]);
            } catch (ConnectionException $e) {
                $problem = ['exception' => $e->getMessage()];

                continue;
            }

            if (! $response->successful()) {
                $problem = ['status' => $response->status()];

                // Un 4xx que no sea el límite de peticiones va a dar lo mismo las veces que se pida.
                if ($response->clientError() && $response->status() !== 429) {
                    break;
                }

                continue;
            }

            $xml = @simplexml_load_string($response->body());

            if ($xml !== false) {
                return $xml;
            }

            $problem = ['unparsable' => true];
        }

        Log::warning('BGG /thing request failed, skipping chunk', ['ids' => $ids, ...$problem]);

        return null;
    }

    // Versioned so a change to what parseGameDetail() puts in the cached
    // array (like adding 'description' in 0.6.0) can't silently keep
    // serving an older shape missing the new key until the 24h TTL happens
    // to expire on its own - bump this suffix whenever that shape changes
    // again. Discovered live: a reimport within the TTL window reused
    // pre-0.6.0 cached entries with no 'description' key at all, so every
    // already-cached game kept showing no description despite the feature
    // being deployed and working for anything not yet cached.
    private function cacheKey(int $bggId): string
    {
        return "bgg:thing:v2:{$bggId}";
    }

    /**
     * Best-effort name lookup for BGG ids we may already know about from an
     * earlier cached /thing call, without triggering a new one - used to
     * name a game we don't have a Game row for at all (e.g. an expansion's
     * base game that isn't in the same CSV/collection being imported). One
     * Cache::many() call for every id at once instead of one per id, same
     * batching reasoning as fetchGameDetails() above. An id absent from the
     * result means a cache miss (or an empty cached name) rather than a
     * live BGG call, since this is only ever for a "nice to have" detail in
     * a message, not something worth the extra request on its own.
     *
     * @param  list<int>  $bggIds
     * @return array<int, string>
     */
    public function getCachedGameNames(array $bggIds): array
    {
        if ($bggIds === []) {
            return [];
        }

        $cached = Cache::many(array_map($this->cacheKey(...), $bggIds));

        $names = [];

        foreach ($bggIds as $bggId) {
            $value = $cached[$this->cacheKey($bggId)] ?? null;

            if ($value !== null && $value['name'] !== '') {
                $names[$bggId] = $value['name'];
            }
        }

        return $names;
    }

    private function cacheTtl(): int
    {
        return (int) config('bgg.cache_ttl');
    }

    /**
     * The single source of truth for everything /thing knows about a game -
     * shared by the bulk import path (fetchGameDetails) and the single-game
     * lookup path (fetchGameByBggId), and what gets cached per BGG id. The
     * bulk path only reads a handful of these keys back out (see
     * BggImportService::upsertGames, which sources name/image/player counts
     * from the /collection call instead), the rest exist for the lookup
     * path - keeping one shape here instead of two nearly-identical parsers
     * is what makes caching a single entry per id possible.
     *
     * @return array{name: string, image_url: ?string, thumbnail_url: ?string, description: ?string, mechanics: list<string>, categories: list<string>, weight: ?float, base_game_bgg_ids: list<int>, year_published: ?int, min_age: ?string, bgg_rank: ?int, rating: ?float, min_players: ?int, max_players: ?int, min_playtime_minutes: ?int, max_playtime_minutes: ?int}
     */
    private function parseGameDetail(SimpleXMLElement $item): array
    {
        $mechanics = [];
        $categories = [];
        // An expansion can carry more than one inbound boardgameexpansion
        // link - e.g. a deck sold as an expansion for both the base game
        // and a bundled reimplementation of it. Collecting all of them
        // (instead of keeping only the last one seen) lets the caller pick
        // whichever candidate is actually the one present in a given
        // collection/CSV, rather than silently linking to - or failing to
        // link to anything at all because of - one that happens to be last
        // in BGG's own response order.
        $baseGameBggIds = [];

        foreach ($item->link as $link) {
            $type = (string) $link['type'];

            if ($type === 'boardgamemechanic') {
                $mechanics[] = (string) $link['value'];
            } elseif ($type === 'boardgamecategory') {
                $categories[] = (string) $link['value'];
            } elseif ($type === 'boardgameexpansion' && (string) $link['inbound'] === 'true') {
                $baseGameBggIds[] = (int) $link['id'];
            }
        }

        // BGG reports these with far more precision than anyone needs (4-5
        // decimal places is typical, e.g. "2.2809") - the game/edit form's
        // number inputs only accept two (step="0.01", matching the DB
        // columns' own decimal(_,2)), so an unrounded value filled in via
        // "Rellenar desde BGG" failed the browser's own native validation
        // on save. Rounds to two decimals here, the same as the CSV
        // importer's parsePositiveFloat() already does, including treating
        // a reported 0 (no votes yet) as "no data" rather than a real zero.
        $weight = isset($item->statistics->ratings->averageweight)
            ? $this->positiveFloatOrNull((string) $item->statistics->ratings->averageweight['value'])
            : null;

        $rating = isset($item->statistics->ratings->average)
            ? $this->positiveFloatOrNull((string) $item->statistics->ratings->average['value'])
            : null;

        $name = '';

        foreach ($item->name as $nameLink) {
            if ((string) $nameLink['type'] === 'primary') {
                $name = $this->shortText((string) $nameLink['value']);

                break;
            }
        }

        return [
            'name' => $name,
            'image_url' => $this->imageUrlOrNull($item->image ?? null),
            'thumbnail_url' => $this->imageUrlOrNull($item->thumbnail ?? null),
            'description' => $this->cleanDescription(isset($item->description) ? (string) $item->description : null),
            'mechanics' => $mechanics,
            'categories' => $categories,
            'weight' => $weight,
            'base_game_bgg_ids' => $baseGameBggIds,
            'year_published' => $this->positiveIntOrNull($item->yearpublished['value'] ?? null),
            // BGG's own site shows this value with a trailing "+" (e.g.
            // "Ages: 8+"), not as a plain number - kept as a string here
            // (like the CSV importer's bggrecagerange) rather than a plain
            // int, since it's a display convention, not an exact minimum.
            'min_age' => $this->minAgeOrNull($item->minage['value'] ?? null),
            'bgg_rank' => $this->extractBoardGameRank($item),
            'rating' => $rating,
            'min_players' => $this->positiveIntOrNull($item->minplayers['value'] ?? null),
            'max_players' => $this->positiveIntOrNull($item->maxplayers['value'] ?? null),
            'min_playtime_minutes' => $this->positiveIntOrNull($item->minplaytime['value'] ?? null),
            'max_playtime_minutes' => $this->positiveIntOrNull($item->maxplaytime['value'] ?? null),
        ];
    }

    /**
     * The overall "Board Game Rank" is one of several ranks BGG tracks per
     * game (family/subtype ranks like "Strategy Game Rank" are ignored
     * here) - reported as the literal string "Not Ranked" rather than a
     * missing attribute when a game has too few ratings to place, so this
     * can't just cast to int.
     */
    private function extractBoardGameRank(SimpleXMLElement $item): ?int
    {
        if (! isset($item->statistics->ratings->ranks->rank)) {
            return null;
        }

        foreach ($item->statistics->ratings->ranks->rank as $rank) {
            if ((string) $rank['name'] === 'boardgame') {
                $value = (string) $rank['value'];

                return ctype_digit($value) ? (int) $value : null;
            }
        }

        return null;
    }

    private function minAgeOrNull(mixed $value): ?string
    {
        $age = $this->positiveIntOrNull($value, 99);

        return $age === null ? null : $age.'+';
    }

    /**
     * BGG's description field is itself HTML, but entity-encoded on top of
     * XML's own encoding - SimpleXML only unwinds the outer (XML) layer, so
     * a raw cast still contains literal entities like "&amp;quot;" and
     * "&amp;#10;" instead of real characters. Decoding twice unwinds both.
     */
    private function cleanDescription(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $decoded = html_entity_decode(
            html_entity_decode($raw, ENT_QUOTES | ENT_HTML5),
            ENT_QUOTES | ENT_HTML5
        );

        // BGG's own line breaks arrive as literal "\n" pairs (there's no
        // real HTML markup to speak of) - collapsing 3+ in a row down to a
        // single blank line keeps paragraph breaks without the runs of
        // empty lines BGG's raw text tends to have between them.
        $normalized = trim((string) preg_replace('/\n{3,}/', "\n\n", $decoded));

        return $normalized === '' ? null : $normalized;
    }

    /**
     * Looks up a single game by its BGG id for the manual add/edit form's
     * "import from BGG" button - unlike fetchCollection, /thing answers
     * synchronously (no 202-while-queued state to poll).
     *
     * @return array{status: 'ready'|'error', message?: string, transient?: bool, game?: array{bgg_id: int, name: string, image_url: ?string, thumbnail_url: ?string, description: ?string, year_published: ?int, min_age: ?string, bgg_rank: ?int, rating: ?float, min_players: ?int, max_players: ?int, min_playtime_minutes: ?int, max_playtime_minutes: ?int, weight: ?float, mechanics: list<string>, categories: list<string>}}
     */
    public function fetchGameByBggId(int $bggId): array
    {
        if (blank(config('bgg.application_token'))) {
            return [
                'status' => 'error',
                'message' => __('bgg.token_missing'),
                'transient' => true,
            ];
        }

        $cached = Cache::get($this->cacheKey($bggId));

        if ($cached !== null) {
            return ['status' => 'ready', 'game' => $this->buildLookupResult($bggId, $cached)];
        }

        try {
            $response = $this->httpClient()->get(self::BASE_URL.'/thing', [
                'id' => $bggId,
                'stats' => 1,
            ]);
        } catch (ConnectionException $e) {
            Log::warning('BGG /thing lookup failed to connect', ['bgg_id' => $bggId, 'exception' => $e->getMessage()]);

            return ['status' => 'error', 'message' => __('bgg.unreachable'), 'transient' => true];
        }

        if (! $response->successful()) {
            return ['status' => 'error', 'message' => __('bgg.unreachable'), 'transient' => true];
        }

        $xml = @simplexml_load_string($response->body());

        if ($xml === false || ! isset($xml->item)) {
            return ['status' => 'error', 'message' => __('bgg.game_not_found'), 'transient' => false];
        }

        // /thing también contesta con juegos de rol, videojuegos o accesorios: comparten numeración.
        $type = (string) $xml->item['type'];

        if ($type !== '' && ! in_array($type, ['boardgame', 'boardgameexpansion'], true)) {
            return ['status' => 'error', 'message' => __('bgg.game_not_found'), 'transient' => false];
        }

        $detail = $this->parseGameDetail($xml->item);
        Cache::put($this->cacheKey($bggId), $detail, $this->cacheTtl());

        return ['status' => 'ready', 'game' => $this->buildLookupResult($bggId, $detail)];
    }

    /**
     * Juegos cuyo nombre (en cualquier idioma) contiene lo escrito. BGG los devuelve sin orden
     * útil, repite el mismo juego por cada nombre que coincide y da las expansiones dos veces
     * (también como juego base): aquí sale uno por juego, primero los que se llaman igual, luego
     * los que empiezan así, y en cada grupo los juegos base antes que las expansiones.
     *
     * @return array{status: 'ready'|'error', message?: string, games?: list<array{bgg_id: int, name: string, year_published: ?int, is_expansion: bool}>}
     */
    public function searchGames(string $query): array
    {
        if (blank(config('bgg.application_token'))) {
            return ['status' => 'error', 'message' => __('bgg.token_missing')];
        }

        $query = mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $query)));
        $needle = Game::sinAcentos($query);
        $key = 'bgg:search:v1:'.sha1($query);
        $cached = Cache::get($key);

        if ($cached !== null) {
            return ['status' => 'ready', 'games' => $cached];
        }

        try {
            $response = $this->httpClient()->get(self::BASE_URL.'/search', [
                'query' => $query,
                'type' => 'boardgame,boardgameexpansion',
            ]);
        } catch (ConnectionException $e) {
            Log::warning('BGG /search request failed to connect', ['exception' => $e->getMessage()]);

            return ['status' => 'error', 'message' => __('bgg.unreachable')];
        }

        $xml = $response->successful() ? @simplexml_load_string($response->body()) : false;

        if ($xml === false) {
            return ['status' => 'error', 'message' => __('bgg.unreachable')];
        }

        $games = [];

        foreach ($xml->item as $item) {
            $id = (int) $item['id'];
            $known = $games[$id] ?? null;
            $name = $this->shortText((string) $item->name['value']);

            $games[$id] = [
                'bgg_id' => $id,
                'name' => $known !== null && $this->searchRank($known['name'], $needle) <= $this->searchRank($name, $needle)
                    ? $known['name']
                    : $name,
                'year_published' => $known['year_published'] ?? $this->positiveIntOrNull($item->yearpublished['value'] ?? null),
                'is_expansion' => ($known['is_expansion'] ?? false) || (string) $item['type'] === 'boardgameexpansion',
            ];
        }

        $games = collect($games)
            ->filter(fn (array $game) => $game['name'] !== '')
            ->sortBy([
                fn (array $a, array $b) => $this->searchRank($a['name'], $needle) <=> $this->searchRank($b['name'], $needle),
                fn (array $a, array $b) => $a['is_expansion'] <=> $b['is_expansion'],
                fn (array $a, array $b) => mb_strlen($a['name']) <=> mb_strlen($b['name']),
                fn (array $a, array $b) => $a['bgg_id'] <=> $b['bgg_id'],
            ])
            ->take(self::SEARCH_MAX)
            ->values()
            ->all();

        Cache::put($key, $games, $this->cacheTtl());

        return ['status' => 'ready', 'games' => $games];
    }

    /** 0 si se llama igual, 1 si empieza así, 2 si solo lo contiene. */
    private function searchRank(string $name, string $needle): int
    {
        $name = Game::sinAcentos($name);

        return match (true) {
            $name === $needle => 0,
            str_starts_with($name, $needle) => 1,
            default => 2,
        };
    }

    /**
     * @param  array{name: string, image_url: ?string, thumbnail_url?: ?string, description: ?string, mechanics: list<string>, categories: list<string>, weight: ?float, base_game_bgg_ids: list<int>, year_published: ?int, min_age: ?string, bgg_rank: ?int, rating: ?float, min_players: ?int, max_players: ?int, min_playtime_minutes: ?int, max_playtime_minutes: ?int}  $detail
     * @return array{bgg_id: int, name: string, image_url: ?string, thumbnail_url: ?string, description: ?string, year_published: ?int, min_age: ?string, bgg_rank: ?int, rating: ?float, min_players: ?int, max_players: ?int, min_playtime_minutes: ?int, max_playtime_minutes: ?int, weight: ?float, mechanics: list<string>, categories: list<string>, is_cooperative: bool, is_competitive: bool, has_campaign: bool}
     */
    private function buildLookupResult(int $bggId, array $detail): array
    {
        return [
            'bgg_id' => $bggId,
            'name' => $detail['name'],
            'image_url' => $detail['image_url'],
            // La ficha puede venir de la caché de antes de guardar la miniatura.
            'thumbnail_url' => $detail['thumbnail_url'] ?? null,
            'description' => $detail['description'],
            'year_published' => $detail['year_published'],
            'min_age' => $detail['min_age'],
            'bgg_rank' => $detail['bgg_rank'],
            'rating' => $detail['rating'],
            'min_players' => $detail['min_players'],
            'max_players' => $detail['max_players'],
            'min_playtime_minutes' => $detail['min_playtime_minutes'],
            'max_playtime_minutes' => $detail['max_playtime_minutes'],
            'weight' => $detail['weight'],
            'mechanics' => $detail['mechanics'],
            'categories' => $detail['categories'],
            ...Game::inferModeFromTags($detail['mechanics'], $detail['categories']),
        ];
    }

    /**
     * Best-effort lookup for the profile's "usa mi avatar de BGG" feature -
     * returns null (never throws) on any failure: missing token, unknown
     * username, or no avatar set on that BGG account. The exact "no avatar"
     * representation in BGG's response isn't confirmed against the real API
     * yet (the application token is still pending approval - see README),
     * so this treats a missing tag, an empty value and a literal "N/A" all
     * the same way, defensively.
     */
    public function fetchUserAvatar(string $username): ?string
    {
        if (blank(config('bgg.application_token'))) {
            return null;
        }

        try {
            $response = $this->httpClient()->get(self::BASE_URL.'/user', ['name' => $username]);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $xml = @simplexml_load_string($response->body());

        if ($xml === false || (string) $xml['id'] === '') {
            return null;
        }

        $avatar = isset($xml->avatarlink) ? (string) $xml->avatarlink['value'] : '';

        // Se pinta tal cual en un <img>: solo una URL https (nada de http:, data:, javascript:...).
        return ($avatar !== '' && $avatar !== 'N/A' && str_starts_with($avatar, 'https://') && strlen($avatar) <= 2048)
            ? $avatar
            : null;
    }

    /**
     * Every caller of this (year published, min/max players, min/max
     * playtime) treats 0 the same way the CSV importer's own
     * parsePositiveInt() does: "BGG has no data for this", not a literal
     * zero - a game can't have a 0 minimum player count or be published in
     * year zero, and BGG reports an unset max as 0 rather than omitting it.
     * A real /thing response for a game with no year data confirmed this:
     * BGG returned yearpublished value="0" instead of leaving it out.
     *
     * Por encima de $max tampoco es un dato: esas columnas son smallint y los números los escribe
     * cualquiera en BGG (hay fichas de 60.000 minutos). PostgreSQL rechazaba el lote entero, y con
     * él la importación de toda la colección, por un solo juego.
     */
    private function positiveIntOrNull(mixed $value, int $max = self::SMALLINT_MAX): ?int
    {
        if ($value === null || (string) $value === '') {
            return null;
        }

        $int = (int) $value;

        return $int > 0 && $int <= $max ? $int : null;
    }

    /** Lo que cabe en un varchar(255): PostgreSQL no recorta, da error. */
    private function shortText(string $value): string
    {
        return mb_substr(trim($value), 0, self::TEXT_MAX);
    }

    /** Una dirección recortada ya no lleva a la imagen: si no cabe, mejor ninguna. */
    private function imageUrlOrNull(mixed $value): ?string
    {
        $url = trim((string) $value);

        return $url !== '' && strlen($url) <= self::TEXT_MAX ? $url : null;
    }

    /**
     * Same convention as BggCsvImportService::parsePositiveFloat(): 0 (or
     * blank) means "no data yet", not a real zero, and the result is
     * rounded to two decimals to match both the DB columns' own
     * decimal(_,2) precision and the edit form's step="0.01" inputs.
     */
    private function positiveFloatOrNull(string $value): ?float
    {
        $floatValue = (float) $value;

        return $floatValue > 0 ? round($floatValue, 2) : null;
    }

    private function httpClient(): PendingRequest
    {
        return Http::withToken((string) config('bgg.application_token'))
            ->timeout((int) config('bgg.timeout'))
            ->connectTimeout((int) config('bgg.connect_timeout'));
    }
}
