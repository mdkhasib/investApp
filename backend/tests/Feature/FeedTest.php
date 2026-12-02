<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Business;
use App\Models\BusinessPost;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Investment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FeedTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): array
    {
        $owner = User::factory()->create(['role' => 'owner', 'name' => 'Owner Olive']);
        $biz = Business::create(['name' => 'Olive Foods', 'type' => 'business', 'claimed_by' => $owner->id, 'claim_status' => 'approved']);

        return [$owner, $biz];
    }

    private function makePost(Business $biz, User $by, array $extra = []): BusinessPost
    {
        return BusinessPost::create($extra + ['business_id' => $biz->id, 'user_id' => $by->id, 'kind' => 'news', 'title' => 'Hello', 'body' => 'World']);
    }

    public function test_owner_claims_a_business_and_posting_works_only_after_admin_approval(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $admin = User::factory()->create(['role' => 'admin', 'phone' => '01700000000']);
        $biz = Business::create(['name' => 'Olive Foods', 'type' => 'business']);

        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/businesses/{$biz->id}/claim")->assertOk();
        $this->assertSame(1, AppNotification::where('user_id', $admin->id)->where('type', 'claim_new')->count());
        $this->postJson("/api/v1/businesses/{$biz->id}/posts", ['kind' => 'news', 'title' => 'Hi', 'body' => 'Not yet'])->assertForbidden();
        $this->getJson('/api/v1/my/businesses')->assertOk()->assertJsonPath('data.0.claim_status', 'pending');

        $this->actingAs($admin)->post(route('admin.businesses.update', $biz), [
            'claim_status' => 'approved', 'recommendation' => 'not_enough_data',
        ])->assertRedirect();
        $this->assertSame(1, AppNotification::where('user_id', $owner->id)->where('type', 'claim_approved')->count());

        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/businesses/{$biz->id}/posts", ['kind' => 'news', 'title' => 'Hi', 'body' => 'Now it works'])->assertCreated()->assertJsonPath('post.can_manage', true);
    }

    public function test_a_second_person_cannot_take_over_a_claim_that_is_being_reviewed(): void
    {
        $first = User::factory()->create(['role' => 'owner']);
        $second = User::factory()->create(['role' => 'owner']);
        $biz = Business::create(['name' => 'Olive Foods', 'type' => 'business']);

        Sanctum::actingAs($first);
        $this->postJson("/api/v1/businesses/{$biz->id}/claim")->assertOk();
        Sanctum::actingAs($second);
        $this->postJson("/api/v1/businesses/{$biz->id}/claim")->assertUnprocessable();
        $this->assertSame($first->id, $biz->fresh()->claimed_by);
    }

    public function test_a_news_post_and_an_offer_validate_and_notify_the_investors_of_that_business(): void
    {
        [$owner, $biz] = $this->owner();
        $investor = User::factory()->create();
        $stranger = User::factory()->create();
        Investment::create(['user_id' => $investor->id, 'business_id' => $biz->id, 'type' => 'individual', 'title' => 'Olive', 'start_date' => today(), 'duration_months' => 6]);

        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/businesses/{$biz->id}/posts", ['kind' => 'sale', 'title' => 'x', 'body' => 'y'])->assertUnprocessable();
        $this->postJson("/api/v1/businesses/{$biz->id}/posts", ['kind' => 'offer', 'title' => 'Old', 'body' => 'y', 'offer_ends_on' => today()->subDay()->toDateString()])->assertUnprocessable();
        $r = $this->postJson("/api/v1/businesses/{$biz->id}/posts", ['kind' => 'offer', 'title' => '10% off', 'body' => 'Short offer', 'offer_ends_on' => today()->addDays(5)->toDateString()])->assertCreated();
        $r->assertJsonPath('post.offer_active', true)->assertJsonPath('post.business.name', 'Olive Foods');

        $this->assertSame(1, AppNotification::where('user_id', $investor->id)->where('type', 'post_new')->count());
        $this->assertSame(0, AppNotification::where('user_id', $stranger->id)->count());
        $this->assertSame(0, AppNotification::where('user_id', $owner->id)->where('type', 'post_new')->count());
    }

    public function test_only_the_approved_owner_can_post_edit_or_delete(): void
    {
        [$owner, $biz] = $this->owner();
        $other = User::factory()->create(['role' => 'owner']);
        $post = $this->makePost($biz, $owner);

        Sanctum::actingAs($other);
        $this->postJson("/api/v1/businesses/{$biz->id}/posts", ['kind' => 'news', 'title' => 'Spam', 'body' => 'x'])->assertForbidden();
        $this->putJson("/api/v1/posts/{$post->id}", ['kind' => 'news', 'title' => 'Hacked', 'body' => 'x'])->assertForbidden();
        $this->deleteJson("/api/v1/posts/{$post->id}")->assertForbidden();

        Sanctum::actingAs($owner);
        $this->putJson("/api/v1/posts/{$post->id}", ['kind' => 'news', 'title' => 'Edited', 'body' => 'x'])->assertOk()->assertJsonPath('post.title', 'Edited');
        $this->deleteJson("/api/v1/posts/{$post->id}")->assertOk();
        $this->assertDatabaseMissing('business_posts', ['id' => $post->id]);
    }

    public function test_the_feed_lists_published_posts_of_approved_businesses_with_filters(): void
    {
        [$owner, $biz] = $this->owner();
        $unclaimed = Business::create(['name' => 'No Owner', 'type' => 'shop']);
        $this->makePost($biz, $owner, ['title' => 'News one']);
        $this->makePost($biz, $owner, ['title' => 'Offer one', 'kind' => 'offer']);
        $this->makePost($biz, $owner, ['title' => 'Hidden one', 'status' => 'hidden']);
        $this->makePost($unclaimed, $owner, ['title' => 'Orphan']);
        $investor = User::factory()->create();

        Sanctum::actingAs($investor);
        $titles = collect($this->getJson('/api/v1/feed')->assertOk()->json('data'))->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['News one', 'Offer one'], $titles);
        $this->assertSame(['Offer one'], collect($this->getJson('/api/v1/feed?kind=offer')->json('data'))->pluck('title')->all());
        $this->assertSame([], $this->getJson('/api/v1/feed?scope=following')->json('data'));
        // nothing from a business the investor does not own shows hidden posts
        $this->assertCount(2, $this->getJson("/api/v1/feed?business_id={$biz->id}")->json('data'));

        Investment::create(['user_id' => $investor->id, 'business_id' => $biz->id, 'type' => 'individual', 'title' => 'Olive', 'start_date' => today(), 'duration_months' => 6]);
        $this->assertCount(2, $this->getJson('/api/v1/feed?scope=following')->json('data'));

        // the owner also sees the hidden post on their own business, and flagged as hidden
        Sanctum::actingAs($owner);
        $mine = collect($this->getJson("/api/v1/feed?business_id={$biz->id}")->json('data'));
        $this->assertCount(3, $mine);
        $this->assertTrue($mine->contains('status', 'hidden'));
    }

    public function test_members_of_a_group_that_invested_follow_the_business_and_get_its_news(): void
    {
        [$owner, $biz] = $this->owner();
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $invited = User::factory()->create(); // invited but never accepted
        $group = Group::create(['name' => 'Project B', 'admin_id' => $admin->id]);
        Investment::create(['user_id' => $admin->id, 'business_id' => $biz->id, 'group_id' => $group->id, 'type' => 'group', 'title' => 'Olive', 'start_date' => today(), 'duration_months' => 6]);
        GroupMember::create(['group_id' => $group->id, 'user_id' => $admin->id, 'phone' => $admin->phone, 'status' => 'accepted', 'is_admin' => true]);
        GroupMember::create(['group_id' => $group->id, 'user_id' => $member->id, 'phone' => $member->phone, 'status' => 'accepted']);
        GroupMember::create(['group_id' => $group->id, 'user_id' => $invited->id, 'phone' => $invited->phone, 'status' => 'invited']);

        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/businesses/{$biz->id}/posts", ['kind' => 'news', 'title' => 'Group news', 'body' => 'x'])->assertCreated();
        $this->assertSame(1, AppNotification::where('user_id', $member->id)->where('type', 'post_new')->count());
        $this->assertSame(1, AppNotification::where('user_id', $admin->id)->where('type', 'post_new')->count());
        $this->assertSame(0, AppNotification::where('user_id', $invited->id)->count());

        Sanctum::actingAs($member);
        $this->assertCount(1, $this->getJson('/api/v1/feed?scope=following')->json('data'));
        Sanctum::actingAs($invited);
        $this->assertCount(0, $this->getJson('/api/v1/feed?scope=following')->json('data'));
    }

    public function test_investors_comment_the_owner_is_told_and_comments_can_be_deleted_by_the_right_people(): void
    {
        [$owner, $biz] = $this->owner();
        $post = $this->makePost($biz, $owner);
        $investor = User::factory()->create(['name' => 'Karim']);
        $other = User::factory()->create();

        Sanctum::actingAs($investor);
        $this->postJson("/api/v1/posts/{$post->id}/comments", ['body' => ''])->assertUnprocessable();
        $c = $this->postJson("/api/v1/posts/{$post->id}/comments", ['body' => 'Is the offer open to new investors?'])->assertCreated()->assertJsonPath('comment.can_delete', true)->json('comment');
        $this->assertSame(1, AppNotification::where('user_id', $owner->id)->where('type', 'post_comment')->count());

        $show = $this->getJson("/api/v1/posts/{$post->id}")->assertOk();
        $show->assertJsonPath('post.comment_count', 1)->assertJsonPath('comments.0.user.name', 'Karim');

        Sanctum::actingAs($other);
        $this->assertFalse($this->getJson("/api/v1/posts/{$post->id}")->json('comments.0.can_delete'));
        $this->deleteJson("/api/v1/post-comments/{$c['id']}")->assertForbidden();

        // the business owner can remove it, and the person who wrote it could
        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/posts/{$post->id}/comments", ['body' => 'Yes, until Friday.'])->assertCreated()->assertJsonPath('comment.user.is_business_owner', true);
        $this->deleteJson("/api/v1/post-comments/{$c['id']}")->assertOk();
        $this->assertDatabaseMissing('business_post_comments', ['id' => $c['id']]);
        // commenting on your own post does not notify yourself
        $this->assertSame(1, AppNotification::where('user_id', $owner->id)->where('type', 'post_comment')->count());
    }

    public function test_hidden_posts_vanish_for_investors_and_cannot_be_commented_on(): void
    {
        [$owner, $biz] = $this->owner();
        $admin = User::factory()->create(['role' => 'moderator', 'phone' => '01700000001']);
        $post = $this->makePost($biz, $owner);
        $investor = User::factory()->create();

        $this->actingAs($admin)->post(route('admin.posts.status', $post), ['status' => 'hidden'])->assertRedirect();
        $this->assertSame('hidden', $post->fresh()->status);
        $this->actingAs($admin)->get(route('admin.posts'))->assertOk()->assertSee('Hello');
        $this->actingAs($admin)->get(route('admin.posts.show', $post))->assertOk();

        Sanctum::actingAs($investor);
        $this->getJson("/api/v1/posts/{$post->id}")->assertNotFound();
        $this->postJson("/api/v1/posts/{$post->id}/comments", ['body' => 'hello'])->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/feed')->json('data'));
    }

    public function test_moderators_can_delete_posts_and_comments_from_the_admin_panel(): void
    {
        [$owner, $biz] = $this->owner();
        $mod = User::factory()->create(['role' => 'moderator', 'phone' => '01700000001']);
        $post = $this->makePost($biz, $owner);
        $comment = $post->comments()->create(['user_id' => $owner->id, 'body' => 'rude comment']);

        $this->actingAs($mod)->post(route('admin.comments.delete', $comment))->assertRedirect();
        $this->assertDatabaseMissing('business_post_comments', ['id' => $comment->id]);
        $this->actingAs($mod)->post(route('admin.posts.delete', $post))->assertRedirect(route('admin.posts'));
        $this->assertDatabaseMissing('business_posts', ['id' => $post->id]);
    }

    public function test_my_businesses_reports_posts_comments_and_investors(): void
    {
        [$owner, $biz] = $this->owner();
        $investor = User::factory()->create();
        Investment::create(['user_id' => $investor->id, 'business_id' => $biz->id, 'type' => 'individual', 'title' => 'Olive', 'start_date' => today(), 'duration_months' => 6]);
        $post = $this->makePost($biz, $owner);
        $post->comments()->create(['user_id' => $investor->id, 'body' => 'hi']);

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/my/businesses')->assertOk()
            ->assertJsonPath('data.0.name', 'Olive Foods')->assertJsonPath('data.0.posts_count', 1)
            ->assertJsonPath('data.0.comments_count', 1)->assertJsonPath('data.0.investors_tracking', 1);
        Sanctum::actingAs($investor);
        $this->getJson('/api/v1/my/businesses')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_every_admin_page_for_posts_loads(): void
    {
        [$owner, $biz] = $this->owner();
        $admin = User::factory()->create(['role' => 'admin', 'phone' => '01700000000']);
        $this->makePost($biz, $owner);
        $this->actingAs($admin)->get(route('admin.posts'))->assertOk();
        $this->actingAs($admin)->get(route('admin.users'))->assertOk();
        $this->actingAs($admin)->get(route('admin.settings'))->assertOk()->assertSee('SMS gateway');
    }
}
