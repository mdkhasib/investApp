<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\GroupMessage;
use App\Models\GroupPoll;
use App\Services\GroupService;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Group chat (poll-based over HTTP; swap for Firebase / WebSockets later) and decision polls.
 */
class GroupChatController extends Controller
{
    public function __construct(private GroupService $groups) {}

    public function messages(Request $request, Group $group): JsonResponse
    {
        GroupController::memberOrFail($this->groups, $group, $request);
        $q = $group->messages()->with('user');
        if ($after = (int) $request->query('after_id')) {
            $q->where('id', '>', $after);
        }
        $rows = $q->orderByDesc('id')->limit(100)->get()->reverse()->values();

        return response()->json(['data' => $rows->map(fn ($m) => [
            'id' => $m->id, 'user_id' => $m->user_id, 'user' => $m->user?->name, 'body' => $m->body, 'created_at' => $m->created_at?->toIso8601String(),
        ])]);
    }

    public function send(Request $request, Group $group): JsonResponse
    {
        GroupController::memberOrFail($this->groups, $group, $request);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $m = GroupMessage::create(['group_id' => $group->id, 'user_id' => $request->user()->id, 'body' => $data['body']]);
        $ids = $group->members()->where('status', 'accepted')->whereNotNull('user_id')->where('user_id', '!=', $request->user()->id)->pluck('user_id');
        app(Notifier::class)->notifyMany($ids, 'group_chat', $group->name, $request->user()->name.': '.mb_substr($data['body'], 0, 80), ['group_id' => $group->id]);

        return response()->json(['message' => ['id' => $m->id, 'user_id' => $m->user_id, 'user' => $request->user()->name, 'body' => $m->body, 'created_at' => $m->created_at?->toIso8601String()]], 201);
    }

    /** @return array<string, mixed> */
    private function poll(GroupPoll $p, int $userId): array
    {
        $p->loadMissing(['options.votes', 'votes']);
        $mine = $p->votes->firstWhere('user_id', $userId);

        return [
            'id' => $p->id, 'question' => $p->question, 'status' => $p->isOpen() ? 'open' : 'closed',
            'closes_at' => $p->closes_at?->toIso8601String(), 'my_vote' => $mine?->option_id,
            'total_votes' => $p->votes->count(),
            'options' => $p->options->map(fn ($o) => ['id' => $o->id, 'label' => $o->label, 'votes' => $o->votes->count()])->values(),
        ];
    }

    public function polls(Request $request, Group $group): JsonResponse
    {
        GroupController::memberOrFail($this->groups, $group, $request);

        return response()->json(['data' => $group->polls()->with(['options.votes', 'votes'])->latest('id')->get()->map(fn ($p) => $this->poll($p, $request->user()->id))->values()]);
    }

    public function createPoll(Request $request, Group $group): JsonResponse
    {
        GroupController::adminOrFail($group, $request);
        $data = $request->validate([
            'question' => ['required', 'string', 'max:255'],
            'options' => ['required', 'array', 'min:2', 'max:6'],
            'options.*' => ['required', 'string', 'max:120'],
            'closes_at' => ['nullable', 'date', 'after:now'],
        ]);
        $poll = GroupPoll::create(['group_id' => $group->id, 'created_by' => $request->user()->id, 'question' => $data['question'], 'closes_at' => $data['closes_at'] ?? null]);
        foreach ($data['options'] as $label) {
            $poll->options()->create(['label' => $label]);
        }
        $ids = $group->members()->where('status', 'accepted')->whereNotNull('user_id')->where('user_id', '!=', $request->user()->id)->pluck('user_id');
        app(Notifier::class)->notifyMany($ids, 'group_poll', 'New poll in '.$group->name, $data['question'], ['group_id' => $group->id, 'poll_id' => $poll->id]);

        return response()->json(['poll' => $this->poll($poll, $request->user()->id)], 201);
    }

    public function vote(Request $request, Group $group, GroupPoll $poll): JsonResponse
    {
        GroupController::memberOrFail($this->groups, $group, $request);
        abort_unless($poll->group_id === $group->id, 404);
        abort_unless($poll->isOpen(), 422, 'This poll is closed.');
        $data = $request->validate(['option_id' => ['required', 'integer']]);
        abort_unless($poll->options()->whereKey($data['option_id'])->exists(), 422, 'Invalid option.');
        $poll->votes()->updateOrCreate(['user_id' => $request->user()->id], ['option_id' => $data['option_id']]);

        return response()->json(['poll' => $this->poll($poll->fresh(), $request->user()->id)]);
    }

    public function closePoll(Request $request, Group $group, GroupPoll $poll): JsonResponse
    {
        GroupController::adminOrFail($group, $request);
        abort_unless($poll->group_id === $group->id, 404);
        $poll->update(['status' => 'closed']);
        Notifier::audit($request->user(), 'poll.closed', $poll);

        return response()->json(['poll' => $this->poll($poll->fresh(), $request->user()->id)]);
    }
}
