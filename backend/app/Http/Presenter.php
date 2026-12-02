<?php

namespace App\Http;

use App\Models\Business;
use App\Models\BusinessPost;
use App\Models\BusinessPostComment;
use App\Models\Document;
use App\Models\Investment;
use App\Models\PaymentSchedule;
use App\Models\Review;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\URL;

/**
 * Small, explicit API shapes. Money is always a decimal string ("12345.67"), never a float.
 */
final class Presenter
{
    /**
     * @return array<string, mixed>
     */
    public static function user(User $u): array
    {
        return ['id' => $u->id, 'name' => $u->name, 'phone' => $u->phone, 'email' => $u->email, 'role' => $u->role, 'locale' => $u->locale, 'phone_verified' => $u->hasVerifiedPhone()];
    }

    /**
     * A news / offer post. `can_manage` tells the app whether to show edit and delete.
     *
     * @return array<string, mixed>
     */
    public static function post(BusinessPost $p, ?User $viewer = null): array
    {
        $b = $p->business;

        return [
            'id' => $p->id,
            'kind' => $p->kind,
            'title' => $p->title,
            'body' => $p->body,
            'offer_ends_on' => $p->offer_ends_on?->toDateString(),
            'offer_active' => $p->kind === 'offer' ? ! $p->isExpiredOffer() : null,
            'status' => $p->status,
            'created_at' => $p->created_at->toIso8601String(),
            'comment_count' => (int) ($p->comments_count ?? $p->comments()->count()),
            'business' => ['id' => $b->id, 'name' => $b->name, 'category' => $b->category, 'area' => $b->area, 'risk_level' => $b->effectiveRiskLevel(), 'is_verified' => $b->is_verified],
            'can_manage' => $viewer && ($viewer->isStaff() || ($b->claimed_by === $viewer->id && $b->claim_status === 'approved')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function comment(BusinessPostComment $c, User $viewer, BusinessPost $post): array
    {
        $ownerId = $post->business->claimed_by;

        return [
            'id' => $c->id,
            'body' => $c->body,
            'created_at' => $c->created_at->toIso8601String(),
            'user' => ['id' => $c->user->id, 'name' => $c->user->name, 'is_business_owner' => $c->user->id === $ownerId],
            'can_delete' => $c->user_id === $viewer->id || $viewer->isStaff() || $ownerId === $viewer->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function business(Business $b, bool $detail = false): array
    {
        $a = [
            'id' => $b->id,
            'name' => $b->name,
            'type' => $b->type,
            'category' => $b->category,
            'area' => $b->area,
            'phone' => $b->phone,
            'owner_name' => $b->owner_name,
            'years_in_operation' => $b->years_in_operation,
            'is_verified' => $b->is_verified,
            'risk_score' => $b->risk_score,
            'risk_level' => $b->effectiveRiskLevel(),
            'recommendation' => $b->recommendation,
            'recommendation_reason' => $b->recommendation_reason,
            'claim_status' => $b->claim_status,
        ];
        if ($detail) {
            $a += [
                'address' => $b->address,
                // Licence / TIN numbers are only shown once an admin has verified the documents.
                'trade_license' => $b->is_verified ? $b->trade_license : null,
                'tin' => $b->is_verified ? $b->tin : null,
            ];
        }

        return $a;
    }

    /**
     * @return array<string, mixed>
     */
    public static function investment(Investment $i): array
    {
        $t = $i->terms;

        return [
            'id' => $i->id,
            'type' => $i->type,
            'group_id' => $i->group_id,
            'title' => $i->title,
            'business' => $i->business ? self::business($i->business) : null,
            'start_date' => $i->start_date->toDateString(),
            'duration_months' => $i->duration_months,
            'contact_name' => $i->contact_name,
            'contact_phone' => $i->contact_phone,
            'payment_day' => $i->payment_day,
            'status' => $i->status,
            'notes' => $i->notes,
            'terms' => $t ? [
                'deal_type' => $t->deal_type,
                'rate_percent' => $t->rate_percent,
                'fixed_amount' => $t->fixed_amount,
                'expected_monthly_profit' => $t->expected_monthly_profit,
                'maturity_amount' => $t->maturity_amount,
                'installments' => $t->installments,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function schedule(PaymentSchedule $r): array
    {
        return [
            'id' => $r->id,
            'seq' => $r->seq,
            'due_date' => $r->due_date->toDateString(),
            'expected_profit' => $r->expected_profit,
            'expected_principal' => $r->expected_principal,
            'expected_amount' => $r->expected_amount,
            'received_amount' => $r->received_amount,
            'status' => $r->status,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function transaction(Transaction $t): array
    {
        return ['id' => $t->id, 'type' => $t->type, 'amount' => $t->amount, 'paid_on' => $t->paid_on->toDateString(), 'note' => $t->note, 'schedule_id' => $t->schedule_id];
    }

    /**
     * @return array<string, mixed>
     */
    public static function document(Document $d): array
    {
        return [
            'id' => $d->id,
            'name' => $d->name,
            'mime' => $d->mime,
            'size' => $d->size,
            'created_at' => $d->created_at?->toIso8601String(),
            'url' => URL::temporarySignedRoute('files.document', now()->addMinutes(30), ['document' => $d->id]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function review(Review $r, ?User $viewer = null): array
    {
        $canSeeEvidence = $viewer && ($viewer->id === $r->user_id || $viewer->isStaff());
        $a = [
            'id' => $r->id,
            'business_id' => $r->business_id,
            'type' => $r->type,
            'title' => $r->title,
            'body' => $r->body,
            'status' => $r->status,
            'ratings' => [
                'payment' => $r->rating_payment,
                'honesty' => $r->rating_honesty,
                'communication' => $r->rating_communication,
                'documentation' => $r->rating_documentation,
                'overall' => $r->rating_overall,
            ],
            'evidence_verified' => $r->evidence_verified,
            'mine' => $viewer !== null && $viewer->id === $r->user_id,
            'evidence_count' => $r->evidence->count(),
            'reviewer' => self::maskName($r->user?->name ?? ''),
            'published_at' => $r->published_at?->toIso8601String(),
            'created_at' => $r->created_at?->toIso8601String(),
            'moderator_note' => $viewer && $viewer->id === $r->user_id ? $r->moderator_note : null,
            'replies' => $r->replies->map(fn ($x) => ['id' => $x->id, 'body' => $x->body, 'by' => $x->user?->name, 'created_at' => $x->created_at?->toIso8601String()])->all(),
        ];
        if ($canSeeEvidence) {
            $a['evidence'] = $r->evidence->map(fn ($e) => [
                'id' => $e->id,
                'name' => $e->original_name,
                'url' => URL::temporarySignedRoute('files.evidence', now()->addMinutes(30), ['evidence' => $e->id]),
            ])->all();
        }

        return $a;
    }

    /** Reviewers are shown as "Rahim K." so reviews stay honest without exposing full identities. */
    public static function maskName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        if (count($parts) < 2) {
            return $parts[0] ?? 'Investor';
        }

        return $parts[0].' '.mb_substr(end($parts), 0, 1).'.';
    }
}
