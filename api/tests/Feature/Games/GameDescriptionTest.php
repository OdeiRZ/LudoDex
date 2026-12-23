<?php

use App\Http\Controllers\Games\GameDescriptionController;
use App\Models\Game;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

it('rejects unauthenticated access', function () {
    $game = Game::factory()->create(['description' => 'Some text.']);

    $this->postJson("/api/games/{$game->id}/translate-description")->assertUnauthorized();
});

it('translates and stores description_es when a translation succeeds', function () {
    actingAsUser();
    config(['deepl.api_key' => 'fake-key:fx']);
    Http::fake(fn () => Http::response(['translations' => [['text' => 'Un texto.']]]));

    $game = Game::factory()->create(['description' => 'Some text.', 'description_es' => null]);

    $response = $this->postJson("/api/games/{$game->id}/translate-description");

    $response->assertOk()->assertJson(['description_es' => 'Un texto.']);
    expect($game->fresh()->description_es)->toBe('Un texto.');
});

it('does not call DeepL again for a game that already has a translation', function () {
    actingAsUser();
    config(['deepl.api_key' => 'fake-key:fx']);
    Http::fake(fn () => Http::response('should not be called', 500));

    $game = Game::factory()->create(['description' => 'Some text.', 'description_es' => 'Ya traducido.']);

    $response = $this->postJson("/api/games/{$game->id}/translate-description");

    $response->assertOk()->assertJson(['description_es' => 'Ya traducido.']);
    Http::assertNothingSent();
});

it('leaves description_es null instead of failing when the game has no description at all', function () {
    actingAsUser();
    config(['deepl.api_key' => 'fake-key:fx']);
    Http::fake(fn () => Http::response('should not be called', 500));

    $game = Game::factory()->create(['description' => null, 'description_es' => null]);

    $response = $this->postJson("/api/games/{$game->id}/translate-description");

    $response->assertOk()->assertJson(['description_es' => null]);
    Http::assertNothingSent();
});

it('leaves description_es null instead of failing when DeepL is not configured', function () {
    actingAsUser();
    config(['deepl.api_key' => null]);

    $game = Game::factory()->create(['description' => 'Some text.', 'description_es' => null]);

    $response = $this->postJson("/api/games/{$game->id}/translate-description");

    $response->assertOk()->assertJson(['description_es' => null]);
    expect($game->fresh()->description_es)->toBeNull();
});

it('rejects unauthenticated access to the description', function () {
    $game = Game::factory()->create(['description' => 'Some text.']);

    $this->getJson("/api/games/{$game->id}/description")->assertUnauthorized();
});

it('serves a game\'s description and its translation for the detail modal', function () {
    actingAsUser();
    $game = Game::factory()->create(['description' => 'Some text.', 'description_es' => 'Un texto.']);

    $this->getJson("/api/games/{$game->id}/description")->assertOk()
        ->assertExactJson(['description' => 'Some text.', 'description_es' => 'Un texto.']);
});

it('serves nulls for a game with no description and 404s an unknown game', function () {
    actingAsUser();
    $game = Game::factory()->create(['description' => null, 'description_es' => null]);

    $this->getJson("/api/games/{$game->id}/description")->assertOk()
        ->assertExactJson(['description' => null, 'description_es' => null]);
    $this->getJson('/api/games/no-existe/description')->assertNotFound();
});

it('caps the new translations a user can ask for in a day, without counting cached ones', function () {
    $user = actingAsUser();
    config(['deepl.api_key' => 'fake-key:fx']);
    Http::fake(fn () => Http::response(['translations' => [['text' => 'Un texto.']]]));
    RateLimiter::clear('deepl-daily|'.$user->id);

    for ($i = 0; $i < GameDescriptionController::DAILY_TRANSLATIONS; $i++) {
        RateLimiter::hit('deepl-daily|'.$user->id, 86_400);
    }

    $translated = Game::factory()->create(['description' => 'Some text.', 'description_es' => 'Ya traducido.']);
    $this->postJson("/api/games/{$translated->id}/translate-description")
        ->assertOk()
        ->assertJson(['description_es' => 'Ya traducido.']);

    $pending = Game::factory()->create(['description' => 'Some text.', 'description_es' => null]);
    $this->postJson("/api/games/{$pending->id}/translate-description")->assertTooManyRequests();
    expect($pending->fresh()->description_es)->toBeNull();
    Http::assertNothingSent();
});
