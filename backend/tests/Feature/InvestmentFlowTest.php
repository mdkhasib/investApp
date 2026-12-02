<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Business;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InvestmentFlowTest extends TestCase
{
    use RefreshDatabase;

    private function investor(string $phone = '01711111111'): User
    {
        return User::factory()->create(['phone' => $phone, 'name' => 'Karim Hossain']);
    }

    public function test_register_login_and_me(): void
    {
        config(['app.debug' => true]); // lets the response carry the code, as it does while testing
        $r = $this->postJson('/api/v1/auth/register', ['name' => 'Rahim Uddin', 'phone' => '+8801712345678', 'password' => 'secret12']);
        $r->assertCreated()->assertJsonPath('needs_verification', true)->assertJsonPath('phone', '01712345678')->assertJsonMissingPath('token');
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '01712345678', 'code' => $r->json('dev_code')])->assertOk()->assertJsonPath('user.phone', '01712345678');
        $this->postJson('/api/v1/auth/login', ['phone' => '01712345678', 'password' => 'wrong'])->assertUnprocessable();
        $token = $this->postJson('/api/v1/auth/login', ['phone' => '01712345678', 'password' => 'secret12'])->json('token');
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.name', 'Rahim Uddin');
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_individual_investment_schedule_payments_and_overdue(): void
    {
        $user = $this->investor();
        Sanctum::actingAs($user);
        $biz = Business::create(['name' => 'Shop A', 'type' => 'shop']);
        $start = Carbon::today()->subMonths(3)->startOfMonth()->addDays(4);

        $res = $this->postJson('/api/v1/investments', [
            'business_id' => $biz->id, 'amount' => 200000, 'invested_on' => $start->toDateString(),
            'duration_months' => 12, 'payment_day' => 5, 'deal' => ['type' => 'fixed_percent', 'rate_percent' => 3],
        ])->assertCreated();

        $res->assertJsonCount(12, 'schedule');
        $res->assertJsonPath('schedule.0.expected_profit', '6000.00');
        $res->assertJsonPath('schedule.11.expected_principal', '200000.00');
        $id = $res->json('investment.id');

        // 3 months have passed with nothing paid: rows 1-3 are overdue / missed, none paid.
        $statuses = collect($res->json('schedule'))->take(3)->pluck('status')->all();
        $this->assertNotContains('paid', $statuses);
        $this->assertTrue(collect($statuses)->every(fn ($s) => in_array($s, ['overdue', 'missed'], true)));

        $paid = $this->postJson("/api/v1/investments/$id/transactions", ['type' => 'profit', 'amount' => 6000, 'paid_on' => $start->copy()->addMonth()->toDateString()])
            ->assertCreated();
        $paid->assertJsonPath('metrics.total_profit', '6000.00')
            ->assertJsonPath('metrics.outstanding_principal', '200000.00')
            ->assertJsonPath('metrics.roi_percent', 3);
        $this->assertSame('paid', $paid->json('schedule.0.status'));

        // Partial payment on the next row.
        $p = $this->postJson("/api/v1/investments/$id/transactions", ['type' => 'profit', 'amount' => 2500, 'paid_on' => Carbon::today()->toDateString()])->assertCreated();
        $this->assertSame('partial', $p->json('schedule.1.status'));

        // Principal return + write-off lower the outstanding principal.
        $this->postJson("/api/v1/investments/$id/transactions", ['type' => 'principal_return', 'amount' => 50000, 'paid_on' => Carbon::today()->toDateString()]);
        $r = $this->postJson("/api/v1/investments/$id/transactions", ['type' => 'loss_writeoff', 'amount' => 10000, 'paid_on' => Carbon::today()->toDateString()]);
        $r->assertJsonPath('metrics.outstanding_principal', '140000.00');

        $this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('total_invested', '200000.00');
        $this->getJson('/api/v1/reports/portfolio?type=individual')->assertOk()->assertJsonCount(1, 'projects');

        // Another user cannot see it.
        Sanctum::actingAs($this->investor('01799999999'));
        $this->getJson("/api/v1/investments/$id")->assertNotFound();
    }

    public function test_reminder_command_notifies_once(): void
    {
        $user = $this->investor();
        Sanctum::actingAs($user);
        $biz = Business::create(['name' => 'Shop A', 'type' => 'shop']);
        $start = Carbon::today()->subMonth()->addDays(2);
        $this->postJson('/api/v1/investments', [
            'business_id' => $biz->id, 'amount' => 100000, 'invested_on' => $start->toDateString(),
            'duration_months' => 6, 'payment_day' => $start->day, 'deal' => ['type' => 'fixed_amount', 'fixed_amount' => 3000],
        ])->assertCreated();

        $due = $start->copy()->addMonthNoOverflow();
        $this->artisan('invest:send-reminders', ['--date' => $due->copy()->subDays(3)->toDateString()])->assertSuccessful();
        $this->artisan('invest:send-reminders', ['--date' => $due->copy()->subDays(3)->toDateString()])->assertSuccessful();
        $this->artisan('invest:send-reminders', ['--date' => $due->toDateString()])->assertSuccessful();
        $this->artisan('invest:send-reminders', ['--date' => $due->copy()->addDay()->toDateString()])->assertSuccessful();

        $types = $user->id ? AppNotification::where('user_id', $user->id)->pluck('type')->all() : [];
        $this->assertSame(1, count(array_keys($types, 'payment_3d')));
        $this->assertSame(1, count(array_keys($types, 'payment_due')));
        $this->assertSame(1, count(array_keys($types, 'payment_overdue')));
    }
}
