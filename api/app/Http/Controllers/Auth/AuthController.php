<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => Hash::make($request->validated('password')),
        ]);

        // Caught broadly and only logged, not left to propagate - same
        // reasoning as FriendshipService::sendRequest(): the account is
        // already created at this point, so a mail transport failure here
        // must never turn an already-successful registration into an error
        // response, with no way for the user to tell their account had
        // actually been created.
        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            Log::warning('Registration verification email failed to send', [
                'user_id' => $user->id,
                'exception' => $e->getMessage(),
            ]);
        }

        $user->rememberLocale(app()->getLocale());
        $token = $user->createToken($request->validated('device_name'))->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        // lower(): cuentas antiguas guardadas con mayúsculas (la migración las pasa a minúsculas
        // salvo que haya dos que solo difieran en eso).
        $user = User::whereRaw('lower(email) = ?', [$request->validated('email')])->first();

        // Con un email que no existe también se calcula un hash: si no, la respuesta llega antes y
        // el tiempo delata qué emails están registrados.
        $hash = $user === null ? Hash::make(Str::random(32)) : $user->password;

        if (! Hash::check($request->validated('password'), $hash) || $user === null) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        // Los tokens caducados no sirven para nada y se quedaban en la tabla para siempre (no hay
        // planificador en Render que corra sanctum:prune-expired): se borran aquí, los de esta persona.
        $user->tokens()->where('created_at', '<', now()->subMinutes((int) config('sanctum.expiration')))->delete();

        $user->rememberLocale(app()->getLocale());
        $token = $user->createToken($request->validated('device_name'))->plainTextToken;

        return response()->json([
            'user' => $user,
            'token' => $token,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(status: 204);
    }
}
