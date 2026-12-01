<?php

namespace App\Services;

use App\Models\Shift;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use InvalidArgumentException;

class ShiftHelper
{
    /**
     * Definisi jam shift standar pabrik (WIB / Asia/Jakarta):
     * - Shift 1: 06:00 - 14:00
     * - Shift 2: 14:00 - 22:30
     * - Shift 3: 22:00 - 06:30 (lintas hari)
     */
    private const SHIFT_SCHEDULES = [
        Shift::CODE_SHIFT_1 => [
            'name' => 'Shift 1',
            'start' => '06:00:00',
            'end' => '14:00:00',
            'crosses_midnight' => false,
        ],
        Shift::CODE_SHIFT_2 => [
            'name' => 'Shift 2',
            'start' => '14:00:00',
            'end' => '22:30:00',
            'crosses_midnight' => false,
        ],
        Shift::CODE_SHIFT_3 => [
            'name' => 'Shift 3',
            'start' => '22:00:00',
            'end' => '06:30:00',
            'crosses_midnight' => true,
        ],
    ];

    /**
     * Resolusi konteks shift saat ini untuk form input (termasuk deteksi jam overlap 30 menit).
     *
     * @return array{
     *     evaluated_at: string,
     *     is_overlap: bool,
     *     overlap_message: ?string,
     *     recommended_shift_code: string,
     *     recommended_production_date: string,
     *     candidates: array<int, array{
     *         shift_code: string,
     *         shift_name: string,
     *         production_date: string,
     *         window: string,
     *         label: string,
     *         is_recommended: bool
     *     }>
     * }
     */
    public function resolveShiftContext(?CarbonInterface $moment = null): array
    {
        $now = ($moment ? Carbon::instance($moment) : now())->copy();
        $seconds = $this->secondsSinceMidnight($now);

        $today = $now->toDateString();
        $yesterday = $now->copy()->subDay()->toDateString();

        // Overlap pagi 06:00:00 - 06:30:00 (Shift 3 kemarin vs Shift 1 hari ini)
        if ($seconds >= $this->toSeconds(6, 0, 0) && $seconds <= $this->toSeconds(6, 30, 0)) {
            $candidates = [
                $this->formatCandidate(Shift::CODE_SHIFT_3, $yesterday, false),
                $this->formatCandidate(Shift::CODE_SHIFT_1, $today, true),
            ];

            return [
                'evaluated_at' => $now->toIso8601String(),
                'is_overlap' => true,
                'overlap_message' => 'Jam overlap (06:00–06:30): konfirmasi apakah batch ini milik Shift 3 kemarin atau Shift 1 hari ini.',
                'recommended_shift_code' => Shift::CODE_SHIFT_1,
                'recommended_production_date' => $today,
                'candidates' => $candidates,
            ];
        }

        // Overlap malam 22:00:00 - 22:30:00 (Shift 2 hari ini vs Shift 3 hari ini)
        if ($seconds >= $this->toSeconds(22, 0, 0) && $seconds <= $this->toSeconds(22, 30, 0)) {
            $candidates = [
                $this->formatCandidate(Shift::CODE_SHIFT_2, $today, false),
                $this->formatCandidate(Shift::CODE_SHIFT_3, $today, true),
            ];

            return [
                'evaluated_at' => $now->toIso8601String(),
                'is_overlap' => true,
                'overlap_message' => 'Jam overlap (22:00–22:30): konfirmasi apakah batch ini milik Shift 2 atau Shift 3 hari ini.',
                'recommended_shift_code' => Shift::CODE_SHIFT_3,
                'recommended_production_date' => $today,
                'candidates' => $candidates,
            ];
        }

        // Di luar jam overlap
        if ($seconds > $this->toSeconds(6, 30, 0) && $seconds < $this->toSeconds(14, 0, 0)) {
            $shiftCode = Shift::CODE_SHIFT_1;
            $productionDate = $today;
        } elseif ($seconds >= $this->toSeconds(14, 0, 0) && $seconds < $this->toSeconds(22, 0, 0)) {
            $shiftCode = Shift::CODE_SHIFT_2;
            $productionDate = $today;
        } elseif ($seconds > $this->toSeconds(22, 30, 0)) {
            $shiftCode = Shift::CODE_SHIFT_3;
            $productionDate = $today;
        } else {
            // 00:00:00 - 05:59:59 -> Shift 3 yang dimulai kemarin
            $shiftCode = Shift::CODE_SHIFT_3;
            $productionDate = $yesterday;
        }

        return [
            'evaluated_at' => $now->toIso8601String(),
            'is_overlap' => false,
            'overlap_message' => null,
            'recommended_shift_code' => $shiftCode,
            'recommended_production_date' => $productionDate,
            'candidates' => [
                $this->formatCandidate($shiftCode, $productionDate, true),
            ],
        ];
    }

