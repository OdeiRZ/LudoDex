<?php

use App\Models\Category;
use App\Models\Game;
use App\Models\Mechanic;
use App\Models\User;
use App\Models\UserGame;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Respuesta de BGG /thing para Catan (id 13), para las altas manuales con bgg_id. */
function catanThing(): string
{
    return <<<'XML'
    <?xml version="1.0" encoding="utf-8"?>
    <items>
        <item type="boardgame" id="13">
            <image>https://example.com/catan.jpg</image>
            <name type="primary" sortindex="1" value="Catan"/>
            <yearpublished value="1995"/>
            <minplayers value="3"/>
            <maxplayers value="4"/>
            <minplaytime value="60"/>
            <maxplaytime value="120"/>
            <link type="boardgamemechanic" id="2027" value="Trading"/>
            <link type="boardgamecategory" id="1078" value="Negotiation"/>
            <statistics page="1">
                <ratings>
                    <average value="7.13"/>
                    <averageweight value="2.32"/>
                </ratings>
            </statistics>
        </item>
    </items>
    XML;
}

it('rejects unauthenticated access', function () {
    $this->getJson('/api/games')->assertUnauthorized();
});

it('lists an empty collection for a fresh user', function () {
    actingAsUser();

    $this->getJson('/api/games')->assertOk()->assertJson(['data' => []]);
});

it('creates a game with mechanics and categories and adds it to the collection', function () {
    actingAsUser();

    $response = $this->postJson('/api/games', [
        'name' => 'Catan',
        'min_players' => 3,
        'max_players' => 4,
        'min_playtime_minutes' => 60,
        'max_playtime_minutes' => 90,
        'weight' => 2.3,
        'is_competitive' => true,
        'mechanics' => ['Trading', 'Dice Rolling'],
        'categories' => ['Negotiation'],
        'status' => 'owned',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.status', 'owned')
        ->assertJsonPath('data.game.name', 'Catan')
        ->assertJsonPath('data.game.min_players', 3)
        ->assertJsonCount(2, 'data.game.mechanics')
        ->assertJsonCount(1, 'data.game.categories');

    $this->assertDatabaseHas('games', ['name' => 'Catan']);
    $this->assertDatabaseHas('mechanics', ['name' => 'Trading']);
    $this->assertDatabaseHas('categories', ['name' => 'Negotiation']);
});

it('reuses an existing mechanic instead of duplicating it', function () {
    $user = actingAsUser();

    $this->postJson('/api/games', [
        'name' => 'Game A',
        'mechanics' => ['Drafting'],
        'categories' => [],
        'status' => 'owned',
    ])->assertCreated();

    $this->postJson('/api/games', [
        'name' => 'Game B',
        'mechanics' => ['Drafting'],
        'categories' => [],
        'status' => 'owned',
    ])->assertCreated();

    expect(Mechanic::where('name', 'Drafting')->count())->toBe(1);
    expect($user->games()->count())->toBe(2);
});

it('reuses the existing shared game when a second user adds the same bgg_id', function () {
    Http::fake(fn () => Http::response(catanThing()));
    $firstUser = actingAsUser();
    $this->postJson('/api/games', [
        'name' => 'Catan',
        'bgg_id' => 13,
        'status' => 'owned',
    ])->assertCreated();

    $secondUser = actingAsUser();
    $response = $this->postJson('/api/games', [
        'name' => 'Catan',
        'bgg_id' => 13,
        'status' => 'wishlist',
    ]);

    $response->assertCreated()->assertJsonPath('data.status', 'wishlist');
    expect(Game::where('bgg_id', 13)->count())->toBe(1);
    expect($firstUser->games()->count())->toBe(1);
    expect($secondUser->games()->count())->toBe(1);
});

it('rejects adding a bgg_id the current user already has, instead of crashing', function () {
    Http::fake(fn () => Http::response(catanThing()));
    actingAsUser();
    $this->postJson('/api/games', [
        'name' => 'Catan',
        'bgg_id' => 13,
        'status' => 'owned',
    ])->assertCreated();

    $response = $this->postJson('/api/games', [
        'name' => 'Catan',
        'bgg_id' => 13,
        'status' => 'wishlist',
    ]);

    $response->assertUnprocessable()->assertJsonValidationErrors('bgg_id');
    expect(Game::where('bgg_id', 13)->count())->toBe(1);
});

it('rejects a max_players lower than min_players', function () {
    actingAsUser();

    $this->postJson('/api/games', [
        'name' => 'Broken',
        'min_players' => 5,
        'max_players' => 2,
        'status' => 'owned',
    ])->assertUnprocessable()->assertJsonValidationErrors('max_players');
});

it('lists only the current user collection', function () {
    $user = actingAsUser();
    $otherUser = User::factory()->create();

    UserGame::factory()->for($user)->create();
    UserGame::factory()->for($otherUser)->create();

    $response = $this->getJson('/api/games');

    $response->assertOk()->assertJsonCount(1, 'data');
});

it('updates the status of an owned game', function () {
    $user = actingAsUser();
    $userGame = UserGame::factory()->for($user)->create(['status' => 'wishlist']);

    $this->putJson("/api/games/{$userGame->id}", [
        'status' => 'owned',
    ])->assertOk()
        ->assertJsonPath('data.status', 'owned');
});

it('updates the underlying game fields and taxonomies', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['name' => 'Old Name']);
    $userGame = UserGame::factory()->for($user)->for($game)->create();

    $this->putJson("/api/games/{$userGame->id}", [
        'name' => 'New Name',
        'mechanics' => ['Deck Building'],
    ])->assertOk()
        ->assertJsonPath('data.game.name', 'New Name')
        ->assertJsonPath('data.game.mechanics', ['Deck Building']);
});

