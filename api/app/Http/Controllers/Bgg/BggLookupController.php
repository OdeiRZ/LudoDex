<?php

namespace App\Http\Controllers\Bgg;

use App\Http\Controllers\Controller;
use App\Services\Bgg\BggClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BggLookupController extends Controller
{
    public function __construct(private readonly BggClient $client) {}

    /** Juegos de BGG por nombre, para el formulario: antes había que conocer el id numérico. */
    public function search(Request $request): JsonResponse
    {
        $request->validate(['query' => ['required', 'string', 'min:2', 'max:100']]);

        $result = $this->client->searchGames($request->string('query')->toString());

        if ($result['status'] === 'error') {
            return response()->json(['message' => $result['message']], 422);
        }

        return response()->json(['data' => $result['games']]);
    }

    public function show(int $bggId): JsonResponse
    {
        $result = $this->client->fetchGameByBggId($bggId);

        if ($result['status'] === 'error') {
            return response()->json(['message' => $result['message']], 422);
        }

        return response()->json(['data' => $result['game']]);
    }
}
