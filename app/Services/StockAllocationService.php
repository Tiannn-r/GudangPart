<?php

namespace App\Services;

use App\Enums\PartTahap;
use App\Models\ApiIdempotencyKey;
use App\Models\Part;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StockAllocationService
{
    public function __construct(
        private readonly PartQueryService $partQuery
    ) {
    }

    /**
     * Klaim stok Tersedia (tahap = Tersedia, penanda IS NULL) untuk produk manual_api.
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

        $requestHash = hash('sha256', json_encode([
            'mode' => $mode,
            'part_code' => $partCode,
            'qty' => $qty,
            'serial_numbers' => $serialNumbers,
        ]));

        $response = DB::transaction(function () use ($product, $idempotencyKey, $mode, $partCode, $qty, $serialNumbers, $requestHash) {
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
                            'message' => 'Idempotency-Key sudah digunakan dengan payload berbeda.',
                        ],
                    ];
                }

                return [
                    'status' => $existingKey->response_status,
                    'body' => $existingKey->response_body,
                ];
            }

            $part = Part::where('product_id', $product->id)
                ->where('code', $partCode)
                ->first();

            if ($part === null) {
                return [
                    'status' => 422,
                    'body' => [
                        'ok' => false,
                        'message' => "Part {$partCode} tidak ditemukan pada produk {$product->code}.",
                    ],
                ];
            }

            if ($mode === 'fifo') {
                $units = PartUnit::where('product_id', $product->id)
                    ->where('part_id', $part->id)
                    ->where('tahap', PartTahap::Tersedia->value)
                    ->whereNull('penanda')
                    ->orderBy('id', 'asc')
                    ->limit($qty)
                    ->lockForUpdate()
                    ->get();

                if ($units->count() < $qty) {
                    return [
                        'status' => 422,
                        'body' => [
                            'ok' => false,
                            'message' => "Stok tersedia tidak cukup untuk Part {$partCode}. Diminta {$qty}, tersedia {$units->count()}.",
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
                            'message' => 'Daftar serial_numbers wajib diisi pada mode explicit.',
                        ],
                    ];
                }

                $units = PartUnit::where('product_id', $product->id)
                    ->where('part_id', $part->id)
                    ->whereIn('sn', $serialNumbers)
                    ->lockForUpdate()
                    ->get();

                $foundSns = $units->pluck('sn')->all();
                $missing = array_values(array_diff($serialNumbers, $foundSns));
                if (!empty($missing)) {
                    return [
                        'status' => 422,
                        'body' => [
                            'ok' => false,
                            'message' => 'Sebagian serial_number tidak ditemukan.',
                            'missing_serial_numbers' => $missing,
                        ],
                    ];
                }

                $unavailable = $units->filter(
                    fn (PartUnit $u) => $u->tahap !== PartTahap::Tersedia || $u->penanda !== null
                )->values();

                if ($unavailable->isNotEmpty()) {
                    return [
                        'status' => 422,
                        'body' => [
                            'ok' => false,
                            'message' => 'Sebagian serial_number tidak dalam tahap Tersedia.',
                            'unavailable_serial_numbers' => $unavailable->pluck('sn')->all(),
                        ],
                    ];
                }
            }

            $now = now();
            $allocatedList = [];

            foreach ($units as $unit) {
                $unit->update([
                    'tahap' => PartTahap::DiTray,
                    'last_event_at' => $now,
                ]);

                PartStatusLog::create([
                    'part_unit_id' => $unit->id,
                    'tahap' => PartTahap::DiTray,
                    'penanda' => $unit->penanda,
                    'set_code' => $unit->set_code,
                    'wo_number' => $unit->wo_number,
                    'occurred_at' => $now,
                    'source' => 'api',
                    'event_uuid' => (string) Str::uuid(),
                ]);

                $allocatedList[] = [
                    'id' => $unit->id,
                    'sn' => $unit->sn,
                    'part_code' => $part->code,
                    'tahap' => PartTahap::DiTray->value,
                    'maker_id' => $unit->maker_id,
                ];
            }

            $result = [
                'status' => 200,
                'body' => [
                    'ok' => true,
                    'product_code' => $product->code,
                    'allocated_count' => count($allocatedList),
                    'units' => $allocatedList,
                ],
            ];

            ApiIdempotencyKey::create([
                'product_id' => $product->id,
                'endpoint' => 'stock/allocate',
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'response_status' => $result['status'],
                'response_body' => $result['body'],
            ]);

            return $result;
        });

        if ($response['status'] === 200) {
            $this->partQuery->clearKpiCache();
        }

        return $response;
    }

    /**
     * @param array<int, mixed> $raw
     * @return array<int, string>
     */
    private function normalizeSerialNumbers(array $raw): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($sn) => strtoupper(trim((string) $sn)),
            $raw
        ))));
    }
}
