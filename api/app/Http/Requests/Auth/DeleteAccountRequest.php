<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class DeleteAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Con solo el token (120 días) no se debe poder borrar una cuenta.
            'current_password' => ['required', 'string', 'current_password:sanctum'],
        ];
    }
}
