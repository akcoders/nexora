<?php

namespace Tests\Feature;

use App\Models\Premises;
use App\Models\Setting;
use App\Models\User;
use App\Services\UserPasswordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserPasswordManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@nexora.test')->firstOrFail();
    }

    public function test_new_employees_get_the_configured_default_password_and_must_change_it(): void
    {
        Setting::updateOrCreate(['key' => 'default_user_password'], ['value' => Crypt::encryptString('Welcome@2026'), 'group' => 'operations']);

        $this->actingAs($this->admin)->post(route('employees.store'), [
            'first_name' => 'Neha', 'last_name' => 'Patil', 'work_email' => 'neha.patil@classic.test', 'phone' => '9876500011', 'personal_email' => 'neha.home@example.test',
            'emergency_family' => ['emergency_name' => 'Ravi Patil', 'relation' => 'Father', 'mobile' => '9876500022', 'dependents_count' => 0],
            'department' => 'HR', 'designation' => 'HR Executive', 'role' => 'Manager', 'user_status' => 'active',
            'premises' => [Premises::firstOrFail()->id], 'salary_currency' => 'INR', 'pay_frequency' => 'monthly',
        ])->assertSessionHas('temporary_password', 'Welcome@2026');

        $employee = User::where('email', 'neha.patil@classic.test')->firstOrFail();
        $this->assertTrue(Hash::check('Welcome@2026', $employee->password));
        $this->assertTrue($employee->must_change_password);
        $this->postJson('/api/v1/auth/login', ['email' => $employee->email, 'password' => 'Welcome@2026'])->assertOk()->assertJsonPath('user.must_change_password', true);
    }

    public function test_hr_can_reset_a_password_to_the_default_or_a_chosen_one_and_phones_are_signed_out(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $user->createToken('technician-app');

        $this->actingAs($this->admin)->post(route('users.password', $user), ['mode' => 'default'])->assertSessionHas('success');
        $user->refresh();
        $this->assertTrue(Hash::check(UserPasswordService::FALLBACK_DEFAULT_PASSWORD, $user->password));
        $this->assertTrue($user->must_change_password);
        $this->assertSame(0, $user->tokens()->count());

        $this->actingAs($this->admin)->post(route('users.password', $user), ['mode' => 'custom', 'password' => 'Chosen@123', 'password_confirmation' => 'Chosen@123'])->assertSessionHas('success');
        $this->assertTrue(Hash::check('Chosen@123', $user->fresh()->password));

        $this->actingAs($this->admin)->post(route('users.password', $user), ['mode' => 'custom', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrorsIn('resetPassword', 'password');
    }

    public function test_only_hr_or_admins_can_reset_passwords_and_not_for_a_super_admin(): void
    {
        $staff = User::factory()->create(['status' => 'active']);
        $staff->assignRole('Technician');
        $manager = User::factory()->create(['status' => 'active']);
        $manager->givePermissionTo('employees.update');

        $this->actingAs($staff)->post(route('users.password', $manager), ['mode' => 'default'])->assertForbidden();
        $this->actingAs($manager)->post(route('users.password', $this->admin), ['mode' => 'default'])->assertForbidden();
        $companyAdmin = User::factory()->create(['status' => 'active']);
        $companyAdmin->assignRole('Admin');
        $this->actingAs($manager)->post(route('users.password', $companyAdmin), ['mode' => 'default'])->assertForbidden();
        $this->actingAs($manager)->post(route('users.password', $staff), ['mode' => 'default'])->assertSessionHas('success');
    }

    public function test_a_temporary_password_sends_web_users_to_their_profile_until_they_change_it(): void
    {
        $user = User::factory()->create(['status' => 'active', 'must_change_password' => true]);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('profile.edit'));
        $this->actingAs($user)->get(route('profile.edit'))->assertOk();
        $this->actingAs($user)->put(route('password.update'), ['current_password' => 'password', 'password' => 'Mine@12345', 'password_confirmation' => 'Mine@12345'])->assertSessionHasNoErrors();

        $this->assertFalse($user->fresh()->must_change_password);
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertOk();
    }

    public function test_the_mobile_app_can_change_the_password(): void
    {
        $user = User::factory()->create(['status' => 'active', 'must_change_password' => true]);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/change-password', ['current_password' => 'wrong', 'password' => 'Mine@12345', 'password_confirmation' => 'Mine@12345'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson('/api/v1/auth/change-password', ['current_password' => 'password', 'password' => 'Mine@12345', 'password_confirmation' => 'Mine@12345'])
            ->assertOk()->assertJsonPath('user.must_change_password', false);

        $this->assertTrue(Hash::check('Mine@12345', $user->fresh()->password));
    }
}
