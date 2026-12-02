<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Setting;
use App\Services\Notifier;
use App\Services\SiteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Admin > Settings (contact details, API address, APK files) and the contact message inbox.
 */
class SettingsController extends Controller
{
    public function __construct(private SiteService $site) {}

    public function show(Request $request): View
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only admins can change settings.');

        return view('admin.settings', [
            'values' => Setting::values(),
            'apks' => $this->site->apks(),
            'detectedApi' => $this->site->apiBaseUrl(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only admins can change settings.');
        $data = $request->validate([
            'site_name' => ['required', 'string', 'max:80'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'contact_email' => ['required', 'email', 'max:160'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'contact_address' => ['nullable', 'string', 'max:200'],
            'support_hours' => ['nullable', 'string', 'max:120'],
            'whatsapp' => ['nullable', 'string', 'max:40'],
            'facebook_url' => ['nullable', 'url', 'max:200'],
            'api_base_url' => ['nullable', 'url', 'max:200'],
            'app_version' => ['required', 'string', 'max:20'],
            'release_notes' => ['nullable', 'string', 'max:500'],
            'sms_gateway_url' => ['nullable', 'string', 'max:400', 'regex:/^https?:\/\//'],
            'otp_show_code' => ['nullable', 'in:0,1'],
            'apk_arm64' => ['nullable', 'file', 'max:204800'],
            'apk_v7a' => ['nullable', 'file', 'max:204800'],
        ]);

        foreach (array_keys(config('site.defaults')) as $key) {
            if (array_key_exists($key, $data)) {
                $value = $data[$key];
                if ($key === 'api_base_url' && $value) {
                    $value = rtrim($value, '/');
                }
                Setting::put($key, $value);
            }
        }

        foreach (array_keys(config('site.apks')) as $abi) {
            $file = $request->file("apk_{$abi}");
            if ($file) {
                // an APK is a ZIP: reject anything else before it can be served to customers
                abort_unless(str_starts_with((string) file_get_contents($file->getRealPath(), false, null, 0, 4), "PK\x03\x04"), 422, 'That file is not an APK.');
                Storage::disk('local')->putFileAs('apk', $file, "{$abi}.apk");
            }
        }

        Notifier::audit($request->user(), 'settings.updated');

        return back()->with('ok', 'Settings saved.');
    }

    public function messages(Request $request): View
    {
        $messages = ContactMessage::latest('id')->paginate(20);

        return view('admin.messages', compact('messages'));
    }

    public function markRead(ContactMessage $message): RedirectResponse
    {
        $message->update(['read_at' => $message->read_at ? null : now()]);

        return back();
    }

    public function destroyMessage(ContactMessage $message): RedirectResponse
    {
        $message->delete();

        return back()->with('ok', 'Message deleted.');
    }
}
