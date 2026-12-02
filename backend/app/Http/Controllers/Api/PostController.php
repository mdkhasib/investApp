<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Presenter;
use App\Models\Business;
use App\Models\BusinessPost;
use App\Models\BusinessPostComment;
use App\Models\GroupMember;
use App\Models\Investment;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * News and offers posted by the owner of a claimed business, and the comments investors leave on them.
 */
class PostController extends Controller
{
    public function __construct(private Notifier $notifier) {}

    /** The latest news and offers. Filters: kind, business_id, scope=following (businesses I invest in). */
    public function feed(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = BusinessPost::query()->with('business')->withCount('comments');

        $businessId = $request->integer('business_id') ?: null;
        $business = $businessId ? Business::find($businessId) : null;
        $sees_hidden = $business && ($this->ownsApproved($user, $business) || $user->isStaff());
        if (! $sees_hidden) {
            $q->where('status', 'published');
        }
        $q->whereHas('business', fn ($b) => $b->where('claim_status', 'approved'));

        if ($businessId) {
            $q->where('business_id', $businessId);
        }
        if (in_array($request->query('kind'), ['news', 'offer'], true)) {
            $q->where('kind', $request->query('kind'));
        }
        if ($request->query('scope') === 'following') {
            $q->whereIn('business_id', $this->followedBusinessIds($user));
        }
        $page = $q->latest('id')->paginate(15);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($p) => Presenter::post($p, $user))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, BusinessPost $post): JsonResponse
    {
        $user = $request->user();
        $this->authorizeView($user, $post);
        $post->load(['business', 'comments.user'])->loadCount('comments');

        return response()->json([
            'post' => Presenter::post($post, $user),
            'comments' => $post->comments->map(fn ($c) => Presenter::comment($c, $user, $post))->values(),
        ]);
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->ownsApproved($user, $business), 403, 'Only the approved owner of this business can post.');
        $data = $this->validated($request);

        $post = BusinessPost::create($data + ['business_id' => $business->id, 'user_id' => $user->id, 'status' => 'published']);

        // Everyone who has money in this business hears about it.
        $investors = User::whereIn('id', $this->investorIds($business))->where('id', '!=', $user->id)->get();
        $label = $post->kind === 'offer' ? 'New offer' : 'News';
        $this->notifier->notifyMany($investors, 'post_new', "$label from {$business->name}", $post->title, ['business_id' => $business->id, 'post_id' => $post->id]);

        return response()->json(['post' => Presenter::post($post->load('business')->loadCount('comments'), $user)], 201);
    }

    public function update(Request $request, BusinessPost $post): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->canManage($user, $post), 403, 'You cannot change this post.');
        $post->update($this->validated($request));

        return response()->json(['post' => Presenter::post($post->fresh()->load('business')->loadCount('comments'), $user)]);
    }

    public function destroy(Request $request, BusinessPost $post): JsonResponse
    {
        abort_unless($this->canManage($request->user(), $post), 403, 'You cannot delete this post.');
        $post->delete();

        return response()->json(['message' => 'Post deleted.']);
    }

    public function comment(Request $request, BusinessPost $post): JsonResponse
    {
        $user = $request->user();
        $this->authorizeView($user, $post);
        abort_if($post->status !== 'published', 403, 'Comments are closed on this post.');
        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:1000']]);

        $comment = BusinessPostComment::create(['business_post_id' => $post->id, 'user_id' => $user->id, 'body' => trim($data['body'])]);

        if ($post->user_id !== $user->id) {
            $this->notifier->notify($post->user_id, 'post_comment', 'New comment on your post', "{$user->name}: ".mb_substr($comment->body, 0, 80), ['business_id' => $post->business_id, 'post_id' => $post->id]);
        }

        return response()->json(['comment' => Presenter::comment($comment->load('user'), $user, $post)], 201);
    }

    public function destroyComment(Request $request, BusinessPostComment $comment): JsonResponse
    {
        $user = $request->user();
        $post = $comment->post;
        abort_unless($comment->user_id === $user->id || $this->canManage($user, $post), 403, 'You cannot delete this comment.');
        $comment->delete();

        return response()->json(['message' => 'Comment deleted.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', 'in:news,offer'],
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:4000'],
            'offer_ends_on' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        if ($data['kind'] !== 'offer') {
            $data['offer_ends_on'] = null;
        }

        return $data;
    }

    /**
     * Everyone with money in the business: people who invested alone, and accepted members of groups that did.
     *
     * @return Collection<int, int>
     */
    private function investorIds(Business $business): Collection
    {
        $direct = Investment::where('business_id', $business->id)->pluck('user_id');
        $groupIds = Investment::where('business_id', $business->id)->whereNotNull('group_id')->select('group_id');
        $members = GroupMember::where('status', 'accepted')->whereNotNull('user_id')->whereIn('group_id', $groupIds)->pluck('user_id');

        return $direct->merge($members)->unique()->values();
    }

    /**
     * The businesses a person has money in, alone or through a group they joined.
     *
     * @return Collection<int, int>
     */
    private function followedBusinessIds(User $user): Collection
    {
        $mine = Investment::where('user_id', $user->id)->whereNotNull('business_id')->pluck('business_id');
        $groupIds = GroupMember::where('user_id', $user->id)->where('status', 'accepted')->select('group_id');
        $viaGroups = Investment::whereIn('group_id', $groupIds)->whereNotNull('business_id')->pluck('business_id');

        return $mine->merge($viaGroups)->unique()->values();
    }

    private function ownsApproved(User $user, Business $business): bool
    {
        return $business->claimed_by === $user->id && $business->claim_status === 'approved';
    }

    private function canManage(User $user, BusinessPost $post): bool
    {
        return $user->isStaff() || $this->ownsApproved($user, $post->business);
    }

    private function authorizeView(User $user, BusinessPost $post): void
    {
        abort_unless($post->status === 'published' || $this->canManage($user, $post), 404);
    }
}
