<?php

use App\Models\Game;
use App\Models\Play;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;

// BggClient::fetchPlays() paces itself between pages - fake it so the
// multi-page test below doesn't actually wait a real second.
beforeEach(function () {
    Sleep::fake();
});

function playXmlRow(int $id, int $bggId, string $name, string $date, ?string $quantity = null, ?string $length = null): string
{
    $quantityAttr = $quantity !== null ? " quantity=\"{$quantity}\"" : '';
    $lengthAttr = $length !== null ? " length=\"{$length}\"" : '';

    return <<<XML
    <play id="{$id}" date="{$date}"{$quantityAttr}{$lengthAttr}>
        <item name="{$name}" objectid="{$bggId}" objecttype="thing"/>
    </play>
    XML;
}

function fakePlaysOf(string $username, string $innerXml): void
{
    Http::fake(function (ClientRequest $request) use ($innerXml) {
        if (str_contains($request->url(), '/plays')) {
            return Http::response('<?xml version="1.0" encoding="utf-8"?><plays total="1" page="1">'.$innerXml.'</plays>');
        }

        return Http::response('should not be called', 500);
    });
}

function postPlaysImport(string $username, bool $full = false): TestResponse
{
    return test()->withHeader('Accept', 'application/json')
        ->post('/api/bgg-plays-imports', array_filter([
            'bgg_username' => $username,
            'full' => $full ?: null,
        ], fn ($value) => $value !== null));
}

it('rejects the request without a bgg_username', function () {
    actingAsUser();

    postPlaysImport('')->assertUnprocessable();
});

it('rejects unauthenticated requests', function () {
    postPlaysImport('odei')->assertUnauthorized();
});

it('imports plays for a game already in the local catalog', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['bgg_id' => 13, 'name' => 'Catan']);

    fakePlaysOf('odei', playXmlRow(1001, 13, 'Catan', '2026-01-01', quantity: '2', length: '60'));

    $response = postPlaysImport('odei')->assertOk();

    $response->assertJsonPath('data.imported_count', 1);

    $play = Play::where('bgg_play_id', 1001)->first();
    expect($play)->not->toBeNull()
        ->and($play->user_id)->toBe($user->id)
        ->and($play->game_id)->toBe($game->id)
        ->and($play->played_at->toDateString())->toBe('2026-01-01')
        ->and($play->quantity)->toBe(2)
        ->and($play->duration_minutes)->toBe(60);
});

it('requests every page until BGG returns fewer than 100 plays', function () {
    actingAsUser();
    Game::factory()->create(['bgg_id' => 13]);

    Http::fake(function (ClientRequest $request) {
        if (! str_contains($request->url(), '/plays')) {
            return Http::response('should not be called', 500);
        }

        $query = [];
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
        $page = (int) $query['page'];
        $count = $page === 1 ? 100 : 1;
        $plays = '';

        for ($i = 0; $i < $count; $i++) {
            $plays .= playXmlRow(($page * 1000) + $i, 13, 'Catan', '2026-01-01');
        }

        return Http::response('<?xml version="1.0" encoding="utf-8"?><plays total="101" page="'.$page.'">'.$plays.'</plays>');
    });

    $response = postPlaysImport('odei')->assertOk();

    $response->assertJsonPath('data.imported_count', 101);
    Http::assertSentCount(2);
    expect(Play::count())->toBe(101);
});

