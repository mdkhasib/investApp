<?php

namespace App\Services;

use App\Models\Group;
use App\Models\GroupLedger;
use App\Models\GroupLedgerAllocation;
use App\Models\GroupMember;
use App\Models\GroupShareVersion;
use App\Models\Investment;
use App\Models\PaymentSchedule;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GroupService
{
    public function __construct(
        private ScheduleService $schedule,
        private Notifier $notifier,
        private MetricsCalculator $metrics,
    ) {}

    public function memberOf(Group $group, User $user): ?GroupMember
    {
        return $group->members()->where('user_id', $user->id)->where('status', 'accepted')->first();
    }

    /**
     * Create the group, its admin membership, the first share version and the linked investment record.
     *
     * @param  array<string, mixed>  $d
     */
    public function create(User $admin, array $d): Group
    {
        return DB::transaction(function () use ($admin, $d) {
            $group = Group::create([
                'name' => $d['name'],
                'admin_id' => $admin->id,
                'admin_fee_percent' => $d['admin_fee_percent'] ?? 0,
            ]);
            GroupMember::create([
                'group_id' => $group->id,
                'user_id' => $admin->id,
                'phone' => $admin->phone,
                'display_name' => $admin->name,
                'status' => 'accepted',
                'contribution' => $d['my_contribution'],
                'is_admin' => true,
                'joined_at' => now(),
            ]);
            $inv = Investment::create([
                'user_id' => $admin->id,
                'group_id' => $group->id,
                'business_id' => $d['business_id'] ?? null,
                'type' => 'group',
                'title' => $d['title'] ?? $d['name'],
                'start_date' => $d['start_date'],
                'duration_months' => $d['duration_months'],
                'contact_name' => $d['contact_name'] ?? null,
                'contact_phone' => $d['contact_phone'] ?? null,
                'payment_day' => $d['payment_day'] ?? Carbon::parse($d['start_date'])->day,
            ]);
            $inv->terms()->create($this->termsFrom($d['deal']));
            $this->createVersion($group, Carbon::parse($d['start_date']), 'Group created');
            $this->syncSchedule($group);

            return $group;
        });
    }

    /**
     * @param  array<string, mixed>  $deal
     * @return array<string, mixed>
     */
    public function termsFrom(array $deal): array
    {
        return [
            'deal_type' => $deal['type'],
            'rate_percent' => $deal['rate_percent'] ?? null,
            'fixed_amount' => $deal['fixed_amount'] ?? null,
            'expected_monthly_profit' => $deal['expected_monthly_profit'] ?? null,
            'maturity_amount' => $deal['maturity_amount'] ?? null,
            'installments' => $deal['installments'] ?? null,
        ];
    }

    /** Rebuild the schedule only while no profit / principal has been recorded against it. */
    public function syncSchedule(Group $group): void
    {
        $inv = $group->investment()->with('terms', 'group')->first();
        if (! $inv) {
            return;
        }
        $hasPayments = GroupLedger::where('group_id', $group->id)->whereIn('type', ['profit', 'principal_return'])->exists();
        if (! $hasPayments) {
            $this->schedule->rebuild($inv);
        }
    }

    public function invite(Group $group, string $phone, ?string $name, float|string $contribution): GroupMember
    {
        $phone = Phone::normalize($phone);
        $existing = $group->members()->where('phone', $phone)->first();
        if ($existing && in_array($existing->status, ['invited', 'accepted'], true)) {
            throw ValidationException::withMessages(['phone' => 'This person is already in the group.']);
        }
        $count = $group->members()->whereIn('status', ['invited', 'accepted'])->count();
        if ($count >= Group::MAX_MEMBERS) {
            throw ValidationException::withMessages(['phone' => 'A group can have at most '.Group::MAX_MEMBERS.' investors.']);
        }
        $user = User::where('phone', $phone)->first();
        $member = $existing ?? new GroupMember(['group_id' => $group->id, 'phone' => $phone]);
        $member->fill([
            'user_id' => $user?->id,
            'display_name' => $name ?: $user?->name,
            'status' => 'invited',
            'contribution' => $contribution,
            'contribution_confirmed_at' => null,
        ])->save();

        $this->notifier->notify($user, 'group_invite', 'Group invitation', "You were invited to {$group->name}.", ['group_id' => $group->id]);

        return $member;
    }

    public function respond(GroupMember $member, bool $accept): void
    {
        DB::transaction(function () use ($member, $accept) {
            if (! $accept) {
                $member->update(['status' => 'declined']);

                return;
            }
            $member->update(['status' => 'accepted', 'joined_at' => now()]);
            $this->createVersion($member->group, Carbon::today(), 'Member joined');
            $this->syncSchedule($member->group);
            $this->notifier->notify($member->group->admin_id, 'group_member', 'Invitation accepted', ($member->display_name ?: $member->phone).' joined '.$member->group->name, ['group_id' => $member->group_id]);
        });
    }

    public function changeContribution(GroupMember $member, float|string $amount, string $reason = 'Contribution changed'): void
    {
        DB::transaction(function () use ($member, $amount, $reason) {
            $member->update(['contribution' => $amount, 'contribution_confirmed_at' => null]);
            if ($member->status === 'accepted') {
                $this->createVersion($member->group, Carbon::today(), $reason);
                $this->syncSchedule($member->group);
            }
        });
    }

    public function remove(GroupMember $member, string $status = 'removed'): void
    {
        DB::transaction(function () use ($member, $status) {
            $wasAccepted = $member->status === 'accepted';
            $member->update(['status' => $status]);
            if ($wasAccepted) {
                $this->createVersion($member->group, Carbon::today(), 'Member left');
                $this->syncSchedule($member->group);
            }
        });
    }

    /**
     * Save a new share version from $date. Profits before the date keep the old percentages.
     */
    public function createVersion(Group $group, CarbonInterface $date, string $reason): ?GroupShareVersion
    {
        $members = $group->members()->where('status', 'accepted')->where('contribution', '>', 0)->get();
        $pool = $members->sum(fn ($m) => Money::cents($m->contribution));
        if ($pool <= 0) {
            return null;
        }
        $version = GroupShareVersion::create([
            'group_id' => $group->id,
            'version' => (int) $group->shareVersions()->max('version') + 1,
            'effective_from' => Carbon::instance($date)->toDateString(),
            'reason' => $reason,
        ]);
        foreach ($members as $m) {
            $version->members()->create([
                'group_member_id' => $m->id,
                'contribution' => $m->contribution,
                'share_percent' => round(Money::cents($m->contribution) / $pool * 100, 6),
            ]);
        }

        return $version;
    }

    public function versionAt(Group $group, CarbonInterface $date): ?GroupShareVersion
    {
        return $group->shareVersions()->getQuery()->reorder()
            ->whereDate('effective_from', '<=', Carbon::instance($date)->toDateString())
            ->orderByDesc('effective_from')->orderByDesc('version')
            ->first();
    }

    /**
     * Record one group transaction and the share each member gets of it. Entries are never edited.
     */
    public function record(Group $group, User $actor, string $type, int $cents, CarbonInterface $date, ?string $description = null, ?int $scheduleId = null): GroupLedger
    {
        $version = $this->versionAt($group, $date);
        if (! $version) {
            throw ValidationException::withMessages(['entry_date' => 'No member shares exist on that date.']);
        }

        return DB::transaction(function () use ($group, $actor, $type, $cents, $date, $description, $scheduleId, $version) {
            $weights = [];
            foreach ($version->members as $vm) {
                $weights[$vm->group_member_id] = Money::cents($vm->contribution);
            }
            $fee = $type === 'profit' ? (int) round($cents * (float) $group->admin_fee_percent / 100) : 0;

            if (in_array($type, ['profit', 'principal_return'], true) && ! $scheduleId) {
                $inv = $group->investment()->first();
                $scheduleId = $inv ? $this->schedule->match($inv, $type, $cents, $date) : null;
            }

            $entry = GroupLedger::create([
                'group_id' => $group->id,
                'schedule_id' => $scheduleId,
                'type' => $type,
                'amount' => Money::fmt($cents),
                'admin_fee' => Money::fmt($fee),
                'entry_date' => Carbon::instance($date)->toDateString(),
                'description' => $description,
                'share_version_id' => $version->id,
                'recorded_by' => $actor->id,
            ]);

            if ($type !== 'investment') {
                $parts = Money::allocate($type === 'profit' ? $cents - $fee : $cents, $weights);
                $adminMemberId = $group->members()->where('is_admin', true)->value('id');
                foreach ($parts as $memberId => $part) {
                    GroupLedgerAllocation::create([
                        'ledger_id' => $entry->id,
                        'group_member_id' => $memberId,
                        'profit_amount' => Money::fmt(match ($type) {
                            'profit' => $part,
                            'expense' => -$part,
                            default => 0,
                        }),
                        'principal_amount' => Money::fmt($type === 'principal_return' ? $part : 0),
                        'writeoff_amount' => Money::fmt($type === 'loss' ? $part : 0),
                        'fee_amount' => Money::fmt($memberId === $adminMemberId ? $fee : 0),
                    ]);
                }
            }

            $this->afterEntry($group, $entry, $actor, 'New ledger entry');

            return $entry;
        });
    }

    /**
     * Correct a mistake with a reversing entry; the original stays visible in the history.
     */
    public function reverse(GroupLedger $original, User $actor, ?string $reason): GroupLedger
    {
        if ($original->reverses_id) {
            throw ValidationException::withMessages(['entry' => 'A reversal cannot be reversed.']);
        }
        if ($original->reversal()->exists()) {
            throw ValidationException::withMessages(['entry' => 'This entry was already reversed.']);
        }

        return DB::transaction(function () use ($original, $actor, $reason) {
            $entry = GroupLedger::create([
                'group_id' => $original->group_id,
                'schedule_id' => $original->schedule_id,
                'reverses_id' => $original->id,
                'type' => $original->type,
                'amount' => $original->amount,
                'admin_fee' => $original->admin_fee,
                'entry_date' => $original->entry_date->toDateString(),
                'description' => 'Reversal of #'.$original->id.($reason ? ': '.$reason : ''),
                'share_version_id' => $original->share_version_id,
                'recorded_by' => $actor->id,
            ]);
            foreach ($original->allocations as $a) {
                GroupLedgerAllocation::create([
                    'ledger_id' => $entry->id,
                    'group_member_id' => $a->group_member_id,
                    'profit_amount' => Money::fmt(-Money::cents($a->profit_amount)),
                    'principal_amount' => Money::fmt(-Money::cents($a->principal_amount)),
                    'writeoff_amount' => Money::fmt(-Money::cents($a->writeoff_amount)),
                    'fee_amount' => Money::fmt(-Money::cents($a->fee_amount)),
                ]);
            }
            $this->afterEntry($original->group, $entry, $actor, 'Ledger entry reversed');

            return $entry;
        });
    }

    private function afterEntry(Group $group, GroupLedger $entry, User $actor, string $title): void
    {
        if ($entry->schedule_id) {
            $row = PaymentSchedule::find($entry->schedule_id);
            if ($row) {
                $this->schedule->refreshRow($row, Carbon::today());
            }
        }
        $ids = $group->members()->where('status', 'accepted')->whereNotNull('user_id')->where('user_id', '!=', $actor->id)->pluck('user_id');
        $this->notifier->notifyMany($ids, 'group_ledger', $title, ucfirst(str_replace('_', ' ', $entry->type)).' '.$entry->amount.' in '.$group->name, ['group_id' => $group->id, 'ledger_id' => $entry->id]);
        Notifier::audit($actor, 'group_ledger.'.($entry->reverses_id ? 'reverse' : 'record'), $entry, ['group_id' => $group->id]);
    }

    /**
     * Cash events of one member for the metrics calculator.
     *
     * @return array<int, array{date: CarbonInterface, kind: string, cents: int}>
     */
    public function memberEvents(Group $group, GroupMember $member): array
    {
        $events = [];
        $previous = 0;
        foreach ($group->shareVersions()->with('members')->get() as $v) {
            $row = $v->members->firstWhere('group_member_id', $member->id);
            $now = $row ? Money::cents($row->contribution) : 0;
            $delta = $now - $previous;
            if ($delta > 0) {
                $events[] = ['date' => $v->effective_from, 'kind' => 'invest', 'cents' => $delta];
            } elseif ($delta < 0) {
                $events[] = ['date' => $v->effective_from, 'kind' => 'principal', 'cents' => -$delta];
            }
            $previous = $now;
        }

        $allocs = GroupLedgerAllocation::where('group_member_id', $member->id)->with('ledger')->get();
        foreach ($allocs as $a) {
            $date = $a->ledger->entry_date;
            $profit = Money::cents($a->profit_amount) + Money::cents($a->fee_amount);
            if ($profit !== 0) {
                $events[] = ['date' => $date, 'kind' => 'profit', 'cents' => $profit];
            }
            if (Money::cents($a->principal_amount) !== 0) {
                $events[] = ['date' => $date, 'kind' => 'principal', 'cents' => Money::cents($a->principal_amount)];
            }
            if (Money::cents($a->writeoff_amount) !== 0) {
                $events[] = ['date' => $date, 'kind' => 'writeoff', 'cents' => Money::cents($a->writeoff_amount)];
            }
        }

        return $events;
    }

    public function currentSharePercent(Group $group, GroupMember $member): float
    {
        $v = $group->shareVersions()->getQuery()->reorder()->orderByDesc('effective_from')->orderByDesc('version')->first();
        $row = $v?->members()->where('group_member_id', $member->id)->first();

        return $row ? (float) $row->share_percent : 0.0;
    }

    /**
     * Expected profit rows of the group's schedule scaled to one member's current share.
     *
     * @return array<int, array{date: CarbonInterface, cents: int}>
     */
    public function memberExpected(Group $group, float $sharePercent): array
    {
        $inv = $group->investment()->first();
        if (! $inv) {
            return [];
        }

        return $inv->schedule()->get()->map(fn ($r) => [
            'date' => $r->due_date,
            'cents' => (int) round(Money::cents($r->expected_profit) * $sharePercent / 100),
        ])->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function memberMetrics(Group $group, GroupMember $member, ?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $share = $this->currentSharePercent($group, $member);
        $inv = $group->investment()->first();

        return $this->metrics->fromEvents(
            $this->memberEvents($group, $member),
            $this->memberExpected($group, $share),
            $inv?->start_date ?? Carbon::today(),
            null, $from, $to,
        ) + ['share_percent' => $share];
    }
}
