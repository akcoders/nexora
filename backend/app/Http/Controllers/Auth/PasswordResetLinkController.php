<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\UserPasswordService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Emails a one-time code to the work email and moves on to the reset form.
     */
    public function store(Request $request, UserPasswordService $passwords): RedirectResponse
    {
        $validated = $request->validate(['email' => ['required', 'email', 'max:254']]);
        $passwords->sendOtp($validated['email']);

        return redirect()->route('password.reset', ['email' => strtolower($validated['email'])])
            ->with('status', 'If this email belongs to an active account, a 6-digit code has been sent to it. The code is valid for '.UserPasswordService::OTP_MINUTES.' minutes.');
    }
}