    /**
     * Hitung production_date (Y-m-d) untuk shift terpilih.
     * Mendukung override manual tanggal untuk rekap admin.
     */
    public function resolveProductionDate(
        string $shiftCode,
        ?CarbonInterface $moment = null,
        ?string $manualProductionDate = null
    ): string {
        if (!array_key_exists($shiftCode, self::SHIFT_SCHEDULES)) {
            throw new InvalidArgumentException("Kode shift tidak dikenal: {$shiftCode}");
        }

        if ($manualProductionDate !== null && trim($manualProductionDate) !== '') {
            $parsed = Carbon::createFromFormat('!Y-m-d', trim($manualProductionDate));
            if ($parsed === false || $parsed->format('Y-m-d') !== trim($manualProductionDate)) {
                throw new InvalidArgumentException("Format tanggal produksi manual harus Y-m-d: {$manualProductionDate}");
            }

            return $parsed->toDateString();
        }

        $now = ($moment ? Carbon::instance($moment) : now())->copy();

        if ($shiftCode === Shift::CODE_SHIFT_3) {
            $seconds = $this->secondsSinceMidnight($now);
            // Input 00:00 - 06:30 (atau sebelum 12:00 pada pagi hari) terhitung tanggal mulai shift kemarin
            if ($seconds <= $this->toSeconds(6, 30, 0)) {
                return $now->copy()->subDay()->toDateString();
            }
        }

        return $now->toDateString();
    }

    /**
     * Cek apakah waktu berada di jendela overlap 30 menit (06:00-06:30 atau 22:00-22:30).
     */
    public function isOverlapWindow(?CarbonInterface $moment = null): bool
    {
        $now = ($moment ? Carbon::instance($moment) : now())->copy();
        $seconds = $this->secondsSinceMidnight($now);

        return ($seconds >= $this->toSeconds(6, 0, 0) && $seconds <= $this->toSeconds(6, 30, 0))
            || ($seconds >= $this->toSeconds(22, 0, 0) && $seconds <= $this->toSeconds(22, 30, 0));
    }

    /**
     * Validasi apakah sebuah shift memang sedang aktif pada jam tertentu.
     */
    public function isValidShiftAt(string $shiftCode, ?CarbonInterface $moment = null): bool
    {
        if (!array_key_exists($shiftCode, self::SHIFT_SCHEDULES)) {
            return false;
        }

        $now = ($moment ? Carbon::instance($moment) : now())->copy();
        $seconds = $this->secondsSinceMidnight($now);

        return match ($shiftCode) {
            Shift::CODE_SHIFT_1 => $seconds >= $this->toSeconds(6, 0, 0) && $seconds < $this->toSeconds(14, 0, 0),
            Shift::CODE_SHIFT_2 => $seconds >= $this->toSeconds(14, 0, 0) && $seconds <= $this->toSeconds(22, 30, 0),
            Shift::CODE_SHIFT_3 => $seconds >= $this->toSeconds(22, 0, 0) || $seconds <= $this->toSeconds(6, 30, 0),
            default => false,
        };
    }

    /**
     * @return array{
     *     shift_code: string,
     *     shift_name: string,
     *     production_date: string,
     *     window: string,
     *     label: string,
     *     is_recommended: bool
     * }
     */
    private function formatCandidate(string $shiftCode, string $productionDate, bool $isRecommended): array
    {
        $meta = self::SHIFT_SCHEDULES[$shiftCode];
        $window = substr($meta['start'], 0, 5) . '–' . substr($meta['end'], 0, 5);

        return [
            'shift_code' => $shiftCode,
            'shift_name' => $meta['name'],
            'production_date' => $productionDate,
            'window' => $window,
            'label' => "{$meta['name']} ({$window}) — Tgl Kerja: {$productionDate}",
            'is_recommended' => $isRecommended,
        ];
    }

    private function secondsSinceMidnight(CarbonInterface $moment): int
    {
        return ($moment->hour * 3600) + ($moment->minute * 60) + $moment->second;
    }

    private function toSeconds(int $hour, int $minute, int $second): int
    {
        return ($hour * 3600) + ($minute * 60) + $second;
    }
}
