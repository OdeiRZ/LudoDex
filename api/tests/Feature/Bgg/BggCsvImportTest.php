<?php

use App\Models\Category;
use App\Models\Game;
use App\Models\Mechanic;
use App\Models\User;
use App\Services\Bgg\BggCsvImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

const CSV_HEADER = 'objectname,objectid,itemtype,own,wishlist,privatecomment,avgweight,minplaytime,maxplaytime,yearpublished,rank,average,bggrecagerange,minplayers,maxplayers';

// Neutral values appended to every existing row below so they still match
// CSV_HEADER's column count - the dedicated tests further down exercise
// what each of these six fields actually parses into.
const CSV_EXTRA = ['30', '60', '2020', '100', '7.5', '10+'];

function csvUpload(string $header, array $rows): UploadedFile
{
    $lines = [$header, ...array_map(fn (array $row) => implode(',', $row), $rows)];

    return UploadedFile::fake()->createWithContent('collection.csv', implode("\n", $lines)."\n");
}

/**
 * The test client's plain post() looks like a browser form submission (no
 * Accept header), so Laravel's auth/validation error handling tries to
 * redirect (302, even to a "login" route this API-only app doesn't have)
 * instead of returning JSON - an explicit Accept header is what makes it
 * behave like the real SPA's axios requests do.
 */
function postCsv(?UploadedFile $file): TestResponse
{
    $data = $file === null ? [] : ['file' => $file];

    return test()->withHeader('Accept', 'application/json')->post('/api/bgg-imports/csv', $data);
}

it('rejects the request when no file is sent', function () {
    actingAsUser();

    postCsv(null)->assertUnprocessable();
});

it('rejects a file missing the columns a BGG export should have', function () {
    actingAsUser();

    $file = UploadedFile::fake()->createWithContent('collection.csv', "name,id\nCatan,13\n");

    test()->withHeader('Accept-Language', 'es')->withHeader('Accept', 'application/json')
        ->post('/api/bgg-imports/csv', ['file' => $file])
        ->assertUnprocessable()
        ->assertJsonPath('errors.file.0', 'Este archivo no parece ser una exportación de colección de BoardGameGeek (faltan columnas esperadas).');
});

it('imports an owned game, taking player counts from BGG\'s own columns and mode from the private comment', function () {
    $user = actingAsUser();

    $file = csvUpload(CSV_HEADER, [
        ["\"Aeon's End\"", '191189', 'standalone', '1', '0', '"Cooperativo - 1/4"', '2.7997', ...CSV_EXTRA, '1', '4'],
    ]);

    $response = postCsv($file)->assertOk();

    $response->assertJsonPath('data.imported_count', 1)
        ->assertJsonPath('data.skipped_expansions_count', 0)
        ->assertJsonPath('data.warnings', []);

    $game = Game::where('bgg_id', 191189)->first();
    expect($game)->not->toBeNull()
        ->and($game->name)->toBe("Aeon's End")
        ->and($game->is_cooperative)->toBeTrue()
        ->and($game->is_competitive)->toBeFalse()
        ->and($game->min_players)->toBe(1)
        ->and($game->max_players)->toBe(4)
        ->and($game->weight)->toBe(2.8);

    expect($user->games()->where('game_id', $game->id)->first()->status)->toBe('owned');
});

it('does not rewrite a catalog game that another user already has', function () {
    $other = User::factory()->create();
    $game = Game::factory()->create(['bgg_id' => 191189, 'name' => "Aeon's End", 'weight' => 2.8]);
    $other->games()->create(['game_id' => $game->id, 'status' => 'owned']);
    $user = actingAsUser();

    $file = csvUpload(CSV_HEADER, [
        ['"Nombre falso"', '191189', 'standalone', '1', '0', '""', '4.9', ...CSV_EXTRA, '9', '9'],
    ]);

    postCsv($file)->assertOk();

    $game->refresh();
    expect($game->name)->toBe("Aeon's End")->and($game->weight)->toBe(2.8);
    expect($user->games()->where('game_id', $game->id)->exists())->toBeTrue();
});

