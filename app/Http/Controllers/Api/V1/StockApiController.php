<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PartTahap;
use App\Http\Controllers\Controller;
use App\Models\PartUnit;
use App\Models\Product;
use App\Services\StockAllocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockApiController extends Controller
{
    public function __construct(
        private readonly StockAllocationService $allocationService
    ) {
    }

    /**
     * GET /api/v1/stock/available
     */
    public function available(Request $request): JsonResponse
    {
        /** @var Product $product */
        $product = $request->user();
        $perPage = min(200, max(1, (int) $request->integer('per_page', 50)));

        $query = PartUnit::query()
            ->with([
                'part:id,code,name,is_composite',
                'maker:id,name',
            ])
            ->where('product_id', $product->id)
            ->where('tahap', PartTahap::Tersedia->value)
            ->whereNull('penanda');

        if ($partCode = trim((string) $request->input('part_code', ''))) {
            $query->whereHas('part', fn ($q) => $q->where('code', $partCode));
        }

        if ($makerId = $request->input('maker_id')) {
            $query->where('maker_id', (int) $makerId);
        }

        if ($sn = trim((string) $request->input('sn', ''))) {
            $query->where('sn', 'like', strtoupper($sn) . '%');
        }

        $paginated = $query
            ->orderBy('id', 'asc')
            ->simplePaginate($perPage);

        return response()->json([
            'ok' => true,
            'data' => collect($paginated->items())->map(fn (PartUnit $unit) => [
                'id' => $unit->id,
                'part_code' => $unit->part?->code,
                'part_name' => $unit->part?->name,
                'sn' => $unit->sn,
                'tahap' => $unit->tahap?->value,
                'penanda' => $unit->penanda?->value,
                'maker' => $unit->maker ? [
                    'id' => $unit->maker->id,
                    'name' => $unit->maker->name,
                ] : null,
            ])->values()->all(),
            'pagination' => [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'has_more' => $paginated->hasMorePages(),
            ],
        ]);
    }

    /**
     * POST /api/v1/stock/allocate
     */
    public function allocate(Request $request): JsonResponse
    {
        /** @var Product $product */
        $product = $request->user();

        if ($product->isFaPull()) {
            return response()->json([
                'ok' => false,
                'message' => "Produk {$product->code} menggunakan mode fa_pull dan menolak alokasi API.",
            ], 409);
        }

        $idempotencyKey = trim((string) $request->header('Idempotency-Key', ''));
        if ($idempotencyKey === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Header Idempotency-Key wajib diisi.',
            ], 400);
        }

        $validated = $request->validate([
            'mode' => ['required', 'in:fifo,explicit'],
            'part_code' => ['required', 'string', 'max:30'],
            'qty' => ['required_if:mode,fifo', 'nullable', 'integer', 'min:1', 'max:500'],
            'serial_numbers' => ['required_if:mode,explicit', 'nullable', 'array', 'min:1', 'max:500'],
            'serial_numbers.*' => ['required', 'string', 'max:100'],
        ]);

        $result = $this->allocationService->allocate($product, $idempotencyKey, $validated);

        return response()->json($result['body'], $result['status']);
    }
}
