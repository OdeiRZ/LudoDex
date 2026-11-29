<?php

namespace App\Http\Requests\Concerns;

/**
 * El email se guarda y se compara en minúsculas y sin espacios: en PostgreSQL `Ana@x.com` y
 * `ana@x.com` eran cuentas distintas (dos cuentas para un mismo buzón, y quien se registró con
 * mayúscula no podía entrar ni recuperar la contraseña escribiéndola en minúscula).
 */
trait NormalizesEmail
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }
}
