<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\UserPasswordService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

class NewPasswordController extends Controller
{
    public function create(Request $request): View
    {
        return view('auth.reset-password', ['email' => (string) $request->query('email', '')]);
    }

    /**
     * Sets a new password after checking the emailed one-time code.
     */
    public function store(Request $request, UserPasswordService $passwords): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'otp' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], ['otp.digits' => 'Enter the 6-digit code from the email.'], ['otp' => 'code']);

        $user = $passwords->resetWithOtp($validated['email'], $validated['otp'], $validated['password']);
        event(new PasswordReset($user));

        return redirect()->route('login')->with('status', 'Password changed. Sign in with your new password.');
    }
}
