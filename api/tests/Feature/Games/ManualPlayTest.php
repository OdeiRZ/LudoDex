<?php

use App\Models\Game;
use App\Models\Play;
use App\Models\User;
use App\Models\UserGame;
use Illuminate\Support\Facades\Http;

it('rejects unauthenticated access', function () {
    $play = Play::factory()->create();

    $this->postJson('/api/plays')->assertUnauthorized();
    $this->putJson("/api/plays/{$play->id}")->assertUnauthorized();
    $this->deleteJson("/api/plays/{$play->id}")->assertUnauthorized();
});

it('logs a play by hand, which then shows up in the list and in the stats', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['name' => 'Catan']);

    $this->postJson('/api/plays', [
        'game_id' => $game->id, 'played_at' => now()->toDateString(), 'quantity' => 2, 'duration_minutes' => 75,
    ])
        ->assertCreated()
        ->assertJsonPath('data.game.name', 'Catan')
        ->assertJsonPath('data.is_manual', true);

    $this->getJson('/api/plays')->assertJsonCount(1, 'data')->assertJsonPath('data.0.quantity', 2);
    $this->getJson('/api/plays/stats')
        ->assertJsonPath('data.total_plays', 2)
        ->assertJsonPath('data.total_minutes', 150);
    expect($user->plays()->first())->bgg_play_id->toBeNull()->bgg_username->toBeNull();
});

it('only needs a game and a date', function () {
    actingAsUser();
    $game = Game::factory()->create();

    $this->postJson('/api/plays', ['game_id' => $game->id, 'played_at' => '2026-12-31'])
        ->assertCreated()
        ->assertJsonPath('data.quantity', 1)
        ->assertJsonPath('data.duration_minutes', null);
});

it('admits several plays by hand, even identical ones', function () {
    $user = actingAsUser();
    $play = ['game_id' => Game::factory()->create()->id, 'played_at' => '2026-12-31'];

    $this->postJson('/api/plays', $play)->assertCreated();
    $this->postJson('/api/plays', $play)->assertCreated();

    expect($user->plays()->count())->toBe(2);
});

it('rejects a play that cannot be real', function (array $changes, string $field) {
    actingAsUser();
    $play = ['game_id' => Game::factory()->create()->id, 'played_at' => '2026-12-31'];

    $this->postJson('/api/plays', [...$play, ...$changes])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'an unknown game' => [['game_id' => '01jxxxxxxxxxxxxxxxxxxxxxxx'], 'game_id'],
    'no date' => [['played_at' => null], 'played_at'],
    'a date in the future' => [fn () => ['played_at' => now()->addDays(3)->toDateString()], 'played_at'],
    'a date that does not exist' => [['played_at' => '2026-02-30'], 'played_at'],
    'no plays at all' => [['quantity' => 0], 'quantity'],
    'an endless game' => [['duration_minutes' => 100000], 'duration_minutes'],
]);

it('changes and deletes a play logged by hand', function () {
    $user = actingAsUser();
    $game = Game::factory()->create();
    $play = Play::factory()->for($user)->for($game)->create(['bgg_play_id' => null, 'duration_minutes' => 30]);

    $this->putJson("/api/plays/{$play->id}", [
        'played_at' => '2026-12-30', 'quantity' => 3, 'duration_minutes' => null, 'game_id' => Game::factory()->create()->id,
    ])
        ->assertOk()
        ->assertJsonPath('data.played_at', '2026-12-30')
        ->assertJsonPath('data.quantity', 3)
        ->assertJsonPath('data.duration_minutes', null)
        ->assertJsonPath('data.game.id', $game->id);

    $this->deleteJson("/api/plays/{$play->id}")->assertNoContent();
    expect($user->plays()->count())->toBe(0);
});

