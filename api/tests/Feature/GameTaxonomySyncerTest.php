<?php

use App\Models\Category;
use App\Models\Game;
use App\Models\Mechanic;
use App\Services\GameTaxonomySyncer;
use Illuminate\Support\Facades\DB;

it('sync() replaces the full list, dropping a tag no longer submitted', function () {
    $game = Game::factory()->create();
    $game->mechanics()->attach(Mechanic::factory()->create(['name' => 'Drafting']));

    (new GameTaxonomySyncer)->sync($game, ['Deck Building'], []);

    expect($game->mechanics->pluck('name')->all())->toBe(['Deck Building']);
});

it('syncFromBgg() adds BGG-reported tags without dropping ones already attached', function () {
    $game = Game::factory()->create();
    $game->mechanics()->attach(Mechanic::factory()->create(['name' => 'Custom Homebrew Mechanic']));
    $game->categories()->attach(Category::factory()->create(['name' => 'Custom Homebrew Category']));

    (new GameTaxonomySyncer)->syncFromBgg($game, ['Worker Placement'], ['Strategy']);

    expect($game->mechanics->pluck('name')->sort()->values()->all())
        ->toBe(['Custom Homebrew Mechanic', 'Worker Placement'])
        ->and($game->categories->pluck('name')->sort()->values()->all())
        ->toBe(['Custom Homebrew Category', 'Strategy']);
});

it('syncFromBgg() does not duplicate a tag the game already has', function () {
    $game = Game::factory()->create();
    $game->mechanics()->attach(Mechanic::factory()->create(['name' => 'Worker Placement']));

    (new GameTaxonomySyncer)->syncFromBgg($game, ['Worker Placement'], []);

    expect($game->mechanics()->count())->toBe(1);
});

it('syncManyFromBgg() links a collection with more pairs than one PostgreSQL statement admits', function () {
    // 65.535 parámetros por sentencia y dos por pareja: más de 32.767 parejas en una sola
    // inserción fallaban en producción. Aquí se comprueba que van troceadas.
    $mechanics = array_map(fn (int $n) => "Mecánica {$n}", range(1, 120));
    $games = Game::factory()->count(50)->create();

    $biggest = 0;
    DB::listen(function ($query) use (&$biggest) {
        $biggest = max($biggest, count($query->bindings));
    });

    (new GameTaxonomySyncer)->syncManyFromBgg(
        $games->mapWithKeys(fn (Game $game) => [$game->id => ['mechanics' => $mechanics, 'categories' => []]])->all(),
    );

    expect($games->first()->mechanics()->count())->toBe(120)
        ->and(DB::table('game_mechanic')->count())->toBe(6000)
        ->and($biggest)->toBeLessThanOrEqual(10000);
});
