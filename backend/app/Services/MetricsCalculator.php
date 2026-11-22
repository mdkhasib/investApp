<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * One calculator for every position, individual or a member's slice of a group, so the numbers always agree.
 *
 * An "event" is ['date' => CarbonInterface, 'kind' => string, 'cents' => int] where kind is one of
 * invest | profit | principal | bonus | writeoff and cents is positive (a profit event can be negative for expenses).
 */
class MetricsCalculator
{
    /**
     * @param  array<int, array{date: CarbonInterface, kind: string, cents: int}>  $events
     * @param  array<int, array{date: CarbonInterface, cents: int}>  $expected  expected profit rows from the schedule
     * @return array<string, mixed>
     */
    public function fromEvents(
        array $events,
        array $expected,
        CarbonInterface $start,
        ?CarbonInterface $today = null,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
    ): array {
        $today = $today ? Carbon::instance($today)->startOfDay() : Carbon::today();
        $asOf = ($to && Carbon::instance($to)->lt($today)) ? Carbon::instance($to)->endOfDay() : $today->copy()->endOfDay();
        $from = $from ? Carbon::instance($from)->startOfDay() : null;

        $sum = ['invest' => 0, 'profit' => 0, 'principal' => 0, 'bonus' => 0, 'writeoff' => 0];
        $period = ['profit' => 0, 'principal' => 0, 'bonus' => 0];
        $monthProfit = 0;
        $flows = [];

        foreach ($events as $e) {
            $d = Carbon::instance($e['date']);
            if ($d->gt($asOf)) {
                continue;
            }
            $sum[$e['kind']] += $e['cents'];
            if (isset($period[$e['kind']]) && (! $from || $d->gte($from))) {
                $period[$e['kind']] += $e['cents'];
            }
            if ($e['kind'] === 'profit' && $d->isSameMonth($asOf)) {
                $monthProfit += $e['cents'];
            }
            $flows[] = [$d, ($e['kind'] === 'invest' ? -1 : 1) * $e['cents'] / 100];
        }

        $invested = $sum['invest'];
        $outstanding = max(0, $invested - $sum['principal'] - $sum['writeoff']);
        $expectedToDate = 0;
        foreach ($expected as $x) {
            $d = Carbon::instance($x['date']);
            if ($d->lte($asOf) && (! $from || $d->gte($from))) {
                $expectedToDate += $x['cents'];
            }
        }

        $months = max(1, (int) floor(Carbon::instance($start)->floatDiffInMonths($asOf)));
        $roi = $invested > 0 ? $period['profit'] / $invested * 100 : 0.0;

        $xirr = null;
        if ($invested > 0) {
            $xf = $flows;
            if ($outstanding > 0) {
                $xf[] = [$asOf->copy()->startOfDay(), $outstanding / 100];
            }
            $x = Xirr::compute($xf);
            $xirr = $x === null ? null : round($x * 100, 2);
        }

        return [
            'total_invested' => Money::fmt($invested),
            'total_profit' => Money::fmt($period['profit']),
            'profit_all_time' => Money::fmt($sum['profit']),
            'other_income' => Money::fmt($period['bonus']),
            'principal_returned' => Money::fmt($sum['principal']),
            'written_off' => Money::fmt($sum['writeoff']),
            'outstanding_principal' => Money::fmt($outstanding),
            'roi_percent' => round($roi, 2),
            'profit_this_month' => Money::fmt($monthProfit),
            'monthly_return_percent' => $outstanding > 0 ? round($monthProfit / $outstanding * 100, 2) : 0.0,
            'months_running' => $months,
            'avg_monthly_return_percent' => round($roi / $months, 2),
            'expected_profit' => Money::fmt($expectedToDate),
            'shortfall' => Money::fmt(max(0, $expectedToDate - $period['profit'])),
            'payback_progress_percent' => $invested > 0 ? round(($sum['profit'] + $sum['principal']) / $invested * 100, 2) : 0.0,
            'xirr_percent' => $xirr,
            // raw cents for aggregation by the portfolio service
            '_cents' => [
                'invested' => $invested,
                'profit' => $period['profit'],
                'principal' => $sum['principal'],
                'writeoff' => $sum['writeoff'],
                'outstanding' => $outstanding,
                'month_profit' => $monthProfit,
                'expected' => $expectedToDate,
            ],
        ];
    }
}
