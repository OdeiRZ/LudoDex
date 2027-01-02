<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\DataExportController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Bgg\BggCsvImportController;
use App\Http\Controllers\Bgg\BggImportController;
use App\Http\Controllers\Bgg\BggLookupController;
use App\Http\Controllers\Bgg\BggPlaysImportController;
use App\Http\Controllers\BootstrapController;
use App\Http\Controllers\Friends\BlockController;
use App\Http\Controllers\Friends\FriendCollectionController;
use App\Http\Controllers\Friends\FriendPlayController;
use App\Http\Controllers\Friends\FriendshipController;
use App\Http\Controllers\Games\CategoryController;
use App\Http\Controllers\Games\GameDescriptionController;
use App\Http\Controllers\Games\GameTranslationBackfillController;
use App\Http\Controllers\Games\MechanicController;
use App\Http\Controllers\Games\PlayController;
use App\Http\Controllers\Games\PublicCollectionController;
use App\Http\Controllers\Games\ShareLinkController;
use App\Http\Controllers\Games\UserGameController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Identificadores numéricos: un número que no cabe en un entero no es "no válido", es una ruta
// que no existe (404). Con whereNumber() a secas, uno de 20 cifras acababa en un 500.
Route::patterns([
    'id' => '[0-9]{1,18}',
    'friend' => '[0-9]{1,18}',
    'friendship' => '[0-9]{1,18}',
    'block' => '[0-9]{1,18}',
    'bggId' => '[0-9]{1,9}',
    'play' => '[0-9A-Za-z]{26}',
]);

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:6,1,forgot-password');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:6,1,reset-password');
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware('throttle:6,1,email-verify')
    ->name('verification.verify');

// Colección pública de solo lectura, por enlace (ver PublicCollectionController). La
// única ruta sin sesión que devuelve datos de un usuario: con límite de peticiones por IP.
Route::get('/public/collections/{token}', [PublicCollectionController::class, 'show'])->middleware('throttle:60,1,public-collection');
Route::get('/public/collections/{token}/preview', [PublicCollectionController::class, 'preview'])->middleware('throttle:60,1,public-preview');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:6,1,verification-resend');
    Route::get('/user', fn (Request $request) => $request->user());
    // Todo lo que la app pide al abrirse, en una petición condicional (ETag).
    Route::get('/bootstrap', [BootstrapController::class, 'show']);
    // Cambiar el usuario de BGG consulta su avatar a BGG: sin un límite propio (solo el
    // general de 300/min), se podía hacer que BGG bloqueara la IP del servidor para todos.
    Route::put('/user', [ProfileController::class, 'update'])->middleware('throttle:20,1,profile-update');
    Route::delete('/user', [ProfileController::class, 'destroy'])->middleware('throttle:6,1,delete-account');
    Route::put('/user/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:6,1,password-change');
    Route::get('/user/export', DataExportController::class)->middleware('throttle:6,1,data-export');
    Route::get('/user/sessions', [SessionController::class, 'index']);
    Route::delete('/user/sessions', [SessionController::class, 'destroyOthers']);
    Route::delete('/user/sessions/{id}', [SessionController::class, 'destroy']);

    Route::get('/friends', [FriendshipController::class, 'index']);
    Route::get('/friends/search', [FriendshipController::class, 'search'])->middleware('throttle:6,1,friend-search');
    Route::get('/friends/requests', [FriendshipController::class, 'requests']);
    Route::post('/friends/requests', [FriendshipController::class, 'store'])->middleware('throttle:6,1,friend-request');
    Route::post('/friends/requests/{friendship}/accept', [FriendshipController::class, 'accept']);
    Route::delete('/friends/requests/{friendship}', [FriendshipController::class, 'destroy']);

    Route::get('/friends/blocks', [BlockController::class, 'index']);
    Route::post('/friends/blocks', [BlockController::class, 'store'])->middleware('throttle:6,1,friend-block');
    Route::delete('/friends/blocks/{block}', [BlockController::class, 'destroy']);

    Route::get('/friends/{friend}/games', [FriendCollectionController::class, 'index']);
    Route::get('/friends/{friend}/plays', [FriendPlayController::class, 'index']);
    Route::get('/friends/{friend}/plays/stats', [FriendPlayController::class, 'stats']);

    Route::get('/share-link', [ShareLinkController::class, 'show']);
    Route::post('/share-link', [ShareLinkController::class, 'store'])->middleware('throttle:20,1,share-link');
    Route::delete('/share-link', [ShareLinkController::class, 'destroy']);

    Route::get('/games', [UserGameController::class, 'index']);
    // Un bgg_id nuevo se consulta a BGG (ver UserGameController::store): con límite propio,
    // como el perfil, para que nadie pueda hacer que BGG bloquee la IP del servidor.
    // Para altas en bloque está la importación (CSV o por usuario).
    Route::post('/games', [UserGameController::class, 'store'])->middleware('throttle:30,1,games-store');
    Route::put('/games/{userGame}', [UserGameController::class, 'update'])->middleware('throttle:30,1,games-update');
    Route::delete('/games/{userGame}', [UserGameController::class, 'destroy']);
    Route::delete('/games', [UserGameController::class, 'clear']);
    Route::get('/games/{game}/description', [GameDescriptionController::class, 'show']);
    Route::post('/games/{game}/translate-description', [GameDescriptionController::class, 'translate'])->middleware('throttle:20,1,translate');
    // Owner-only - see GameTranslationBackfillController docblock.
    Route::post('/games/backfill-translations', GameTranslationBackfillController::class)->middleware('throttle:30,1,backfill');
    Route::get('/games/translations', [GameTranslationBackfillController::class, 'index'])->middleware('throttle:6,1,translations-export');

    Route::get('/mechanics', [MechanicController::class, 'index']);
    Route::get('/categories', [CategoryController::class, 'index']);

    Route::post('/bgg-imports', [BggImportController::class, 'store'])->middleware('throttle:6,1,bgg-import');
    // 30,1 (not the same 6,1 as the routes that actually trigger a BGG
    // request) - the frontend polls this one every 3s while an import is
    // pending, i.e. ~20 legitimate requests/min on its own; a strict 6,1
    // would throttle normal usage, not just abuse.
    Route::get('/bgg-imports/{bggImport}', [BggImportController::class, 'show'])->middleware('throttle:30,1,bgg-poll');
    Route::post('/bgg-imports/csv', [BggCsvImportController::class, 'store'])->middleware('throttle:6,1,bgg-csv');

    Route::get('/bgg-lookup/search', [BggLookupController::class, 'search'])->middleware('throttle:20,1,bgg-search');
    Route::get('/bgg-lookup/games/{bggId}', [BggLookupController::class, 'show'])->middleware('throttle:12,1,bgg-lookup');

    Route::get('/plays', [PlayController::class, 'index']);
    Route::get('/plays/stats', [PlayController::class, 'stats']);
    Route::post('/plays', [PlayController::class, 'store'])->middleware('throttle:60,1,play-write');
    Route::put('/plays/{play}', [PlayController::class, 'update'])->middleware('throttle:60,1,play-write');
    Route::delete('/plays/{play}', [PlayController::class, 'destroy'])->middleware('throttle:60,1,play-write');
    Route::post('/bgg-plays-imports', [BggPlaysImportController::class, 'store'])->middleware('throttle:6,1,bgg-plays');
});
