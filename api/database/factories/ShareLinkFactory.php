<?php

namespace Database\Factories;

use App\Models\ShareLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShareLink>
 */
class ShareLinkFactory extends Factory
{
    public function configure(): static
    {
        // El modelo guarda el hash; las pruebas leen el token en claro de `plainToken`.
        return $this->afterMaking(function (ShareLink $link) {
            $link->plainToken = $link->token;
            $link->token = ShareLink::hashToken($link->token);
        });
    }

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'token' => ShareLink::generateToken(),
            'expires_at' => now()->addDays(7),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }

    public function neverExpires(): static
    {
        return $this->state(fn () => ['expires_at' => null]);
    }
}
