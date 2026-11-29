<?php

namespace App\Console\Commands;

use App\Http\Controllers\Games\GameTranslationBackfillController;
use App\Models\Game;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Personal-use, run-from-local-only: keeps description_es in sync between
 * this local database and production, in both directions, without ever
 * overwriting an existing translation on either side - same "fill gaps
 * only" rule GameTranslationBackfillController already enforces server-side
 * for the local-to-prod direction. Replaces the manual process this used to
 * be (pulling auth tokens out of open browser tabs to call the backfill
 * endpoint by hand) with one command.
 */
class SyncTranslations extends Command
{
    protected $signature = 'translations:sync {--dry-run : Only report what would change, without writing anything}';

    protected $description = 'Copy Spanish game descriptions between this local database and production, filling gaps on both sides';

    public function handle(): int
    {
        $apiUrl = config('prod_sync.api_url');
        $apiToken = config('prod_sync.api_token');

        if (blank($apiUrl) || blank($apiToken)) {
            $this->error('PROD_API_URL and PROD_API_TOKEN must both be set in .env first.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        $local = $this->translatedGames();
        $this->info(count($local).' translated game(s) found locally.');

        $remote = $this->fetchRemoteTranslatedGames($apiUrl, $apiToken);

        if ($remote === null) {
            return self::FAILURE;
        }

        $this->info(count($remote).' translated game(s) found on production.');

        $pushed = $this->pushToProduction($apiUrl, $apiToken, $local, $remote, $dryRun);
        $pulled = $this->pullFromProduction($remote, $dryRun);

        $verb = $dryRun ? 'would be filled' : 'filled';
        $this->info("Done - {$pushed} gap(s) on production {$verb}, {$pulled} gap(s) locally {$verb}.");

        return self::SUCCESS;
    }

    /** @return array<int, array{bgg_id: int, description_es: string}> */
    private function translatedGames(): array
    {
        return Game::translated()
            ->toBase()
            ->get(['bgg_id', 'description_es'])
            ->map(fn (object $row) => ['bgg_id' => $row->bgg_id, 'description_es' => $row->description_es])
            ->all();
    }

    /** @return array<int, array{bgg_id: int, description_es: string}>|null */
    private function fetchRemoteTranslatedGames(string $apiUrl, string $apiToken): ?array
    {
        $response = Http::withToken($apiToken)->get("{$apiUrl}/games/translations");

        if ($response->failed()) {
            $hint = match ($response->status()) {
                403 => ' - the PROD_API_TOKEN account must be the one in OWNER_EMAIL',
                404 => ' - production may not have the translations endpoint deployed yet',
                429 => ' - rate limited, wait a minute and retry',
                default => '',
            };
            $this->error("Could not fetch production's translations (HTTP {$response->status()}){$hint}.");

            return null;
        }

        // A 200 that is not our JSON (a proxy or cold-start page) must not read as "production has
        // no translations" and trigger a push of the whole local catalog.
        $data = $response->json('data');

        if (! is_array($data)) {
            $this->error('Production answered without a "data" list - is PROD_API_URL the API root?');

            return null;
        }

        return collect($data)
            ->filter(fn ($game) => is_array($game) && isset($game['bgg_id'], $game['description_es']))
            ->map(fn (array $game) => ['bgg_id' => $game['bgg_id'], 'description_es' => $game['description_es']])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array{bgg_id: int, description_es: string}>  $local
     * @param  array<int, array{bgg_id: int, description_es: string}>  $remote
     */
    private function pushToProduction(string $apiUrl, string $apiToken, array $local, array $remote, bool $dryRun): int
    {
        $remoteBggIds = collect($remote)->pluck('bgg_id')->all();
        $missingOnProd = collect($local)->reject(fn (array $game) => in_array($game['bgg_id'], $remoteBggIds, true))->values();

        if ($missingOnProd->isEmpty()) {
            return 0;
        }

        if ($dryRun) {
            return $missingOnProd->count();
        }

        // Same endpoint the manual process already used - it only ever
        // fills a null description_es, so this can't clobber a translation
        // production already has (e.g. one made there since the last sync).
        $updated = 0;

        foreach ($missingOnProd->chunk(GameTranslationBackfillController::MAX_PER_REQUEST) as $chunk) {
            $response = Http::withToken($apiToken)
                ->post("{$apiUrl}/games/backfill-translations", ['games' => $chunk->values()->all()]);

            if ($response->failed()) {
                $this->error("Pushing to production failed (HTTP {$response->status()}).");

                return $updated;
            }

            $updated += (int) $response->json('updated');
        }

        return $updated;
    }

    /** @param  array<int, array{bgg_id: int, description_es: string}>  $remote */
    private function pullFromProduction(array $remote, bool $dryRun): int
    {
        $updated = 0;

        // Only the local games still without a description matter: one query for them instead
        // of one UPDATE per production translation (almost all of which match nothing).
        $gaps = Game::query()->whereNotNull('bgg_id')->whereNull('description_es')->pluck('bgg_id')->flip();

        foreach ($remote as $game) {
            if (! $gaps->has($game['bgg_id'])) {
                continue;
            }

            if ($dryRun) {
                $updated += Game::query()
                    ->where('bgg_id', $game['bgg_id'])
                    ->whereNull('description_es')
                    ->count();

                continue;
            }

            $updated += Game::query()
                ->where('bgg_id', $game['bgg_id'])
                ->whereNull('description_es')
                ->update(['description_es' => $game['description_es']]);
        }

        return $updated;
    }
}
