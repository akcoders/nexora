<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AppRelease;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AppDownloadController extends Controller
{
    /**
     * Streams the published Android app so installed apps can update themselves.
     */
    public function __invoke(): StreamedResponse
    {
        $release = AppRelease::current();
        abort_unless($release && ($path = AppRelease::path()), 404, 'No app release is published.');

        return Storage::disk(AppRelease::DISK)->download($path, 'nexora-v'.$release['version'].'.apk', [
            'Content-Type' => 'application/vnd.android.package-archive',
            'Cache-Control' => 'no-store',
        ]);
    }
}
