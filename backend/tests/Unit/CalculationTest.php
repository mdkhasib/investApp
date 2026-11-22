<?php

namespace Tests\Unit;

use App\Services\MetricsCalculator;
use App\Services\Money;
use App\Services\RiskService;
use App\Services\Xirr;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class CalculationTest extends TestCase
{
    public function test_allocate_always_adds_up_to_the_total(): void
    {
        $parts = Money::allocate(10001, ['a' => 3, 'b' => 3, 'c' => 3]);
        $this->assertSame(10001, array_sum($parts));

        $negative = Money::allocate(-200, ['a' => 300000, 'b' => 200000, 'c' => 200000, 'd' => 150000, 'e' => 150000]);
        $this->assertSame(-200, array_sum($negative));
    }

    public function test_worked_example_shares_and_payouts(): void
    {
        // 38,000 net split by contributions 3,00,000 / 2,00,000 / 2,00,000 / 1,50,000 / 1,50,000.
        $parts = Money::allocate(3800000, [300000, 200000, 200000, 150000, 150000]);
        $this->assertSame([1140000, 760000, 760000, 570000, 570000], $parts);
    }

    public function test_xirr_matches_compound_return(): void
    {
        $start = Carbon::create(2025, 1, 1);
        $flows = [[$start, -200000.0]];
        for ($k = 1; $k <= 12; $k++) {
            $flows[] = [$start->copy()->addMonthsNoOverflow($k), 6000.0 + ($k === 12 ? 200000.0 : 0.0)];
        }
        $x = Xirr::compute($flows);
        $this->assertEqualsWithDelta(0.4258, $x, 0.02); // ~ (1.03)^12 - 1
        $this->assertNull(Xirr::compute([[$start, -100.0]]));
    }

    public function test_metrics_follow_the_formulas(): void
    {
        $start = Carbon::create(2026, 1, 5);
        $events = [
            ['date' => $start, 'kind' => 'invest', 'cents' => 20000000],
            ['date' => Carbon::create(2026, 2, 5), 'kind' => 'profit', 'cents' => 600000],
            ['date' => Carbon::create(2026, 3, 5), 'kind' => 'profit', 'cents' => 600000],
            ['date' => Carbon::create(2026, 3, 20), 'kind' => 'principal', 'cents' => 5000000],
        ];
        $expected = [
            ['date' => Carbon::create(2026, 2, 5), 'cents' => 600000],
            ['date' => Carbon::create(2026, 3, 5), 'cents' => 600000],
            ['date' => Carbon::create(2026, 4, 5), 'cents' => 600000],
        ];
        $m = (new MetricsCalculator)->fromEvents($events, $expected, $start, Carbon::create(2026, 4, 10));

        $this->assertSame('200000.00', $m['total_invested']);
        $this->assertSame('12000.00', $m['total_profit']);
        $this->assertSame('50000.00', $m['principal_returned']);
        $this->assertSame('150000.00', $m['outstanding_principal']);   // P - principal - write-offs
        $this->assertSame(6.0, $m['roi_percent']);                     // 12,000 / 2,00,000
        $this->assertSame('18000.00', $m['expected_profit']);
        $this->assertSame('6000.00', $m['shortfall']);                 // expected - actual
        $this->assertSame(31.0, $m['payback_progress_percent']);       // (12,000 + 50,000) / 2,00,000
        $this->assertSame(2.0, $m['avg_monthly_return_percent']);      // ROI 6% over 3 months
        $this->assertNotNull($m['xirr_percent']);
    }

    public function test_risk_levels(): void
    {
        $this->assertSame('low', RiskService::level(80));
        $this->assertSame('medium', RiskService::level(79.9));
        $this->assertSame('medium', RiskService::level(60));
        $this->assertSame('high', RiskService::level(59));
        $this->assertSame('high', RiskService::level(40));
        $this->assertSame('very_high', RiskService::level(39.99));
    }
}
