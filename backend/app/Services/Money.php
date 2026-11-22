<?php

namespace App\Services;

/**
 * Money helpers. All amounts are stored as DECIMAL(15,2) and calculated in integer cents
 * so that sums and splits always match to the last paisa.
 */
final class Money
{
    public static function cents(string|int|float|null $value): int
    {
        return (int) round(((float) ($value ?? 0)) * 100);
    }

    public static function fmt(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /**
     * Split $total cents by weights using the largest-remainder method, so the parts always add up to $total.
     *
     * @param  array<int|string, int|float>  $weights
     * @return array<int|string, int>
     */
    public static function allocate(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        $result = array_fill_keys(array_keys($weights), 0);
        if ($sum <= 0 || $total === 0) {
            return $result;
        }

        $sign = $total < 0 ? -1 : 1;
        $abs = abs($total);
        $remainders = [];
        $given = 0;
        foreach ($weights as $key => $weight) {
            $exact = $abs * $weight / $sum;
            $floor = (int) floor($exact);
            $result[$key] = $floor;
            $remainders[$key] = $exact - $floor;
            $given += $floor;
        }

        arsort($remainders);
        $left = $abs - $given;
        foreach (array_keys($remainders) as $key) {
            if ($left <= 0) {
                break;
            }
            $result[$key]++;
            $left--;
        }

        return array_map(fn (int $v) => $v * $sign, $result);
    }
}
