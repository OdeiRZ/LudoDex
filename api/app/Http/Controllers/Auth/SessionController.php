<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Los dispositivos con la sesión abierta: cada inicio de sesión es un token de 120 días, y hasta
 * ahora la única forma de cerrar la de un móvil perdido era cambiar la contraseña.
 */
class SessionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $current = $request->user()->currentAccessToken()->getKey();

        $sessions = $this->activeTokens($request)
            ->get()
            ->sortByDesc(fn (PersonalAccessToken $token) => $token->last_used_at ?? $token->created_at)
            ->map(fn (PersonalAccessToken $token) => [
                'id' => $token->getKey(),
                'device_name' => $token->name,
                'last_used_at' => ($token->last_used_at ?? $token->created_at)?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
                'current' => $token->getKey() === $current,
            ])
            ->values();

        return response()->json(['data' => $sessions]);
    }

    public function destroy(Request $request, int $id): Response
    {
        // La de otra persona y la que ya no existe contestan igual.
        abort_if($request->user()->tokens()->whereKey($id)->delete() === 0, 404);

        return response()->noContent();
    }

    /** Todas menos la que hace la petición. */
    public function destroyOthers(Request $request): Response
    {
        $request->user()->tokens()->whereKeyNot($request->user()->currentAccessToken()->getKey())->delete();

        return response()->noContent();
    }

    /**
     * @return MorphMany<PersonalAccessToken, User>
     */
    private function activeTokens(Request $request): MorphMany
    {
        return $request->user()->tokens()
            ->where('created_at', '>=', now()->subMinutes((int) config('sanctum.expiration')));
    }
}