it('imports a wishlist game as wishlist, not owned', function () {
    $user = actingAsUser();

    $file = csvUpload(CSV_HEADER, [
        ['"Ark Nova"', '342942', 'standalone', '0', '1', '"Competitivo - 1/4"', '3.7', ...CSV_EXTRA, '1', '4'],
    ]);

    postCsv($file)->assertOk();

    $game = Game::where('bgg_id', 342942)->first();
    expect($user->games()->where('game_id', $game->id)->first()->status)->toBe('wishlist');
});

it('recognizes the cooperative/competitive combo and the solo-only case', function () {
    actingAsUser();

    $file = csvUpload(CSV_HEADER, [
        ['"Combo Game"', '1', 'standalone', '1', '0', '"Cooperativo/Competitivo - 1/4"', '0', ...CSV_EXTRA, '1', '4'],
        ['"Solo Game"', '2', 'standalone', '1', '0', '"Solitario"', '0', ...CSV_EXTRA, '1', '1'],
    ]);

    postCsv($file)->assertOk();

    $combo = Game::where('bgg_id', 1)->first();
    expect($combo->is_cooperative)->toBeTrue()->and($combo->is_competitive)->toBeTrue();

    $solo = Game::where('bgg_id', 2)->first();
    expect($solo->is_cooperative)->toBeFalse()
        ->and($solo->is_competitive)->toBeFalse()
        ->and($solo->min_players)->toBe(1)
        ->and($solo->max_players)->toBe(1);
});

it("takes min_players/max_players from BGG's own columns even when the private comment has no mode keyword", function () {
    actingAsUser();

    $file = csvUpload(CSV_HEADER, [
        ['"Mystery Game"', '4', 'standalone', '1', '0', '"no idea what this means"', '0', ...CSV_EXTRA, '2', '6'],
    ]);

    $response = postCsv($file)->assertOk();

    $response->assertJsonPath('data.imported_count', 1)
        ->assertJsonPath('data.warnings', []);

    $game = Game::where('bgg_id', 4)->first();
    expect($game)->not->toBeNull()
        ->and($game->min_players)->toBe(2)
        ->and($game->max_players)->toBe(6)
        ->and($game->is_cooperative)->toBeFalse()
        ->and($game->is_competitive)->toBeFalse();
});

it('leaves max_players unset when BGG reports 0 (no known maximum), instead of storing a literal 0', function () {
    actingAsUser();

    $file = csvUpload(CSV_HEADER, [
        ['"Open-Ended Game"', '9', 'standalone', '1', '0', '""', '0', ...CSV_EXTRA, '2', '0'],
    ]);

    postCsv($file)->assertOk();

    $game = Game::where('bgg_id', 9)->first();
    expect($game->min_players)->toBe(2)->and($game->max_players)->toBeNull();
});

it('skips expansions entirely when no BGG token is configured, since the CSV alone has no base game link', function () {
    $user = actingAsUser();
    config(['bgg.application_token' => null]);

    Http::fake(fn () => Http::response('should not be called', 500));

    $file = csvUpload(CSV_HEADER, [
        ['"Some Expansion"', '5', 'expansion', '1', '0', '"Competitivo - 2/4"', '0', ...CSV_EXTRA, '2', '4'],
    ]);

    $response = postCsv($file)->assertOk();

    $response->assertJsonPath('data.imported_count', 0)
        ->assertJsonPath('data.skipped_expansions_count', 1);

    expect(Game::where('bgg_id', 5)->exists())->toBeFalse();
    expect($user->games()->count())->toBe(0);
    Http::assertNothingSent();
});

