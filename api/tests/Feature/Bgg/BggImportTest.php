<?php

use App\Models\BggImport;
use App\Models\Category;
use App\Models\Game;
use App\Models\Mechanic;
use App\Models\User;
use App\Models\UserGame;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

function collectionXml(string $subtype, ?array $item): string
{
    if ($item === null) {
        return '<?xml version="1.0" encoding="utf-8"?><items totalitems="0"></items>';
    }

    return <<<XML
    <?xml version="1.0" encoding="utf-8"?>
    <items totalitems="1">
        <item objecttype="thing" objectid="{$item['id']}" subtype="{$subtype}" collid="1">
            <name sortindex="1">{$item['name']}</name>
            <thumbnail>https://example.com/{$item['id']}_t.jpg</thumbnail>
            <image>{$item['image']}</image>
            <status own="{$item['own']}" wishlist="{$item['wishlist']}" prevowned="0" fortrade="0" want="0" wanttoplay="0" wanttobuy="0" wishlistpriority="0" preordered="0" lastmodified="2020-01-01 00:00:00"/>
            <numplays>0</numplays>
            <stats minplayers="3" maxplayers="4" minplaytime="60" maxplaytime="120" playingtime="120" numowned="1"/>
        </item>
    </items>
    XML;
}

function thingXml(): string
{
    return <<<'XML'
    <?xml version="1.0" encoding="utf-8"?>
    <items>
        <item type="boardgame" id="13">
            <name type="primary" sortindex="1" value="Catan"/>
            <yearpublished value="1995"/>
            <minage value="10"/>
            <link type="boardgamemechanic" id="2027" value="Trading"/>
            <link type="boardgamemechanic" id="2072" value="Dice Rolling"/>
            <link type="boardgamecategory" id="1078" value="Negotiation"/>
            <statistics page="1">
                <ratings>
                    <average value="7.13"/>
                    <ranks>
                        <rank type="subtype" id="1" name="boardgame" friendlyname="Board Game Rank" value="343"/>
                    </ranks>
                    <averageweight value="2.32"/>
                </ratings>
            </statistics>
        </item>
        <item type="boardgameexpansion" id="9209">
            <name type="primary" sortindex="1" value="Catan: Seafarers"/>
            <link type="boardgameexpansion" id="13" value="Catan" inbound="true"/>
            <link type="boardgamemechanic" id="2027" value="Trading"/>
            <statistics page="1">
                <ratings>
                    <averageweight value="2.7"/>
                </ratings>
            </statistics>
        </item>
    </items>
    XML;
}

function fakeSuccessfulBggImport(): void
{
    Http::fake(function (ClientRequest $request) {
        $url = $request->url();

        if (str_contains($url, '/collection') && str_contains($url, 'subtype=boardgame&')) {
            return Http::response(collectionXml('boardgame', [
                'id' => 13, 'name' => 'Catan', 'image' => 'https://example.com/catan.jpg',
                'own' => 1, 'wishlist' => 0,
            ]));
        }

        if (str_contains($url, '/collection') && str_contains($url, 'subtype=boardgameexpansion')) {
            return Http::response(collectionXml('boardgameexpansion', [
                'id' => 9209, 'name' => 'Catan: Seafarers', 'image' => 'https://example.com/seafarers.jpg',
                'own' => 1, 'wishlist' => 0,
            ]));
        }

        if (str_contains($url, '/thing')) {
            return Http::response(thingXml());
        }

        return Http::response('', 404);
    });
}

it('fails immediately when no BGG application token is configured', function () {
    actingAsUser();
    config(['bgg.application_token' => null]);

    Http::fake(fn () => Http::response('should not be called', 500));

    $response = $this->postJson('/api/bgg-imports', ['bgg_username' => 'someuser']);

    $response->assertCreated()->assertJsonPath('data.status', 'failed');
    Http::assertNothingSent();
});

it('starts an import and leaves it pending while BGG queues the export', function () {
    actingAsUser();

    Http::fake(fn () => Http::response('', 202));

    $response = $this->postJson('/api/bgg-imports', ['bgg_username' => 'someuser']);

    $response->assertCreated()->assertJsonPath('data.status', 'pending');
});

