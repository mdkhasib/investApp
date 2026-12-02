<?php

namespace App\Services;

use App\Models\OtpCode;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * One-time codes that prove a phone number belongs to the person using it.
 *
 * A code is 6 digits, lives for 5 minutes, allows 5 wrong guesses and can be re-sent once a minute.
 * Only a hash of the code is stored.
 */
class OtpService
{
    public const TTL_SECONDS = 300;

    public const RESEND_SECONDS = 60;

    public const MAX_ATTEMPTS = 5;

    public const MAX_PER_HOUR = 6;

    public function __construct(private Notifier $notifier) {}

    /**
     * Creates and sends a code.
     *
     * @return array{expires_in: int, resend_in: int, dev_code?: string}
     */
    public function issue(string $phone, string $purpose): array
    {
        $last = OtpCode::where('phone', $phone)->where('purpose', $purpose)->latest('id')->first();
        if ($last && ! $last->consumed_at && $last->created_at->diffInSeconds(now(), true) < self::RESEND_SECONDS) {
            throw ValidationException::withMessages(['code' => 'Please wait a minute before asking for another code.']);
        }
        if (OtpCode::where('phone', $phone)->where('created_at', '>=', now()->subHour())->count() >= self::MAX_PER_HOUR) {
            throw ValidationException::withMessages(['code' => 'Too many codes requested. Try again in an hour.']);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        OtpCode::where('phone', $phone)->where('purpose', $purpose)->whereNull('consumed_at')->update(['consumed_at' => now()]);
        OtpCode::create([
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addSeconds(self::TTL_SECONDS),
        ]);

        $text = Setting::get('site_name', 'Investor App')." code: $code. Valid for 5 minutes. Do not share it with anyone.";
        $this->notifier->sendSms($phone, $text);
        $email = User::where('phone', $phone)->value('email');
        if ($email) {
            $this->notifier->sendMail($email, 'Your verification code', $text);
        }

        $out = ['expires_in' => self::TTL_SECONDS, 'resend_in' => self::RESEND_SECONDS];
        if ($this->showsCode()) {
            $out['dev_code'] = $code;
        }

        return $out;
    }

    /** Checks a code and uses it up. Throws a validation error with a clear message when it is wrong. */
    public function verify(string $phone, string $purpose, string $code): void
    {
        $otp = OtpCode::where('phone', $phone)->where('purpose', $purpose)->whereNull('consumed_at')->latest('id')->first();
        if (! $otp || $otp->expires_at->isPast()) {
            throw ValidationException::withMessages(['code' => 'This code has expired. Ask for a new one.']);
        }
        if ($otp->attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages(['code' => 'Too many wrong attempts. Ask for a new code.']);
        }
        if (! Hash::check(trim($code), $otp->code_hash)) {
            $otp->increment('attempts');
            throw ValidationException::withMessages(['code' => 'That code is not correct.']);
        }
        $otp->update(['consumed_at' => now()]);
    }

    /** The code is only echoed back to the app while testing: in debug mode or when the admin turned it on. */
    public function showsCode(): bool
    {
        return config('app.debug') || Setting::get('otp_show_code') === '1';
    }
}
