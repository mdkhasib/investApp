<?php

namespace App\Services;

use Carbon\CarbonInterface;

/**
 * XIRR: the annualised return that uses the exact date of every cash flow, so it stays accurate
 * when payments are late or uneven.
 */
final class Xirr
{
    /**
     * @param  array<int, array{0: CarbonInterface, 1: float}>  $flows  [date, amount] (negative = money out)
     * @return float|null annual rate as a fraction (0.42 = 42%), null when it cannot be solved
     */
    public static function compute(array $flows): ?float
    {
        if (count($flows) < 2) {
            return null;
        }
        $hasNeg = false;
        $hasPos = false;
        foreach ($flows as [, $amt]) {
            $hasNeg = $hasNeg || $amt < 0;
            $hasPos = $hasPos || $amt > 0;
        }
        if (! $hasNeg || ! $hasPos) {
            return null;
        }

        usort($flows, fn ($a, $b) => $a[0]->getTimestamp() <=> $b[0]->getTimestamp());
        $t0 = $flows[0][0];
        $years = array_map(fn ($f) => $t0->diffInDays($f[0], false) / 365.0, $flows);

        $npv = function (float $rate) use ($flows, $years): float {
            $sum = 0.0;
            foreach ($flows as $i => [, $amt]) {
                $sum += $amt / pow(1 + $rate, $years[$i]);
            }

            return $sum;
        };

        // Bisection on a wide bracket is slower than Newton but never diverges.
        $lo = -0.9999;
        $hi = 1000.0;
        $fLo = $npv($lo);
        $fHi = $npv($hi);
        if ($fLo * $fHi > 0) {
            return null;
        }
        for ($i = 0; $i < 200; $i++) {
            $mid = ($lo + $hi) / 2;
            $fMid = $npv($mid);
            if (abs($fMid) < 1e-7 || ($hi - $lo) < 1e-10) {
                return $mid;
            }
            if ($fLo * $fMid < 0) {
                $hi = $mid;
            } else {
                $lo = $mid;
                $fLo = $fMid;
            }
        }

        return ($lo + $hi) / 2;
    }
}
