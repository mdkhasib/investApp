<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\BusinessPost;
use App\Models\BusinessPostComment;
use App\Models\Group;
use App\Models\Investment;
use App\Models\Review;
use App\Models\User;
use App\Services\GroupService;
use App\Services\Money;
use App\Services\RiskService;
use App\Services\ScheduleService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Demo data that reproduces the worked example in the plan (Shop A individual + Group B with Rahim as admin).
 *
 * Logins (password for all: password123):
 *   admin      01700000000   web admin panel
 *   moderator  01700000001   web admin panel
 *   you        01711111111   investor, owns Shop A (200,000) and 20% of Group B
 *   rahim      01722222222   group admin of Group B
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $pw = 'password123';
        User::create(['name' => 'Platform Admin', 'phone' => '01700000000', 'phone_verified_at' => now(), 'password' => $pw, 'role' => 'admin', 'locale' => 'en']);
        User::create(['name' => 'Moderator One', 'phone' => '01700000001', 'phone_verified_at' => now(), 'password' => $pw, 'role' => 'moderator', 'locale' => 'en']);
        $you = User::create(['name' => 'Karim Hossain', 'phone' => '01711111111', 'phone_verified_at' => now(), 'password' => $pw, 'locale' => 'en']);
        $rahim = User::create(['name' => 'Rahim Uddin', 'phone' => '01722222222', 'phone_verified_at' => now(), 'password' => $pw, 'locale' => 'en']);
        $m3 = User::create(['name' => 'Member Three', 'phone' => '01733333333', 'phone_verified_at' => now(), 'password' => $pw]);
        $m4 = User::create(['name' => 'Member Four', 'phone' => '01744444444', 'phone_verified_at' => now(), 'password' => $pw]);
        $m5 = User::create(['name' => 'Member Five', 'phone' => '01755555555', 'phone_verified_at' => now(), 'password' => $pw]);

        $shopA = Business::create(['name' => 'Shop A', 'type' => 'shop', 'owner_name' => 'Abdul Alim', 'phone' => '01800000001', 'category' => 'Grocery', 'area' => 'Mirpur, Dhaka', 'years_in_operation' => 6, 'created_by' => $you->id]);
        $traders = Business::create(['name' => 'Rahman Traders', 'type' => 'business', 'owner_name' => 'Rafiq Rahman', 'phone' => '01800000002', 'category' => 'Wholesale', 'area' => 'Chattogram', 'years_in_operation' => 12, 'created_by' => $you->id]);
        $fabric = Business::create(['name' => 'Nila Fabrics', 'type' => 'business', 'owner_name' => 'Nila Akter', 'phone' => '01800000003', 'category' => 'Textile', 'area' => 'Narayanganj', 'years_in_operation' => 2, 'created_by' => $rahim->id]);
        $groupBiz = Business::create(['name' => 'Green Valley Poultry', 'type' => 'business', 'owner_name' => 'Sohel Rana', 'phone' => '01800000004', 'category' => 'Poultry', 'area' => 'Gazipur', 'years_in_operation' => 4, 'created_by' => $rahim->id]);

        // A couple of approved reviews so risk ratings are populated.
        foreach ([[$traders, 'positive', 5, 'Always paid on time for two years.'], [$traders, 'positive', 4, 'Good communication, small delays at Eid.'], [$fabric, 'warning', 2, 'Missed three payments in a row and stopped answering calls.']] as [$biz, $type, $stars, $body]) {
            Review::create(['business_id' => $biz->id, 'user_id' => $rahim->id, 'type' => $type, 'rating_overall' => $stars, 'rating_payment' => $stars, 'body' => $body, 'status' => 'approved', 'published_at' => now()]);
        }

        $schedule = app(ScheduleService::class);
        $start = Carbon::today()->subMonths(3)->startOfMonth()->addDays(4);

        // Individual: invest 2,00,000 in Shop A at 3% monthly = 6,000/month.
        $inv = Investment::create(['user_id' => $you->id, 'business_id' => $shopA->id, 'type' => 'individual', 'title' => 'Shop A', 'start_date' => $start, 'duration_months' => 12, 'contact_name' => 'Abdul Alim', 'contact_phone' => '01800000001', 'payment_day' => 5]);
        $inv->terms()->create(['deal_type' => 'fixed_percent', 'rate_percent' => 3]);
        $inv->transactions()->create(['type' => 'investment', 'amount' => 200000, 'paid_on' => $start]);
        $schedule->rebuild($inv);
        foreach ([1, 2] as $k) {
            $date = $schedule->dueDate($start, $k, 5);
            $inv->transactions()->create(['type' => 'profit', 'amount' => 6000, 'paid_on' => $date, 'schedule_id' => $inv->schedule()->get()[$k - 1]->id]);
        }
        $schedule->refresh($inv);

        // Group B: Rahim 3,00,000 (admin) / You 2,00,000 / Member 3 2,00,000 / Member 4 1,50,000 / Member 5 1,50,000.
        $groups = app(GroupService::class);
        $group = $groups->create($rahim, [
            'name' => 'Project B', 'business_id' => $groupBiz->id, 'admin_fee_percent' => 0, 'my_contribution' => 300000,
            'start_date' => $start->toDateString(), 'duration_months' => 12, 'payment_day' => 10, 'contact_name' => 'Sohel Rana', 'contact_phone' => '01800000004',
            'deal' => ['type' => 'fixed_amount', 'fixed_amount' => 40000],
        ]);
        foreach ([[$you, 200000], [$m3, 200000], [$m4, 150000], [$m5, 150000]] as [$u, $amt]) {
            $groups->invite($group, $u->phone, $u->name, $amt);
        }
        foreach ($group->members()->where('is_admin', false)->get() as $mem) {
            $groups->respond($mem, true);
        }
        // Make the share version for the whole group effective from the start of the project.
        $group->shareVersions()->delete();
        $groups->createVersion($group, $start, 'Initial shares');
        $groups->syncSchedule($group);
        $groups->record($group, $rahim, 'investment', Money::cents(1000000), $start, 'Invested in Green Valley Poultry');
        $groups->record($group, $rahim, 'profit', Money::cents(40000), Carbon::today()->subMonth()->startOfMonth()->addDays(9), 'Monthly profit');
        $groups->record($group, $rahim, 'expense', Money::cents(2000), Carbon::today()->subMonth()->startOfMonth()->addDays(10), 'Travel and documentation');

        // Two business owners with approved profiles, posting news and offers that investors can comment on.
        $alim = User::create(['name' => 'Abdul Alim', 'phone' => '01766666666', 'phone_verified_at' => now(), 'password' => $pw, 'role' => 'owner', 'locale' => 'en']);
        $sohel = User::create(['name' => 'Sohel Rana', 'phone' => '01788888888', 'phone_verified_at' => now(), 'password' => $pw, 'role' => 'owner', 'locale' => 'en']);
        $shopA->update(['claimed_by' => $alim->id, 'claim_status' => 'approved']);
        $groupBiz->update(['claimed_by' => $sohel->id, 'claim_status' => 'approved']);
        $p1 = BusinessPost::create(['business_id' => $shopA->id, 'user_id' => $alim->id, 'kind' => 'offer', 'title' => 'Eid stock is in: 5% extra profit share for new capital', 'body' => "We have filled the shelves for Eid. Anyone adding capital before the 20th gets 5% extra on that amount for the first three months.\n\nCall the shop to confirm your amount.", 'offer_ends_on' => Carbon::today()->addDays(14)]);
        BusinessPost::create(['business_id' => $shopA->id, 'user_id' => $alim->id, 'kind' => 'news', 'title' => 'Second counter opened in Mirpur 10', 'body' => 'Daily sales are up about 18% since the new counter opened last week. Monthly profit statements will list both counters.', 'created_at' => now()->subDays(3)]);
        BusinessPost::create(['business_id' => $groupBiz->id, 'user_id' => $sohel->id, 'kind' => 'news', 'title' => 'New batch of 4,000 chicks arrived', 'body' => 'The new batch is healthy and housed. We expect to sell in 35 days. Photos will be shared with group admins.', 'created_at' => now()->subDay()]);
        BusinessPostComment::create(['business_post_id' => $p1->id, 'user_id' => $you->id, 'body' => 'Does the extra 5% apply to existing investors who top up?', 'created_at' => now()->subHours(5)]);
        BusinessPostComment::create(['business_post_id' => $p1->id, 'user_id' => $alim->id, 'body' => 'Yes, any top-up before the 20th counts.', 'created_at' => now()->subHours(4)]);

        foreach ([$shopA, $traders, $fabric, $groupBiz] as $b) {
            app(RiskService::class)->recalculate($b);
        }
    }
}