it('auto-creates a game that is not in the local catalog yet', function () {
    actingAsUser();

    Http::fake(function (ClientRequest $request) {
        if (str_contains($request->url(), '/plays')) {
            return Http::response(
                '<?xml version="1.0" encoding="utf-8"?><plays total="1" page="1">'
                .playXmlRow(1001, 999, 'Brand New Game', '2026-01-01')
                .'</plays>'
            );
        }

        if (str_contains($request->url(), '/thing')) {
            return Http::response(<<<'XML'
            <?xml version="1.0" encoding="utf-8"?>
            <items>
                <item type="boardgame" id="999">
                    <name type="primary" sortindex="1" value="Brand New Game"/>
                    <yearpublished value="2024"/>
                    <link type="boardgamemechanic" id="1" value="Cooperative Game"/>
                </item>
            </items>
            XML);
        }

        return Http::response('should not be called', 500);
    });

    $response = postPlaysImport('odei')->assertOk();
    $response->assertJsonPath('data.imported_count', 1);

    $game = Game::where('bgg_id', 999)->first();
    expect($game)->not->toBeNull()
        ->and($game->name)->toBe('Brand New Game')
        ->and($game->year_published)->toBe(2024)
        ->and($game->is_cooperative)->toBeTrue();

    expect(Play::where('game_id', $game->id)->exists())->toBeTrue();
});

it('still creates the game from the play item name when the /thing fetch for it fails', function () {
    actingAsUser();

    Http::fake(function (ClientRequest $request) {
        if (str_contains($request->url(), '/plays')) {
            return Http::response(
                '<?xml version="1.0" encoding="utf-8"?><plays total="1" page="1">'
                .playXmlRow(1001, 999, 'Unreachable Detail Game', '2026-01-01')
                .'</plays>'
            );
        }

        if (str_contains($request->url(), '/thing')) {
            return Http::response('', 500);
        }

        return Http::response('should not be called', 500);
    });

    postPlaysImport('odei')->assertOk();

    $game = Game::where('bgg_id', 999)->first();
    expect($game)->not->toBeNull()->and($game->name)->toBe('Unreachable Detail Game');
});

it('upserts rather than duplicates when the same plays are imported twice', function () {
    actingAsUser();
    Game::factory()->create(['bgg_id' => 13]);

    fakePlaysOf('odei', playXmlRow(1001, 13, 'Catan', '2026-01-01', quantity: '1', length: '30'));

    postPlaysImport('odei')->assertOk();
    postPlaysImport('odei')->assertOk();

    expect(Play::count())->toBe(1);
});

it('parses a batched multi-play entry via quantity, and a missing length as no duration', function () {
    actingAsUser();
    Game::factory()->create(['bgg_id' => 13]);

    fakePlaysOf('odei', playXmlRow(1001, 13, 'Catan', '2026-01-01', quantity: '3'));

    postPlaysImport('odei')->assertOk();

    $play = Play::where('bgg_play_id', 1001)->first();
    expect($play->quantity)->toBe(3)->and($play->duration_minutes)->toBeNull();
});

it('sends no mindate on a user\'s first-ever import (nothing stored yet to filter from)', function () {
    actingAsUser();
    Game::factory()->create(['bgg_id' => 13]);

    Http::fake(function (ClientRequest $request) {
        $query = [];
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
        expect($query)->not->toHaveKey('mindate');

        return Http::response(
            '<?xml version="1.0" encoding="utf-8"?><plays total="1" page="1">'
            .playXmlRow(1001, 13, 'Catan', '2026-01-01')
            .'</plays>'
        );
    });

    postPlaysImport('odei')->assertOk();
});

it('sends mindate as the latest stored play minus a week\'s overlap on a reimport', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['bgg_id' => 13]);
    Play::factory()->for($user)->for($game)->create(['played_at' => '2026-02-10']);

    Http::fake(function (ClientRequest $request) {
        $query = [];
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
        expect($query['mindate'] ?? null)->toBe('2026-02-03');

        return Http::response(
            '<?xml version="1.0" encoding="utf-8"?><plays total="1" page="1">'
            .playXmlRow(1002, 13, 'Catan', '2026-02-12')
            .'</plays>'
        );
    });

    postPlaysImport('odei')->assertOk();

    expect(Play::count())->toBe(2);
});

