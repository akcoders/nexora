<?php

namespace App\Services;

use App\Models\PushDevice;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

class OneSignalService
{
    /** Why the last push was not accepted, for the admin test screen. */
    public ?string $lastError = null;

    public function isConfigured(): bool
    {
        return filled(Setting::valueFor('onesignal_app_id')) && filled($this->apiKey());
    }

    /**
     * Sends a push to every phone the user is signed in on.
     *
     * Phones that registered their OneSignal subscription are addressed directly; otherwise the
     * user's external id (their user id, set by the app at sign-in) is used.
     *
     * @param  array<string, scalar|null>  $data
     */
    public function sendToUser(User $user, string $title, string $message, array $data = []): bool
    {
        $this->lastError = null;
        $appId = Setting::valueFor('onesignal_app_id');
        $apiKey = $this->apiKey();
        if (blank($appId) || blank($apiKey)) {
            $this->lastError = 'OneSignal App ID or REST API key is not set.';

            return false;
        }

        $subscriptions = PushDevice::query()->where('user_id', $user->id)->where('opted_in', true)->pluck('subscription_id')->all();
        $target = $subscriptions !== []
            ? ['include_subscription_ids' => $subscriptions]
            : ['include_aliases' => ['external_id' => [(string) $user->id]]];
        $channelId = Setting::valueFor('onesignal_android_channel_id');

        try {
            $response = Http::asJson()
                ->acceptJson()
                // Keys created since late 2024 (os_v2_...) use the "Key" scheme; older REST keys use "Basic".
                ->withToken($apiKey, str_starts_with($apiKey, 'os_v2_') ? 'Key' : 'Basic')
                ->timeout(8)
                ->retry(2, 250, throw: false)
                ->post('https://api.onesignal.com/notifications', array_filter([
                    'app_id' => $appId,
                    'target_channel' => 'push',
                    ...$target,
                    'headings' => ['en' => $title],
                    'contents' => ['en' => $message],
                    'data' => array_filter($data, fn (mixed $value): bool => $value !== null) ?: null,
                    'android_channel_id' => $channelId ?: null,
                    'priority' => 10,
                ], fn (mixed $value): bool => $value !== null));

            if ($response->failed()) {
                $this->lastError = 'OneSignal rejected the request ('.$response->status().'): '.$this->errorText($response->json('errors') ?? $response->body());
                report(new \RuntimeException('OneSignal push failed: '.$response->body()));

                return false;
            }

            $this->forgetInvalidSubscriptions($response->json('errors'));

            if (blank($response->json('id'))) {
                $this->lastError = 'OneSignal found no subscribed device for this user: '.$this->errorText($response->json('errors') ?? 'the user has not signed in to the mobile app or has notifications turned off.');

                return false;
            }

            return true;
        } catch (Throwable $exception) {
            $this->lastError = 'Could not reach OneSignal: '.$exception->getMessage();
            report($exception);

            return false;
        }
    }

    private function apiKey(): ?string
    {
        $encrypted = Setting::valueFor('onesignal_rest_api_key');
        if (blank($encrypted)) {
            return null;
        }

        try {
            return trim(Crypt::decryptString($encrypted));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * OneSignal lists subscriptions that no longer exist (app uninstalled); drop them so they are not retried.
     */
    private function forgetInvalidSubscriptions(mixed $errors): void
    {
        $invalid = is_array($errors) ? ($errors['invalid_player_ids'] ?? $errors['invalid_subscription_ids'] ?? []) : [];
        if (is_array($invalid) && $invalid !== []) {
            PushDevice::query()->whereIn('subscription_id', $invalid)->delete();
        }
    }

    private function errorText(mixed $errors): string
    {
        return str(is_string($errors) ? $errors : json_encode($errors))->limit(300)->toString();
    }
}
