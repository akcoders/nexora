<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PushDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PushDeviceController extends Controller
{
    /**
     * Registers this phone's OneSignal subscription for the signed-in user. A phone that
     * changes hands moves to the new user.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subscription_id' => ['required', 'string', 'max:64'],
            'push_token' => ['nullable', 'string', 'max:4096'],
            'platform' => ['nullable', Rule::in(['android', 'ios'])],
            'app_version' => ['nullable', 'string', 'max:30'],
            'opted_in' => ['nullable', 'boolean'],
        ]);

        PushDevice::updateOrCreate(['subscription_id' => $validated['subscription_id']], [
            'user_id' => $request->user()->id,
            'push_token' => $validated['push_token'] ?? null,
            'platform' => $validated['platform'] ?? 'android',
            'app_version' => $validated['app_version'] ?? null,
            'opted_in' => $request->boolean('opted_in', true),
            'last_seen_at' => now(),
        ]);

        return response()->json(['message' => 'Device registered for notifications.']);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate(['subscription_id' => ['required', 'string', 'max:64']]);
        $request->user()->pushDevices()->where('subscription_id', $validated['subscription_id'])->delete();

        return response()->json(['message' => 'Device removed.']);
    }
}
