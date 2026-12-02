<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Presenter;
use App\Models\Business;
use App\Models\BusinessDocument;
use App\Models\BusinessPostComment;
use App\Models\Investment;
use App\Models\RiskScore;
use App\Models\User;
use App\Services\Notifier;
use App\Services\RiskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusinessController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Business::query();
        if ($s = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('phone', 'like', "%$s%")->orWhere('owner_name', 'like', "%$s%"));
        }
        foreach (['area', 'category', 'type'] as $col) {
            if ($v = $request->query($col)) {
                $q->where($col, 'like', "%$v%");
            }
        }
        if ($risk = $request->query('risk_level')) {
            $levels = explode(',', $risk);
            $q->where(fn ($w) => $w->whereIn('risk_override_level', $levels)
                ->orWhere(fn ($x) => $x->whereNull('risk_override_level')->whereIn('risk_level', $levels)));
        }
        $page = $q->orderBy('name')->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($b) => Presenter::business($b))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, Business $business): JsonResponse
    {
        $user = $request->user();
        $reviews = $business->approvedReviews()->with(['user:id,name', 'evidence', 'replies.user'])->latest('published_at')->limit(30)->get();
        $latestRisk = $business->hasMany(RiskScore::class)->latest('id')->first();

        return response()->json([
            'business' => Presenter::business($business, true) + [
                'is_owner' => $business->claimed_by === $user->id,
                'documents' => $business->claimed_by === $user->id
                    ? $business->documents->map(fn ($d) => ['id' => $d->id, 'type' => $d->type, 'status' => $d->status, 'name' => $d->original_name])->all()
                    : $business->documents->where('status', 'verified')->map(fn ($d) => ['id' => $d->id, 'type' => $d->type, 'status' => $d->status])->values()->all(),
            ],
            'stats' => [
                'review_count' => $reviews->count(),
                'average_rating' => $reviews->avg('rating_overall') ? round($reviews->avg('rating_overall'), 2) : null,
                'investors_tracking' => Investment::where('business_id', $business->id)->distinct('user_id')->count('user_id'),
                'risk_factors' => $latestRisk?->factors,
            ],
            'i_invest_here' => Investment::where('business_id', $business->id)->where('user_id', $user->id)->exists(),
            'reviews' => $reviews->map(fn ($r) => Presenter::review($r, $user))->values(),
        ]);
    }

    public function store(Request $request, RiskService $risk): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', 'in:business,individual,shop'],
            'owner_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'category' => ['nullable', 'string', 'max:80'],
            'area' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'years_in_operation' => ['nullable', 'integer', 'min:0', 'max:200'],
        ]);
        $b = Business::create($data + ['created_by' => $request->user()->id]);
        $risk->recalculate($b);

        return response()->json(['business' => Presenter::business($b->fresh(), true)], 201);
    }

    /** The businesses I own or have asked to own, with a few numbers for each. */
    public function mine(Request $request): JsonResponse
    {
        $businesses = Business::where('claimed_by', $request->user()->id)->where('claim_status', '!=', 'none')
            ->withCount(['posts', 'approvedReviews'])->orderBy('name')->get();

        return response()->json(['data' => $businesses->map(fn ($b) => Presenter::business($b) + [
            'posts_count' => $b->posts_count,
            'review_count' => $b->approved_reviews_count,
            'comments_count' => BusinessPostComment::whereIn('business_post_id', $b->posts()->select('id'))->count(),
            'investors_tracking' => Investment::where('business_id', $b->id)->distinct('user_id')->count('user_id'),
        ])->values()]);
    }

    public function claim(Request $request, Business $business): JsonResponse
    {
        $user = $request->user();
        if ($business->claim_status === 'approved') {
            return response()->json(['message' => 'This profile is already claimed.'], 422);
        }
        if ($business->claim_status === 'pending' && $business->claimed_by !== $user->id) {
            return response()->json(['message' => 'Another claim for this profile is being reviewed.'], 422);
        }
        $business->update(['claimed_by' => $user->id, 'claim_status' => 'pending']);
        Notifier::audit($user, 'business.claim_requested', $business);
        app(Notifier::class)->notifyMany(User::whereIn('role', ['admin', 'moderator'])->get(), 'claim_new', 'New business claim', "{$user->name} wants to manage {$business->name}.", ['business_id' => $business->id]);

        return response()->json(['message' => 'Claim submitted. An admin will review it.', 'business' => Presenter::business($business)]);
    }

    public function document(Request $request, Business $business): JsonResponse
    {
        abort_unless($business->claimed_by === $request->user()->id && in_array($business->claim_status, ['pending', 'approved'], true), 403, 'Only the profile owner can upload documents.');
        $data = $request->validate([
            'type' => ['required', 'in:trade_license,tin,address,ownership,other'],
            'file' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,pdf'],
        ]);
        $file = $request->file('file');
        $doc = BusinessDocument::create([
            'business_id' => $business->id,
            'type' => $data['type'],
            'path' => $file->store('business-documents', 'local'),
            'original_name' => $file->getClientOriginalName(),
            'uploaded_by' => $request->user()->id,
        ]);

        return response()->json(['document' => ['id' => $doc->id, 'type' => $doc->type, 'status' => $doc->status]], 201);
    }
}