it('forbids editing the underlying game once another user also has it in their collection', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['name' => 'Catan']);
    $userGame = UserGame::factory()->for($user)->for($game)->create();
    UserGame::factory()->for($game)->create(); // another user, same shared game

    $this->putJson("/api/games/{$userGame->id}", ['name' => 'Renamed'])
        ->assertForbidden();

    expect($game->fresh()->name)->toBe('Catan');
});

it('forbids changing taxonomies on a game shared with another user', function () {
    $user = actingAsUser();
    $game = Game::factory()->create();
    $userGame = UserGame::factory()->for($user)->for($game)->create();
    UserGame::factory()->for($game)->create();

    $this->putJson("/api/games/{$userGame->id}", ['mechanics' => ['Drafting']])
        ->assertForbidden();
});

it('still allows changing only the status on a game shared with another user', function () {
    $user = actingAsUser();
    $game = Game::factory()->create();
    $userGame = UserGame::factory()->for($user)->for($game)->create(['status' => 'wishlist']);
    UserGame::factory()->for($game)->create();

    $this->putJson("/api/games/{$userGame->id}", ['status' => 'owned'])
        ->assertOk()
        ->assertJsonPath('data.status', 'owned');
});

it('allows re-saving every field unchanged on a game shared with another user', function () {
    // Reported live: opening the edit form and hitting "Save" without
    // touching anything threw a 403 as soon as a second account also had
    // this game - the edit form always resubmits every field (no per-field
    // dirty tracking), so the controller used to treat that as "touching"
    // the shared Game row just as much as a real edit, gating a no-op
    // resubmission behind updateGame (see UserGamePolicy::updateGame's own
    // docblock) exactly like it should for an actual rename.
    $user = actingAsUser();
    $game = Game::factory()->create([
        'name' => 'Catan',
        'min_players' => 3,
        'max_players' => 4,
        'weight' => 2.3,
    ]);
    $game->mechanics()->attach(Mechanic::factory()->create(['name' => 'Trading']));
    $game->categories()->attach(Category::factory()->create(['name' => 'Negotiation']));
    $userGame = UserGame::factory()->for($user)->for($game)->create(['status' => 'owned']);
    UserGame::factory()->for($game)->create(); // another user, same shared game

    $this->putJson("/api/games/{$userGame->id}", [
        'name' => 'Catan',
        'min_players' => 3,
        'max_players' => 4,
        'weight' => 2.3,
        'mechanics' => ['Trading'],
        'categories' => ['Negotiation'],
        'status' => 'owned',
    ])->assertOk();
});

it('rejects changing a game\'s bgg_id to one that already belongs to another game', function () {
    $user = actingAsUser();
    Game::factory()->create(['bgg_id' => 13]);
    $game = Game::factory()->create(['bgg_id' => 14]);
    $userGame = UserGame::factory()->for($user)->for($game)->create();

    $response = $this->putJson("/api/games/{$userGame->id}", ['bgg_id' => 13]);

    $response->assertUnprocessable()->assertJsonValidationErrors('bgg_id');
    expect($game->fresh()->bgg_id)->toBe(14);
});

it('allows re-saving a game with its own unchanged bgg_id', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['bgg_id' => 13, 'name' => 'Old Name']);
    $userGame = UserGame::factory()->for($user)->for($game)->create();

    $this->putJson("/api/games/{$userGame->id}", [
        'bgg_id' => 13,
        'name' => 'New Name',
    ])->assertOk()->assertJsonPath('data.game.name', 'New Name');
});

it('sets the base game when creating a game as an expansion of one already in the collection', function () {
    actingAsUser();
    $catan = Game::factory()->create(['name' => 'Catan']);

    $response = $this->postJson('/api/games', [
        'name' => 'Catan: Seafarers',
        'base_game_id' => $catan->id,
        'mechanics' => [],
        'categories' => [],
        'status' => 'owned',
    ]);

    $response->assertCreated()->assertJsonPath('data.game.base_game_id', $catan->id);
});

