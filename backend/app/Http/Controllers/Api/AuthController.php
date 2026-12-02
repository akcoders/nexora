<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EmployeeMasterOptions;
use App\Services\UserPasswordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password) || $user->status !== 'active') {
            throw ValidationException::withMessages(['email' => ['The provided credentials are invalid.']]);
        }

        $user->tokens()->where('name', 'technician-app')->delete();
        $token = $user->createToken('technician-app')->plainTextToken;

        return response()->json(['token' => $token, 'user' => $this->userPayload($user)]);
    }

    /**
     * Emails a one-time code to the work email. The reply is the same whether or not the account exists.
     */
    public function forgotPassword(Request $request, UserPasswordService $passwords): JsonResponse
    {
        $validated = $request->validate(['email' => ['required', 'email', 'max:254']]);
        $passwords->sendOtp($validated['email']);

        return response()->json(['message' => 'If this email belongs to an active account, a 6-digit code has been sent to it. The code is valid for '.UserPasswordService::OTP_MINUTES.' minutes.']);
    }

    public function resetPassword(Request $request, UserPasswordService $passwords): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'otp' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], ['otp.digits' => 'Enter the 6-digit code from the email.'], ['otp' => 'code']);
        $passwords->resetWithOtp($validated['email'], $validated['otp'], $validated['password']);

        return response()->json(['message' => 'Password changed. Sign in with your new password.']);
    }

    public function changePassword(Request $request, UserPasswordService $passwords): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::defaults()],
        ], ['password.different' => 'The new password must be different from the current password.']);
        $user = $request->user();
        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => ['The current password is incorrect.']]);
        }
        $passwords->setByUser($user, $validated['password']);

        return response()->json(['message' => 'Password changed.', 'user' => $this->userPayload($user->fresh())]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userPayload($request->user())]);
    }

    public function updateLanguage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'language' => ['required', 'string', Rule::in(EmployeeMasterOptions::languageNames())],
        ]);

        $request->user()->forceFill(['preferred_language' => $validated['language']])->save();

        return response()->json(['user' => $this->userPayload($request->user()->fresh())]);
    }

    /** @return array<string, mixed> */
    private function userPayload(User $user): array
    {
        $user->load(['roles', 'employeeProfile:id,user_id,languages,profile_picture_path,date_of_joining']);
        $switcher = EmployeeMasterOptions::switcherLanguagesFor($user);
        $preferred = EmployeeMasterOptions::preferredLanguageFor($user);

        return $user->toArray() + [
            'must_change_password' => (bool) $user->must_change_password,
            'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
            'app_access' => $user->appAccess(),
            'language' => [
                'preferred' => $preferred,
                'preferred_code' => EmployeeMasterOptions::languageCode($preferred),
                'known' => collect($switcher)->map(fn (string $code, string $name): array => ['name' => $name, 'code' => $code])->values()->all(),
            ],
        ];
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->pushDevices()->delete();
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }
}
