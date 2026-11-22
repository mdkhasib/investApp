<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessDocument;
use App\Models\Dispute;
use App\Models\Investment;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReviewRiskTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_moderation_publishes_notifies_and_affects_risk(): void
    {
        Storage::fake('local');
        $reviewer = User::factory()->create(['name' => 'Rahim Uddin']);
        $tracker = User::factory()->create();
        $mod = User::factory()->create(['role' => 'moderator', 'phone' => '01700000001']);
        $biz = Business::create(['name' => 'Bad Traders', 'type' => 'business', 'years_in_operation' => 1]);
        $inv = Investment::create(['user_id' => $tracker->id, 'business_id' => $biz->id, 'type' => 'individual', 'title' => 'Bad Traders', 'start_date' => now(), 'duration_months' => 6]);

        Sanctum::actingAs($reviewer);
        $res = $this->post("/api/v1/businesses/{$biz->id}/reviews", [
            'type' => 'warning', 'rating_overall' => 1, 'rating_payment' => 1, 'body' => 'Stopped paying after the second month.',
            'evidence' => [UploadedFile::fake()->image('receipt.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated();
        $reviewId = $res->json('review.id');

        // Not public while pending.
        $this->getJson("/api/v1/businesses/{$biz->id}")->assertJsonCount(0, 'reviews');

        // Staff approve it in the web admin panel.
        $this->actingAs($mod)->post(route('admin.reviews.decide', $reviewId), ['action' => 'approve'])->assertRedirect();
        $this->assertTrue(Review::find($reviewId)->evidence_verified);

        Sanctum::actingAs($reviewer);
        $show = $this->getJson("/api/v1/businesses/{$biz->id}")->assertOk();
        $show->assertJsonCount(1, 'reviews');
        $show->assertJsonPath('reviews.0.reviewer', 'Rahim U.');
        $show->assertJsonPath('reviews.0.evidence_verified', true);
        $this->assertSame('high', $biz->fresh()->risk_level === 'unrated' ? 'unrated' : ($biz->fresh()->risk_score < 60 ? 'high' : $biz->fresh()->risk_level));

        // Everyone tracking the business is warned.
        $this->assertDatabaseHas('app_notifications', ['user_id' => $tracker->id, 'type' => 'business_warning']);

        // An admin override and written recommendation win over the automatic level.
        $admin = User::factory()->create(['role' => 'admin', 'phone' => '01700000000']);
        $this->actingAs($admin)->post(route('admin.businesses.update', $biz), [
            'risk_override_level' => 'very_high', 'risk_override_reason' => 'Confirmed default', 'recommendation' => 'not_recommended',
            'recommendation_reason' => 'Three investors report no payments.', 'claim_status' => 'none',
        ])->assertSessionHasNoErrors();
        Sanctum::actingAs($tracker);
        $this->getJson("/api/v1/businesses/{$biz->id}")->assertJsonPath('business.risk_level', 'very_high')->assertJsonPath('business.recommendation', 'not_recommended');
        $this->getJson('/api/v1/businesses?risk_level=very_high')->assertJsonCount(1, 'data');
    }

    public function test_owner_reply_requires_an_approved_claim(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $biz = Business::create(['name' => 'Shop A', 'type' => 'shop']);
        $review = Review::create(['business_id' => $biz->id, 'user_id' => $other->id, 'type' => 'positive', 'rating_overall' => 5, 'body' => 'Great payer overall.', 'status' => 'approved', 'published_at' => now()]);

        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/businesses/{$biz->id}/claim")->assertOk();
        $this->postJson("/api/v1/reviews/{$review->id}/reply", ['body' => 'Thanks!'])->assertForbidden();

        $biz->update(['claim_status' => 'approved']);
        $this->postJson("/api/v1/reviews/{$review->id}/reply", ['body' => 'Thanks!'])->assertCreated();
        $this->postJson("/api/v1/reviews/{$review->id}/disputes", ['reason' => 'This reviewer never invested with us.'])->assertCreated();
    }

    public function test_every_admin_page_renders_for_staff(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'phone' => '01700000000']);
        $biz = Business::create(['name' => 'Shop A', 'type' => 'shop']);
        $reviewer = User::factory()->create();
        $review = Review::create(['business_id' => $biz->id, 'user_id' => $reviewer->id, 'type' => 'warning', 'rating_overall' => 2, 'body' => 'Late payments again and again.', 'status' => 'pending']);
        Dispute::create(['review_id' => $review->id, 'raised_by' => $reviewer->id, 'reason' => 'This is disputed by the owner.']);
        BusinessDocument::create(['business_id' => $biz->id, 'type' => 'tin', 'path' => 'x.pdf', 'original_name' => 'x.pdf']);
        AuditLog::create(['user_id' => $admin->id, 'action' => 'test.action']);
        AuditLog::create(['user_id' => null, 'action' => 'system.action']);

        $this->actingAs($admin);
        foreach (['admin.dashboard', 'admin.reviews', 'admin.documents', 'admin.businesses', 'admin.disputes', 'admin.users'] as $name) {
            $this->get(route($name))->assertOk();
        }
        $this->get(route('admin.reviews.show', $review))->assertOk()->assertSee('Late payments');
        $this->get(route('admin.businesses.show', $biz))->assertOk();
        $this->get(route('admin.reviews', ['status' => 'all']))->assertOk();
    }

    public function test_investors_cannot_open_the_admin_panel(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->actingAs(User::factory()->create())->get(route('admin.reviews'))->assertForbidden();
    }
}
