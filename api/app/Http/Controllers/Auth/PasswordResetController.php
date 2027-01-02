<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

class PasswordResetController extends Controller
{
    /**
     * Misma respuesta exista o no ese email (Password::INVALID_USER) o
     * aunque se haya pedido hace muy poco (Password::RESET_THROTTLED) -
     * hallazgo de una auditoría de seguridad: devolver un mensaje distinto
     * según el estado permitía enumerar qué emails están registrados
     * probando este endpoint repetidamente. Password::sendResetLink() ya
     * se encarga por su cuenta de no enviar nada cuando el usuario no
     * existe, así que ignorar aquí su estado no cambia el comportamiento
     * real, solo lo que ve quien hace la petición. Mismo arreglo ya
     * aplicado en MIRA_MarketLens.
     *
     * Lo mismo si el correo no sale: solo se intenta enviar cuando la cuenta
     * existe, así que el 500 de un fallo de envío también la delataba. Queda en
     * el registro de errores.
     */
    public function sendResetLink(ForgotPasswordRequest $request): JsonResponse
    {
        try {
            Password::sendResetLink($request->only('email'));
        } catch (Throwable $e) {
            report($e);
        }

        return response()->json(['message' => __(Password::RESET_LINK_SENT)]);
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill(['password' => Hash::make($password)])->save();

                // Revoke every existing token - tokens last 120 days (see
                // config/sanctum.php), and a password reset is often the
                // recovery step after a real or suspected compromise, so a
                // stolen token must stop working here rather than staying
                // valid forever. No "current token" to preserve: this
                // request isn't authenticated at all (it's the public
                // reset-link flow), so there's nothing to keep alive.
                $user->tokens()->delete();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            // "Usuario no encontrado" y "token inválido" daban mensajes distintos
            // y permitían saber qué emails están registrados (sendResetLink()
            // ya evita justo eso): ambos casos dicen lo mismo.
            $status = $status === Password::INVALID_USER ? Password::INVALID_TOKEN : $status;

            throw ValidationException::withMessages(['email' => [__($status)]]);
        }

        return response()->json(['message' => __($status)]);
    }
}
