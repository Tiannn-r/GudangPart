<?php

namespace Tests\Unit;

use App\Models\Shift;
use App\Services\ShiftHelper;
use Carbon\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class ShiftHelperTest extends TestCase
{
    private ShiftHelper $helper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->helper = new ShiftHelper();
    }

    public function test_shift_1_normal_window_resolves_today(): void
    {
        $moment = Carbon::parse('2026-12-01 08:30:00', 'Asia/Jakarta');
        $context = $this->helper->resolveShiftContext($moment);

        $this->assertFalse($context['is_overlap']);
        $this->assertSame(Shift::CODE_SHIFT_1, $context['recommended_shift_code']);
        $this->assertSame('2026-12-01', $context['recommended_production_date']);
        $this->assertCount(1, $context['candidates']);
    }

    public function test_shift_2_normal_window_resolves_today(): void
    {
        $moment = Carbon::parse('2026-12-01 16:45:00', 'Asia/Jakarta');
        $context = $this->helper->resolveShiftContext($moment);

        $this->assertFalse($context['is_overlap']);
        $this->assertSame(Shift::CODE_SHIFT_2, $context['recommended_shift_code']);
        $this->assertSame('2026-12-01', $context['recommended_production_date']);
        $this->assertCount(1, $context['candidates']);
    }

    public function test_shift_3_before_midnight_resolves_today(): void
    {
        $moment = Carbon::parse('2026-12-01 23:15:00', 'Asia/Jakarta');
        $context = $this->helper->resolveShiftContext($moment);

        $this->assertFalse($context['is_overlap']);
        $this->assertSame(Shift::CODE_SHIFT_3, $context['recommended_shift_code']);
        $this->assertSame('2026-12-01', $context['recommended_production_date']);
    }

    public function test_shift_3_after_midnight_resolves_yesterday_production_date(): void
    {
        $moment = Carbon::parse('2026-12-01 02:15:00', 'Asia/Jakarta');
        $context = $this->helper->resolveShiftContext($moment);

        $this->assertFalse($context['is_overlap']);
        $this->assertSame(Shift::CODE_SHIFT_3, $context['recommended_shift_code']);
        $this->assertSame('2026-11-30', $context['recommended_production_date']);
        $this->assertSame('2026-11-30', $this->helper->resolveProductionDate(Shift::CODE_SHIFT_3, $moment));
    }

    public function test_morning_overlap_window_offers_shift_3_yesterday_and_shift_1_today(): void
    {
        foreach (['2026-12-01 06:00:00', '2026-12-01 06:15:00', '2026-12-01 06:30:00'] as $ts) {
            $moment = Carbon::parse($ts, 'Asia/Jakarta');
            $context = $this->helper->resolveShiftContext($moment);

            $this->assertTrue($context['is_overlap'], "Expected overlap at {$ts}");
            $this->assertTrue($this->helper->isOverlapWindow($moment));
            $this->assertCount(2, $context['candidates']);

            $byCode = collect($context['candidates'])->keyBy('shift_code');
            $this->assertSame('2026-11-30', $byCode[Shift::CODE_SHIFT_3]['production_date']);
            $this->assertSame('2026-12-01', $byCode[Shift::CODE_SHIFT_1]['production_date']);

            $this->assertSame('2026-11-30', $this->helper->resolveProductionDate(Shift::CODE_SHIFT_3, $moment));
            $this->assertSame('2026-12-01', $this->helper->resolveProductionDate(Shift::CODE_SHIFT_1, $moment));
        }
    }

    public function test_night_overlap_window_offers_shift_2_and_shift_3_today(): void
    {
        foreach (['2026-12-01 22:00:00', '2026-12-01 22:20:00', '2026-12-01 22:30:00'] as $ts) {
            $moment = Carbon::parse($ts, 'Asia/Jakarta');
            $context = $this->helper->resolveShiftContext($moment);

            $this->assertTrue($context['is_overlap'], "Expected overlap at {$ts}");
            $this->assertTrue($this->helper->isOverlapWindow($moment));
            $this->assertCount(2, $context['candidates']);

            $byCode = collect($context['candidates'])->keyBy('shift_code');
            $this->assertSame('2026-12-01', $byCode[Shift::CODE_SHIFT_2]['production_date']);
            $this->assertSame('2026-12-01', $byCode[Shift::CODE_SHIFT_3]['production_date']);
        }
    }

    public function test_manual_production_date_overrides_auto_calculation_for_admin_recap(): void
    {
        $moment = Carbon::parse('2026-12-01 03:00:00', 'Asia/Jakarta');

        $resolved = $this->helper->resolveProductionDate(
            Shift::CODE_SHIFT_3,
            $moment,
            '2026-11-25'
        );

        $this->assertSame('2026-11-25', $resolved);
    }

    public function test_is_valid_shift_at_handles_normal_and_overlap_boundaries(): void
    {
        $morningOverlap = Carbon::parse('2026-12-01 06:15:00', 'Asia/Jakarta');
        $this->assertTrue($this->helper->isValidShiftAt(Shift::CODE_SHIFT_3, $morningOverlap));
        $this->assertTrue($this->helper->isValidShiftAt(Shift::CODE_SHIFT_1, $morningOverlap));
        $this->assertFalse($this->helper->isValidShiftAt(Shift::CODE_SHIFT_2, $morningOverlap));

        $nightOverlap = Carbon::parse('2026-12-01 22:15:00', 'Asia/Jakarta');
        $this->assertTrue($this->helper->isValidShiftAt(Shift::CODE_SHIFT_2, $nightOverlap));
        $this->assertTrue($this->helper->isValidShiftAt(Shift::CODE_SHIFT_3, $nightOverlap));
        $this->assertFalse($this->helper->isValidShiftAt(Shift::CODE_SHIFT_1, $nightOverlap));
    }

    public function test_invalid_shift_code_or_manual_date_throws_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->helper->resolveProductionDate('SHIFT_99');
    }

    public function test_invalid_manual_date_format_throws_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->helper->resolveProductionDate(Shift::CODE_SHIFT_1, now(), '01-12-2026');
    }
}
