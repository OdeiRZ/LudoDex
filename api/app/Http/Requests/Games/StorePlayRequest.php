<?php

namespace App\Http\Requests\Games;

use Illuminate\Foundation\Http\FormRequest;

class StorePlayRequest extends FormRequest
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
            // Solo al crearla: cambiar de juego una partida es apuntar otra.
            ...($this->isMethod('POST') ? ['game_id' => ['required', 'ulid', 'exists:games,id']] : []),
            // Hasta mañana en UTC: en Canadá o Nueva Zelanda "hoy" no es el mismo día que aquí.
            'played_at' => ['required', 'date_format:Y-m-d', 'after:1950-01-01', 'before_or_equal:tomorrow'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:99'],
            'duration_minutes' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:6000'],
        ];
    }
}
