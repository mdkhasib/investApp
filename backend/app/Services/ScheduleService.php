<?php

namespace App\Services;

use App\Models\GroupLedger;
use App\Models\Investment;
use App\Models\PaymentSchedule;
use App\Models\Transaction;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Builds the payment schedule from the deal terms, links received payments to schedule rows
 * and keeps each row's status (upcoming / paid / partial / late / overdue / missed) current.
 */
class ScheduleService
{
    /** Days overdue after which a row is called "missed". */
    public const MISSED_AFTER_DAYS = 30;

    public function dueDate(CarbonInterface $start, int $monthsAhead, int $paymentDay): Carbon
    {
        $base = Carbon::instance($start)->startOfMonth()->addMonthsNoOverflow($monthsAhead);
        $day = max(1, min($paymentDay ?: $start->day, $base->daysInMonth));

        return $base->day($day)->startOfDay();
    }

    /** Principal of an investment = every "investment" payment (individual) or the member pool (group). */
    public function principalCents(Investment $inv): int
    {
        if ($inv->type === 'group') {
            return (int) Money::cents($inv->group->members()->where('status', 'accepted')->sum('contribution'));
        }

        return Money::cents(Transaction::where('investment_id', $inv->id)->where('type', 'investment')->sum('amount'));
    }

    /**
     * Rebuild the schedule from the terms; for individual deals the recorded payments are re-linked in date order.
     */
    public function rebuild(Investment $inv): void
    {
        $inv->loadMissing('terms');
        PaymentSchedule::where('investment_id', $inv->id)->delete();
        $this->generate($inv);

        if ($inv->type === 'individual') {
            Transaction::where('investment_id', $inv->id)->update(['schedule_id' => null]);
            Transaction::where('investment_id', $inv->id)
                ->whereIn('type', ['profit', 'principal_return'])
                ->orderBy('paid_on')->orderBy('id')->get()
                ->each(function (Transaction $t) use ($inv) {
                    $t->schedule_id = $this->match($inv, $t->type, Money::cents($t->amount), $t->paid_on);
                    $t->save();
                });
        }
        $this->refresh($inv);
    }

    public function generate(Investment $inv): void
    {
        $terms = $inv->terms;
        if (! $terms) {
            return;
        }
        $principal = $this->principalCents($inv);
        $n = max(1, (int) $inv->duration_months);
        $day = (int) $inv->payment_day;
        $rows = [];

        $monthly = function (int $profitCents) use ($inv, $n, $day, $principal, &$rows) {
            for ($k = 1; $k <= $n; $k++) {
                $isLast = $k === $n;
                $rows[] = [
                    'due' => $this->dueDate($inv->start_date, $k, $day),
                    'profit' => $profitCents,
                    'principal' => $isLast ? $principal : 0,
                ];
            }
        };

        switch ($terms->deal_type) {
            case 'fixed_percent':
                $monthly((int) round($principal * (float) $terms->rate_percent / 100));
                break;
            case 'fixed_amount':
                $monthly(Money::cents($terms->fixed_amount));
                break;
            case 'profit_share':
                // Variable: only an estimate is known, and only if the investor gave an expected business profit.
                $monthly((int) round(Money::cents($terms->expected_monthly_profit) * (float) $terms->rate_percent / 100));
                break;
            case 'lump_sum':
                $rows[] = [
                    'due' => $this->dueDate($inv->start_date, $n, $day),
                    'profit' => max(0, Money::cents($terms->maturity_amount) - $principal),
                    'principal' => $principal,
                ];
                break;
            case 'installment':
                $count = max(1, (int) ($terms->installments ?: $n));
                $total = Money::cents($terms->maturity_amount) ?: $principal;
                $parts = Money::allocate($total, array_fill(0, $count, 1));
                $princParts = Money::allocate($principal, array_fill(0, $count, 1));
                for ($k = 1; $k <= $count; $k++) {
                    $rows[] = [
                        'due' => $this->dueDate($inv->start_date, $k, $day),
                        'profit' => max(0, $parts[$k - 1] - $princParts[$k - 1]),
                        'principal' => $princParts[$k - 1],
                    ];
                }
                break;
        }

        foreach ($rows as $i => $r) {
            PaymentSchedule::create([
                'investment_id' => $inv->id,
                'seq' => $i + 1,
                'due_date' => $r['due'],
                'expected_profit' => Money::fmt($r['profit']),
                'expected_principal' => Money::fmt($r['principal']),
                'expected_amount' => Money::fmt($r['profit'] + $r['principal']),
            ]);
        }
    }

    /**
     * Choose the schedule row a new profit / principal payment belongs to.
     */
    public function match(Investment $inv, string $type, int $cents, CarbonInterface $date): ?int
    {
        $kind = $type === 'principal_return' ? 'expected_principal' : 'expected_profit';
        $rows = PaymentSchedule::where('investment_id', $inv->id)->orderBy('due_date')->orderBy('seq')->get();

        foreach ($rows as $row) {
            if (Money::cents($row->$kind) > 0 && Money::cents($row->received_amount) < Money::cents($row->expected_amount)) {
                return $row->id;
            }
        }
        // Variable (profit-share) rows have no expected amount: attach to the nearest due date.
        $variable = $rows->filter(fn ($r) => Money::cents($r->expected_amount) === 0);
        if ($variable->isNotEmpty() && $type === 'profit') {
            return $variable->sortBy(fn ($r) => abs($r->due_date->diffInDays($date, false)))->first()->id;
        }

        return null;
    }

    /** Recompute received amounts and statuses for every row of an investment. */
    public function refresh(Investment $inv, ?CarbonInterface $today = null): void
    {
        $today = ($today ? Carbon::instance($today) : Carbon::today())->startOfDay();
        foreach (PaymentSchedule::where('investment_id', $inv->id)->get() as $row) {
            $this->refreshRow($row, $today);
        }
    }

    public function refreshRow(PaymentSchedule $row, Carbon $today): PaymentSchedule
    {
        $tx = Transaction::where('schedule_id', $row->id)->whereIn('type', ['profit', 'principal_return']);
        $received = Money::cents($tx->sum('amount'));
        $last = $tx->max('paid_on');

        $ledger = GroupLedger::where('schedule_id', $row->id)->whereIn('type', ['profit', 'principal_return'])->get();
        foreach ($ledger as $entry) {
            $received += ($entry->reverses_id ? -1 : 1) * Money::cents($entry->amount);
            if (! $entry->reverses_id && (! $last || $entry->entry_date->gt($last))) {
                $last = $entry->entry_date;
            }
        }

        $expected = Money::cents($row->expected_amount);
        $due = $row->due_date->copy()->startOfDay();
        $lastPaid = $last ? Carbon::parse($last)->startOfDay() : null;

        if ($received > 0 && ($expected === 0 || $received >= $expected)) {
            $status = ($lastPaid && $lastPaid->gt($due)) ? 'late' : 'paid';
        } elseif ($received > 0) {
            $status = 'partial';
        } elseif ($due->lt($today)) {
            $status = $due->diffInDays($today) > self::MISSED_AFTER_DAYS ? 'missed' : 'overdue';
        } else {
            $status = 'upcoming';
        }

        $row->forceFill([
            'received_amount' => Money::fmt(max(0, $received)),
            'last_paid_on' => $lastPaid,
            'status' => $status,
        ])->save();

        return $row;
    }
}