it('does not let an imported play be changed here, since BGG is the one in charge', function () {
    $user = actingAsUser();
    $play = Play::factory()->for($user)->create(['bgg_play_id' => 7]);

    $this->putJson("/api/plays/{$play->id}", ['played_at' => '2026-12-30'])
        ->assertForbidden()
        ->assertJsonPath('message', __('games.play_from_bgg'));
    $this->deleteJson("/api/plays/{$play->id}")->assertForbidden();
});

it('answers 404 for someone else\'s play, as for one that does not exist', function () {
    actingAsUser();
    $play = Play::factory()->create(['bgg_play_id' => null]);

    $this->deleteJson("/api/plays/{$play->id}")->assertNotFound();
    $this->putJson("/api/plays/{$play->id}", ['played_at' => '2026-12-30'])->assertNotFound();
    $this->deleteJson('/api/plays/01jaaaaaaaaaaaaaaaaaaaaaaa')->assertNotFound();
    expect(Play::count())->toBe(1);
});

it('keeps the plays logged by hand when the whole BGG history is imported again', function () {
    $user = actingAsUser();
    $user->update(['bgg_username' => 'odei']);
    $game = Game::factory()->create(['bgg_id' => 13]);
    // La de BGG que ya no está allí se quita; la apuntada a mano, no.
    Play::factory()->for($user)->for($game)->create(['bgg_play_id' => 1, 'bgg_username' => null]);
    $manual = Play::factory()->for($user)->for($game)->create(['bgg_play_id' => null, 'bgg_username' => null]);
    Http::fake(fn () => Http::response('<?xml version="1.0"?><plays total="1"><play id="2" date="2026-12-01" quantity="1" length="60"><item name="Catan" objectid="13"/></play></plays>'));

    $this->postJson('/api/bgg-plays-imports', ['bgg_username' => 'odei', 'full' => true])
        ->assertOk()
        ->assertJsonPath('data.removed_count', 1);

    expect($user->plays()->pluck('bgg_play_id')->all())->toEqualCanonicalizing([2, null])
        ->and($manual->fresh())->not->toBeNull();
});

it('does not ask BGG from the date of a play logged by hand', function () {
    $user = actingAsUser();
    $user->update(['bgg_username' => 'odei']);
    Play::factory()->for($user)->create(['bgg_play_id' => null, 'played_at' => now()->toDateString()]);
    Http::fake(fn () => Http::response('<?xml version="1.0"?><plays total="0"></plays>'));

    $this->postJson('/api/bgg-plays-imports', ['bgg_username' => 'odei'])->assertOk();

    expect(Http::recorded()->first()[0]->url())->not->toContain('mindate');
});

it('says how many times each game of the collection has been played, counting its expansions', function () {
    $user = actingAsUser();
    $catan = Game::factory()->create(['name' => 'Catan']);
    $seafarers = Game::factory()->create(['name' => 'Seafarers', 'base_game_id' => $catan->id]);
    $unplayed = Game::factory()->create(['name' => 'Azul']);
    foreach ([$catan, $seafarers, $unplayed] as $game) {
        UserGame::factory()->for($user)->for($game)->create();
    }
    Play::factory()->for($user)->for($catan)->create(['played_at' => '2026-05-01', 'quantity' => 2]);
    Play::factory()->for($user)->for($seafarers)->create(['played_at' => '2026-08-01', 'quantity' => 1]);
    Play::factory()->for(User::factory())->for($unplayed)->create();

    $games = collect($this->getJson('/api/games')->assertOk()->json('data'))->keyBy('game.name');

    expect($games['Catan'])->plays_count->toBe(3)->last_played_at->toBe('2026-08-01')
        ->and($games['Seafarers'])->plays_count->toBe(1)->last_played_at->toBe('2026-08-01')
        ->and($games['Azul'])->plays_count->toBe(0)->last_played_at->toBeNull();

    $entry = $user->games()->where('game_id', $catan->id)->first();
    $this->putJson("/api/games/{$entry->id}", ['status' => 'wishlist'])
        ->assertOk()
        ->assertJsonPath('data.plays_count', 3);
});