it('imports and links an expansion to its base game when a BGG token is available', function () {
    $user = actingAsUser();

    Http::fake(fn () => Http::response(<<<'XML'
    <?xml version="1.0" encoding="utf-8"?>
    <items>
        <item type="boardgameexpansion" id="9209">
            <name type="primary" sortindex="1" value="Catan: Seafarers"/>
            <link type="boardgameexpansion" id="13" value="Catan" inbound="true"/>
        </item>
    </items>
    XML));

    $file = csvUpload(CSV_HEADER, [
        ['"Catan"', '13', 'standalone', '1', '0', '""', '0', ...CSV_EXTRA, '3', '4'],
        ['"Catan: Seafarers"', '9209', 'expansion', '1', '0', '""', '0', ...CSV_EXTRA, '3', '4'],
    ]);

    $response = postCsv($file)->assertOk();

    $response->assertJsonPath('data.imported_count', 2)
        ->assertJsonPath('data.skipped_expansions_count', 0)
        ->assertJsonPath('data.warnings', []);

    $catan = Game::where('bgg_id', 13)->first();
    $seafarers = Game::where('bgg_id', 9209)->first();

    expect($seafarers->base_game_id)->toBe($catan->id);
    expect($user->games()->count())->toBe(2);

    // fetchGameDetails() only needs the expansion's own id - the base
    // game's data all comes straight from its own CSV row, same as before.
    Http::assertSent(fn ($request) => str_contains($request->url(), 'id=9209') && ! str_contains($request->url(), '13'));
});

it('does not re-link an expansion that already has a base game on a later import', function () {
    // Same reasoning as the equivalent username-import test: a base game
    // link the user corrected by hand must survive a later re-import of
    // the same file, not get silently recalculated back.
    $user = actingAsUser();

    Http::fake(fn () => Http::response(<<<'XML'
    <?xml version="1.0" encoding="utf-8"?>
    <items>
        <item type="boardgameexpansion" id="9209">
            <name type="primary" sortindex="1" value="Catan: Seafarers"/>
            <link type="boardgameexpansion" id="13" value="Catan" inbound="true"/>
        </item>
    </items>
    XML));

    $file = csvUpload(CSV_HEADER, [
        ['"Catan"', '13', 'standalone', '1', '0', '""', '0', ...CSV_EXTRA, '3', '4'],
        ['"Catan: Seafarers"', '9209', 'expansion', '1', '0', '""', '0', ...CSV_EXTRA, '3', '4'],
    ]);

    postCsv($file)->assertOk();

    $seafarers = Game::where('bgg_id', 9209)->first();
    $manualBase = Game::factory()->create(['name' => 'Some other base game']);
    $seafarers->update(['base_game_id' => $manualBase->id]);

    postCsv($file)->assertOk();

    expect($seafarers->fresh()->base_game_id)->toBe($manualBase->id);
    expect($user->games()->count())->toBe(2);
});

it('links an expansion to whichever of its several base games is in the same file', function () {
    $user = actingAsUser();

    // Same real case as the username-import test: the expansion lists two
    // inbound links (a reimplementation not in this file, and the actual
    // base game that is) - it must link to the one it can, regardless of
    // which link BGG happens to report first.
    Http::fake(fn () => Http::response(<<<'XML'
    <?xml version="1.0" encoding="utf-8"?>
    <items>
        <item type="boardgameexpansion" id="271144">
            <name type="primary" sortindex="1" value="Agricola: Corbarius Deck"/>
            <link type="boardgameexpansion" id="359999" value="Agricola 15" inbound="true"/>
            <link type="boardgameexpansion" id="200680" value="Agricola (Revised Edition)" inbound="true"/>
        </item>
    </items>
    XML));

    $file = csvUpload(CSV_HEADER, [
        ['"Agricola (Revised Edition)"', '200680', 'standalone', '1', '0', '""', '0', ...CSV_EXTRA, '1', '5'],
        ['"Agricola: Corbarius Deck"', '271144', 'expansion', '1', '0', '""', '0', ...CSV_EXTRA, '1', '5'],
    ]);

    $response = postCsv($file)->assertOk();

    $response->assertJsonPath('data.warnings', []);

    $agricola = Game::where('bgg_id', 200680)->first();
    $corbarius = Game::where('bgg_id', 271144)->first();

    expect($corbarius->base_game_id)->toBe($agricola->id);
    expect($user->games()->count())->toBe(2);
});

