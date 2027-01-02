<?php

use Illuminate\Support\Facades\Http;

function thingXmlForLookup(): string
{
    return <<<'XML'
    <?xml version="1.0" encoding="utf-8"?>
    <items>
        <item type="boardgame" id="13">
            <thumbnail>https://example.com/catan_t.jpg</thumbnail>
            <image>https://example.com/catan.jpg</image>
            <name type="primary" sortindex="1" value="Catan"/>
            <name type="alternate" sortindex="1" value="Colonos de Catán"/>
            <yearpublished value="1995"/>
            <minage value="10"/>
            <minplayers value="3"/>
            <maxplayers value="4"/>
            <minplaytime value="60"/>
            <maxplaytime value="120"/>
            <link type="boardgamemechanic" id="2027" value="Trading"/>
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
    </items>
    XML;
}

it('fails immediately when no BGG application token is configured', function () {
    actingAsUser();
    config(['bgg.application_token' => null]);

    Http::fake(fn () => Http::response('should not be called', 500));

    $this->getJson('/api/bgg-lookup/games/13')->assertUnprocessable();
    Http::assertNothingSent();
});

it('returns the BGG service error messages in the requested language', function () {
    actingAsUser();
    config(['bgg.application_token' => null]);

    Http::fake(fn () => Http::response('should not be called', 500));

    $this->withHeader('Accept-Language', 'en')
        ->getJson('/api/bgg-lookup/games/13')
        ->assertUnprocessable()
        ->assertJsonPath('message', 'BGG_APPLICATION_TOKEN is not configured (BoardGameGeek requires a registered application token; see https://boardgamegeek.com/using_the_xml_api).');
});

it('looks up a game by its BGG id', function () {
    actingAsUser();
    Http::fake(fn () => Http::response(thingXmlForLookup()));

    $response = $this->getJson('/api/bgg-lookup/games/13');

    $response->assertOk()->assertJson(['data' => [
        'bgg_id' => 13,
        'name' => 'Catan',
        'image_url' => 'https://example.com/catan.jpg',
        'thumbnail_url' => 'https://example.com/catan_t.jpg',
        'year_published' => 1995,
        'min_age' => '10+',
        'bgg_rank' => 343,
        'rating' => 7.13,
        'min_players' => 3,
        'max_players' => 4,
        'min_playtime_minutes' => 60,
        'max_playtime_minutes' => 120,
        'weight' => 2.32,
        'mechanics' => ['Trading'],
        'categories' => ['Negotiation'],
    ]]);
});

it('fails when the BGG id does not exist', function () {
    actingAsUser();
    Http::fake(fn () => Http::response('<?xml version="1.0"?><items></items>'));

    $this->getJson('/api/bgg-lookup/games/999999999')->assertUnprocessable();
});

function searchXml(): string
{
    return <<<'XML'
    <?xml version="1.0" encoding="utf-8"?>
    <items total="6">
        <item type="boardgame" id="4324"><name type="alternate" value="Risk: El Señor de los Anillos"/><yearpublished value="2002"/></item>
        <item type="boardgame" id="8107"><name type="alternate" value="El Señor de los Anillos: Las Dos Torres"/><yearpublished value="2002"/></item>
        <item type="boardgame" id="500"><name type="alternate" value="El Señor de los Anillos: Expansión"/><yearpublished value="2003"/></item>
        <item type="boardgame" id="823"><name type="alternate" value="El Señor de los Anillos (2000)"/><yearpublished value="2000"/></item>
        <item type="boardgame" id="823"><name type="alternate" value="El Señor de los Anillos"/><yearpublished value="2000"/></item>
        <item type="boardgameexpansion" id="500"><name type="alternate" value="El Señor de los Anillos: Expansión"/><yearpublished value="2003"/></item>
    </items>
    XML;
}

it('searches BGG by name: the closest first, each game once and the expansions marked', function () {
    actingAsUser();
    Http::fake(fn () => Http::response(searchXml()));

    $this->getJson('/api/bgg-lookup/search?query='.urlencode('  el señor de los   anillos '))
        ->assertOk()
        ->assertExactJson(['data' => [
            ['bgg_id' => 823, 'name' => 'El Señor de los Anillos', 'year_published' => 2000, 'is_expansion' => false],
            ['bgg_id' => 8107, 'name' => 'El Señor de los Anillos: Las Dos Torres', 'year_published' => 2002, 'is_expansion' => false],
            ['bgg_id' => 500, 'name' => 'El Señor de los Anillos: Expansión', 'year_published' => 2003, 'is_expansion' => true],
            ['bgg_id' => 4324, 'name' => 'Risk: El Señor de los Anillos', 'year_published' => 2002, 'is_expansion' => false],
        ]]);
});

it('asks BGG once for the same search', function () {
    actingAsUser();
    Http::fake(fn () => Http::response('<?xml version="1.0"?><items total="0"></items>'));

    $this->getJson('/api/bgg-lookup/search?query=Catan')->assertOk()->assertExactJson(['data' => []]);
    $this->getJson('/api/bgg-lookup/search?query=catan%20')->assertOk();

    Http::assertSentCount(1);
});

it('returns at most 20 results', function () {
    actingAsUser();
    $items = collect(range(1, 50))->map(fn (int $id) => "<item type=\"boardgame\" id=\"{$id}\"><name type=\"primary\" value=\"Catan {$id}\"/></item>")->implode('');
    Http::fake(fn () => Http::response("<?xml version=\"1.0\"?><items total=\"50\">{$items}</items>"));

    $this->getJson('/api/bgg-lookup/search?query=catan')->assertJsonCount(20, 'data')->assertJsonPath('data.0.year_published', null);
});

it('explains a search that cannot be made', function () {
    $this->getJson('/api/bgg-lookup/search?query=catan')->assertUnauthorized();
    actingAsUser();
    Http::fake(fn () => Http::response('', 503));

    $this->getJson('/api/bgg-lookup/search?query=a')->assertUnprocessable()->assertJsonValidationErrors('query');
    $this->getJson('/api/bgg-lookup/search?query[]=catan')->assertUnprocessable();
    $this->getJson('/api/bgg-lookup/search?query=catan')
        ->assertUnprocessable()
        ->assertJsonPath('message', __('bgg.unreachable'));

    config(['bgg.application_token' => null]);
    $this->getJson('/api/bgg-lookup/search?query=azul')->assertJsonPath('message', __('bgg.token_missing'));
});
