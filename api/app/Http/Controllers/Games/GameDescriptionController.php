<?php

namespace App\Http\Controllers\Games;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Services\DeepLTranslationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class GameDescriptionController extends Controller
{
    /**
     * Traducciones nuevas (llamadas reales a DeepL) por usuario y día. El límite por
     * minuto de la ruta no bastaba: cualquier cuenta podía recorrer el catálogo
     * compartido y gastar la cuota mensual de DeepL (500.000 caracteres en el plan
     * gratuito) para todos. Lo ya traducido no cuenta.
     */
    public const DAILY_TRANSLATIONS = 100;

    public function __construct(private readonly DeepLTranslationService $translator) {}

    /**
     * La sinopsis de un juego, para el modal de detalle. Va aparte de las listas
     * (GameResource/PlayResource no la llevan): era el 55 % de GET /api/games y
     * solo se lee al abrir un juego. El catálogo es compartido entre usuarios y
     * la sinopsis es contenido público de BGG, así que no depende de quién pregunte.
     */
    public function show(Game $game): JsonResponse
    {
        return response()->json([
            'description' => $game->description,
            'description_es' => $game->description_es,
        ]);
    }

    /**
     * Translates a game's own description to Spanish, on demand - games is
     * a catalog shared across every user, so this only ever needs to run
     * once per game total, not once per user who happens to own it.
     * Idempotent: an already-translated game skips DeepL entirely and just
     * echoes description_es back, same response shape either way so the
     * frontend doesn't need to know which case it got.
     */
    public function translate(Request $request, Game $game): JsonResponse
    {
        if ($game->description_es === null && $game->description !== null) {
            $key = 'deepl-daily|'.$request->user()->getAuthIdentifier();
            abort_if(RateLimiter::tooManyAttempts($key, self::DAILY_TRANSLATIONS), 429, __('games.translate_daily_limit'));
            RateLimiter::hit($key, 86_400);

            $translated = $this->translator->translateToSpanish($game->description);

            if ($translated !== null) {
                $game->update(['description_es' => $translated]);
            } else {
                // No se ha traducido nada (DeepL caído o sin cuota): no gasta una de las del día.
                RateLimiter::decrement($key, 86_400);
            }
        }

        return response()->json(['description_es' => $game->description_es]);
    }
}
