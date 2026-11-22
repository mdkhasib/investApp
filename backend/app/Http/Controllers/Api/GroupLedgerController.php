<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\GroupLedger;
use App\Models\GroupLedgerComment;
use App\Services\GroupService;
use App\Services\Money;
use App\Services\Notifier;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GroupLedgerController extends Controller
{
    public function __construct(private GroupService $groups) {}

    /** @return array<string, mixed> */
    private function present(GroupLedger $e, ?int $myMemberId): array
    {
        $mine = $myMemberId ? $e->allocations->firstWhere('group_member_id', $myMemberId) : null;

        return [
            'id' => $e->id,
            'type' => $e->type,
            'amount' => $e->amount,
            'admin_fee' => $e->admin_fee,
            'entry_date' => $e->entry_date->toDateString(),
            'description' => $e->description,
            'reverses_id' => $e->reverses_id,
            'is_reversed' => $e->reversal !== null,
            'recorded_by' => $e->recorder?->name,
            'created_at' => $e->created_at?->toIso8601String(),
            'comment_count' => $e->comments->count(),
            'my_share' => $mine ? [
                'profit' => $mine->profit_amount, 'principal' => $mine->principal_amount, 'writeoff' => $mine->writeoff_amount,
                'admin_fee' => $mine->fee_amount, 'confirmed' => (bool) $mine->confirmed_at,
            ] : null,
            'allocations' => $e->allocations->map(fn ($a) => [
                'member_id' => $a->group_member_id, 'profit' => $a->profit_amount, 'principal' => $a->principal_amount,
                'writeoff' => $a->writeoff_amount, 'admin_fee' => $a->fee_amount, 'confirmed' => (bool) $a->confirmed_at,
            ])->values(),
        ];
    }

    public function index(Request $request, Group $group): JsonResponse
    {
        $me = GroupController::memberOrFail($this->groups, $group, $request);
        $entries = $group->ledger()->with(['allocations', 'comments', 'recorder:id,name', 'reversal'])->orderByDesc('entry_date')->orderByDesc('id')->get();

        return response()->json(['data' => $entries->map(fn ($e) => $this->present($e, $me->id))->values()]);
    }

    public function store(Request $request, Group $group): JsonResponse
    {
        GroupController::adminOrFail($group, $request);
        $data = $request->validate([
            'type' => ['required', Rule::in(GroupLedger::TYPES)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999'],
            'entry_date' => ['required', 'date', 'before_or_equal:today'],
            'description' => ['nullable', 'string', 'max:255'],
            'schedule_id' => ['nullable', 'integer', Rule::exists('payment_schedule', 'id')],
        ]);
        $entry = $this->groups->record($group, $request->user(), $data['type'], Money::cents($data['amount']), Carbon::parse($data['entry_date']), $data['description'] ?? null, $data['schedule_id'] ?? null);
        $me = $this->groups->memberOf($group, $request->user());

        return response()->json(['entry' => $this->present($entry->load(['allocations', 'comments', 'recorder:id,name', 'reversal']), $me?->id)], 201);
    }

    public function reverse(Request $request, Group $group, GroupLedger $entry): JsonResponse
    {
        GroupController::adminOrFail($group, $request);
        abort_unless($entry->group_id === $group->id, 404);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $rev = $this->groups->reverse($entry, $request->user(), $data['reason'] ?? null);
        $me = $this->groups->memberOf($group, $request->user());

        return response()->json(['entry' => $this->present($rev->load(['allocations', 'comments', 'recorder:id,name', 'reversal']), $me?->id)], 201);
    }

    public function comments(Request $request, Group $group, GroupLedger $entry): JsonResponse
    {
        GroupController::memberOrFail($this->groups, $group, $request);
        abort_unless($entry->group_id === $group->id, 404);

        return response()->json(['data' => $entry->comments()->with('user')->get()->map(fn ($c) => [
            'id' => $c->id, 'body' => $c->body, 'user' => $c->user?->name, 'user_id' => $c->user_id, 'created_at' => $c->created_at?->toIso8601String(),
        ])->values()]);
    }

    public function comment(Request $request, Group $group, GroupLedger $entry): JsonResponse
    {
        GroupController::memberOrFail($this->groups, $group, $request);
        abort_unless($entry->group_id === $group->id, 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);
        $c = GroupLedgerComment::create(['ledger_id' => $entry->id, 'user_id' => $request->user()->id, 'body' => $data['body']]);
        $ids = $group->members()->where('status', 'accepted')->whereNotNull('user_id')->where('user_id', '!=', $request->user()->id)->pluck('user_id');
        app(Notifier::class)->notifyMany($ids, 'group_comment', $request->user()->name.' commented on entry #'.$entry->id, $data['body'], ['group_id' => $group->id, 'ledger_id' => $entry->id]);

        return response()->json(['comment' => ['id' => $c->id, 'body' => $c->body]], 201);
    }

    /** A member confirms they received their payout from this entry. */
    public function confirm(Request $request, Group $group, GroupLedger $entry): JsonResponse
    {
        $me = GroupController::memberOrFail($this->groups, $group, $request);
        abort_unless($entry->group_id === $group->id, 404);
        $alloc = $entry->allocations()->where('group_member_id', $me->id)->firstOrFail();
        $alloc->update(['confirmed_at' => now()]);

        return response()->json(['message' => 'Payout confirmed.']);
    }
}
