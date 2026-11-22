<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\Setting;
use App\Models\User;
use App\Services\ApkInjector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Tests\Unit\ApkInjectorTest;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_render_with_settings_in_the_footer(): void
    {
        Setting::put('contact_email', 'hello@investorapp.test');
        foreach (['/', '/about', '/contact', '/download', '/setup'] as $path) {
            $this->get($path)->assertOk()->assertSee('hello@investorapp.test')->assertSee('images/logo.svg', false);
        }
        $this->get('/')->assertSee('Download for Android')->assertSee('Group maths');
    }

    public function test_footer_offers_both_apk_versions_when_uploaded(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('apk/arm64.apk', ApkInjectorTest::fakeApk());
        Storage::disk('local')->put('apk/v7a.apk', ApkInjectorTest::fakeApk());

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString(route('download.file', 'arm64'), $html);
        $this->assertStringContainsString(route('download.file', 'v7a'), $html);
        $this->assertStringContainsString('data-setup', $html);
    }

    public function test_download_writes_the_server_address_into_the_apk(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('apk/arm64.apk', ApkInjectorTest::fakeApk());

        $response = $this->get('/download/arm64')->assertOk()->assertHeader('Content-Type', 'application/vnd.android.package-archive');
        $meta = ApkInjector::extract($response->getContent());

        // nothing configured: the address visitors used becomes the API address
        $this->assertSame(rtrim(url('/'), '/').'/api/v1', $meta['api']);
        $this->assertSame('arm64', $meta['abi']);

        // an admin-set address wins
        Setting::put('api_base_url', 'https://invest.example.com/api/v1/');
        $meta = ApkInjector::extract($this->get('/download/arm64')->getContent());
        $this->assertSame('https://invest.example.com/api/v1', $meta['api']);
        $this->assertSame(2, (int) Setting::get('downloads_arm64'));
    }

    public function test_missing_build_is_a_404_and_unknown_abi_is_not_routed(): void
    {
        Storage::fake('local');
        $this->get('/download/arm64')->assertNotFound();
        $this->get('/download/x86')->assertNotFound();
    }

    public function test_setup_page_shows_the_address_deep_link_and_qr(): void
    {
        Setting::put('api_base_url', 'https://invest.example.com/api/v1');
        $this->get('/setup?abi=arm64')->assertOk()
            ->assertSee('https://invest.example.com/api/v1')
            ->assertSee('investorapp://connect?api='.rawurlencode('https://invest.example.com/api/v1'), false)
            ->assertSee('Downloading Investor App');
        $this->get('/setup/qr.svg')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    }

    public function test_contact_form_saves_the_message_and_blocks_bots(): void
    {
        $this->post('/contact', ['name' => 'Karim', 'email' => 'karim@example.com', 'message' => 'I would like to know more about group investing.'])
            ->assertRedirect('/contact')->assertSessionHas('sent');
        $this->assertDatabaseHas('contact_messages', ['email' => 'karim@example.com']);

        $this->post('/contact', ['name' => 'Bot', 'email' => 'bot@example.com', 'message' => 'Buy cheap things now please.', 'website' => 'http://spam'])->assertRedirect();
        $this->assertDatabaseMissing('contact_messages', ['email' => 'bot@example.com']);

        $this->from('/contact')->post('/contact', ['name' => '', 'email' => 'nope', 'message' => 'short'])->assertSessionHasErrors(['name', 'email', 'message']);
    }

    public function test_admin_settings_and_messages(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'phone' => '01700000000']);
        $mod = User::factory()->create(['role' => 'moderator', 'phone' => '01700000001']);
        ContactMessage::create(['name' => 'A', 'email' => 'a@example.com', 'message' => 'Hello there from a visitor']);

        $this->actingAs($mod)->get(route('admin.settings'))->assertForbidden();
        $this->get(route('admin.messages'))->assertOk()->assertSee('Hello there from a visitor');

        $this->actingAs($admin)->get(route('admin.settings'))->assertOk()->assertSee('API address');
        Storage::fake('local');
        $this->post(route('admin.settings.update'), [
            'site_name' => 'Investor App', 'contact_email' => 'new@investorapp.test', 'app_version' => '1.2.0',
            'api_base_url' => 'https://api.investorapp.test/api/v1/',
            'apk_v7a' => UploadedFile::fake()->createWithContent('app.apk', ApkInjectorTest::fakeApk()),
        ])->assertSessionHasNoErrors();

        $this->assertSame('new@investorapp.test', Setting::get('contact_email'));
        $this->assertSame('https://api.investorapp.test/api/v1', Setting::get('api_base_url'));
        Storage::disk('local')->assertExists('apk/v7a.apk');
        $this->get('/contact')->assertSee('new@investorapp.test');

        $this->post(route('admin.settings.update'), ['site_name' => 'X', 'contact_email' => 'bad', 'app_version' => '1'])->assertSessionHasErrors('contact_email');
        $this->post(route('admin.messages.read', ContactMessage::first()))->assertRedirect();
        $this->assertNotNull(ContactMessage::first()->read_at);
    }
}
