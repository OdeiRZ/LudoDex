<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\DeleteAccountRequest;
use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Models\User;
use App\Services\Bgg\BggClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class ProfileController extends Controller
{
    public function __construct(private readonly BggClient $bggClient) {}

    /**
     * Borra la cuenta y todo lo suyo: colección, partidas, enlaces, amistades y bloqueos caen por
     * las claves foráneas en cascada; los tokens se revocan antes.
     */
    public function destroy(DeleteAccountRequest $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            $user->delete();
        });

        return response()->noContent();
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $bggUsername = $request->validated('bgg_username');
        $newEmail = $request->validated('email');
        $emailChanged = $newEmail !== mb_strtolower($user->email);

        $attributes = [
            'name' => $request->validated('name'),
            'email' => $newEmail,
            'bgg_username' => $bggUsername,
            // ?? false (not just $user->discoverable) because a model
            // instance that never got the DB default re-fetched into its
            // in-memory attributes (e.g. straight after
            // User::factory()->create() with no explicit value) reads as
            // null here, not false - and this column is NOT NULL.
            'discoverable' => $request->validated('discoverable', $user->discoverable ?? false),
            // Same ?? fallback reasoning as discoverable above, but ??
            // true - defaults to true (see the users migration), not false.
            'share_activity' => $request->validated('share_activity', $user->share_activity ?? true),
            // Same reasoning, also defaults to true.
            'interaction_feedback_enabled' => $request->validated(
                'interaction_feedback_enabled',
                $user->interaction_feedback_enabled ?? true,
            ),
        ];

        // Best-effort: a BGG lookup failure (no token yet, unknown username,
        // BGG unreachable) never blocks saving the rest of the profile - the
        // avatar is a nice-to-have, not something worth failing the request
        // over. Only re-fetched when the username actually changed, so
        // saving the rest of the profile repeatedly doesn't hammer BGG.
        if (filled($bggUsername) && $bggUsername !== $user->bgg_username) {
            $attributes['avatar_url'] = $this->bggClient->fetchUserAvatar($bggUsername);
        } elseif (blank($bggUsername)) {
            $attributes['avatar_url'] = null;
        }

        // Una sola escritura: con el email nuevo se anula también la verificación. En dos
        // pasos, una caída entre ambos dejaba el email nuevo marcado como verificado.
        $user->forceFill($emailChanged ? [...$attributes, 'email_verified_at' => null] : $attributes)->save();

        // Hallazgo de una auditoría de seguridad: cambiar el email dejaba
        // email_verified_at intacto, así que la cuenta quedaba con una
        // dirección nueva marcada como "verificada" sin haberla confirmado
        // nunca - la nueva dirección podría ni siquiera pertenecer a quien
        // hizo el cambio. Laravel resetea esto por convención al cambiar
        // el email (ver MustVerifyEmail), pero email_verified_at no está
        // (ni debe estar) en $fillable, así que no basta con meterlo en
        // $attributes de arriba - update() lo ignoraría en silencio.
        // forceFill() lo salta explícitamente, sin abrir esa columna a
        // asignación en masa desde ningún otro sitio.
        if ($emailChanged) {

            // Caught broadly and only logged, not left to propagate - same
            // reasoning as FriendshipService::sendRequest(): the profile
            // update is already saved at this point, so a mail transport
            // failure here must never turn an already-successful save into
            // an error response.
            try {
                $user->sendEmailVerificationNotification();
            } catch (\Throwable $e) {
                Log::warning('Profile email-change verification email failed to send', [
                    'user_id' => $user->id,
                    'exception' => $e->getMessage(),
                ]);
            }
        }

        return response()->json(['user' => $user]);
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->update(['password' => Hash::make($request->validated('password'))]);

        // Revoke every OTHER token - tokens last 120 days (see
        // config/sanctum.php), so a stolen token must stop working once
        // the legitimate owner changes their password. The token making
        // THIS request is deliberately kept alive, so changing your own
        // password doesn't log out the session you're using right now.
        $currentToken = $user->currentAccessToken();
        $user->tokens()
            ->when($currentToken, fn ($query) => $query->where('id', '!=', $currentToken->id))
            ->delete();

        return response()->json(status: 204);
    }
}