it('sends no mindate on a full reimport even with plays already stored', function () {
    // A play backfilled on BGG with an old date (a game logged long after
    // it was actually played) sits well outside the normal incremental
    // window above - full=true is the only way to ever reach it, no
    // matter how many times an ordinary reimport reruns.
    $user = actingAsUser();
    $game = Game::factory()->create(['bgg_id' => 13]);
    Play::factory()->for($user)->for($game)->create(['played_at' => '2026-02-10']);

    Http::fake(function (ClientRequest $request) {
        $query = [];
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
        expect($query)->not->toHaveKey('mindate');

        return Http::response(
            '<?xml version="1.0" encoding="utf-8"?><plays total="1" page="1">'
            .playXmlRow(999, 13, 'Catan', '2025-06-01')
            .'</plays>'
        );
    });

    postPlaysImport('odei', full: true)->assertOk();

    expect(Play::count())->toBe(2);
});

it('returns an error without importing anything when no BGG application token is configured', function () {
    actingAsUser();
    config(['bgg.application_token' => null]);

    Http::fake(fn () => Http::response('should not be called', 500));

    postPlaysImport('odei')->assertUnprocessable();

    Http::assertNothingSent();
    expect(Play::count())->toBe(0);
});

it('answers 429 while the same user already has a plays import running', function () {
    $user = actingAsUser();
    $lock = Cache::lock('bgg-plays-user-'.$user->id, 60);
    $lock->get();

    postPlaysImport('alguien')->assertStatus(429);

    $lock->release();
});

it('answers 503 when every import slot is taken, instead of occupying another server worker', function () {
    actingAsUser();
    $locks = collect([1, 2])->map(fn ($n) => Cache::lock("bgg-plays-slot-{$n}", 60));
    $locks->each->get();

    postPlaysImport('alguien')->assertStatus(503);

    $locks->each->release();
});

it('ignores a play dated in the future when working out where to resume', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['bgg_id' => 13]);
    Play::factory()->for($user)->for($game)->create(['played_at' => '2026-02-10']);
    Play::factory()->for($user)->for($game)->create(['played_at' => now()->addYears(3)->toDateString()]);

    $minDate = null;
    Http::fake(function (ClientRequest $request) use (&$minDate) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $minDate = $query['mindate'] ?? null;

        return Http::response('<?xml version="1.0" encoding="utf-8"?><plays total="0" page="1"></plays>');
    });

    postPlaysImport('odei')->assertOk();

    expect($minDate)->toBe('2026-02-03');
});

it('removes on a full reimport the plays that were deleted on BGG, and only those of that account', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['bgg_id' => 13]);
    Play::factory()->for($user)->for($game)->create(['bgg_play_id' => 1, 'bgg_username' => 'odei']);
    Play::factory()->for($user)->for($game)->create(['bgg_play_id' => 2, 'bgg_username' => 'odei']);
    Play::factory()->for($user)->for($game)->create(['bgg_play_id' => 3, 'bgg_username' => 'otra']);
    Play::factory()->for($user)->for($game)->create(['bgg_play_id' => 4, 'bgg_username' => null]);
    Play::factory()->for($game)->create(['bgg_play_id' => 2, 'bgg_username' => 'odei']);

    fakePlaysOf('Odei', playXmlRow(1, 13, 'Catan', '2026-02-12'));

    postPlaysImport('Odei', full: true)->assertOk()->assertJsonPath('data.removed_count', 1);

    expect($user->plays()->orderBy('bgg_play_id')->pluck('bgg_play_id')->all())->toBe([1, 3, 4])
        ->and(Play::count())->toBe(4);
});

it('treats plays without an account as belonging to the profile one when there is no other', function () {
    $user = actingAsUser();
    $user->update(['bgg_username' => 'Odei']);
    $game = Game::factory()->create(['bgg_id' => 13]);
    Play::factory()->for($user)->for($game)->create(['bgg_play_id' => 1, 'bgg_username' => null]);
    Play::factory()->for($user)->for($game)->create(['bgg_play_id' => 2, 'bgg_username' => null]);

    fakePlaysOf('odei', playXmlRow(1, 13, 'Catan', '2026-02-12'));

    postPlaysImport('odei', full: true)->assertOk()->assertJsonPath('data.removed_count', 1);

    expect($user->plays()->pluck('bgg_play_id')->all())->toBe([1]);
});

