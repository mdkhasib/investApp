<?php

namespace App\Services;

use App\Models\Business;
use App\Models\PaymentSchedule;
use App\Models\RiskScore;
use Carbon\Carbon;

/**
 * Automatic risk score (0-100, higher = safer). Weights follow the plan:
 * payment track record 35, verified negative reports 25, documents 15, average rating 15, time in business 10.
 */
class RiskService
{
    public const WEIGHTS = ['payment' => 0.35, 'negative' => 0.25, 'documents' => 0.15, 'rating' => 0.15, 'history' => 0.10];

    public static function level(float $score): string
    {
        return match (true) {
            $score >= 80 => 'low',
            $score >= 60 => 'medium',
            $score >= 40 => 'high',
            default => 'very_high',
        };
    }

    public function recalculate(Business $b): RiskScore
    {
        $dataPoints = 0;

        // 1. Anonymous payment track record from every investor tracking this business.
        $rows = PaymentSchedule::whereHas('investment', fn ($q) => $q->where('business_id', $b->id))
            ->where('due_date', '<=', Carbon::today())
            ->where('expected_amount', '>', 0)
            ->get(['status']);
        $total = $rows->count();
        $onTime = $rows->where('status', 'paid')->count();
        $payment = $total >= 3 ? $onTime / $total * 100 : 50.0;
        $dataPoints += $total >= 3 ? 1 : 0;

        // 2. Verified negative reports (approved negative / warning reviews).
        $negatives = $b->approvedReviews()->where('type', 'negative')->count();
        $warnings = $b->approvedReviews()->where('type', 'warning')->count();
        $negative = max(0, 100 - $negatives * 20 - $warnings * 25);
        $dataPoints += ($negatives + $warnings) > 0 ? 1 : 0;

        // 3. Document verification: licence, TIN, address, ownership - 25 points each.
        $verifiedTypes = $b->documents()->where('status', 'verified')->pluck('type')->unique();
        $documents = count(array_intersect(['trade_license', 'tin', 'address', 'ownership'], $verifiedTypes->all())) * 25;
        $dataPoints += $documents > 0 ? 1 : 0;

        // 4. Average verified overall rating.
        $avg = $b->approvedReviews()->avg('rating_overall');
        $rating = $avg ? ($avg / 5) * 100 : 50.0;
        $dataPoints += $avg ? 1 : 0;

        // 5. Time in business.
        $years = (int) $b->years_in_operation;
        $history = min(100, $years / 10 * 100);
        $dataPoints += $years > 0 ? 1 : 0;

        $factors = [
            'payment' => ['value' => round($payment, 1), 'weight' => 35, 'on_time' => $onTime, 'total' => $total],
            'negative' => ['value' => round($negative, 1), 'weight' => 25, 'negative' => $negatives, 'warnings' => $warnings],
            'documents' => ['value' => round($documents, 1), 'weight' => 15, 'verified' => $verifiedTypes->values()->all()],
            'rating' => ['value' => round($rating, 1), 'weight' => 15, 'average' => $avg ? round($avg, 2) : null],
            'history' => ['value' => round($history, 1), 'weight' => 10, 'years' => $years],
        ];
        $score = 0.0;
        foreach (self::WEIGHTS as $key => $w) {
            $score += $factors[$key]['value'] * $w;
        }
        $score = round($score, 2);
        $level = $dataPoints === 0 ? 'unrated' : self::level($score);

        $b->forceFill(['risk_score' => $score, 'risk_level' => $level])->save();

        return RiskScore::create(['business_id' => $b->id, 'score' => $score, 'level' => $level, 'factors' => $factors]);
    }
}
