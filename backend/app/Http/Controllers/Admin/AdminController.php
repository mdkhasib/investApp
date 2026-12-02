<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessDocument;
use App\Models\BusinessPost;
use App\Models\BusinessPostComment;
use App\Models\Dispute;
use App\Models\GroupMember;
use App\Models\Investment;
use App\Models\Review;
use App\Models\ReviewEvidence;
use App\Models\RiskScore;
use App\Models\User;
use App\Services\Notifier;
use App\Services\Phone;
use App\Services\RiskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Web admin panel for moderators and admins: review queue, document verification,
 * risk overrides and recommendations, disputes and users.
 */
class AdminController extends Controller
{
    public function __construct(private Notifier $notifier, private RiskService $risk) {}

    public function loginForm(): View|RedirectResponse
    {
        return Auth::check() ? redirect()->route('admin.dashboard') : view('admin.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required'], 'password' => ['required']]);
        $ok = Auth::attempt(['phone' => Phone::normalize($data['phone']), 'password' => $data['password']]);
        if (! $ok || ! Auth::user()->isStaff()) {
            Auth::logout();

            return back()->withErrors(['phone' => 'Invalid credentials or not a moderator / admin account.'])->withInput();
        }
        $request->session()->regenerate();

        return redirect()->route('admin.dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    public function dashboard(): View
    {
        return view('admin.dashboard', [
            'pendingReviews' => Review::whereIn('status', ['pending'])->count(),
            'pendingDocs' => BusinessDocument::where('status', 'pending')->count(),
            'pendingClaims' => Business::where('claim_status', 'pending')->count(),
            'openDisputes' => Dispute::where('status', 'open')->count(),
            'users' => User::count(),
            'businesses' => Business::count(),
            'investments' => Investment::count(),
            'recent' => AuditLog::with('user')->latest('id')->limit(12)->get(),
        ]);
    }

    public function reviews(Request $request): View
    {
        $status = $request->query('status', 'pending');
        $reviews = Review::with(['business', 'user', 'evidence'])->when($status !== 'all', fn ($q) => $q->where('status', $status))->latest('id')->paginate(20)->withQueryString();

        return view('admin.reviews', compact('reviews', 'status'));
    }

    public function review(Review $review): View
    {
        $review->load(['business', 'user', 'evidence', 'replies.user', 'disputes.raiser']);

        return view('admin.review', compact('review'));
    }

    public function decide(Request $request, Review $review): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:approve,reject,needs_info'], 'note' => ['nullable', 'string', 'max:2000', 'required_if:action,reject', 'required_if:action,needs_info']]);
        $map = ['approve' => 'approved', 'reject' => 'rejected', 'needs_info' => 'needs_info'];
        $review->update([
            'status' => $map[$data['action']],
            'moderator_note' => $data['note'] ?? null,
            'moderated_by' => $request->user()->id,
            'evidence_verified' => $data['action'] === 'approve' && $review->evidence()->exists(),
            'published_at' => $data['action'] === 'approve' ? now() : null,
        ]);
        Notifier::audit($request->user(), 'review.'.$map[$data['action']], $review);

        $business = $review->business;
        if ($data['action'] === 'approve') {
            $this->risk->recalculate($business);
            $this->notifier->notify($review->user_id, 'review_approved', 'Your review was published', $business->name, ['review_id' => $review->id, 'business_id' => $business->id]);
            $this->notifier->notify($business->claimed_by, 'review_new', 'New review on your profile', $business->name, ['review_id' => $review->id, 'business_id' => $business->id]);
            if (in_array($review->type, ['warning', 'negative'], true)) {
                // Everybody tracking this business, individually or through a group, gets the warning.
                $ids = Investment::where('business_id', $business->id)->where('type', 'individual')->pluck('user_id')
                    ->merge(GroupMember::where('status', 'accepted')->whereIn('group_id', Investment::where('business_id', $business->id)->whereNotNull('group_id')->pluck('group_id'))->pluck('user_id'))
                    ->unique()->reject(fn ($id) => $id === $review->user_id);
                $this->notifier->notifyMany($ids, 'business_warning', 'New '.$review->type.' report: '.$business->name, $review->title ?: mb_substr($review->body, 0, 100), ['business_id' => $business->id, 'review_id' => $review->id]);
            }
        } else {
            $title = $data['action'] === 'reject' ? 'Your review was not approved' : 'More information needed for your review';
            $this->notifier->notify($review->user_id, 'review_'.$map[$data['action']], $title, $data['note'] ?? null, ['review_id' => $review->id]);
        }

        return redirect()->route('admin.reviews')->with('ok', 'Review #'.$review->id.' marked '.$map[$data['action']].'.');
    }

    public function documents(Request $request): View
    {
        $status = $request->query('status', 'pending');
        $docs = BusinessDocument::with('business')->when($status !== 'all', fn ($q) => $q->where('status', $status))->latest('id')->paginate(25)->withQueryString();

        return view('admin.documents', compact('docs', 'status'));
    }

    public function viewDocument(BusinessDocument $businessDocument): StreamedResponse
    {
        return Storage::disk('local')->response($businessDocument->path, $businessDocument->original_name);
    }

    public function viewEvidence(ReviewEvidence $evidence): StreamedResponse
    {
        return Storage::disk('local')->response($evidence->path, $evidence->original_name);
    }

    public function verifyDocument(Request $request, BusinessDocument $businessDocument): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:verify,reject'], 'note' => ['nullable', 'string', 'max:255']]);
        $businessDocument->update([
            'status' => $data['action'] === 'verify' ? 'verified' : 'rejected',
            'admin_note' => $data['note'] ?? null,
            'verified_by' => $request->user()->id,
        ]);
        $business = $businessDocument->business;
        $required = ['trade_license', 'tin', 'address', 'ownership'];
        $verified = $business->documents()->where('status', 'verified')->pluck('type')->unique()->all();
        $business->update(['is_verified' => count(array_intersect($required, $verified)) === count($required)]);
        $this->risk->recalculate($business);
        Notifier::audit($request->user(), 'document.'.$businessDocument->status, $businessDocument);
        $this->notifier->notify($business->claimed_by, 'document_'.$businessDocument->status, 'Document '.$businessDocument->status, $businessDocument->type, ['business_id' => $business->id]);

        return back()->with('ok', 'Document '.$businessDocument->status.'.');
    }

    public function businesses(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $claim = $request->query('claim');
        $businesses = Business::when($q, fn ($x) => $x->where('name', 'like', "%$q%"))
            ->when($claim, fn ($x) => $x->where('claim_status', $claim))->orderBy('name')->paginate(25)->withQueryString();

        return view('admin.businesses', compact('businesses', 'q', 'claim'));
    }

    public function business(Business $business): View
    {
        $business->load(['documents', 'owner']);
        $latest = $business->hasMany(RiskScore::class)->latest('id')->first();

        return view('admin.business', compact('business', 'latest'));
    }

    public function updateBusiness(Request $request, Business $business): RedirectResponse
    {
        $data = $request->validate([
            'risk_override_level' => ['nullable', 'in:low,medium,high,very_high'],
            'risk_override_reason' => ['nullable', 'string', 'max:255', 'required_with:risk_override_level'],
            'recommendation' => ['required', 'in:recommended,invest_with_caution,not_recommended,not_enough_data'],
            'recommendation_reason' => ['nullable', 'string', 'max:2000', 'required_unless:recommendation,not_enough_data'],
            'claim_status' => ['required', 'in:none,pending,approved,rejected'],
            'trade_license' => ['nullable', 'string', 'max:80'],
            'tin' => ['nullable', 'string', 'max:80'],
            'years_in_operation' => ['nullable', 'integer', 'min:0', 'max:200'],
            'recalculate' => ['nullable'],
        ]);
        $claim = $data['claim_status'];
        $claimant = $business->claimed_by;
        $wasClaim = $business->claim_status;
        $business->fill(collect($data)->except(['recalculate', 'claim_status'])->all());
        $business->risk_override_level = ($data['risk_override_level'] ?? null) ?: null;
        if ($claim === 'rejected' || $claim === 'none') {
            $business->claimed_by = null;
        }
        $business->claim_status = $claim;
        $business->save();
        $this->risk->recalculate($business);
        Notifier::audit($request->user(), 'business.updated', $business, ['override' => $business->risk_override_level, 'recommendation' => $business->recommendation]);
        if ($claimant && $wasClaim !== $claim && in_array($claim, ['approved', 'rejected'], true)) {
            $this->notifier->notify($claimant, 'claim_'.$claim, $claim === 'approved' ? 'Business approved' : 'Business claim rejected', $claim === 'approved' ? "You can now post news and offers for {$business->name}." : "Your claim for {$business->name} was not approved.", ['business_id' => $business->id]);
        }

        return back()->with('ok', 'Business updated and the risk score recalculated.');
    }

    public function disputes(Request $request): View
    {
        $status = $request->query('status', 'open');
        $disputes = Dispute::with(['review.business', 'raiser'])->when($status !== 'all', fn ($q) => $q->where('status', $status))->latest('id')->paginate(20)->withQueryString();

        return view('admin.disputes', compact('disputes', 'status'));
    }

    public function resolveDispute(Request $request, Dispute $dispute): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:upheld,dismissed'], 'resolution' => ['required', 'string', 'max:2000']]);
        $dispute->update(['status' => $data['action'], 'resolution' => $data['resolution'], 'resolved_by' => $request->user()->id]);
        $review = $dispute->review;
        if ($data['action'] === 'upheld') {
            // The dispute was right: take the review back to the queue for another look.
            $review->update(['status' => 'pending', 'published_at' => null, 'evidence_verified' => false]);
            $this->risk->recalculate($review->business);
        }
        $this->notifier->notify($dispute->raised_by, 'dispute_resolved', 'Your dispute was '.$data['action'], $data['resolution'], ['review_id' => $review->id]);
        Notifier::audit($request->user(), 'dispute.'.$data['action'], $dispute);

        return back()->with('ok', 'Dispute '.$data['action'].'.');
    }

    public function users(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $users = User::when($q, fn ($x) => $x->where('name', 'like', "%$q%")->orWhere('phone', 'like', "%$q%"))->latest('id')->paginate(30)->withQueryString();

        return view('admin.users', compact('users', 'q'));
    }

    public function setRole(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only admins can change roles.');
        $data = $request->validate(['role' => ['required', 'in:investor,owner,moderator,admin']]);
        abort_if($user->id === $request->user()->id, 422, 'You cannot change your own role.');
        $user->update($data);
        Notifier::audit($request->user(), 'user.role', $user, $data);

        return back()->with('ok', $user->name.' is now '.$data['role'].'.');
    }

    /** Confirms a phone number by hand, for people who never received their code. */
    public function verifyPhone(Request $request, User $user): RedirectResponse
    {
        $user->forceFill(['phone_verified_at' => now()])->save();
        Notifier::audit($request->user(), 'user.phone_verified', $user);

        return back()->with('ok', $user->name.'\'s phone number is now confirmed.');
    }

    public function posts(Request $request): View
    {
        $status = $request->query('status', 'all');
        $posts = BusinessPost::with(['business', 'author'])->withCount('comments')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))->latest('id')->paginate(20)->withQueryString();

        return view('admin.posts', compact('posts', 'status'));
    }

    public function post(BusinessPost $post): View
    {
        $post->load(['business', 'author', 'comments.user']);

        return view('admin.post', compact('post'));
    }

    public function setPostStatus(Request $request, BusinessPost $post): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:published,hidden']]);
        $post->update($data);
        Notifier::audit($request->user(), 'post.'.$data['status'], $post);

        return back()->with('ok', 'Post '.($data['status'] === 'hidden' ? 'hidden from investors.' : 'is visible again.'));
    }

    public function deletePost(Request $request, BusinessPost $post): RedirectResponse
    {
        Notifier::audit($request->user(), 'post.deleted', $post, ['title' => $post->title]);
        $post->delete();

        return redirect()->route('admin.posts')->with('ok', 'Post deleted.');
    }

    public function deleteComment(Request $request, BusinessPostComment $comment): RedirectResponse
    {
        Notifier::audit($request->user(), 'comment.deleted', $comment);
        $comment->delete();

        return back()->with('ok', 'Comment deleted.');
    }
}