it('removes nothing on an ordinary reimport nor when BGG returns no plays at all', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['bgg_id' => 13]);
    Play::factory()->for($user)->for($game)->create(['bgg_play_id' => 1, 'bgg_username' => 'odei', 'played_at' => '2026-02-10']);

    fakePlaysOf('odei', '');

    postPlaysImport('odei')->assertOk()->assertJsonPath('data.removed_count', 0);
    postPlaysImport('odei', full: true)->assertOk()->assertJsonPath('data.removed_count', 0);

    expect($user->plays()->count())->toBe(1);
});

/**
 * Un historial de 250 partidas en tres páginas; las de $cortadas llegan vacías.
 *
 * @param  list<int>  $cortadas
 */
function fakeHistoryOf250(array $cortadas = []): void
{
    Http::fake(function (ClientRequest $request) use ($cortadas) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $page = (int) $query['page'];
        $ids = in_array($page, $cortadas, true) ? [] : array_slice(range(1, 250), ($page - 1) * 100, 100);
        $rows = implode('', array_map(fn (int $id) => playXmlRow($id, 13, 'Catan', '2026-01-01'), $ids));

        return Http::response('<?xml version="1.0" encoding="utf-8"?><plays total="250" page="'.$page.'">'.$rows.'</plays>');
    });
}

it('deletes nothing on a full reimport when BGG returns an empty page halfway through', function () {
    $user = actingAsUser();
    Game::factory()->create(['bgg_id' => 13]);

    fakeHistoryOf250();
    postPlaysImport('odei', full: true)->assertOk()
        ->assertJsonPath('data.imported_count', 250)
        ->assertJsonPath('data.complete', true);

    Http::swap(new HttpFactory);
    fakeHistoryOf250(cortadas: [2]);
    postPlaysImport('odei', full: true)->assertOk()
        // Sigue con la página 3 en vez de quedarse en la vacía.
        ->assertJsonPath('data.imported_count', 150)
        ->assertJsonPath('data.removed_count', 0)
        ->assertJsonPath('data.complete', false);

    expect($user->plays()->count())->toBe(250);
});

it('gives up after two empty pages in a row, without deleting anything', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['bgg_id' => 13]);
    Play::factory()->for($user)->for($game)->create(['bgg_play_id' => 999, 'bgg_username' => 'odei']);

    fakeHistoryOf250(cortadas: [1, 2, 3]);
    postPlaysImport('odei', full: true)->assertOk()->assertJsonPath('data.removed_count', 0);

    Http::assertSentCount(2);
    expect($user->plays()->count())->toBe(1);
});

it('fetches the whole history of a second BGG account, not just its last week', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['bgg_id' => 13]);
    Play::factory()->for($user)->for($game)->create(['bgg_play_id' => 1, 'bgg_username' => 'odei', 'played_at' => '2026-02-10']);

    fakePlaysOf('otra', playXmlRow(2, 13, 'Catan', '2020-05-01'));
    postPlaysImport('otra')->assertOk();
    Http::assertSent(fn (ClientRequest $request) => ! str_contains($request->url(), 'mindate'));

    postPlaysImport('odei')->assertOk();
    Http::assertSent(fn (ClientRequest $request) => str_contains($request->url(), 'mindate=2026-02-03'));
});

it('does not count as imported a play whose date is not a real one', function () {
    $user = actingAsUser();
    Game::factory()->create(['bgg_id' => 13]);

    fakePlaysOf('odei', playXmlRow(1, 13, 'Catan', '2026-02-12').playXmlRow(2, 13, 'Catan', '0000-00-00'));
    postPlaysImport('odei')->assertOk()->assertJsonPath('data.imported_count', 1);

    expect($user->plays()->count())->toBe(1);
});
