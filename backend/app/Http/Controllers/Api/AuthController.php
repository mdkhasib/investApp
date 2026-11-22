<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Presenter;
use App\Models\GroupMember;
use App\Models\User;
use App\Services\Notifier;
use App\Services\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request, Notifier $notifier): JsonResponse
    {
        $request->merge(['phone' => Phone::normalize((string) $request->input('phone'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'regex:/^01\d{9}$/', 'unique:users,phone'],
            'email' => ['nullable', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'locale' => ['nullable', 'in:bn,en'],
        ], ['phone.regex' => 'Enter a valid Bangladeshi mobile number (01XXXXXXXXX).']);

        $user = User::create($data + ['role' => 'investor']);

        // Attach any group invitations that were sent to this phone number before the person registered.
        $pending = GroupMember::where('phone', $user->phone)->whereNull('user_id')->where('status', 'invited')->get();
        foreach ($pending as $m) {
            $m->update(['user_id' => $user->id]);
            $notifier->notify($user, 'group_invite', 'Group invitation', "You were invited to {$m->group->name}.", ['group_id' => $m->group_id]);
        }

        return response()->json(['token' => $user->createToken('mobile')->plainTextToken, 'user' => Presenter::user($user)], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string'], 'password' => ['required', 'string']]);
        $user = User::where('phone', Phone::normalize($data['phone']))->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['phone' => 'Phone number or password is incorrect.']);
        }

        return response()->json(['token' => $user->createToken('mobile')->plainTextToken, 'user' => Presenter::user($user)]);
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
}
