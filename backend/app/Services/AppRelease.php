<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * The Android build the mobile app should update itself to. HR/admin uploads the APK in
 * Settings; installed apps compare their build number with this one and offer the download.
 */
class AppRelease
{
    public const DISK = 'local';

    /**
     * @return array{version: string, build: int, notes: ?string, mandatory: bool, size: int, url: string, published_at: ?string}|null
     */
    public static function current(): ?array
    {
        $settings = Setting::query()->where('key', 'like', 'app_android_%')->pluck('value', 'key');
        $path = $settings['app_android_apk_path'] ?? null;
        $build = (int) ($settings['app_android_build'] ?? 0);

        if (blank($path) || $build < 1 || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        return [
            'version' => (string) ($settings['app_android_version'] ?? ''),
            'build' => $build,
            'notes' => filled($settings['app_android_notes'] ?? null) ? (string) $settings['app_android_notes'] : null,
            'mandatory' => ($settings['app_android_mandatory'] ?? '0') === '1',
            'size' => (int) Storage::disk(self::DISK)->size($path),
            // The build number in the address stops phones and proxies from reusing an older download.
            'url' => route('api.app.download', ['build' => $build]),
            'published_at' => $settings['app_android_published_at'] ?? null,
        ];
    }

    public static function path(): ?string
    {
        $path = Setting::valueFor('app_android_apk_path');

        return filled($path) && Storage::disk(self::DISK)->exists($path) ? $path : null;
    }
}