it('rejects a base_game_id that does not exist', function () {
    actingAsUser();

    $this->postJson('/api/games', [
        'name' => 'Catan: Seafarers',
        'base_game_id' => (string) Str::ulid(),
        'mechanics' => [],
        'categories' => [],
        'status' => 'owned',
    ])->assertUnprocessable()->assertJsonValidationErrors('base_game_id');
});

it('sets and later clears the base game on an existing game', function () {
    $user = actingAsUser();
    $catan = Game::factory()->create(['name' => 'Catan']);
    $seafarers = Game::factory()->create(['name' => 'Catan: Seafarers']);
    $userGame = UserGame::factory()->for($user)->for($seafarers)->create();

    $this->putJson("/api/games/{$userGame->id}", ['base_game_id' => $catan->id])
        ->assertOk()
        ->assertJsonPath('data.game.base_game_id', $catan->id);

    $this->putJson("/api/games/{$userGame->id}", ['base_game_id' => null])
        ->assertOk()
        ->assertJsonPath('data.game.base_game_id', null);
});

it('rejects setting a game as its own expansion', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['name' => 'Catan']);
    $userGame = UserGame::factory()->for($user)->for($game)->create();

    $this->putJson("/api/games/{$userGame->id}", ['base_game_id' => $game->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('base_game_id');
});