it('prefers the better-ranked base game when several candidates are in the same file', function () {
    // Same real case as the username-import test: a scenario pack lists
    // inbound links to both a freshly-listed future edition (worse rank,
    // and listed first by BGG) and the well-established revised edition
    // (better rank) - both present in this file. The established edition
    // is where the content actually ships, so it should win regardless of
    // which link BGG happens to report first.
    $user = actingAsUser();

    Http::fake(fn () => Http::response(<<<'XML'
    <?xml version="1.0" encoding="utf-8"?>
    <items>
        <item type="boardgameexpansion" id="284354">
            <name type="primary" sortindex="1" value="Arkham Horror: The Card Game - Murder at the Excelsior Hotel"/>
            <link type="boardgameexpansion" id="463126" value="Arkham Horror: The Card Game" inbound="true"/>
            <link type="boardgameexpansion" id="359609" value="Arkham Horror: The Card Game (Revised Edition)" inbound="true"/>
        </item>
    </items>
    XML));

    $file = csvUpload(CSV_HEADER, [
        ['"Arkham Horror: The Card Game"', '463126', 'standalone', '1', '0', '""', '0', '30', '60', '2026', '1961', '7.5', '10+', '1', '4'],
        ['"Arkham Horror: The Card Game (Revised Edition)"', '359609', 'standalone', '1', '0', '""', '0', '30', '60', '2021', '106', '7.5', '10+', '1', '4'],
        ['"Arkham Horror: The Card Game - Murder at the Excelsior Hotel"', '284354', 'expansion', '1', '0', '""', '0', '30', '60', '2020', '0', '7.5', '10+', '1', '4'],
    ]);

    $response = postCsv($file)->assertOk();

    $response->assertJsonPath('data.warnings', []);

    $revised = Game::where('bgg_id', 359609)->first();
    $future = Game::where('bgg_id', 463126)->first();
    $excelsior = Game::where('bgg_id', 284354)->first();

    expect($revised->bgg_rank)->toBe(106)
        ->and($future->bgg_rank)->toBe(1961)
        ->and($excelsior->base_game_id)->toBe($revised->id);
    expect($user->games()->count())->toBe(3);
});

it('imports an expansion without linking it, and warns about it, when its base game is not in the same file', function () {
    actingAsUser();

    Http::fake(fn () => Http::response(<<<'XML'
    <?xml version="1.0" encoding="utf-8"?>
    <items>
        <item type="boardgameexpansion" id="9209">
            <name type="primary" sortindex="1" value="Catan: Seafarers"/>
            <link type="boardgameexpansion" id="13" value="Catan" inbound="true"/>
        </item>
    </items>
    XML));

    $file = csvUpload(CSV_HEADER, [
        ['"Catan: Seafarers"', '9209', 'expansion', '1', '0', '""', '0', ...CSV_EXTRA, '3', '4'],
    ]);

    $response = postCsv($file)->assertOk();

    $response->assertJsonPath('data.imported_count', 1)
        ->assertJsonPath('data.skipped_expansions_count', 0);

    $seafarers = Game::where('bgg_id', 9209)->first();
    expect($seafarers)->not->toBeNull()
        ->and($seafarers->base_game_id)->toBeNull();

    expect($response->json('data.warnings'))->toHaveCount(1)
        ->and($response->json('data.warnings.0'))->toContain('Catan: Seafarers');
});

