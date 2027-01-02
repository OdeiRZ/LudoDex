<?php

use App\Models\Game;
use App\Models\Play;
use App\Models\User;

it('rejects unauthenticated access', function () {
    $this->getJson('/api/plays')->assertUnauthorized();
});

it('lists no plays for a fresh user', function () {
    actingAsUser();

    $this->getJson('/api/plays')->assertOk()->assertJson(['data' => []]);
});

it('lists only the authenticated user\'s own plays, most recent first', function () {
    $user = actingAsUser();
    $otherUser = User::factory()->create();

    $catan = Game::factory()->create(['name' => 'Catan', 'bgg_id' => 13]);
    $sevenWonders = Game::factory()->create(['name' => '7 Wonders', 'bgg_id' => 68448]);

    Play::factory()->for($user)->for($catan)->create(['played_at' => '2026-01-01']);
    Play::factory()->for($user)->for($sevenWonders)->create(['played_at' => '2026-02-01']);
    Play::factory()->for($otherUser)->for($catan)->create(['played_at' => '2026-03-01']);

    $response = $this->getJson('/api/plays')->assertOk();

    $response->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.game.name', '7 Wonders')
        ->assertJsonPath('data.0.played_at', '2026-02-01')
        ->assertJsonPath('data.1.game.name', 'Catan');
});

it('includes quantity and duration in the response shape', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['bgg_id' => 13]);

    Play::factory()->for($user)->for($game)->create([
        'quantity' => 3,
        'duration_minutes' => 45,
    ]);

    $this->getJson('/api/plays')->assertOk()
        ->assertJsonPath('data.0.quantity', 3)
        ->assertJsonPath('data.0.duration_minutes', 45);
});

it('includes the base game\'s name when the played game is an expansion', function () {
    $user = actingAsUser();
    $base = Game::factory()->create(['bgg_id' => 173346, 'name' => '7 Wonders Duel']);
    $expansion = Game::factory()->create([
        'bgg_id' => 233312,
        'name' => '7 Wonders Duel: Agora',
        'base_game_id' => $base->id,
    ]);
    Play::factory()->for($user)->for($expansion)->create();

    $this->getJson('/api/plays')->assertOk()
        ->assertJsonPath('data.0.game.base_game_name', '7 Wonders Duel');
});

it('leaves base_game_name null for a game that is not an expansion', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['bgg_id' => 13]);
    Play::factory()->for($user)->for($game)->create();

    $this->getJson('/api/plays')->assertOk()
        ->assertJsonPath('data.0.game.base_game_name', null);
});

it('leaves the game\'s description out of the list: the detail modal asks for it when it opens', function () {
    $user = actingAsUser();
    $game = Game::factory()->create([
        'bgg_id' => 13,
        'description' => 'Trade and build on the island of Catan.',
        'description_es' => 'Comercia y construye en la isla de Catan.',
    ]);

    Play::factory()->for($user)->for($game)->create();

    $this->getJson('/api/plays')->assertOk()
        ->assertJsonMissingPath('data.0.game.description')
        ->assertJsonMissingPath('data.0.game.description_es')
        ->assertJsonPath('data.0.game.id', $game->id);
});

it('filters by the played game\'s own name via ?search=, case-insensitively', function () {
    $user = actingAsUser();
    $catan = Game::factory()->create(['name' => 'Catan', 'bgg_id' => 13]);
    $catanExpansion = Game::factory()->create(['name' => 'Catan: Seafarers', 'bgg_id' => 14]);
    $sevenWonders = Game::factory()->create(['name' => '7 Wonders', 'bgg_id' => 68448]);

    Play::factory()->for($user)->for($catan)->create();
    Play::factory()->for($user)->for($catanExpansion)->create();
    Play::factory()->for($user)->for($sevenWonders)->create();

    $response = $this->getJson('/api/plays?search=catan')->assertOk();

    $response->assertJsonCount(2, 'data');
    $names = collect($response->json('data'))->pluck('game.name');
    expect($names)->toContain('Catan')->toContain('Catan: Seafarers')->not->toContain('7 Wonders');
});

it('ignores accents in ?search=, both in the name and in what is typed', function () {
    $user = actingAsUser();
    foreach (['El Señor de los Anillos', 'ÁGORA', 'Catan'] as $name) {
        Play::factory()->for($user)->for(Game::factory()->create(['name' => $name]))->create();
    }

    $buscar = fn (string $texto) => collect($this->getJson('/api/plays?search='.urlencode($texto))->assertOk()->json('data'))
        ->pluck('game.name')->all();

    expect($buscar('senor'))->toBe(['El Señor de los Anillos'])
        ->and($buscar('SEÑOR'))->toBe(['El Señor de los Anillos'])
        ->and($buscar('agora'))->toBe(['ÁGORA'])
        ->and($buscar('cátan'))->toBe(['Catan']);
});

it('returns no plays when the search does not match any played game', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['name' => 'Catan', 'bgg_id' => 13]);
    Play::factory()->for($user)->for($game)->create();

    $this->getJson('/api/plays?search=nonexistent')->assertOk()->assertJson(['data' => []]);
});

it('ignores an empty ?search= and returns every play', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['bgg_id' => 13]);
    Play::factory()->for($user)->for($game)->create();

    $this->getJson('/api/plays?search=')->assertOk()->assertJsonCount(1, 'data');
});

it('paginates at 20 per page', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['bgg_id' => 13]);

    Play::factory()->for($user)->for($game)->count(25)->create();

    $response = $this->getJson('/api/plays')->assertOk();

    $response->assertJsonCount(20, 'data')
        ->assertJsonPath('meta.total', 25)
        ->assertJsonPath('meta.last_page', 2);
});

it('treats % and _ in the search as literal characters, not wildcards', function () {
    $user = actingAsUser();
    $plain = Game::factory()->create(['name' => 'Catan']);
    $percent = Game::factory()->create(['name' => '100% Wild']);
    foreach ([$plain, $percent] as $game) {
        $user->plays()->create(['game_id' => $game->id, 'played_at' => now()->toDateString(), 'quantity' => 1, 'bgg_play_id' => fake()->unique()->numberBetween(1, 9_999_999)]);
    }

    $names = collect($this->getJson('/api/plays?search=%25')->assertOk()->json('data'))->pluck('game.name')->all();

    expect($names)->toBe(['100% Wild']);
});

it('answers 422, not 500, when the search arrives as a list', function () {
    actingAsUser();

    $this->getJson('/api/plays?search[]=catan')->assertUnprocessable();
});
