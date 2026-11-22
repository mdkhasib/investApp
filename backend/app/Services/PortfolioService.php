<?php

namespace App\Services;

use App\Models\GroupMember;
use App\Models\Investment;
use App\Models\User;
use Carbon\Carbon;

/**
 * The combined portfolio: the user's individual investments plus their share of every group project.
 */
class PortfolioService
{
    public function __construct(
        private MetricsCalculator $metrics,
        private GroupService $groups,
        private ScheduleService $schedule,
    ) {}

    /** Fiscal year runs July to June and is named by the year it ends in: 2026 = 1 Jul 2025 - 30 Jun 2026. */
    public static function fiscalRange(int $year): array
    {
        return [Carbon::create($year - 1, 7, 1)->startOfDay(), Carbon::create($year, 6, 30)->endOfDay()];
    }

    /**
     * Events + expected rows + schedule rows for a single investment of the user.
     *
     * @return array<string, mixed>
     */
    public function individualPosition(Investment $inv): array
    {
        $map = ['investment' => 'invest', 'profit' => 'profit', 'principal_return' => 'principal', 'penalty_bonus' => 'bonus', 'loss_writeoff' => 'writeoff'];
        $events = $inv->transactions()->get()->map(fn ($t) => [
            'date' => $t->paid_on, 'kind' => $map[$t->type], 'cents' => Money::cents($t->amount),
        ])->all();
        $rows = $inv->schedule()->get();

        return [
            'kind' => 'individual',
            'inv' => $inv,
            'share' => 100.0,
            'events' => $events,
            'expected' => $rows->map(fn ($r) => ['date' => $r->due_date, 'cents' => Money::cents($r->expected_profit)])->all(),
            'rows' => $rows,
            'scale' => 1.0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function groupPosition(GroupMember $member): array
    {
        $group = $member->group;
        $inv = $group->investment()->first();
        $share = $this->groups->currentSharePercent($group, $member);

        return [
            'kind' => 'group',
            'inv' => $inv,
            'group' => $group,
            'member' => $member,
            'share' => $share,
            'events' => $this->groups->memberEvents($group, $member),
            'expected' => $this->groups->memberExpected($group, $share),
            'rows' => $inv ? $inv->schedule()->get() : collect(),
            'scale' => $share / 100,
        ];
    }

    /**
     * @param  array<string, mixed>  $f  from, to, type, investment_id, fiscal_year
     * @return array<string, mixed>
     */
    public function build(User $user, array $f = []): array
    {
        $from = ! empty($f['from']) ? Carbon::parse($f['from']) : null;
        $to = ! empty($f['to']) ? Carbon::parse($f['to']) : null;
        if (! empty($f['fiscal_year'])) {
            [$from, $to] = self::fiscalRange((int) $f['fiscal_year']);
        }
        $type = $f['type'] ?? 'all';
        $only = ! empty($f['investment_id']) ? (int) $f['investment_id'] : null;

        $positions = [];
        if ($type !== 'group') {
            $q = Investment::where('user_id', $user->id)->where('type', 'individual');
            foreach ($q->with(['business', 'terms'])->get() as $inv) {
                $positions[] = $this->individualPosition($inv);
            }
        }
        if ($type !== 'individual') {
            $members = GroupMember::where('user_id', $user->id)->where('status', 'accepted')->with('group')->get();
            foreach ($members as $m) {
                $positions[] = $this->groupPosition($m);
            }
        }
        if ($only) {
            $positions = array_values(array_filter($positions, fn ($p) => $p['inv'] && $p['inv']->id === $only));
        }

        $today = Carbon::today();
        $items = [];
        $allEvents = [];
        $allExpected = [];
        $start = null;
        $overdue = [];
        $upcoming = [];
        $monthly = [];
        $exposure = 0;

        foreach ($positions as $p) {
            /** @var Investment|null $inv */
            $inv = $p['inv'];
            if (! $inv) {
                continue;
            }
            $m = $this->metrics->fromEvents($p['events'], $p['expected'], $inv->start_date, $today, $from, $to);
            $risk = $inv->business?->effectiveRiskLevel();
            $c = $m['_cents'];
            if (in_array($risk, ['high', 'very_high'], true)) {
                $exposure += $c['outstanding'];
            }
            $items[] = [
                'kind' => $p['kind'],
                'investment_id' => $inv->id,
                'group_id' => $inv->group_id,
                'title' => $inv->title,
                'business' => $inv->business ? ['id' => $inv->business->id, 'name' => $inv->business->name, 'risk_level' => $risk] : null,
                'share_percent' => round($p['share'], 4),
                'start_date' => $inv->start_date->toDateString(),
                'status' => $inv->status,
                'metrics' => $this->publicMetrics($m),
                '_invested' => $c['invested'],
            ];
            $allEvents = array_merge($allEvents, $p['events']);
            $allExpected = array_merge($allExpected, $p['expected']);
            $start = $start && $start->lt($inv->start_date) ? $start : $inv->start_date;

            foreach ($p['events'] as $e) {
                if ($e['kind'] === 'profit' && (! $from || $e['date']->gte($from)) && (! $to || $e['date']->lte($to))) {
                    $k = $e['date']->format('Y-m');
                    $monthly[$k]['actual'] = ($monthly[$k]['actual'] ?? 0) + $e['cents'];
                }
            }
            foreach ($p['expected'] as $e) {
                if ($e['date']->lte($today) && (! $from || $e['date']->gte($from)) && (! $to || $e['date']->lte($to))) {
                    $k = $e['date']->format('Y-m');
                    $monthly[$k]['expected'] = ($monthly[$k]['expected'] ?? 0) + $e['cents'];
                }
            }

            foreach ($p['rows'] as $r) {
                $this->schedule->refreshRow($r, $today);
                $expected = (int) round(Money::cents($r->expected_amount) * $p['scale']);
                $received = (int) round(Money::cents($r->received_amount) * $p['scale']);
                $row = [
                    'investment_id' => $inv->id,
                    'group_id' => $inv->group_id,
                    'title' => $inv->title,
                    'kind' => $p['kind'],
                    'due_date' => $r->due_date->toDateString(),
                    'expected_amount' => Money::fmt($expected),
                    'received_amount' => Money::fmt($received),
                    'status' => $r->status,
                ];
                if (in_array($r->status, ['overdue', 'missed'], true) && $inv->status === 'active') {
                    $overdue[] = $row + ['days_overdue' => (int) $r->due_date->diffInDays($today)];
                }
                if (in_array($r->status, ['upcoming', 'partial'], true) && $r->due_date->between($today, $today->copy()->addDays(30)) && $inv->status === 'active') {
                    $upcoming[] = $row + ['days_left' => (int) $today->diffInDays($r->due_date)];
                }
            }
        }

        $totals = $this->metrics->fromEvents($allEvents, $allExpected, $start ?? $today, $today, $from, $to);
        $totalInvested = array_sum(array_column($items, '_invested'));
        $allocation = [];
        $byType = ['individual' => 0, 'group' => 0];
        foreach ($items as &$it) {
            $pct = $totalInvested > 0 ? round($it['_invested'] / $totalInvested * 100, 2) : 0.0;
            $it['allocation_percent'] = $pct;
            $byType[$it['kind']] += $it['_invested'];
            $allocation[] = ['title' => $it['title'], 'kind' => $it['kind'], 'percent' => $pct, 'amount' => Money::fmt($it['_invested'])];
            unset($it['_invested']);
        }
        unset($it);

        ksort($monthly);
        $series = [];
        foreach ($monthly as $month => $v) {
            $series[] = ['month' => $month, 'actual' => Money::fmt($v['actual'] ?? 0), 'expected' => Money::fmt($v['expected'] ?? 0)];
        }
        usort($overdue, fn ($a, $b) => $a['due_date'] <=> $b['due_date']);
        usort($upcoming, fn ($a, $b) => $a['due_date'] <=> $b['due_date']);
        $outstanding = $totals['_cents']['outstanding'];

        return [
            'filters' => [
                'from' => $from?->toDateString(), 'to' => $to?->toDateString(), 'type' => $type,
                'investment_id' => $only, 'fiscal_year' => $f['fiscal_year'] ?? null,
            ],
            'totals' => $this->publicMetrics($totals),
            'allocation' => [
                'by_project' => $allocation,
                'by_type' => [
                    ['kind' => 'individual', 'amount' => Money::fmt($byType['individual']), 'percent' => $totalInvested > 0 ? round($byType['individual'] / $totalInvested * 100, 2) : 0.0],
                    ['kind' => 'group', 'amount' => Money::fmt($byType['group']), 'percent' => $totalInvested > 0 ? round($byType['group'] / $totalInvested * 100, 2) : 0.0],
                ],
            ],
            'projects' => $items,
            'monthly' => $series,
            'overdue' => $overdue,
            'upcoming' => $upcoming,
            'risk_exposure' => [
                'high_risk_amount' => Money::fmt($exposure),
                'high_risk_percent' => $outstanding > 0 ? round($exposure / $outstanding * 100, 2) : 0.0,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $m
     * @return array<string, mixed>
     */
    public function publicMetrics(array $m): array
    {
        unset($m['_cents']);

        return $m;
    }
}
