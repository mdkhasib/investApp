<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Presenter;
use App\Models\GroupMember;
use App\Models\User;
use App\Services\Notifier;
use App\Services\OtpService;
use App\Services\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private OtpService $otp, private Notifier $notifier) {}

    /** Creates the account (investor or business owner) and texts a code. The app is signed in only after the code is confirmed. */
    public function register(Request $request): JsonResponse
    {
        $request->merge(['phone' => Phone::normalize((string) $request->input('phone'))]);
        $existing = User::where('phone', $request->input('phone'))->first();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'regex:/^01\d{9}$/'],
            'email' => ['nullable', 'email', 'unique:users,email,'.($existing?->id ?? 'NULL')],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['nullable', 'in:investor,owner'],
            'locale' => ['nullable', 'in:bn,en'],
        ], ['phone.regex' => 'Enter a valid Bangladeshi mobile number (01XXXXXXXXX).']);

        if ($existing?->hasVerifiedPhone()) {
            throw ValidationException::withMessages(['phone' => 'This phone number already has an account. Log in instead.']);
        }
        $data['role'] = $data['role'] ?? 'investor';

        // Someone who never finished confirming their number can simply sign up again.
        $user = $existing ? tap($existing)->update($data) : User::create($data);

        return response()->json($this->challenge($user), 201);
    }

    /** Confirms the phone number with the code and signs the person in. */
    public function verifyOtp(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string'], 'code' => ['required', 'string', 'size:6']]);
        $phone = Phone::normalize($data['phone']);
        $user = User::where('phone', $phone)->first();
        if (! $user) {
            throw ValidationException::withMessages(['code' => 'That code is not correct.']);
        }
        $this->otp->verify($phone, 'verify', $data['code']);

        if (! $user->hasVerifiedPhone()) {
            $user->forceFill(['phone_verified_at' => now()])->save();
            // Attach any group invitations that were sent to this phone number before the person registered.
            $pending = GroupMember::where('phone', $user->phone)->whereNull('user_id')->where('status', 'invited')->get();
            foreach ($pending as $m) {
                $m->update(['user_id' => $user->id]);
                $this->notifier->notify($user, 'group_invite', 'Group invitation', "You were invited to {$m->group->name}.", ['group_id' => $m->group_id]);
            }
        }

        return response()->json(['token' => $user->createToken('mobile')->plainTextToken, 'user' => Presenter::user($user->fresh())]);
    }

    /** Sends a new code. The answer is the same whether or not the number has an account. */
    public function resendOtp(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string'], 'purpose' => ['required', 'in:verify,reset']]);
        $phone = Phone::normalize($data['phone']);
        $user = User::where('phone', $phone)->first();
        $eligible = $user && ($data['purpose'] === 'reset' || ! $user->hasVerifiedPhone());

        return response()->json($eligible ? $this->otp->issue($phone, $data['purpose']) + ['phone' => $phone] : $this->decoy($phone));
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string'], 'password' => ['required', 'string']]);
        $user = User::where('phone', Phone::normalize($data['phone']))->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['phone' => 'Phone number or password is incorrect.']);
        }
        if (! $user->hasVerifiedPhone()) {
            return response()->json($this->challenge($user));
        }

        return response()->json(['token' => $user->createToken('mobile')->plainTextToken, 'user' => Presenter::user($user)]);
    }

    /** Starts a password reset. Always answers the same way so nobody can find out which numbers are registered. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string']]);
        $phone = Phone::normalize($data['phone']);
        $out = $this->decoy($phone);
        if (User::where('phone', $phone)->exists()) {
            try {
                $out = $this->otp->issue($phone, 'reset') + ['phone' => $phone];
            } catch (ValidationException) {
                // a code was sent a moment ago: keep the answer identical
            }
        }

        return response()->json($out);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'code' => ['required', 'string', 'size:6'],
            'password' => ['required', 'string', 'min:6'],
        ]);
        $phone = Phone::normalize($data['phone']);
        $user = User::where('phone', $phone)->first();
        if (! $user) {
            throw ValidationException::withMessages(['code' => 'That code is not correct.']);
        }
        $this->otp->verify($phone, 'reset', $data['code']);

        $user->forceFill(['password' => $data['password'], 'phone_verified_at' => $user->phone_verified_at ?? now()])->save();
        $user->tokens()->delete(); // every phone signed in with the old password is signed out

        return response()->json(['message' => 'Password changed. Log in with the new password.']);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => Presenter::user($request->user())]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'email' => ['sometimes', 'nullable', 'email', 'unique:users,email,'.$request->user()->id],
            'locale' => ['sometimes', 'in:bn,en'],
            'password' => ['sometimes', 'string', 'min:6'],
        ]);
        $request->user()->update($data);

        return response()->json(['user' => Presenter::user($request->user()->fresh())]);
    }

    public function device(Request $request): JsonResponse
    {
        $data = $request->validate(['fcm_token' => ['required', 'string', 'max:512']]);
        $request->user()->update($data);

        return response()->json(['message' => 'ok']);
    }

    /**
     * The "enter the code we sent you" answer. A code requested a moment ago is reused instead of failing.
     *
     * @return array<string, mixed>
     */
    private function challenge(User $user): array
    {
        try {
            $otp = $this->otp->issue($user->phone, 'verify');
        } catch (ValidationException) {
            $otp = ['expires_in' => OtpService::TTL_SECONDS, 'resend_in' => OtpService::RESEND_SECONDS];
        }

        return ['needs_verification' => true, 'phone' => $user->phone] + $otp;
    }

    /**
     * @return array<string, mixed>
     */
    private function decoy(string $phone): array
    {
        return ['phone' => $phone, 'expires_in' => OtpService::TTL_SECONDS, 'resend_in' => OtpService::RESEND_SECONDS];
    }
}
