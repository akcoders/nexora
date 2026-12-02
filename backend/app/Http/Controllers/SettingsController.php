<?php

namespace App\Http\Controllers;

use App\Models\PushDevice;
use App\Models\Setting;
use App\Models\User;
use App\Services\DemoDataService;
use App\Services\OneSignalService;
use App\Services\PayrollStatutory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SettingsController extends Controller
{
    public function index(Request $request, DemoDataService $demoData): View
    {
        abort_unless($request->user()->can('settings.read') || $request->user()->can('settings.update'), 403);

        return view('settings.index', [
            'settings' => Setting::pluck('value', 'key'),
            'demoStats' => $demoData->stats(),
            'hasOneSignalKey' => filled(Setting::valueFor('onesignal_rest_api_key')),
            'hasDefaultPassword' => filled(Setting::valueFor('default_user_password')),
            'pushDevices' => PushDevice::query()->where('opted_in', true)->count(),
            'pushUsers' => PushDevice::query()->where('opted_in', true)->distinct()->count('user_id'),
            'pushRecipients' => User::query()->whereIn('id', PushDevice::query()->select('user_id'))->orderBy('name')->get(['id', 'name', 'employee_code']),
            'ptStates' => PayrollStatutory::ptStates(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('settings.update'), 403);
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'company_short_name' => ['required', 'string', 'max:80'],
            'company_email' => ['nullable', 'email'],
            'company_phone' => ['nullable', 'string', 'max:30'],
            'default_geofence_radius' => ['required', 'integer', 'min:5', 'max:5000'],
            'attendance_check_in_time' => ['required', 'date_format:H:i'],
            'attendance_check_in_grace_minutes' => ['required', 'integer', 'min:0', 'max:180'],
            'attendance_checkout_time' => ['required', 'date_format:H:i'],
            'attendance_checkout_grace_minutes' => ['required', 'integer', 'min:0', 'max:180'],
            'auto_checkout_time' => ['required', 'date_format:H:i'],
            'require_attendance_for_tasks' => ['nullable', 'boolean'],
            'onesignal_app_id' => ['nullable', 'uuid'],
            'onesignal_rest_api_key' => ['nullable', 'string', 'max:500'],
            'onesignal_android_channel_id' => ['nullable', 'uuid'],
            'default_user_password' => ['nullable', 'string', 'max:72', Password::defaults()],
            'payroll_pt_state' => ['nullable', Rule::in(PayrollStatutory::ptStates())],
            'payroll_pf_percent' => ['nullable', 'numeric', 'between:0,50'],
            'payroll_pf_wage_ceiling' => ['nullable', 'numeric', 'between:0,1000000'],
            'payroll_esic_percent' => ['nullable', 'numeric', 'between:0,20'],
            'payroll_esic_employer_percent' => ['nullable', 'numeric', 'between:0,20'],
            'payroll_esic_wage_ceiling' => ['nullable', 'numeric', 'between:0,1000000'],
            'complaint_prefix' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9-]+$/'],
            'complaint_branch_code' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9-]+$/'],
        ], [
            'complaint_prefix.regex' => 'Use letters, numbers and dashes only (for example CCSPL).',
            'complaint_branch_code.regex' => 'Use letters, numbers and dashes only (for example MUM).',
        ]);

        foreach ($data as $key => $value) {
            if (in_array($key, ['onesignal_rest_api_key', 'default_user_password'], true)) {
                if (blank($value)) {
                    continue;
                }
                $value = Crypt::encryptString(trim($value));
            }
            if (str_starts_with($key, 'payroll_') && blank($value)) {
                continue;
            }
            if (in_array($key, ['complaint_prefix', 'complaint_branch_code'], true)) {
                $value = strtoupper((string) $value);
            }
            Setting::updateOrCreate(['key' => $key], ['value' => $value, 'group' => str_starts_with($key, 'company_') ? 'company' : (str_starts_with($key, 'complaint_') ? 'complaints' : (str_starts_with($key, 'payroll_') ? 'payroll' : 'operations'))]);
        }
        if (! $request->has('require_attendance_for_tasks')) {
            Setting::updateOrCreate(['key' => 'require_attendance_for_tasks'], ['value' => '0', 'group' => 'operations', 'type' => 'boolean']);
        }

        return back()->with('success', 'Settings saved successfully.');
    }

    /**
     * Sends a test push with the saved OneSignal credentials and reports exactly what OneSignal answered.
     */
    public function testPush(Request $request, OneSignalService $oneSignal): RedirectResponse
    {
        abort_unless($request->user()->can('settings.update'), 403);
        $validated = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $recipient = User::findOrFail($validated['user_id']);

        $sent = $oneSignal->sendToUser($recipient, 'Test notification', 'Push notifications are working for '.$recipient->name.'.', ['type' => 'general']);

        return back()->withFragment('push-notifications')->with(
            $sent ? 'success' : 'error',
            $sent ? 'Test notification sent to '.$recipient->name.'. It should reach the phone within a few seconds.' : 'Test notification failed. '.$oneSignal->lastError,
        );
    }
}