it('rejects two games being each other\'s expansion', function () {
    $user = actingAsUser();
    $base = Game::factory()->create();
    $expansion = Game::factory()->create(['base_game_id' => $base->id]);
    $userGame = UserGame::factory()->for($user)->for($base)->create();

    $this->putJson("/api/games/{$userGame->id}", ['base_game_id' => $expansion->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('base_game_id');
});

it('answers 422, not 500, when the same game is added twice at the same time', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['bgg_id' => 13]);

    // La otra petición, justo entre la comprobación de duplicados y el alta. Aquí comparten
    // conexión, así que al deshacerse la segunda hay que volver a poner la fila de la primera.
    $other = fn () => UserGame::factory()->for($user)->for($game)->createQuietly();
    UserGame::creating($other);
    Event::listen(TransactionRolledBack::class, $other);

    $this->postJson('/api/games', ['name' => 'Catan', 'bgg_id' => 13, 'status' => 'owned'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('bgg_id');
});

it('forbids updating another user\'s game entry', function () {
    actingAsUser();
    $otherUser = User::factory()->create();
    $userGame = UserGame::factory()->for($otherUser)->create();

    $this->putJson("/api/games/{$userGame->id}", ['status' => 'owned'])
        ->assertForbidden();
});

it('deletes a game from the collection', function () {
    $user = actingAsUser();
    $userGame = UserGame::factory()->for($user)->create();

    $this->deleteJson("/api/games/{$userGame->id}")->assertNoContent();

    $this->assertDatabaseMissing('user_games', ['id' => $userGame->id]);
});

it('forbids deleting another user\'s game entry', function () {
    actingAsUser();
    $otherUser = User::factory()->create();
    $userGame = UserGame::factory()->for($otherUser)->create();

    $this->deleteJson("/api/games/{$userGame->id}")->assertForbidden();
});

it('clears the entire collection in one request', function () {
    $user = actingAsUser();
    UserGame::factory()->for($user)->count(3)->create();

    $this->deleteJson('/api/games')->assertNoContent();

    expect($user->games()->count())->toBe(0);
});

it('clearing the collection only affects the current user, not the underlying games or other users', function () {
    $user = actingAsUser();
    $otherUser = User::factory()->create();

    $game = Game::factory()->create();
    UserGame::factory()->for($user)->for($game)->create();
    $otherUserGame = UserGame::factory()->for($otherUser)->create();

    $this->deleteJson('/api/games')->assertNoContent();

    expect($user->games()->count())->toBe(0);
    expect($otherUser->games()->count())->toBe(1);
    $this->assertDatabaseHas('user_games', ['id' => $otherUserGame->id]);
    $this->assertDatabaseHas('games', ['id' => $game->id]);
});

it('rejects unauthenticated requests to clear the collection', function () {
    $this->deleteJson('/api/games')->assertUnauthorized();
});

it('includes the base game name on an expansion, resolved via base_game_id', function () {
    $user = actingAsUser();
    $catan = Game::factory()->create(['name' => 'Catan']);
    $seafarers = Game::factory()->create(['name' => 'Catan: Seafarers', 'base_game_id' => $catan->id]);
    UserGame::factory()->for($user)->for($seafarers)->create();

    $response = $this->getJson('/api/games');

    $response->assertOk()->assertJsonPath('data.0.game.base_game_name', 'Catan');
});

it('lists the mechanics and categories catalog', function () {
    actingAsUser();
    Mechanic::factory()->count(3)->create();
    Category::factory()->count(2)->create();

    $this->getJson('/api/mechanics')->assertOk()->assertJsonCount(3, 'data');
    $this->getJson('/api/categories')->assertOk()->assertJsonCount(2, 'data');
});

it('leaves each game\'s description out of the collection list (the detail modal fetches it)', function () {
    $user = actingAsUser();
    UserGame::factory()->create([
        'user_id' => $user->id,
        'game_id' => Game::factory()->create([
            'description' => 'Un texto muy largo de BGG.',
            'description_es' => 'Un texto muy largo.',
        ])->id,
    ]);

    $this->getJson('/api/games')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonMissingPath('data.0.game.description')
        ->assertJsonMissingPath('data.0.game.description_es');
});

it('fills a manually added bgg_id from BGG, not from what was typed, since the catalog is shared', function () {
    Http::fake(fn () => Http::response(catanThing()));
    actingAsUser();

    $this->postJson('/api/games', [
        'name' => 'Nombre inventado',
        'bgg_id' => 13,
        'rating' => 1,
        'min_players' => 9,
        'max_players' => 9,
        'mechanics' => ['Inventada'],
        'status' => 'owned',
    ])->assertCreated()->assertJsonPath('data.game.name', 'Catan');

    $game = Game::where('bgg_id', 13)->firstOrFail();
    expect($game->name)->toBe('Catan')
        ->and((float) $game->rating)->toBe(7.13)
        ->and($game->min_players)->toBe(3)
        ->and($game->max_players)->toBe(4)
        ->and($game->mechanics->pluck('name')->all())->toBe(['Trading']);
});

it('works out the mode of a manually added BGG game from its tags, unless the person chose one', function () {
    Http::fake(fn () => Http::response(str_replace('value="Trading"', 'value="Cooperative Game"', catanThing())));
    actingAsUser();
    $sinModo = ['name' => 'Catan', 'bgg_id' => 13, 'is_cooperative' => false, 'is_competitive' => false, 'has_campaign' => false, 'status' => 'owned'];

    $this->postJson('/api/games', $sinModo)->assertCreated()
        ->assertJsonPath('data.game.is_cooperative', true)
        ->assertJsonPath('data.game.is_competitive', true);

    Game::query()->delete();
    $this->postJson('/api/games', [...$sinModo, 'is_cooperative' => true])->assertCreated()
        ->assertJsonPath('data.game.is_cooperative', true)
        ->assertJsonPath('data.game.is_competitive', false);
});

it('rejects a manually added bgg_id that does not exist on BGG', function () {
    Http::fake(fn () => Http::response('<?xml version="1.0"?><items></items>'));
    actingAsUser();

    $this->postJson('/api/games', ['name' => 'Catan', 'bgg_id' => 999999, 'status' => 'owned'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('bgg_id');
    expect(Game::count())->toBe(0);
});

it('still saves the game when BGG does not answer, but as a private entry without bgg_id', function () {
    Http::fake(fn () => Http::response('', 503));
    $user = actingAsUser();

    $this->postJson('/api/games', ['name' => 'Catan', 'bgg_id' => 13, 'status' => 'owned'])->assertCreated();

    expect(Game::where('bgg_id', 13)->exists())->toBeFalse()
        ->and($user->games()->first()->game->name)->toBe('Catan');
});

it('takes the BGG data when an edit changes the bgg_id, and rejects one BGG does not know', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['bgg_id' => null, 'name' => 'Mi juego']);
    $userGame = UserGame::factory()->for($user)->for($game)->create();

    // Una sola llamada a Http::fake: si se repite, la primera respuesta sigue contestando a todo.
    Http::fake(['*' => Http::sequence()
        ->push('<?xml version="1.0"?><items></items>')
        ->push(catanThing()),
    ]);
    $this->putJson("/api/games/{$userGame->id}", ['bgg_id' => 999999])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('bgg_id');

    $this->putJson("/api/games/{$userGame->id}", ['bgg_id' => 13, 'name' => 'Otro nombre'])->assertOk();

    expect($game->fresh())->bgg_id->toBe(13)->name->toBe('Catan');
});

it('limits manual adds per minute, since a new bgg_id is looked up on BGG', function () {
    actingAsUser();

    foreach (range(1, 30) as $i) {
        $this->postJson('/api/games', ['name' => "Juego {$i}", 'status' => 'owned'])->assertCreated();
    }

    $this->postJson('/api/games', ['name' => 'Uno más', 'status' => 'owned'])->assertTooManyRequests();
});
