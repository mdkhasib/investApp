<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Stores an in-app notification and hands it to the push / SMS gateways.
 *
 * The push and SMS gateways are logging stubs: plug in Firebase Cloud Messaging (FCM HTTP v1)
 * and the local SMS provider in sendPush() / sendSms() when credentials are available.
 */
class Notifier
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function notify(User|int|null $user, string $type, string $title, ?string $body = null, array $data = []): ?AppNotification
    {
        $user = $user instanceof User ? $user : ($user ? User::find($user) : null);
        if (! $user) {
            return null;
        }
        $n = AppNotification::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'data' => $data ?: null,
        ]);
        if ($user->fcm_token) {
            $this->sendPush($user->fcm_token, $title, $body, $data);
        }

        return $n;
    }

    /**
     * @param  iterable<User|int>  $users
     * @param  array<string, mixed>  $data
     */
    public function notifyMany(iterable $users, string $type, string $title, ?string $body = null, array $data = []): void
    {
        foreach ($users as $u) {
            $this->notify($u, $type, $title, $body, $data);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function sendPush(string $token, string $title, ?string $body, array $data = []): void
    {
        Log::channel('single')->info('[push] '.$title, ['token' => substr($token, 0, 8).'…', 'body' => $body, 'data' => $data]);
    }

    /**
     * Sends a text message through the gateway address saved in Admin > Settings. With no gateway the message
     * is only written to the log.
     */
    public function sendSms(string $phone, string $text): void
    {
        Log::channel('single')->info('[sms] to '.$phone.': '.$text);
        $url = Setting::get('sms_gateway_url');
        if (! $url) {
            return;
        }
        $url = str_replace(['{phone}', '{message}'], [rawurlencode($phone), rawurlencode($text)], $url);
        try {
            Http::timeout(8)->get($url);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function sendMail(string $email, string $subject, string $text): void
    {
        try {
            Mail::raw($text, fn ($m) => $m->to($email)->subject($subject));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function audit(?User $user, string $action, ?object $subject = null, array $meta = []): void
    {
        AuditLog::create([
            'user_id' => $user?->id,
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject->id ?? null,
            'meta' => $meta ?: null,
        ]);
    }
}
