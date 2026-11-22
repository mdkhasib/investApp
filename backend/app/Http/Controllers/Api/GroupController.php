<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Presenter;
use App\Models\Group;
use App\Models\GroupLedgerAllocation;
use App\Models\GroupMember;
use App\Services\GroupService;
use App\Services\MetricsCalculator;
use App\Services\Money;
use App\Services\Notifier;
use App\Services\PortfolioService;
use App\Services\ScheduleService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroupController extends Controller
{
    public function __construct(private GroupService $groups, private ScheduleService $schedule, private MetricsCalculator $metrics, private PortfolioService $portfolio) {}

    /** Only accepted members can see a group; only its admin can manage it. */
    public static function memberOrFail(GroupService $groups, Group $group, Request $request): GroupMember
    {
        $m = $groups->memberOf($group, $request->user());
        abort_unless($m, 403, 'You are not a member of this group.');

        return $m;
    }

    public static function adminOrFail(Group $group, Request $request): void
    {
        abort_unless($group->admin_id === $request->user()->id, 403, 'Only the group admin can do this.');
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'title' => ['nullable', 'string', 'max:160'],
            'business_id' => ['required', 'exists:businesses,id'],
            'admin_fee_percent' => ['nullable', 'numeric', 'between:0,50'],
            'my_contribution' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'start_date' => ['required', 'date'],
            'duration_months' => ['required', 'integer', 'between:1,360'],
            'payment_day' => ['nullable', 'integer', 'between:1,31'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'members' => ['nullable', 'array', 'max:'.(Group::MAX_MEMBERS - 1)],
            'members.*.phone' => ['required', 'string', 'max:30'],
            'members.*.name' => ['nullable', 'string', 'max:120'],
            'members.*.contribution' => ['required', 'numeric', 'gt:0'],
        ] + InvestmentController::dealRules());

        $group = $this->groups->create($request->user(), $data);
        foreach ($data['members'] ?? [] as $m) {
            $this->groups->invite($group, $m['phone'], $m['name'] ?? null, $m['contribution']);
        }

        return response()->json($this->overview($group->fresh(), $request), 201);
    }

    public function index(Request $request): JsonResponse
    {
        $rows = GroupMember::where('user_id', $request->user()->id)->whereIn('status', ['accepted'])->with('group')->get()
            ->map(fn ($m) => [
                'id' => $m->group_id, 'name' => $m->group->name, 'is_admin' => $m->is_admin,
                'my_contribution' => $m->contribution, 'share_percent' => $this->groups->currentSharePercent($m->group, $m),
            ]);

        return response()->json(['data' => $rows->values()]);
    }

    public function show(Request $request, Group $group): JsonResponse
    {
        self::memberOrFail($this->groups, $group, $request);

        return response()->json($this->overview($group, $request));
    }

    /** @return array<string, mixed> */
    private function overview(Group $group, Request $request): array
    {
        $me = $this->groups->memberOf($group, $request->user());
        $inv = $group->investment()->with(['business', 'terms'])->first();
        $this->schedule->refresh($inv);
        $members = $group->members()->whereIn('status', ['invited', 'accepted'])->orderByDesc('is_admin')->orderBy('id')->get();
        $pool = $members->where('status', 'accepted')->sum(fn ($m) => Money::cents($m->contribution));

        $myMetrics = $me ? $this->portfolio->publicMetrics($this->groups->memberMetrics($group, $me)) : null;

        return [
            'group' => [
                'id' => $group->id,
                'name' => $group->name,
                'status' => $group->status,
                'admin_id' => $group->admin_id,
                'admin_fee_percent' => $group->admin_fee_percent,
                'is_admin' => $group->admin_id === $request->user()->id,
                'pool' => Money::fmt($pool),
                'max_members' => Group::MAX_MEMBERS,
            ],
            'investment' => $inv ? Presenter::investment($inv) : null,
            'members' => $members->map(fn ($m) => $this->member($group, $m))->values(),
            'share_versions' => $group->shareVersions()->with('members')->get()->map(fn ($v) => [
                'version' => $v->version, 'effective_from' => $v->effective_from->toDateString(), 'reason' => $v->reason,
                'members' => $v->members->map(fn ($x) => ['group_member_id' => $x->group_member_id, 'contribution' => $x->contribution, 'share_percent' => (float) $x->share_percent]),
            ])->values(),
            'schedule' => $inv ? $inv->schedule()->get()->map(fn ($r) => Presenter::schedule($r))->values() : [],
            'my_metrics' => $myMetrics,
            'my_member_id' => $me?->id,
            'documents' => $group->documents()->get()->map(fn ($d) => Presenter::document($d))->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function member(Group $group, GroupMember $m): array
    {
        return [
            'id' => $m->id,
            'user_id' => $m->user_id,
            'name' => $m->display_name ?: $m->phone,
            'phone' => $m->phone,
            'status' => $m->status,
            'is_admin' => $m->is_admin,
            'contribution' => $m->contribution,
            'contribution_confirmed' => (bool) $m->contribution_confirmed_at,
            'share_percent' => $m->status === 'accepted' ? $this->groups->currentSharePercent($group, $m) : 0.0,
        ];
    }

    public function invitations(Request $request): JsonResponse
    {
        $rows = GroupMember::where('user_id', $request->user()->id)->where('status', 'invited')->with('group.admin')->get()
            ->map(fn ($m) => [
                'group_id' => $m->group_id, 'group_name' => $m->group->name, 'invited_by' => $m->group->admin->name,
                'contribution' => $m->contribution, 'admin_fee_percent' => $m->group->admin_fee_percent,
            ]);

        return response()->json(['data' => $rows->values()]);
    }

    public function respond(Request $request, Group $group): JsonResponse
    {
        $data = $request->validate(['accept' => ['required', 'boolean']]);
        $member = $group->members()->where('user_id', $request->user()->id)->where('status', 'invited')->firstOrFail();
        $this->groups->respond($member, (bool) $data['accept']);

        return response()->json(['message' => $data['accept'] ? 'You joined the group.' : 'Invitation declined.']);
    }

    public function addMember(Request $request, Group $group): JsonResponse
    {
        self::adminOrFail($group, $request);
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'name' => ['nullable', 'string', 'max:120'],
            'contribution' => ['required', 'numeric', 'gt:0'],
        ]);
        $m = $this->groups->invite($group, $data['phone'], $data['name'] ?? null, $data['contribution']);

        return response()->json(['member' => $this->member($group, $m)], 201);
    }

    public function updateMember(Request $request, Group $group, GroupMember $member): JsonResponse
    {
        self::adminOrFail($group, $request);
        abort_unless($member->group_id === $group->id, 404);
        $data = $request->validate(['contribution' => ['required', 'numeric', 'min:0']]);
        $this->groups->changeContribution($member, $data['contribution']);

        return response()->json($this->overview($group->fresh(), $request));
    }

    public function removeMember(Request $request, Group $group, GroupMember $member): JsonResponse
    {
        self::adminOrFail($group, $request);
        abort_unless($member->group_id === $group->id && ! $member->is_admin, 422, 'The admin cannot be removed.');
        $this->groups->remove($member);

        return response()->json($this->overview($group->fresh(), $request));
    }

    public function leave(Request $request, Group $group): JsonResponse
    {
        $me = self::memberOrFail($this->groups, $group, $request);
        abort_if($me->is_admin, 422, 'The group admin cannot leave. Close the group instead.');
        $this->groups->remove($me, 'left');

        return response()->json(['message' => 'You left the group.']);
    }

    /** Each member confirms in the app that their contribution was sent, to prevent disputes later. */
    public function confirmContribution(Request $request, Group $group): JsonResponse
    {
        $me = self::memberOrFail($this->groups, $group, $request);
        $me->update(['contribution_confirmed_at' => now()]);
        app(Notifier::class)->notify($group->admin_id, 'group_contribution', 'Contribution confirmed', ($me->display_name ?: $me->phone).' confirmed sending '.$me->contribution, ['group_id' => $group->id]);

        return response()->json(['message' => 'Contribution confirmed.']);
    }

    public function document(Request $request, Group $group): JsonResponse
    {
        self::adminOrFail($group, $request);
        $request->validate(['file' => ['required', 'file', 'max:15360', 'mimes:jpg,jpeg,png,pdf,doc,docx'], 'name' => ['nullable', 'string', 'max:160']]);
        $doc = DocumentController::store($group->documents(), $request);

        return response()->json(['document' => Presenter::document($doc)], 201);
    }

    /** Group report visible to every member: pool, shares, ledger totals and the per-member distribution. */
    public function report(Request $request, Group $group): JsonResponse
    {
        self::memberOrFail($this->groups, $group, $request);
        $from = $request->query('from') ? Carbon::parse($request->query('from')) : null;
        $to = $request->query('to') ? Carbon::parse($request->query('to')) : null;
        $inv = $group->investment()->first();
        $members = $group->members()->whereIn('status', ['accepted', 'left', 'removed'])->get();

        $rows = [];
        $allEvents = [];
        $allExpected = [];
        foreach ($members as $m) {
            $events = $this->groups->memberEvents($group, $m);
            if (! $events) {
                continue;
            }
            $share = $this->groups->currentSharePercent($group, $m);
            $expected = $this->groups->memberExpected($group, $share);
            $allEvents = array_merge($allEvents, $events);
            $allExpected = array_merge($allExpected, $expected);
            $rows[] = [
                'member_id' => $m->id,
                'name' => $m->display_name ?: $m->phone,
                'is_admin' => $m->is_admin,
                'status' => $m->status,
                'share_percent' => $share,
                'metrics' => $this->portfolio->publicMetrics($this->metrics->fromEvents($events, $expected, $inv->start_date, null, $from, $to)),
            ];
        }
        $totals = $this->metrics->fromEvents($allEvents, $allExpected, $inv->start_date, null, $from, $to);

        $ledger = $group->ledger()->with('allocations')->orderBy('entry_date')->orderBy('id')->get();
        $sum = function (array $types) use ($ledger) {
            $c = 0;
            foreach ($ledger->whereIn('type', $types) as $e) {
                $c += ($e->reverses_id ? -1 : 1) * Money::cents($e->amount);
            }

            return Money::fmt($c);
        };
        $fees = 0;
        foreach ($ledger->where('type', 'profit') as $e) {
            $fees += ($e->reverses_id ? -1 : 1) * Money::cents($e->admin_fee);
        }

        $history = GroupLedgerAllocation::whereHas('ledger', fn ($q) => $q->where('group_id', $group->id))->with('ledger')->get()
            ->sortBy(fn ($a) => $a->ledger->entry_date->format('Y-m-d').str_pad((string) $a->ledger_id, 10, '0', STR_PAD_LEFT))
            ->map(fn ($a) => [
                'ledger_id' => $a->ledger_id, 'member_id' => $a->group_member_id, 'date' => $a->ledger->entry_date->toDateString(),
                'type' => $a->ledger->type, 'profit' => $a->profit_amount, 'principal' => $a->principal_amount,
                'writeoff' => $a->writeoff_amount, 'admin_fee' => $a->fee_amount,
            ])->values();

        return response()->json([
            'group' => ['id' => $group->id, 'name' => $group->name, 'admin_fee_percent' => $group->admin_fee_percent],
            'pool' => Money::fmt(Money::cents($group->members()->where('status', 'accepted')->sum('contribution'))),
            'totals' => [
                'invested_to_business' => $sum(['investment']),
                'profit_received' => $sum(['profit']),
                'principal_returned' => $sum(['principal_return']),
                'expenses' => $sum(['expense']),
                'losses' => $sum(['loss']),
                'admin_fee' => Money::fmt($fees),
                'group_roi_percent' => $totals['roi_percent'],
                'group_xirr_percent' => $totals['xirr_percent'],
            ],
            'members' => $rows,
            'distribution_history' => $history,
        ]);
    }
}
