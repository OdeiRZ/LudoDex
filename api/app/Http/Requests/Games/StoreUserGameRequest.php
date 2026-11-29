<?php

namespace App\Http\Requests\Games;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserGameRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'image_url' => ['nullable', 'url', 'starts_with:https://', 'max:255'],
            'bgg_id' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'year_published' => ['nullable', 'integer', 'min:1', 'max:'.(date('Y') + 1)],
            'min_age' => ['nullable', 'string', 'max:20'],
            'bgg_rank' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'rating' => ['nullable', 'numeric', 'min:0', 'max:10'],
            'min_players' => ['nullable', 'integer', 'min:1', 'max:99'],
            'max_players' => ['nullable', 'integer', 'min:1', 'max:99', Rule::when($this->filled('min_players'), 'gte:min_players')],
            'min_playtime_minutes' => ['nullable', 'integer', 'min:1', 'max:32767'],
            'max_playtime_minutes' => ['nullable', 'integer', 'min:1', 'max:32767', Rule::when($this->filled('min_playtime_minutes'), 'gte:min_playtime_minutes')],
            'weight' => ['nullable', 'numeric', 'min:1', 'max:5'],
            'is_cooperative' => ['boolean'],
            'is_competitive' => ['boolean'],
            'has_campaign' => ['boolean'],
            'base_game_id' => ['nullable', 'ulid', 'exists:games,id'],

            'mechanics' => ['array', 'max:30'],
            'mechanics.*' => ['string', 'max:255'],
            'categories' => ['array', 'max:30'],
            'categories.*' => ['string', 'max:255'],

            'status' => ['required', Rule::in(['owned', 'wishlist'])],
        ];
    }
}
