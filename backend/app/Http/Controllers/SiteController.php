<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use App\Models\Setting;
use App\Models\User;
use App\Services\Notifier;
use App\Services\SiteService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The public website: home, about, contact, download and the post-download setup page.
 */
class SiteController extends Controller
{
    public function __construct(private SiteService $site) {}

    public function home(): View
    {
        return view('site.home', ['apks' => $this->site->apks()]);
    }

    public function about(): View
    {
        return view('site.about');
    }

    public function contact(): View
    {
        return view('site.contact');
    }

    public function sendContact(Request $request): RedirectResponse
    {
        // Hidden field that real people leave empty; bots fill it in.
        if ($request->filled('website')) {
            return back()->with('sent', true);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:30'],
            'subject' => ['nullable', 'string', 'max:160'],
            'message' => ['required', 'string', 'min:10', 'max:4000'],
        ]);
        $message = ContactMessage::create($data + ['ip' => $request->ip()]);

        $to = Setting::get('contact_email');
        if ($to) {
            try {
                Mail::raw("New message from {$message->name} <{$message->email}>\n\n{$message->message}", function ($mail) use ($to, $message) {
                    $mail->to($to)->replyTo($message->email, $message->name)->subject('[Contact] '.($message->subject ?: 'New message'));
                });
            } catch (\Throwable $e) {
                report($e); // the message is already saved in the admin inbox
            }
        }
        app(Notifier::class)->notifyMany(User::whereIn('role', ['admin', 'moderator'])->get(), 'contact_message', 'New contact message', $message->name.': '.mb_substr($message->message, 0, 80), []);

        return redirect()->route('contact')->with('sent', true);
    }

    public function download(): View
    {
        return view('site.download', ['apks' => $this->site->apks()]);
    }

    /** Streams the APK with this server's address written into it, then the page sends people to /setup. */
    public function downloadFile(string $abi): Response|StreamedResponse
    {
        abort_unless($this->site->hasApk($abi), 404, 'This build is not available yet.');
        $bytes = $this->site->personalisedApk($abi);
        $this->site->countDownload($abi);

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.android.package-archive',
            'Content-Disposition' => 'attachment; filename="InvestorApp-'.$abi.'.apk"',
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'no-store',
        ]);
    }

    public function setup(Request $request): View
    {
        return view('site.setup', [
            'api' => $this->site->apiBaseUrl($request),
            'deepLink' => $this->site->deepLink($request),
            'abi' => $request->query('abi'),
            'automatic' => true,
            'customApi' => (bool) Setting::get('api_base_url'),
        ]);
    }

    public function qr(Request $request): Response
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(280, 1), new SvgImageBackEnd));

        return response($writer->writeString($this->site->deepLink($request)), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'no-store']);
    }
}
