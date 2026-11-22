<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Group;
use App\Models\GroupLedger;
use App\Models\User;
use App\Services\GroupService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GroupFlowTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Group, 1: User, 2: User, 3: array<int, User>} */
    private function setupGroup(): array
    {
        $rahim = User::factory()->create(['phone' => '01722222222', 'name' => 'Rahim Uddin']);
        $you = User::factory()->create(['phone' => '01711111111', 'name' => 'You Investor']);
        $others = [
            User::factory()->create(['phone' => '01733333333']),
            User::factory()->create(['phone' => '01744444444']),
            User::factory()->create(['phone' => '01755555555']),
        ];
        $biz = Business::create(['name' => 'Green Valley', 'type' => 'business']);
        $start = Carbon::today()->subMonths(2)->startOfMonth()->addDays(2)->toDateString();

        Sanctum::actingAs($rahim);
        $res = $this->postJson('/api/v1/groups', [
            'name' => 'Project B', 'business_id' => $biz->id, 'my_contribution' => 300000, 'admin_fee_percent' => 0,
            'start_date' => $start, 'duration_months' => 12, 'payment_day' => 10,
            'deal' => ['type' => 'fixed_amount', 'fixed_amount' => 40000],
            'members' => [
                ['phone' => '01711111111', 'contribution' => 200000],
                ['phone' => '01733333333', 'contribution' => 200000],
                ['phone' => '01744444444', 'contribution' => 150000],
                ['phone' => '01755555555', 'contribution' => 150000],
            ],
        ])->assertCreated();
        $group = Group::find($res->json('group.id'));

        foreach ([$you, ...$others] as $u) {
            Sanctum::actingAs($u);
            $this->postJson("/api/v1/groups/{$group->id}/respond", ['accept' => true])->assertOk();
        }
        // Shares for the entire project start from day one in this test.
        $group->shareVersions()->delete();
        app(GroupService::class)->createVersion($group, Carbon::parse($start), 'Initial');

        return [$group->fresh(), $rahim, $you, $others];
    }

    public function test_worked_example_from_the_plan(): void
    {
        [$group, $rahim, $you] = $this->setupGroup();
        $date = Carbon::today()->subDays(3)->toDateString();

        Sanctum::actingAs($rahim);
        $this->postJson("/api/v1/groups/{$group->id}/ledger", ['type' => 'profit', 'amount' => 40000, 'entry_date' => $date])->assertCreated();
        $this->postJson("/api/v1/groups/{$group->id}/ledger", ['type' => 'expense', 'amount' => 2000, 'entry_date' => $date])->assertCreated();

        // 40,000 profit - 2,000 expenses = 38,000. Your 20% = 7,600.
        Sanctum::actingAs($you);
        $overview = $this->getJson("/api/v1/groups/{$group->id}")->assertOk();
        $overview->assertJsonPath('group.pool', '1000000.00');
        $overview->assertJsonPath('my_metrics.share_percent', 20);
        $overview->assertJsonPath('my_metrics.profit_all_time', '7600.00');

        $report = $this->getJson("/api/v1/groups/{$group->id}/report")->assertOk();
        $byName = collect($report->json('members'))->keyBy('name');
        $this->assertSame('11400.00', $byName['Rahim Uddin']['metrics']['profit_all_time']);
        $this->assertSame('38000.00', number_format(collect($report->json('members'))->sum(fn ($m) => (float) $m['metrics']['profit_all_time']), 2, '.', ''));

        // Members can see everything but cannot record.
        $this->postJson("/api/v1/groups/{$group->id}/ledger", ['type' => 'profit', 'amount' => 1, 'entry_date' => $date])->assertForbidden();
        $this->postJson("/api/v1/groups/{$group->id}/messages", ['body' => 'Thanks Rahim'])->assertCreated();
        $this->getJson("/api/v1/groups/{$group->id}/messages")->assertOk()->assertJsonCount(1, 'data');

        // The combined portfolio includes the group share.
        $p = $this->getJson('/api/v1/reports/portfolio')->assertOk();
        $p->assertJsonCount(1, 'projects');
        $p->assertJsonPath('totals.total_invested', '200000.00');
    }

    public function test_admin_fee_ledger_is_append_only_and_reversible(): void
    {
        [$group, $rahim, $you] = $this->setupGroup();
        $group->update(['admin_fee_percent' => 5]);
        $date = Carbon::today()->subDay()->toDateString();

        Sanctum::actingAs($rahim);
        $entry = $this->postJson("/api/v1/groups/{$group->id}/ledger", ['type' => 'profit', 'amount' => 40000, 'entry_date' => $date])->assertCreated();
        $this->assertSame('2000.00', $entry->json('entry.admin_fee'));
        $id = $entry->json('entry.id');

        // net = 38,000 -> your 20% = 7,600; admin also receives the 2,000 fee on top of the 30% share (11,400).
        $this->postJson("/api/v1/groups/{$group->id}/ledger/$id/reverse", ['reason' => 'wrong date'])->assertCreated();
        $this->postJson("/api/v1/groups/{$group->id}/ledger/$id/reverse")->assertUnprocessable();

        $this->assertSame(2, GroupLedger::where('group_id', $group->id)->where('type', 'profit')->count());
        $this->assertFalse(GroupLedger::find($id)->update(['amount' => 1]));
        $this->assertSame('40000.00', GroupLedger::find($id)->amount);

        Sanctum::actingAs($you);
        $this->getJson("/api/v1/groups/{$group->id}")->assertJsonPath('my_metrics.profit_all_time', '0.00');
    }

    public function test_share_versions_when_contribution_changes(): void
    {
        [$group, $rahim, $you] = $this->setupGroup();
        Sanctum::actingAs($rahim);
        $member = $group->members()->where('user_id', $you->id)->first();
        $this->putJson("/api/v1/groups/{$group->id}/members/{$member->id}", ['contribution' => 300000])->assertOk();

        $latest = $group->shareVersions()->get()->last();
        $this->assertSame(2, $group->shareVersions()->count());
        $row = $latest->members()->where('group_member_id', $member->id)->first();
        $this->assertEqualsWithDelta(300000 / 1100000 * 100, (float) $row->share_percent, 0.001);

        // Profit dated before the change still uses the old percentages.
        $old = Carbon::today()->subDays(5)->toDateString();
        $this->postJson("/api/v1/groups/{$group->id}/ledger", ['type' => 'profit', 'amount' => 10000, 'entry_date' => $old])->assertCreated();
        Sanctum::actingAs($you);
        $this->getJson("/api/v1/groups/{$group->id}")->assertJsonPath('my_metrics.profit_all_time', '2000.00');
    }

    public function test_group_is_limited_to_five_investors(): void
    {
        [$group, $rahim] = $this->setupGroup();
        Sanctum::actingAs($rahim);
        $this->postJson("/api/v1/groups/{$group->id}/members", ['phone' => '01766666666', 'contribution' => 1000])->assertUnprocessable();
    }
}
