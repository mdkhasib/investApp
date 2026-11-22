<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Facts the public website and the downloads need: the API address, the APK files, contact details.
 */
class SiteService
{
    /**
     * The API address written into every downloaded APK. The admin setting wins; when it is empty the address
     * the visitor used to open this website is taken, so a site served from https://invest.example.com
     * automatically hands out apps that talk to https://invest.example.com/api/v1.
     */
    public function apiBaseUrl(?Request $request = null): string
    {
        $configured = Setting::get('api_base_url');
        if ($configured) {
            return rtrim($configured, '/');
        }
        $request ??= request();

        return rtrim($request->getSchemeAndHttpHost(), '/').'/api/v1';
    }

    public function siteUrl(?Request $request = null): string
    {
        $request ??= request();

        return rtrim($request->getSchemeAndHttpHost(), '/');
    }

    /** Link that opens the installed app and sets its server (handled by lib/core/state.dart). */
    public function deepLink(?Request $request = null): string
    {
        return 'investorapp://connect?api='.rawurlencode($this->apiBaseUrl($request));
    }

    public function apkPath(string $abi): string
    {
        return "apk/{$abi}.apk";
    }

    public function hasApk(string $abi): bool
    {
        return array_key_exists($abi, config('site.apks')) && Storage::disk('local')->exists($this->apkPath($abi));
    }

    public function apkSize(string $abi): ?string
    {
        if (! $this->hasApk($abi)) {
            return null;
        }
        $bytes = Storage::disk('local')->size($this->apkPath($abi));

        return number_format($bytes / 1048576, 1).' MB';
    }

    /**
     * @return array<int, array{key: string, label: string, hint: string, size: ?string, available: bool, downloads: int}>
     */
    public function apks(): array
    {
        $out = [];
        foreach (config('site.apks') as $key => $info) {
            $out[] = [
                'key' => $key,
                'label' => $info['label'],
                'hint' => $info['hint'],
                'size' => $this->apkSize($key),
                'available' => $this->hasApk($key),
                'downloads' => (int) Setting::get("downloads_{$key}", '0'),
            ];
        }

        return $out;
    }

    /**
     * The APK for [$abi] with this download's settings written into it.
     */
    public function personalisedApk(string $abi, ?Request $request = null): string
    {
        $bytes = Storage::disk('local')->get($this->apkPath($abi));

        return ApkInjector::inject($bytes, [
            'v' => 1,
            'api' => $this->apiBaseUrl($request),
            'site' => $this->siteUrl($request),
            'abi' => $abi,
            'version' => Setting::get('app_version'),
            'at' => now()->toIso8601String(),
        ]);
    }

    public function countDownload(string $abi): void
    {
        Setting::put("downloads_{$abi}", (string) (((int) Setting::get("downloads_{$abi}", '0')) + 1));
    }
}
