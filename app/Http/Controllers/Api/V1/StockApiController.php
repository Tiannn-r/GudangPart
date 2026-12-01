<?php

namespace App\Http\Controllers\Api\V1;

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
     * Daftar stok berstatus Tersedia yang belum dialokasikan ke produk manapun.
     */
    public function available(Request $request): JsonResponse
    {
        $perPage = min(200, max(1, (int) $request->integer('per_page', 50)));

        $query = PartUnit::query()
            ->with([
                'part:id,part_code,name,is_composite',
                'maker:id,code,name,category',
                'shift:id,code,name',
            ])
            ->where('status', PartUnit::STATUS_TERSEDIA)
            ->whereNull('allocated_product_id');

        if ($partCode = trim((string) $request->input('part_code', ''))) {
            $query->whereHas('part', fn ($q) => $q->where('part_code', $partCode));
        }

        if ($makerId = $request->input('maker_id')) {
            $query->where('maker_id', (int) $makerId);
        }

        if ($shiftId = $request->input('shift_id')) {
            $query->where('shift_id', (int) $shiftId);
        }

        if ($prodDate = trim((string) $request->input('production_date', ''))) {
            $query->whereDate('production_date', $prodDate);
        }

        if ($sn = trim((string) $request->input('sn', ''))) {
            // Prefix search agar tetap memanfaatkan index serial_number di MariaDB
            $query->where('serial_number', 'like', $sn . '%');
        }

        $paginated = $query
            ->orderByRaw('CASE WHEN production_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('production_date', 'asc')
            ->orderBy('id', 'asc')
            ->simplePaginate($perPage);

        return response()->json([
            'ok' => true,
            'data' => collect($paginated->items())->map(fn (PartUnit $unit) => [
                'id' => $unit->id,
                'part_code' => $unit->part?->part_code,
                'part_name' => $unit->part?->name,
                'serial_number' => $unit->serial_number,
                'status' => $unit->status,
                'production_date' => $unit->production_date?->toDateString(),
                'maker' => $unit->maker ? [
                    'id' => $unit->maker->id,
                    'code' => $unit->maker->code,
                    'name' => $unit->maker->name,
                ] : null,
                'shift' => $unit->shift ? [
                    'id' => $unit->shift->id,
                    'code' => $unit->shift->code,
                    'name' => $unit->shift->name,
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
     * Klaim/alokasi stok Gudang ke produk pemilik token Sanctum (mode fifo atau explicit).
     */
    public function allocate(Request $request): JsonResponse
    {
        $idempotencyKey = trim((string) $request->header('Idempotency-Key', ''));
        if ($idempotencyKey === '') {
            return response()->json([
                'ok' => false,
                'message' => 'Header Idempotency-Key wajib disertakan.',
            ], 400);
        }

        $validated = $request->validate([
            'mode' => ['required', 'in:fifo,explicit'],
            'part_code' => ['required', 'string', 'max:30'],
            'qty' => ['required_if:mode,fifo', 'nullable', 'integer', 'min:1', 'max:500'],
            'serial_numbers' => ['required_if:mode,explicit', 'nullable', 'array', 'min:1', 'max:500'],
            'serial_numbers.*' => ['required', 'string', 'max:100'],
        ]);

        /** @var Product $product */
        $product = $request->user();

        $result = $this->allocationService->allocate($product, $idempotencyKey, $validated);

        return response()->json($result['body'], $result['status']);
    }
}