it('names the base game in the warning when it is already cached from an earlier BGG call', function () {
    actingAsUser();
    Cache::put('bgg:thing:v2:13', ['name' => 'Catan'], now()->addDay());

    Http::fake(fn () => Http::response(<<<'XML'
    <?xml version="1.0" encoding="utf-8"?>
    <items>
        <item type="boardgameexpansion" id="9209">
            <name type="primary" sortindex="1" value="Catan: Seafarers"/>
            <link type="boardgameexpansion" id="13" value="Catan" inbound="true"/>
        </item>
    </items>
    XML));

    $file = csvUpload(CSV_HEADER, [
        ['"Catan: Seafarers"', '9209', 'expansion', '1', '0', '""', '0', ...CSV_EXTRA, '3', '4'],
    ]);

    $response = postCsv($file)->assertOk();

    expect($response->json('data.warnings'))->toHaveCount(1)
        ->and($response->json('data.warnings.0'))
        ->toContain('Catan: Seafarers')
        ->toContain('Catan"');
});

it('skips a row that is neither owned nor wishlisted', function () {
    actingAsUser();

    $file = csvUpload(CSV_HEADER, [
        ['"Traded Away"', '6', 'standalone', '0', '0', '"Competitivo - 2/4"', '0', ...CSV_EXTRA, '2', '4'],
    ]);

    $response = postCsv($file)->assertOk();

    $response->assertJsonPath('data.imported_count', 0)
        ->assertJsonPath('data.skipped_no_status_count', 1);
});

it('updates rather than duplicates when the same bgg id is imported twice', function () {
    $user = actingAsUser();

    $makeFile = fn () => csvUpload(CSV_HEADER, [
        ["\"Aeon's End\"", '191189', 'standalone', '1', '0', '"Cooperativo - 1/4"', '2.8', ...CSV_EXTRA, '1', '4'],
    ]);

    postCsv($makeFile())->assertOk();
    postCsv($makeFile())->assertOk();

    expect(Game::where('bgg_id', 191189)->count())->toBe(1);
    expect($user->games()->count())->toBe(1);
});

it('does not scale the number of DB queries with the number of rows imported', function () {
    $user = actingAsUser();

    // One already-existing game (exercises the update path) plus 30 brand
    // new ones (exercises the bulk-insert path) - large enough that the
    // old one-updateOrCreate()-per-row code would need ~120+ queries
    // (2 for Game + 2 for UserGame per row), while the batched version
    // stays flat regardless of row count.
    Game::factory()->create(['bgg_id' => 1, 'name' => 'Ya existe']);

    $rows = [["'Ya existe'", '1', 'standalone', '1', '0', '', '2.8', ...CSV_EXTRA, '1', '4']];
    for ($i = 2; $i <= 31; $i++) {
        $rows[] = ["'Juego {$i}'", (string) $i, 'standalone', '1', '0', '', '2.8', ...CSV_EXTRA, '1', '4'];
    }

    DB::enableQueryLog();
    postCsv(csvUpload(CSV_HEADER, $rows))->assertOk();
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queryCount)->toBeLessThan(20);
    expect(Game::count())->toBe(31);
    expect($user->games()->count())->toBe(31);
});

it('does not wipe mechanics/categories already set on a game from a real BGG import', function () {
    actingAsUser();
    $game = Game::factory()->create(['bgg_id' => 191189, 'name' => 'Aeon\'s End']);
    $game->mechanics()->attach(Mechanic::factory()->create(['name' => 'Hand Management']));
    $game->categories()->attach(Category::factory()->create(['name' => 'Fantasy']));

    $file = csvUpload(CSV_HEADER, [
        ["\"Aeon's End\"", '191189', 'standalone', '1', '0', '"Cooperativo - 1/4"', '2.8', ...CSV_EXTRA, '1', '4'],
    ]);

    postCsv($file)->assertOk();

    expect($game->refresh()->mechanics()->count())->toBe(1);
    expect($game->refresh()->categories()->count())->toBe(1);
});

