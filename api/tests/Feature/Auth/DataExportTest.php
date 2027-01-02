<?php

use App\Models\Friendship;
use App\Models\Game;
use App\Models\Mechanic;
use App\Models\Play;
use App\Models\ShareLink;
use App\Models\User;
use App\Models\UserGame;

it('rejects unauthenticated access', function () {
    $this->getJson('/api/user/export')->assertUnauthorized();
});

it('hands over everything the account has, and nothing of anyone else', function () {
    $user = actingAsUser();
    $game = Game::factory()->create(['name' => 'Catan', 'bgg_id' => 13]);
    $game->mechanics()->attach(Mechanic::factory()->create(['name' => 'Trading']));
    UserGame::factory()->for($user)->for($game)->create(['status' => 'owned']);
    Play::factory()->for($user)->for($game)->create(['played_at' => '2026-05-01', 'bgg_play_id' => null]);
    $friend = User::factory()->create(['name' => 'Ana', 'email' => 'ana@example.com']);
    Friendship::factory()->accepted()->create(['requester_id' => $friend->id, 'recipient_id' => $user->id]);
    Friendship::factory()->create(['requester_id' => User::factory()->create(['name' => 'Pendiente'])->id, 'recipient_id' => $user->id]);
    ShareLink::factory()->for($user)->create();
    Play::factory()->create();

    $response = $this->getJson('/api/user/export')
        ->assertOk()
        ->assertJsonPath('account.email', $user->email)
        ->assertJsonCount(1, 'collection')
        ->assertJsonPath('collection.0.name', 'Catan')
        ->assertJsonPath('collection.0.mechanics', ['Trading'])
        ->assertJsonCount(1, 'plays')
        ->assertJsonPath('plays.0.played_at', '2026-05-01')
        ->assertJsonPath('plays.0.source', 'ludodex')
        ->assertJsonPath('friends', ['Ana']);

    // Ni correos ajenos, ni contraseñas, ni el enlace público (solo que existe).
    expect($response->getContent())
        ->not->toContain('ana@example.com')
        ->not->toContain('password')
        ->not->toContain((string) $user->shareLink->token);
});

it('works for an empty account', function () {
    actingAsUser();

    $this->getJson('/api/user/export')->assertOk()
        ->assertJson(['collection' => [], 'plays' => [], 'friends' => [], 'share_link' => null]);
});
