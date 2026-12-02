<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\PasswordOtpNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_and_reset_screens_render(): void
    {
        $this->get('/forgot-password')->assertOk();
        $this->get('/reset-password?email=someone@example.com')->assertOk()->assertSee('someone@example.com');
    }

    public function test_an_otp_is_emailed_to_the_work_email_and_resets_the_password_once(): void
    {
        Notification::fake();
        $user = User::factory()->create(['status' => 'active', 'must_change_password' => true]);

        $this->post('/forgot-password', ['email' => $user->email])->assertRedirect(route('password.reset', ['email' => $user->email]));

        $otp = null;
        Notification::assertSentTo($user, PasswordOtpNotification::class, function (PasswordOtpNotification $notification) use (&$otp): bool {
            $otp = $notification->otp;

            return strlen($otp) === 6;
        });
        $form = ['email' => $user->email, 'otp' => $otp, 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'];

        $this->post('/reset-password', $form)->assertSessionHasNoErrors()->assertRedirect(route('login'));

        $user->refresh();
        $this->assertTrue(Hash::check('new-secret-1', $user->password));
        $this->assertFalse($user->must_change_password);
        $this->post('/reset-password', $form)->assertSessionHasErrors('otp');
    }

    public function test_a_wrong_or_expired_otp_does_not_change_the_password(): void
    {
        Notification::fake();
        $user = User::factory()->create(['status' => 'active']);
        $this->post('/forgot-password', ['email' => $user->email]);
        $otp = Notification::sent($user, PasswordOtpNotification::class)->first()->otp;
        $wrong = $otp === '123456' ? '654321' : '123456';

        $this->post('/reset-password', ['email' => $user->email, 'otp' => $wrong, 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'])
            ->assertSessionHasErrors('otp');

        $this->travel(11)->minutes();
        $this->post('/reset-password', ['email' => $user->email, 'otp' => $otp, 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'])
            ->assertSessionHasErrors('otp');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_unknown_and_inactive_accounts_get_the_same_answer_and_no_email(): void
    {
        Notification::fake();
        $inactive = User::factory()->create(['status' => 'inactive']);

        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertRedirect()->assertSessionHas('status');
        $this->post('/forgot-password', ['email' => $inactive->email])->assertRedirect()->assertSessionHas('status');

        Notification::assertNothingSent();
    }

    public function test_the_mobile_api_resets_a_password_with_the_emailed_otp(): void
    {
        Notification::fake();
        $user = User::factory()->create(['status' => 'active']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk()->assertJsonStructure(['message']);
        $otp = Notification::sent($user, PasswordOtpNotification::class)->first()->otp;

        $this->postJson('/api/v1/auth/reset-password', ['email' => $user->email, 'otp' => '000000', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'])
            ->assertUnprocessable()->assertJsonValidationErrors('otp');
        $this->postJson('/api/v1/auth/reset-password', ['email' => $user->email, 'otp' => $otp, 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1'])
            ->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'new-secret-1'])->assertOk()->assertJsonPath('user.must_change_password', false);
    }

    public function test_public_registration_is_closed(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'password', 'password_confirmation' => 'password'])->assertNotFound();
    }
}
