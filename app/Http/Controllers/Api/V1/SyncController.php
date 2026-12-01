<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\EventSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    public function __construct(
        private readonly EventSyncService $syncService
    ) {
    }

    /**
     * POST /api/v1/sync/events
     * Menerima batch maksimal 150 event dari Outbox Final Assy.
     */
    public function syncEvents(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'events' => ['required', 'array', 'min:1', 'max:150'],
            'events.*' => ['required', 'array'],
        ]);

        /** @var Product $product */
        $product = $request->user();

        $result = $this->syncService->syncBatch($product, $validated['events']);

        return response()->json([
            'ok' => empty($result['failed']),
            'product_code' => $product->code,
            'processed_uuids' => $result['processed_uuids'],
            'duplicate_uuids' => $result['duplicate_uuids'],
            'failed' => $result['failed'],
        ], 200);
    }
}
