<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\LeaveType;
use App\Models\Premises;
use App\Models\PushDevice;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\GeneralNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PushNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Setting::updateOrCreate(['key' => 'onesignal_app_id'], ['value' => '11111111-2222-3333-4444-555555555555', 'group' => 'operations']);
        Setting::updateOrCreate(['key' => 'onesignal_rest_api_key'], ['value' => Crypt::encryptString('os_v2_app_testkey'), 'group' => 'operations']);
    }

    private function technician(): User
    {
        return User::where('email', 'technician@nexora.test')->firstOrFail();
    }

    public function test_the_app_registers_its_subscription_and_pushes_go_to_that_phone(): void
    {
        Http::fake(['api.onesignal.com/*' => Http::response(['id' => 'notification-1'])]);
        $technician = $this->technician();
        Sanctum::actingAs($technician);

        $this->postJson('/api/v1/push/devices', ['subscription_id' => 'sub-abc', 'push_token' => 'fcm-token', 'platform' => 'android', 'app_version' => '1.6.0', 'opted_in' => true])->assertOk();
        $technician->notify(new GeneralNotification('Attendance approved', '02 Dec 2026', 'attendance', ['attendance_id' => 7]));

        $this->assertDatabaseHas('push_devices', ['user_id' => $technician->id, 'subscription_id' => 'sub-abc']);
        $this->assertSame('attendance', $technician->notifications()->where('type', GeneralNotification::class)->sole()->data['type']);
        Http::assertSent(fn (HttpRequest $request): bool => $request->hasHeader('Authorization', 'Key os_v2_app_testkey')
            && $request['include_subscription_ids'] === ['sub-abc']
            && $request['headings']['en'] === 'Attendance approved'
            && $request['data'] === ['type' => 'attendance', 'attendance_id' => 7]);

        $this->postJson('/api/v1/push/devices/remove', ['subscription_id' => 'sub-abc'])->assertOk();
        $this->assertDatabaseCount('push_devices', 0);
    }

    public function test_users_without_a_registered_phone_are_addressed_by_external_id_and_a_phone_moves_to_its_new_user(): void
    {
        Http::fake(['api.onesignal.com/*' => Http::response(['id' => 'notification-1'])]);
        $technician = $this->technician();
        $other = User::factory()->create(['status' => 'active']);
        PushDevice::create(['user_id' => $other->id, 'subscription_id' => 'shared-phone']);

        $technician->notify(new GeneralNotification('Hello', 'World'));
        Http::assertSent(fn (HttpRequest $request): bool => $request['include_aliases'] === ['external_id' => [(string) $technician->id]]);

        Sanctum::actingAs($technician);
        $this->postJson('/api/v1/push/devices', ['subscription_id' => 'shared-phone'])->assertOk();
        $this->assertSame($technician->id, PushDevice::where('subscription_id', 'shared-phone')->value('user_id'));
    }

    public function test_the_admin_test_push_reports_why_onesignal_refused(): void
    {
        Http::fake(['api.onesignal.com/*' => Http::response(['errors' => ['Access denied. Please include an Authorization header with a valid API key.']], 403)]);
        $admin = User::where('email', 'admin@nexora.test')->firstOrFail();

        $this->actingAs($admin)->post(route('settings.push-test'), ['user_id' => $this->technician()->id])
            ->assertSessionHas('error', fn (string $message): bool => str_contains($message, 'Access denied'));
        $this->actingAs($this->technician())->post(route('settings.push-test'), ['user_id' => $admin->id])->assertForbidden();
    }

    public function test_a_failed_push_never_breaks_the_action_and_still_stores_the_alert(): void
    {
        Http::fake(['api.onesignal.com/*' => Http::response('gateway down', 502)]);
        $admin = User::where('email', 'admin@nexora.test')->firstOrFail();
        $technician = $this->technician();
        $attendance = Attendance::create(['user_id' => $technician->id, 'premises_id' => Premises::firstOrFail()->id, 'attendance_date' => today(), 'checked_in_at' => now(), 'check_in_latitude' => 19.1, 'check_in_longitude' => 72.8, 'distance_meters' => 900, 'inside_premises' => false, 'selfie_path' => 'x.jpg', 'remark' => 'At site', 'status' => 'pending', 'day_status' => 'full_day']);

        $this->actingAs($admin)->post(route('attendance.review', $attendance), ['decision' => 'approved', 'remark' => 'Site visit confirmed'])->assertSessionHas('success');

        $this->assertSame('approved', $attendance->fresh()->status);
        $this->assertSame('Attendance approved', $technician->notifications()->where('type', GeneralNotification::class)->sole()->data['title']);
    }

    public function test_leave_requests_from_the_app_alert_the_approvers(): void
    {
        Http::fake(['api.onesignal.com/*' => Http::response(['id' => 'notification-1'])]);
        Storage::fake('public');
        $admin = User::where('email', 'admin@nexora.test')->firstOrFail();
        $technician = $this->technician();
        $leaveType = LeaveType::query()->where('active', true)->firstOrFail();
        $technician->leaveBalances()->updateOrCreate(['leave_type_id' => $leaveType->id, 'year' => now()->addDays(3)->year], ['allocated' => 12]);
        Sanctum::actingAs($technician);

        $this->postJson('/api/v1/leave-requests', ['leave_type_id' => $leaveType->id, 'from_date' => now()->addDays(3)->toDateString(), 'to_date' => now()->addDays(3)->toDateString(), 'reason' => 'Family function', 'document' => UploadedFile::fake()->create('note.pdf', 20, 'application/pdf')])->assertCreated();

        $this->assertSame('leave_review', $admin->notifications()->where('type', GeneralNotification::class)->sole()->data['type']);
        $this->assertSame(0, $technician->notifications()->where('type', GeneralNotification::class)->count());
    }

    public function test_an_office_boy_gets_attendance_and_workflow_only_and_can_check_in_without_assigned_premises(): void
    {
        Storage::fake('public');
        $premises = Premises::query()->where('active', true)->firstOrFail();
        $officeBoy = User::factory()->create(['status' => 'active']);
        $officeBoy->assignRole('Office Boy');

        $login = $this->postJson('/api/v1/auth/login', ['email' => $officeBoy->email, 'password' => 'password'])->assertOk();
        $this->assertSame(['service_jobs' => false, 'complaints' => false, 'workflow' => true, 'attendance' => true, 'hr' => false, 'library' => false], $login->json('user.app_access'));
        $this->assertTrue($this->technician()->appAccess()['hr']);

        Sanctum::actingAs($officeBoy);
        $this->getJson('/api/v1/tasks')->assertOk();
        $this->getJson('/api/v1/premises')->assertOk()->assertJsonPath('data.0.id', $premises->id);
        $this->post('/api/v1/attendance/check-in', ['latitude' => $premises->latitude, 'longitude' => $premises->longitude, 'selfie' => UploadedFile::fake()->image('selfie.jpg')], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('attendance.premises_id', $premises->id);
    }
}
