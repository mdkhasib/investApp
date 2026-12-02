<?php

namespace Tests\Feature;

use App\Models\OtpCode;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OtpAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => true]); // the API echoes the code back so tests can read it
    }

    /** @return array<string, mixed> */
    private function register(string $role = 'investor', string $phone = '01712345678'): array
    {
        return $this->postJson('/api/v1/auth/register', ['name' => 'Test Person', 'phone' => $phone, 'password' => 'secret12', 'role' => $role])->assertCreated()->json();
    }

    public function test_registering_sends_a_code_and_gives_no_token_until_confirmed(): void
    {
        $r = $this->register('owner');
        $this->assertTrue($r['needs_verification']);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $r['dev_code']);
        $this->assertArrayNotHasKey('token', $r);

        $user = User::where('phone', '01712345678')->first();
        $this->assertSame('owner', $user->role);
        $this->assertFalse($user->hasVerifiedPhone());
        // only a hash of the code is stored
        $this->assertNotSame($r['dev_code'], OtpCode::first()->code_hash);

        $ok = $this->postJson('/api/v1/auth/otp/verify', ['phone' => '01712345678', 'code' => $r['dev_code']])->assertOk();
        $this->assertNotEmpty($ok->json('token'));
        $ok->assertJsonPath('user.role', 'owner')->assertJsonPath('user.phone_verified', true);
    }

    public function test_only_investor_and_owner_can_be_chosen_at_sign_up(): void
    {
        $this->postJson('/api/v1/auth/register', ['name' => 'Sneaky', 'phone' => '01712345678', 'password' => 'secret12', 'role' => 'admin'])->assertUnprocessable();
    }

    public function test_wrong_code_is_refused_and_the_code_locks_after_five_wrong_guesses(): void
    {
        $r = $this->register();
        $wrong = $r['dev_code'] === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/otp/verify', ['phone' => '01712345678', 'code' => $wrong])->assertUnprocessable();
        }
        // even the right code no longer works: ask for a new one
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '01712345678', 'code' => $r['dev_code']])->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_an_expired_code_is_refused_and_a_code_works_only_once(): void
    {
        $r = $this->register();
        $this->travel(6)->minutes();
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '01712345678', 'code' => $r['dev_code']])->assertUnprocessable()->assertJsonPath('errors.code.0', 'This code has expired. Ask for a new one.');
        $this->travelBack();

        $r2 = $this->postJson('/api/v1/auth/otp/resend', ['phone' => '01712345678', 'purpose' => 'verify'])->json();
        $this->travel(2)->minutes();
        $r2 = $this->postJson('/api/v1/auth/otp/resend', ['phone' => '01712345678', 'purpose' => 'verify'])->assertOk()->json();
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '01712345678', 'code' => $r2['dev_code']])->assertOk();
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '01712345678', 'code' => $r2['dev_code']])->assertUnprocessable();
    }

    public function test_resend_has_a_one_minute_cool_down(): void
    {
        $this->register();
        $this->postJson('/api/v1/auth/otp/resend', ['phone' => '01712345678', 'purpose' => 'verify'])->assertUnprocessable();
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/auth/otp/resend', ['phone' => '01712345678', 'purpose' => 'verify'])->assertOk()->assertJsonStructure(['dev_code']);
    }

    public function test_login_before_confirming_the_phone_asks_for_a_code_instead_of_signing_in(): void
    {
        $this->register();
        $this->travel(2)->minutes();
        $r = $this->postJson('/api/v1/auth/login', ['phone' => '01712345678', 'password' => 'secret12'])->assertOk();
        $r->assertJsonPath('needs_verification', true)->assertJsonMissingPath('token');
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '01712345678', 'code' => $r->json('dev_code')])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_an_unconfirmed_sign_up_can_be_redone_but_a_confirmed_number_cannot_be_taken(): void
    {
        $this->register('investor');
        $this->postJson('/api/v1/auth/register', ['name' => 'Fixed Name', 'phone' => '01712345678', 'password' => 'secret12', 'role' => 'owner'])->assertCreated();
        $this->assertSame('Fixed Name', User::where('phone', '01712345678')->value('name'));
        $this->assertSame(1, User::where('phone', '01712345678')->count());

        User::where('phone', '01712345678')->first()->forceFill(['phone_verified_at' => now()])->save();
        $this->postJson('/api/v1/auth/register', ['name' => 'Thief', 'phone' => '01712345678', 'password' => 'hacked1'])->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_password_reset_needs_a_code_changes_the_password_and_signs_everyone_out(): void
    {
        $user = User::factory()->create(['phone' => '01733333333', 'password' => 'oldpass1']);
        $oldToken = $user->createToken('mobile')->plainTextToken;

        $f = $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01733333333'])->assertOk();
        $this->postJson('/api/v1/auth/password/reset', ['phone' => '01733333333', 'code' => '123456', 'password' => 'newpass1'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/password/reset', ['phone' => '01733333333', 'code' => $f->json('dev_code'), 'password' => 'newpass1'])->assertOk();

        $this->postJson('/api/v1/auth/login', ['phone' => '01733333333', 'password' => 'oldpass1'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['phone' => '01733333333', 'password' => 'newpass1'])->assertOk()->assertJsonStructure(['token']);
        $oldTokenId = (int) explode('|', $oldToken)[0];
        $this->assertSame(1, $user->tokens()->count()); // only the login just made is left
        $this->assertFalse($user->tokens()->whereKey($oldTokenId)->exists()); // the phone that was signed in before is signed out
    }

    public function test_forgot_password_answers_the_same_for_unknown_numbers(): void
    {
        User::factory()->create(['phone' => '01733333333']);
        $known = $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01733333333'])->assertOk()->json();
        $unknown = $this->postJson('/api/v1/auth/password/forgot', ['phone' => '01899999999'])->assertOk()->json();
        // the unknown number gets the same fields, so nobody can tell which numbers are registered ...
        $this->assertEqualsCanonicalizing(array_values(array_diff(array_keys($known), ['dev_code'])), array_keys($unknown));
        // ... and no code exists for it
        $this->assertSame(0, OtpCode::where('phone', '01899999999')->count());
    }

    public function test_the_code_is_hidden_unless_testing_mode_is_on(): void
    {
        config(['app.debug' => false]);
        $r = $this->postJson('/api/v1/auth/register', ['name' => 'Live User', 'phone' => '01712345678', 'password' => 'secret12'])->assertCreated();
        $this->assertArrayNotHasKey('dev_code', $r->json());

        Setting::put('otp_show_code', '1');
        $this->travel(2)->minutes();
        $this->postJson('/api/v1/auth/otp/resend', ['phone' => '01712345678', 'purpose' => 'verify'])->assertJsonStructure(['dev_code']);
    }

    public function test_the_code_is_sent_through_the_sms_gateway_from_admin_settings(): void
    {
        Http::fake();
        Setting::put('sms_gateway_url', 'https://sms.example.test/send?key=K&to={phone}&text={message}');
        $this->register();
        Http::assertSent(fn ($req) => str_starts_with($req->url(), 'https://sms.example.test/send?key=K&to=01712345678&text=') && str_contains(urldecode($req->url()), 'code:'));
    }

    public function test_staff_can_confirm_a_phone_by_hand(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'phone' => '01700000000']);
        $this->register();
        $user = User::where('phone', '01712345678')->first();
        $this->actingAs($admin)->post(route('admin.users.verify', $user))->assertRedirect();
        $this->assertTrue($user->fresh()->hasVerifiedPhone());
    }
}
