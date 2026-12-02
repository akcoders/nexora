<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Notifications\PasswordOtpNotification;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Default passwords for new accounts, HR password resets and the emailed OTP used by "forgot password".
 */
class UserPasswordService
{
    public const OTP_MINUTES = 10;

    public const OTP_MAX_ATTEMPTS = 5;

    public const FALLBACK_DEFAULT_PASSWORD = 'Classic@123';

    /**
     * The password given to new accounts and to HR "reset to default".
     */
    public function defaultPassword(): string
    {
        $stored = Setting::valueFor('default_user_password');
        if (filled($stored)) {
            try {
                return Crypt::decryptString($stored);
            } catch (Throwable) {
                // An unreadable value (rotated APP_KEY) falls back to the built-in default.
            }
        }

        return (string) config('nexora.default_user_password', self::FALLBACK_DEFAULT_PASSWORD);
    }

    /**
     * Sets a password chosen by HR or the default one; the user must change it at next sign-in.
     */
    public function setByAdmin(User $user, ?string $password = null): void
    {
        $user->forceFill([
            'password' => Hash::make($password ?: $this->defaultPassword()),
            'must_change_password' => true,
            'remember_token' => Str::random(60),
        ])->save();
        // Signed-in phones must sign in again with the new password.
        $user->tokens()->delete();
    }

    /**
     * The user picked a new password themselves.
     */
    public function setByUser(User $user, string $password): void
    {
        $user->forceFill([
            'password' => Hash::make($password),
            'must_change_password' => false,
            'password_changed_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();
    }

    /**
     * Emails a one-time code to the account's login (work) email. Unknown and inactive
     * accounts are ignored silently so the form does not reveal who has an account.
     */
    public function sendOtp(string $email): void
    {
        $user = User::query()->where('email', strtolower(trim($email)))->where('status', 'active')->first();
        if (! $user) {
            return;
        }

        $otp = (string) random_int(100000, 999999);
        DB::table('password_reset_otps')->where('user_id', $user->id)->whereNull('used_at')->delete();
        DB::table('password_reset_otps')->insert([
            'user_id' => $user->id,
            'otp_hash' => Hash::make($otp),
            'expires_at' => now()->addMinutes(self::OTP_MINUTES),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $user->notify(new PasswordOtpNotification($otp, self::OTP_MINUTES));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Checks the code and sets the new password.
     *
     * @throws ValidationException
     */
    public function resetWithOtp(string $email, string $otp, string $password): User
    {
        $invalid = ValidationException::withMessages(['otp' => 'The code is incorrect or has expired. Request a new one.']);
        $user = User::query()->where('email', strtolower(trim($email)))->where('status', 'active')->first();
        $record = $user ? DB::table('password_reset_otps')->where('user_id', $user->id)->whereNull('used_at')->latest('id')->first() : null;

        if (! $record || now()->greaterThan($record->expires_at) || $record->attempts >= self::OTP_MAX_ATTEMPTS) {
            throw $invalid;
        }
        if (! Hash::check($otp, $record->otp_hash)) {
            DB::table('password_reset_otps')->where('id', $record->id)->increment('attempts');
            throw $invalid;
        }

        DB::table('password_reset_otps')->where('id', $record->id)->update(['used_at' => now(), 'updated_at' => now()]);
        $this->setByUser($user, $password);
        $user->tokens()->delete();

        return $user;
    }
}
