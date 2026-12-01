<?php

namespace App\Services;

use App\Models\ApiIdempotencyKey;
use App\Models\Part;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StockAllocationService
{
    /**
     * Alokasi / klaim stok Gudang bebas (Tersedia & allocated_product_id IS NULL) ke Produk.
     * Mendukung mode 'fifo' (qty) dan 'explicit' (serial_numbers) dengan row-level locking dan Idempotency-Key.
     *
     * @param array<string, mixed> $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    public function allocate(Product $product, string $idempotencyKey, array $payload): array
    {
        $mode = (string) $payload['mode'];
        $partCode = trim((string) $payload['part_code']);
        $qty = $mode === 'fifo' ? (int) $payload['qty'] : null;
        $serialNumbers = $mode === 'explicit'
            ? $this->normalizeSerialNumbers($payload['serial_numbers'] ?? [])
            : [];

        $canonicalPayload = [
            'mode' => $mode,
            'part_code' => $partCode,
            'qty' => $qty,
            'serial_numbers' => $serialNumbers,
        ];
        $requestHash = hash('sha256', json_encode($canonicalPayload));

        return DB::transaction(function () use ($product, $idempotencyKey, $mode, $partCode, $qty, $serialNumbers, $requestHash) {
            $existingKey = ApiIdempotencyKey::where('product_id', $product->id)
                ->where('endpoint', 'stock/allocate')
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existingKey !== null) {
                if ($existingKey->request_hash !== $requestHash) {
                    return [
                        'status' => 409,
                        'body' => [
                            'ok' => false,
                            'message' => 'Idempotency-Key sudah pernah digunakan untuk payload permintaan yang berbeda.',
                        ],
                    ];
                }

                return [
                    'status' => $existingKey->response_status,
                    'body' => $existingKey->response_body,
                ];
            }

            $part = Part::where('part_code', $partCode)->first();
            if ($part === null) {
                return [
                    'status' => 422,
                    'body' => [
                        'ok' => false,
                        'message' => "Part {$partCode} tidak ditemukan.",
                    ],
                ];
            }

            if ($mode === 'fifo') {
                $units = PartUnit::where('part_id', $part->id)
                    ->where('status', PartUnit::STATUS_TERSEDIA)
                    ->whereNull('allocated_product_id')
                    ->orderByRaw('CASE WHEN production_date IS NULL THEN 1 ELSE 0 END ASC')
                    ->orderBy('production_date', 'asc')
                    ->orderBy('id', 'asc')
                    ->limit($qty)
                    ->lockForUpdate()
                    ->get();

                if ($units->count() < $qty) {
                    return [
                        'status' => 422,
                        'body' => [
                            'ok' => false,
                            'message' => "Stok tersedia tidak mencukupi untuk Part {$partCode}. Diminta {$qty}, tersedia {$units->count()}.",
                            'available_count' => $units->count(),
                        ],
                    ];
                }
            } else {
                if (empty($serialNumbers)) {
                    return [
                        'status' => 422,
                        'body' => [
                            'ok' => false,
                            'message' => 'Daftar serial_numbers tidak boleh kosong pada mode explicit.',
                        ],
                    ];
                }

                $unitsBySn = PartUnit::where('part_id', $part->id)
                    ->whereIn('serial_number', $serialNumbers)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('serial_number');

                $unavailable = [];
                $selectedUnits = collect();
                foreach ($serialNumbers as $sn) {
                    $unit = $unitsBySn->get($sn);
                    if (
                        $unit === null
                        || $unit->status !== PartUnit::STATUS_TERSEDIA
                        || $unit->allocated_product_id !== null
                    ) {
                        $unavailable[] = [
                            'serial_number' => $sn,
                            'reason' => $unit === null
                                ? 'NOT_FOUND'
                                : ($unit->allocated_product_id !== null ? 'ALREADY_ALLOCATED' : "STATUS_{$unit->status}"),
                        ];
                        continue;
                    }
                    $selectedUnits->push($unit);
                }

                if (!empty($unavailable)) {
                    return [
                        'status' => 422,
                        'body' => [
                            'ok' => false,
                            'message' => 'Sebagian SN tidak tersedia atau sudah dialokasikan ke produk lain.',
                            'unavailable_serial_numbers' => $unavailable,
                        ],
                    ];
                }

                $units = $selectedUnits;
            }

            $now = now();
            $unitIds = $units->pluck('id')->all();

            PartUnit::whereIn('id', $unitIds)->update([
                'allocated_product_id' => $product->id,
                'last_event_at' => $now,
                'updated_at' => $now,
            ]);

            $logRows = [];
            foreach ($units as $unit) {
                $logRows[] = [
                    'event_uuid' => (string) Str::uuid(),
                    'event_type' => 'stock_allocated',
                    'product_id' => $product->id,
                    'part_unit_id' => $unit->id,
                    'assembled_set_id' => null,
                    'old_status' => $unit->status,
                    'new_status' => $unit->status,
                    'changed_at' => $now,
                    'meta' => json_encode([
                        'mode' => $mode,
                        'idempotency_key' => $idempotencyKey,
                        'part_code' => $part->part_code,
                        'serial_number' => $unit->serial_number,
                    ]),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (!empty($logRows)) {
                PartStatusLog::insert($logRows);
            }

            $responseBody = [
                'ok' => true,
                'product_code' => $product->code,
                'part_code' => $part->part_code,
                'mode' => $mode,
                'allocated_count' => $units->count(),
                'units' => $units->map(fn (PartUnit $u) => [
                    'id' => $u->id,
                    'serial_number' => $u->serial_number,
                    'production_date' => $u->production_date?->toDateString(),
                    'maker_id' => $u->maker_id,
                    'shift_id' => $u->shift_id,
                    'status' => $u->status,
                ])->values()->all(),
            ];

            ApiIdempotencyKey::create([
                'product_id' => $product->id,
                'idempotency_key' => $idempotencyKey,
                'endpoint' => 'stock/allocate',
                'request_hash' => $requestHash,
                'response_status' => 200,
                'response_body' => $responseBody,
            ]);

            return [
                'status' => 200,
                'body' => $responseBody,
            ];
        });
    }

    /**
     * @param array<int, mixed> $serialNumbers
     * @return array<int, string>
     */
    private function normalizeSerialNumbers(array $serialNumbers): array
    {
        $cleaned = array_values(array_unique(array_filter(array_map(
            fn ($sn) => trim((string) $sn),
            $serialNumbers
        ), fn ($sn) => $sn !== '')));

        sort($cleaned);

        return $cleaned;
    }
}
