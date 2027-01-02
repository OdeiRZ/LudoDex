<?php

use App\Models\Game;
use App\Models\Play;
use App\Models\UserGame;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

it('keeps the small cover when importing a collection and returns it with each game', function () {
    actingAsUser();
    Http::fake(function (ClientRequest $request) {
        if (str_contains($request->url(), '/thing')) {
            return Http::response('<?xml version="1.0"?><items></items>');
        }
        if (str_contains($request->url(), 'subtype=boardgameexpansion')) {
            return Http::response('<?xml version="1.0"?><items totalitems="0"></items>');
        }

        return Http::response(<<<'XML'
        <?xml version="1.0" encoding="utf-8"?>
        <items totalitems="1">
            <item objecttype="thing" objectid="13" subtype="boardgame" collid="1">
                <name sortindex="1">Catan</name>
                <thumbnail>https://example.com/catan_t.jpg</thumbnail>
                <image>https://example.com/catan.jpg</image>
                <status own="1" wishlist="0"/>
                <stats/>
            </item>
        </items>
        XML);
    });

    $this->postJson('/api/bgg-imports', ['bgg_username' => 'someuser'])->assertCreated();

    $this->getJson('/api/games')
        ->assertJsonPath('data.0.game.image_url', 'https://example.com/catan.jpg')
        ->assertJsonPath('data.0.game.thumbnail_url', 'https://example.com/catan_t.jpg');
});

it('returns the small cover with each play', function () {
    $user = actingAsUser();
    Play::factory()->for($user)->for(Game::factory()->state(['thumbnail_url' => 'https://example.com/t.jpg']))->create();

    $this->getJson('/api/plays')->assertJsonPath('data.0.game.thumbnail_url', 'https://example.com/t.jpg');
});

it('forgets the small cover when the cover is changed by hand, and only then', function () {
    $user = actingAsUser();
    $entry = UserGame::factory()->for($user)->for(Game::factory()->state([
        'bgg_id' => null,
        'image_url' => 'https://example.com/old.jpg',
        'thumbnail_url' => 'https://example.com/old_t.jpg',
    ]))->create();

    $this->putJson("/api/games/{$entry->id}", ['name' => 'Otro nombre'])->assertOk();
    expect($entry->game->fresh()->thumbnail_url)->toBe('https://example.com/old_t.jpg');

    $this->putJson("/api/games/{$entry->id}", ['image_url' => 'https://example.com/new.jpg'])->assertOk();
    expect($entry->game->fresh()->thumbnail_url)->toBeNull();
});
