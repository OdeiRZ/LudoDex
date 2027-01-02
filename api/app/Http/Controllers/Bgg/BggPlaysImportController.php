<?php

namespace App\Http\Controllers\Bgg;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bgg\StorePlaysImportRequest;
use App\Services\Bgg\BggPlaysImportService;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class BggPlaysImportController extends Controller
{
    private const MAX_CONCURRENT = 2;

    /** Un poco más que el límite de 300 s de la importación. */
    private const LOCK_SECONDS = 330;

    public function __construct(private readonly BggPlaysImportService $importService) {}

    private function acquireSlot(): ?Lock
    {
        foreach (range(1, self::MAX_CONCURRENT) as $number) {
            $lock = Cache::lock('bgg-plays-slot-'.$number, self::LOCK_SECONDS);

            if ($lock->get()) {
                return $lock;
            }
        }

        return null;
    }

    public function store(StorePlaysImportRequest $request): JsonResponse
    {
        // Cada importación ocupa un trabajador del servidor (PHP integrado, 4 en total) hasta 5
        // minutos: sin tope, unas pocas cuentas a la vez dejaban toda la API sin responder. Una por
        // persona y, entre todas, como mucho MAX_CONCURRENT.
        $userLock = Cache::lock('bgg-plays-user-'.$request->user()->id, self::LOCK_SECONDS);

        if (! $userLock->get()) {
            return response()->json(['message' => __('bgg.import_already_running')], 429);
        }

        $slot = $this->acquireSlot();

        if ($slot === null) {
            $userLock->release();

            return response()->json(['message' => __('bgg.import_busy')], 503);
        }

        try {
            $result = $this->importService->import(
                $request->validated('bgg_username'),
                $request->user(),
                $request->boolean('full'),
            );
        } finally {
            $slot->release();
            $userLock->release();
        }

        if ($result['status'] === 'error') {
            return response()->json(['message' => $result['message']], 422);
        }

        return response()->json(['data' => [
            'imported_count' => $result['imported_count'],
            'removed_count' => $result['removed_count'],
            'complete' => $result['complete'],
        ]]);
    }
}
