<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/** Una petición con un token de verdad, sin la sesión que deja puesta la anterior. */
function withSessionOf(string $token)
{
    Auth::forgetGuards();

    return test()->withToken($token);
}

it('lists the devices with an open session, most recently used first', function () {
    $user = User::factory()->create();
    $phone = $user->createToken('Chrome · Android');
    $phone->accessToken->forceFill(['last_used_at' => now()->subDay()])->save();
    $current = $user->createToken('Firefox · Windows')->plainTextToken;
    User::factory()->create()->createToken('De otra persona');
    $expired = $user->createToken('Caducada')->accessToken;
    $expired->forceFill(['created_at' => now()->subYear()])->save();

    withSessionOf($current)->getJson('/api/user/sessions')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.device_name', 'Firefox · Windows')
        ->assertJsonPath('data.0.current', true)
        ->assertJsonPath('data.1.device_name', 'Chrome · Android')
        ->assertJsonPath('data.1.current', false)
        ->assertJsonMissing(['token']);
});

it('closes one session, which stops working', function () {
    $user = User::factory()->create();
    $lost = $user->createToken('Móvil perdido');
    $current = $user->createToken('Este')->plainTextToken;

    withSessionOf($current)->deleteJson('/api/user/sessions/'.$lost->accessToken->id)->assertNoContent();

    withSessionOf($lost->plainTextToken)->getJson('/api/user')->assertUnauthorized();
    withSessionOf($current)->getJson('/api/user')->assertOk();
});

it('closes every session but the one asking', function () {
    $user = User::factory()->create();
    $user->createToken('Uno');
    $user->createToken('Dos');
    $current = $user->createToken('Este')->plainTextToken;
    $stranger = User::factory()->create();
    $stranger->createToken('De otra persona');

    withSessionOf($current)->deleteJson('/api/user/sessions')->assertNoContent();

    expect($user->tokens()->pluck('name')->all())->toBe(['Este'])
        ->and($stranger->tokens()->count())->toBe(1);
});

it('never closes, or admits to knowing, someone else\'s session', function () {
    $other = User::factory()->create()->createToken('De otra persona')->accessToken;
    $current = User::factory()->create()->createToken('Este')->plainTextToken;

    withSessionOf($current)->deleteJson("/api/user/sessions/{$other->id}")->assertNotFound();
    withSessionOf($current)->deleteJson('/api/user/sessions/999999')->assertNotFound();

    expect($other->fresh())->not->toBeNull();
});