it('rejects unauthenticated requests', function () {
    $file = csvUpload(CSV_HEADER, [
        ["\"Aeon's End\"", '191189', 'standalone', '1', '0', '"Cooperativo - 1/4"', '2.8', ...CSV_EXTRA, '1', '4'],
    ]);

    postCsv($file)->assertUnauthorized();
});

it('imports playtime, year, rank, rating and the literal age range from a row', function () {
    actingAsUser();

    $file = csvUpload(CSV_HEADER, [
        ['"New Fields Game"', '7', 'standalone', '1', '0', '"Competitivo - 2/4"', '3.5', '45', '90', '2019', '120', '8.2', '4-12', '2', '4'],
    ]);

    postCsv($file)->assertOk();

    $game = Game::where('bgg_id', 7)->first();
    expect($game->min_playtime_minutes)->toBe(45)
        ->and($game->max_playtime_minutes)->toBe(90)
        ->and($game->year_published)->toBe(2019)
        ->and($game->bgg_rank)->toBe(120)
        ->and($game->rating)->toBe(8.2)
        ->and($game->min_age)->toBe('4-12');
});

it('stores a null bgg_rank when the csv rank is 0, since that means unranked, not unknown', function () {
    actingAsUser();

    $file = csvUpload(CSV_HEADER, [
        ['"Unranked Game"', '8', 'standalone', '1', '0', '"Competitivo - 2/4"', '2.0', '30', '60', '2021', '0', '6.5', '8+', '2', '4'],
    ]);

    postCsv($file)->assertOk();

    $game = Game::where('bgg_id', 8)->first();
    expect($game->bgg_rank)->toBeNull();
});

it('ignores out-of-range values instead of aborting the import (PostgreSQL is strict about column ranges)', function () {
    actingAsUser();

    $longName = str_repeat('N', 300);
    $file = csvUpload(CSV_HEADER, [
        // weight 12 (> decimal(3,2)), year 99999 (> smallint), age text far over 20 chars.
        [$longName, '777', 'standalone', '1', '0', '""', '12', '30', '60', '99999', '100', '7.5', '"'.str_repeat('9', 40).'"', '1', '4'],
        // bgg_id beyond a 32-bit integer: the row is skipped, not a 500.
        ['"Id enorme"', '5000000000', 'standalone', '1', '0', '""', '2.5', ...CSV_EXTRA, '1', '4'],
    ]);

    postCsv($file)->assertOk()->assertJsonPath('data.imported_count', 1);

    $game = Game::where('bgg_id', 777)->first();
    expect($game)->not->toBeNull()
        ->and(mb_strlen($game->name))->toBe(255)
        ->and($game->weight)->toBeNull()
        ->and($game->year_published)->toBeNull()
        ->and(mb_strlen($game->min_age))->toBe(20);
});

it('rejects a file with more rows than any real collection, before touching BGG or the catalog', function () {
    actingAsUser();
    Http::fake();

    $rows = array_map(
        fn (int $i) => ["Juego {$i}", (string) $i, 'expansion', '1', '0', '', '2.5', '30', '60', ...CSV_EXTRA],
        range(1, BggCsvImportService::MAX_ROWS + 1),
    );

    postCsv(csvUpload(CSV_HEADER, $rows))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    Http::assertNothingSent();
    expect(Game::count())->toBe(0);
});

it('accepts a CSV saved by Excel, which starts with a UTF-8 BOM', function () {
    $user = actingAsUser();
    $csv = "\xEF\xBB\xBF\"objectname\"".substr(CSV_HEADER, strlen('objectname'))."\n"
        .implode(',', ['Catan', '13', 'standalone', '1', '0', '', '2.32', ...CSV_EXTRA, '3', '4'])."\n";

    postCsv(UploadedFile::fake()->createWithContent('collection.csv', $csv))
        ->assertOk()
        ->assertJsonPath('data.imported_count', 1);

    expect($user->games()->first()->game->name)->toBe('Catan');
});
