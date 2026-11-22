<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Presenter;
use App\Models\Business;
use App\Models\Dispute;
use App\Models\Review;
use App\Models\ReviewReply;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    /** @return array<string, mixed> */
    private function rules(): array
    {
        $star = ['nullable', 'integer', 'between:1,5'];

        return [
            'type' => ['required', 'in:'.implode(',', Review::TYPES)],
            'rating_payment' => $star,
            'rating_honesty' => $star,
            'rating_communication' => $star,
            'rating_documentation' => $star,
            'rating_overall' => ['required', 'integer', 'between:1,5'],
            'title' => ['nullable', 'string', 'max:160'],
            'body' => ['required', 'string', 'min:10', 'max:4000'],
            'evidence' => ['nullable', 'array', 'max:6'],
            'evidence.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,pdf'],
        ];
    }

    private function saveEvidence(Review $review, Request $request): void
    {
        foreach ($request->file('evidence', []) as $file) {
            $review->evidence()->create([
                'path' => $file->store('review-evidence', 'local'),
                'original_name' => $file->getClientOriginalName(),
                'mime' => $file->getClientMimeType(),
            ]);
        }
    }

    public function store(Request $request, Business $business): JsonResponse
    {
        $data = $request->validate($this->rules());
        unset($data['evidence']);
        $review = Review::create($data + ['business_id' => $business->id, 'user_id' => $request->user()->id, 'status' => 'pending']);
        $this->saveEvidence($review, $request);
        Notifier::audit($request->user(), 'review.submitted', $review);

        return response()->json([
            'message' => 'Thank you. Your review is in the moderator queue and will be public after the evidence is checked.',
            'review' => Presenter::review($review->load(['evidence', 'replies', 'user']), $request->user()),
        ], 201);
    }

    public function mine(Request $request): JsonResponse
    {
        $reviews = Review::where('user_id', $request->user()->id)->with(['evidence', 'replies.user', 'user:id,name', 'business:id,name'])->latest()->get();

        return response()->json(['data' => $reviews->map(fn ($r) => Presenter::review($r, $request->user()) + ['business_name' => $r->business?->name])->values()]);
    }

    /** The reviewer answers a moderator's "more information" request and sends the review back to the queue. */
    public function info(Request $request, Review $review): JsonResponse
    {
        abort_unless($review->user_id === $request->user()->id && $review->status === 'needs_info', 403);
        $request->validate(['message' => ['required', 'string', 'max:2000'], 'evidence' => ['nullable', 'array', 'max:6'], 'evidence.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,pdf']]);
        $review->update(['status' => 'pending', 'body' => $review->body."\n\n[Reviewer update] ".$request->input('message')]);
        $this->saveEvidence($review, $request);

        return response()->json(['review' => Presenter::review($review->fresh(['evidence', 'replies', 'user']), $request->user())]);
    }

    /** Public reply from the claimed business owner under an approved review. */
    public function reply(Request $request, Review $review): JsonResponse
    {
        $business = $review->business;
        abort_unless($review->status === 'approved' && $business->claimed_by === $request->user()->id && $business->claim_status === 'approved', 403, 'Only the verified owner of this business can reply.');
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $reply = ReviewReply::create(['review_id' => $review->id, 'user_id' => $request->user()->id, 'body' => $data['body']]);
        app(Notifier::class)->notify($review->user_id, 'review_reply', 'The business replied to your review', $business->name, ['review_id' => $review->id, 'business_id' => $business->id]);

        return response()->json(['reply' => ['id' => $reply->id, 'body' => $reply->body]], 201);
    }

    /** Either side (reviewer or claimed owner) can raise a dispute for the admin to re-review. */
    public function dispute(Request $request, Review $review): JsonResponse
    {
        $user = $request->user();
        $allowed = $review->user_id === $user->id || ($review->business->claimed_by === $user->id && $review->business->claim_status === 'approved');
        abort_unless($allowed, 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:2000']]);
        $dispute = Dispute::create(['review_id' => $review->id, 'raised_by' => $user->id, 'reason' => $data['reason']]);
        app(Notifier::class)->notifyMany(User::whereIn('role', ['admin', 'moderator'])->get(), 'dispute', 'New dispute', "Review #{$review->id} was disputed.", ['review_id' => $review->id]);

        return response()->json(['dispute' => ['id' => $dispute->id, 'status' => $dispute->status]], 201);
    }
}