it('reuses a still-pending import for the same username instead of starting a duplicate', function () {
    $user = actingAsUser();

    Http::fake(fn () => Http::response('', 202));

    $first = $this->postJson('/api/bgg-imports', ['bgg_username' => 'someuser'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending');

    // Simulates a client retrying the start request because it never saw
    // the first response (e.g. a dropped connection) - it must not know
    // whether the first one actually landed. 200 rather than 201, since
    // nothing new was actually created the second time around (Laravel's
    // own JsonResource -> 201-on-POST inference is tied to the model's
    // wasRecentlyCreated flag).
    $second = $this->postJson('/api/bgg-imports', ['bgg_username' => 'someuser'])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');

    expect($second->json('data.id'))->toBe($first->json('data.id'));
    expect($user->bggImports()->count())->toBe(1);
});

it('starts a new import instead of reusing a pending one for a different username', function () {
    $user = actingAsUser();

    Http::fake(fn () => Http::response('', 202));

    $first = $this->postJson('/api/bgg-imports', ['bgg_username' => 'someuser'])->assertCreated();
    $second = $this->postJson('/api/bgg-imports', ['bgg_username' => 'someoneelse'])->assertCreated();

    expect($second->json('data.id'))->not->toBe($first->json('data.id'));
    expect($user->bggImports()->count())->toBe(2);
});

it('does not reuse an already-completed import, even for the same username', function () {
    $user = actingAsUser();
    $completed = BggImport::factory()->for($user)->create([
        'bgg_username' => 'someuser',
        'status' => 'completed',
        'imported_count' => 5,
    ]);

    Http::fake(fn () => Http::response('', 202));

    $response = $this->postJson('/api/bgg-imports', ['bgg_username' => 'someuser'])->assertCreated();

    expect($response->json('data.id'))->not->toBe($completed->id);
    expect($response->json('data.status'))->toBe('pending');
});

it('fails the import when the BGG username does not exist', function () {
    actingAsUser();

    Http::fake(fn () => Http::response(
        '<?xml version="1.0"?><errors><error><message>Invalid username specified</message></error></errors>'
    ));

    $response = $this->postJson('/api/bgg-imports', ['bgg_username' => 'nobody']);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_message', 'Invalid username specified');
});

it('imports owned games and expansions, linking the expansion to its base game', function () {
    $user = actingAsUser();
    fakeSuccessfulBggImport();

    $response = $this->postJson('/api/bgg-imports', ['bgg_username' => 'odei']);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.imported_count', 2);

    $catan = Game::where('bgg_id', 13)->first();
    $seafarers = Game::where('bgg_id', 9209)->first();

    expect($catan)->not->toBeNull();
    expect($seafarers)->not->toBeNull();
    expect($seafarers->base_game_id)->toBe($catan->id);
    expect($catan->mechanics->pluck('name')->all())->toEqual(['Trading', 'Dice Rolling']);
    expect($catan->categories->pluck('name')->all())->toEqual(['Negotiation']);
    expect($user->games()->count())->toBe(2);

    // The same /thing call already fetched for mechanics/categories/weight
    // also carries year, rank and rating - no extra request needed to
    // populate these.
    expect($catan->year_published)->toBe(1995)
        ->and($catan->min_age)->toBe('10+')
        ->and($catan->bgg_rank)->toBe(343)
        ->and($catan->rating)->toBe(7.13);

    // Seafarers' fixture has no yearpublished/minage/ranks/average at all -
    // confirms those stay null instead of crashing when a game genuinely
    // has none of this data.
    expect($seafarers->year_published)->toBeNull()
        ->and($seafarers->min_age)->toBeNull()
        ->and($seafarers->bgg_rank)->toBeNull()
        ->and($seafarers->rating)->toBeNull();
});

it('links an expansion to whichever of its several base games is actually owned', function () {
    // Reproduces a real case: "Agricola: Corbarius Deck" lists BGG inbound
    // boardgameexpansion links to both "Agricola (Revised Edition)" (owned
    // here) and "Agricola 15" (a bundled reimplementation, not owned) - it
    // must link to the one actually in the collection, not whichever link
    // happens to come first/last in BGG's own response.
    $user = actingAsUser();

    Http::fake(function (ClientRequest $request) {
        $url = $request->url();

        if (str_contains($url, '/collection') && str_contains($url, 'subtype=boardgame&')) {
            return Http::response(collectionXml('boardgame', [
                'id' => 200680, 'name' => 'Agricola (Revised Edition)', 'image' => 'https://example.com/agricola.jpg',
                'own' => 1, 'wishlist' => 0,
            ]));
        }

        if (str_contains($url, '/collection') && str_contains($url, 'subtype=boardgameexpansion')) {
            return Http::response(collectionXml('boardgameexpansion', [
                'id' => 271144, 'name' => 'Agricola: Corbarius Deck', 'image' => 'https://example.com/corbarius.jpg',
                'own' => 1, 'wishlist' => 0,
            ]));
        }

        return Http::response(<<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <items>
            <item type="boardgame" id="200680">
                <name type="primary" sortindex="1" value="Agricola (Revised Edition)"/>
            </item>
            <item type="boardgameexpansion" id="271144">
                <name type="primary" sortindex="1" value="Agricola: Corbarius Deck"/>
                <link type="boardgameexpansion" id="200680" value="Agricola (Revised Edition)" inbound="true"/>
                <link type="boardgameexpansion" id="359999" value="Agricola 15" inbound="true"/>
            </item>
        </items>
        XML);
    });

    $this->postJson('/api/bgg-imports', ['bgg_username' => 'odei'])->assertCreated();

    $agricola = Game::where('bgg_id', 200680)->first();
    $corbarius = Game::where('bgg_id', 271144)->first();

    expect($corbarius->base_game_id)->toBe($agricola->id);
});

it('prefers the better-ranked base game when several candidates are all owned', function () {
    // Reproduces a real case: a scenario pack for "Arkham Horror: The Card
    // Game" lists BGG inbound boardgameexpansion links to both the well-
    // established revised edition (rank 106) and a freshly-listed future
    // edition (rank 1961, barely any ratings yet) - both owned here. BGG's
    // own response happens to list the freshly-listed one first, which the
    // old first-match logic would've picked; the actual content ships for
    // the established edition, so that's the one that should win.
    $user = actingAsUser();

    Http::fake(function (ClientRequest $request) {
        $url = $request->url();

        if (str_contains($url, '/collection') && str_contains($url, 'subtype=boardgame&')) {
            return Http::response(<<<'XML'
            <?xml version="1.0" encoding="utf-8"?>
            <items totalitems="2">
                <item objecttype="thing" objectid="463126" subtype="boardgame" collid="1">
                    <name sortindex="1">Arkham Horror: The Card Game</name>
                    <status own="1" wishlist="0" prevowned="0" fortrade="0" want="0" wanttoplay="0" wanttobuy="0" wishlistpriority="0" preordered="0" lastmodified="2020-01-01 00:00:00"/>
                    <numplays>0</numplays>
                </item>
                <item objecttype="thing" objectid="359609" subtype="boardgame" collid="2">
                    <name sortindex="1">Arkham Horror: The Card Game (Revised Edition)</name>
                    <status own="1" wishlist="0" prevowned="0" fortrade="0" want="0" wanttoplay="0" wanttobuy="0" wishlistpriority="0" preordered="0" lastmodified="2020-01-01 00:00:00"/>
                    <numplays>0</numplays>
                </item>
            </items>
            XML);
        }

        if (str_contains($url, '/collection') && str_contains($url, 'subtype=boardgameexpansion')) {
            return Http::response(collectionXml('boardgameexpansion', [
                'id' => 284354, 'name' => 'Arkham Horror: The Card Game – Murder at the Excelsior Hotel', 'image' => 'https://example.com/excelsior.jpg',
                'own' => 1, 'wishlist' => 0,
            ]));
        }

        return Http::response(<<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <items>
            <item type="boardgame" id="463126">
                <name type="primary" sortindex="1" value="Arkham Horror: The Card Game"/>
                <statistics page="1">
                    <ratings>
                        <ranks>
                            <rank type="subtype" id="1" name="boardgame" friendlyname="Board Game Rank" value="1961"/>
                        </ranks>
                    </ratings>
                </statistics>
            </item>
            <item type="boardgame" id="359609">
                <name type="primary" sortindex="1" value="Arkham Horror: The Card Game (Revised Edition)"/>
                <statistics page="1">
                    <ratings>
                        <ranks>
                            <rank type="subtype" id="1" name="boardgame" friendlyname="Board Game Rank" value="106"/>
                        </ranks>
                    </ratings>
                </statistics>
            </item>
            <item type="boardgameexpansion" id="284354">
                <name type="primary" sortindex="1" value="Arkham Horror: The Card Game – Murder at the Excelsior Hotel"/>
                <link type="boardgameexpansion" id="463126" value="Arkham Horror: The Card Game" inbound="true"/>
                <link type="boardgameexpansion" id="359609" value="Arkham Horror: The Card Game (Revised Edition)" inbound="true"/>
            </item>
        </items>
        XML);
    });

    $this->postJson('/api/bgg-imports', ['bgg_username' => 'odei'])->assertCreated();

    $revised = Game::where('bgg_id', 359609)->first();
    $future = Game::where('bgg_id', 463126)->first();
    $excelsior = Game::where('bgg_id', 284354)->first();

    expect($revised->bgg_rank)->toBe(106)
        ->and($future->bgg_rank)->toBe(1961)
        ->and($excelsior->base_game_id)->toBe($revised->id);
});

it('does not re-link an expansion that already has a base game on a later import', function () {
    // BGG sometimes lists more than one plausible base game for the same
    // expansion (see the test above) - the pick made isn't always the one
    // the user actually wants, and they can correct it by hand via the
    // edit form. A later import re-running the same collection must not
    // silently undo that correction.
    actingAsUser();
    fakeSuccessfulBggImport();

    $this->postJson('/api/bgg-imports', ['bgg_username' => 'odei'])->assertCreated();

    $seafarers = Game::where('bgg_id', 9209)->first();
    $manualBase = Game::factory()->create(['name' => 'Some other base game']);
    $seafarers->update(['base_game_id' => $manualBase->id]);

    $this->postJson('/api/bgg-imports', ['bgg_username' => 'odei'])->assertCreated();

    expect($seafarers->fresh()->base_game_id)->toBe($manualBase->id);
});

it('collapses a duplicate bgg_id in the same collection instead of erroring', function () {
    // Reproduces a real production failure: a live ~500-game collection
    // listed the same objectid twice (once owned, once wishlisted) - the
    // batched upsert() this now goes through can't affect the same
    // conflict-target row twice in one command (Postgres: "ON CONFLICT DO
    // UPDATE command cannot affect row a second time"), so duplicates must
    // be collapsed before the write phase, not just left for the DB to
    // reject.
    $user = actingAsUser();

    Http::fake(function (ClientRequest $request) {
        $url = $request->url();

        if (str_contains($url, '/collection') && str_contains($url, 'subtype=boardgame&')) {
            return Http::response(<<<'XML'
            <?xml version="1.0" encoding="utf-8"?>
            <items totalitems="2">
                <item objecttype="thing" objectid="13" subtype="boardgame" collid="1">
                    <name sortindex="1">Catan</name>
                    <image>https://example.com/catan.jpg</image>
                    <status own="0" wishlist="1" prevowned="0" fortrade="0" want="0" wanttoplay="0" wanttobuy="0" wishlistpriority="0" preordered="0" lastmodified="2020-01-01 00:00:00"/>
                    <numplays>0</numplays>
                    <stats minplayers="3" maxplayers="4" minplaytime="60" maxplaytime="120" playingtime="120" numowned="1"/>
                </item>
                <item objecttype="thing" objectid="13" subtype="boardgame" collid="2">
                    <name sortindex="1">Catan</name>
                    <image>https://example.com/catan.jpg</image>
                    <status own="1" wishlist="0" prevowned="0" fortrade="0" want="0" wanttoplay="0" wanttobuy="0" wishlistpriority="0" preordered="0" lastmodified="2020-01-01 00:00:00"/>
                    <numplays>0</numplays>
                    <stats minplayers="3" maxplayers="4" minplaytime="60" maxplaytime="120" playingtime="120" numowned="1"/>
                </item>
            </items>
            XML);
        }

        if (str_contains($url, '/collection') && str_contains($url, 'subtype=boardgameexpansion')) {
            return Http::response(collectionXml('boardgameexpansion', null));
        }

        return Http::response(thingXml());
    });

    $response = $this->postJson('/api/bgg-imports', ['bgg_username' => 'odei']);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.imported_count', 1);

    expect(Game::where('bgg_id', 13)->count())->toBe(1);
    expect($user->games()->count())->toBe(1);
    // Owned wins over wishlist when the two duplicate rows disagree.
    expect($user->games()->first()->status)->toBe('owned');
});

it('keeps a manually-added mechanic/category after re-importing from BGG, instead of wiping it', function () {
    $user = actingAsUser();
    $catan = Game::factory()->create(['bgg_id' => 13, 'name' => 'Catan']);
    $catan->mechanics()->attach(Mechanic::factory()->create(['name' => 'Homebrew Mechanic']));
    $catan->categories()->attach(Category::factory()->create(['name' => 'Homebrew Category']));

    fakeSuccessfulBggImport();

    $this->postJson('/api/bgg-imports', ['bgg_username' => 'odei'])->assertCreated();

    $mechanicNames = $catan->refresh()->mechanics->pluck('name')->sort()->values()->all();
    $categoryNames = $catan->categories->pluck('name')->sort()->values()->all();

    // BGG's own mechanics/categories for Catan (see thingXml()) are added
    // alongside the homebrew ones, not instead of them.
    expect($mechanicNames)->toBe(['Dice Rolling', 'Homebrew Mechanic', 'Trading'])
        ->and($categoryNames)->toBe(['Homebrew Category', 'Negotiation']);
});

it('marks the collection status (owned vs wishlist) correctly', function () {
    $user = actingAsUser();

    Http::fake(function (ClientRequest $request) {
        $url = $request->url();

        if (str_contains($url, '/collection') && str_contains($url, 'subtype=boardgame&')) {
            return Http::response(collectionXml('boardgame', [
                'id' => 13, 'name' => 'Catan', 'image' => 'https://example.com/catan.jpg',
                'own' => 0, 'wishlist' => 1,
            ]));
        }

        if (str_contains($url, '/collection')) {
            return Http::response(collectionXml('boardgameexpansion', null));
        }

        return Http::response(thingXml());
    });

    $this->postJson('/api/bgg-imports', ['bgg_username' => 'odei'])->assertCreated();

    expect($user->games()->first()->status)->toBe('wishlist');
});

it('treats cooperative and competitive as independent, not opposite, flags', function () {
    $user = actingAsUser();

    Http::fake(function (ClientRequest $request) {
        $url = $request->url();

        if (str_contains($url, '/collection') && str_contains($url, 'subtype=boardgame&')) {
            return Http::response(collectionXml('boardgame', [
                'id' => 30549, 'name' => 'Pandemic', 'image' => 'https://example.com/pandemic.jpg',
                'own' => 1, 'wishlist' => 0,
            ]));
        }

        if (str_contains($url, '/collection')) {
            return Http::response(collectionXml('boardgameexpansion', null));
        }

        return Http::response(<<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <items>
            <item type="boardgame" id="30549">
                <name type="primary" sortindex="1" value="Pandemic"/>
                <link type="boardgamemechanic" id="2015" value="Cooperative Game"/>
            </item>
        </items>
        XML);
    });

    $this->postJson('/api/bgg-imports', ['bgg_username' => 'odei'])->assertCreated();

    $pandemic = Game::where('bgg_id', 30549)->first();

    // Team-based cooperative games are still competitive against the game
    // itself/other teams - is_competitive must not be forced to the
    // opposite of is_cooperative (see BggImportService::upsertGames).
    expect($pandemic->is_cooperative)->toBeTrue();
    expect($pandemic->is_competitive)->toBeTrue();
});

it('does not reprocess an import that already finished', function () {
    $user = actingAsUser();
    $import = BggImport::factory()->for($user)->create(['status' => 'completed', 'imported_count' => 2]);

    Http::fake(fn () => Http::response('should not be called', 500));

    $this->getJson("/api/bgg-imports/{$import->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');

    Http::assertNothingSent();
});

it('forbids polling another user\'s import', function () {
    actingAsUser();
    $otherUser = User::factory()->create();
    $import = BggImport::factory()->for($otherUser)->create();

    $this->getJson("/api/bgg-imports/{$import->id}")->assertForbidden();
});

it('stays pending and counts a transient BGG failure instead of failing immediately', function () {
    $user = actingAsUser();
    $import = BggImport::factory()->for($user)->create(['bgg_username' => 'odei']);

    Http::fake(fn () => Http::response('', 500));

    $this->getJson("/api/bgg-imports/{$import->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'pending');

    expect($import->refresh()->failed_attempts)->toBe(1);
});

it('only gives up after several consecutive transient BGG failures', function () {
    $user = actingAsUser();
    $import = BggImport::factory()->for($user)->create(['bgg_username' => 'odei']);

    Http::fake(fn () => Http::response('', 500));

    // Diez sondeos seguidos con error (unos 30 s con el sondeo de 3 s de la web).
    for ($i = 0; $i < 9; $i++) {
        $this->getJson("/api/bgg-imports/{$import->id}")->assertJsonPath('data.status', 'pending');
    }
    $response = $this->getJson("/api/bgg-imports/{$import->id}");

    $response->assertJsonPath('data.status', 'failed')
        ->assertJsonPath('data.error_message', "Couldn't reach BoardGameGeek.");
});

it('resets the transient failure count once BGG answers successfully again', function () {
    $user = actingAsUser();
    $import = BggImport::factory()->for($user)->create([
        'bgg_username' => 'odei',
        'failed_attempts' => 2,
    ]);

    fakeSuccessfulBggImport();

    $this->getJson("/api/bgg-imports/{$import->id}")->assertJsonPath('data.status', 'completed');

    expect($import->refresh()->failed_attempts)->toBe(0);
});

it('removes the games no longer on BGG only when asked to, and never hand-typed ones', function () {
    $user = actingAsUser();
    $vendido = Game::factory()->create(['bgg_id' => 822, 'name' => 'Carcassonne']);
    $aMano = Game::factory()->create(['bgg_id' => null, 'name' => 'Prototipo']);
    UserGame::factory()->for($user)->for($vendido)->create();
    UserGame::factory()->for($user)->for($aMano)->create();
    $deOtro = UserGame::factory()->for($vendido)->create();

    fakeSuccessfulBggImport();

    $this->postJson('/api/bgg-imports', ['bgg_username' => 'someuser'])
        ->assertCreated()
        ->assertJsonPath('data.removed_count', null);
    expect($user->games()->count())->toBe(4);

    $this->postJson('/api/bgg-imports', ['bgg_username' => 'someuser', 'remove_missing' => true])
        ->assertCreated()
        ->assertJsonPath('data.removed_count', 1);

    expect($user->games()->with('game')->get()->pluck('game.name')->sort()->values()->all())
        ->toBe(['Catan', 'Catan: Seafarers', 'Prototipo'])
        ->and($deOtro->fresh())->not->toBeNull()
        ->and($vendido->fresh())->not->toBeNull();
});

it('removes nothing when BGG answers with an empty collection', function () {
    $user = actingAsUser();
    UserGame::factory()->for($user)->for(Game::factory()->create(['bgg_id' => 822]))->create();
    Http::fake(fn () => Http::response('<?xml version="1.0"?><items totalitems="0"></items>'));

    $this->postJson('/api/bgg-imports', ['bgg_username' => 'someuser', 'remove_missing' => true])
        ->assertCreated()
        ->assertJsonPath('data.removed_count', 0);

    expect($user->games()->count())->toBe(1);
});

it('imports the collection even when a game has numbers that do not fit in the database', function () {
    $user = actingAsUser();
    Http::fake(function (ClientRequest $request) {
        $xml = str_contains($request->url(), 'subtype=boardgame&')
            ? str_replace('maxplaytime="120"', 'maxplaytime="60000"', collectionXml('boardgame', [
                'id' => 4815, 'name' => 'The Campaign for North Africa', 'image' => 'https://example.com/cna.jpg',
                'own' => 1, 'wishlist' => 0,
            ]))
            : collectionXml('boardgameexpansion', null);

        return Http::response(str_contains($request->url(), '/thing') ? '<?xml version="1.0"?><items></items>' : $xml);
    });

    $this->postJson('/api/bgg-imports', ['bgg_username' => 'someuser'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'completed');

    expect($user->games()->first()->game)
        ->min_playtime_minutes->toBe(60)
        ->max_playtime_minutes->toBeNull();
});
