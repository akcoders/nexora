<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AppReleaseTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
        $this->admin = User::where('email', 'admin@nexora.test')->firstOrFail();
    }

    private function apk(string $name = 'nexora.apk'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "PK\x03\x04".str_repeat('a', 2048));
    }

    public function test_nothing_is_offered_until_a_release_is_published(): void
    {
        $this->getJson('/api/v1/app-config')->assertOk()->assertJsonPath('android_update', null);
        $this->get('/api/v1/app/download')->assertNotFound();
    }

    public function test_a_published_release_is_offered_to_the_app_and_can_be_downloaded(): void
    {
        $this->actingAs($this->admin)->post(route('settings.app-release'), [
            'version' => '1.6.1', 'build' => 8, 'notes' => 'Self update', 'mandatory' => '1', 'apk' => $this->apk(),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $update = $this->getJson('/api/v1/app-config')->assertOk()->json('android_update');
        $this->assertSame(['1.6.1', 8, 'Self update', true, 2052], [$update['version'], $update['build'], $update['notes'], $update['mandatory'], $update['size']]);
        $this->assertStringContainsString('/api/v1/app/download?build=8', $update['url']);

        $download = $this->get($update['url'])->assertOk()->assertHeader('content-type', 'application/vnd.android.package-archive');
        $this->assertStringStartsWith('PK', $download->streamedContent());
    }

    public function test_a_newer_release_replaces_the_file_and_the_build_number_cannot_go_down(): void
    {
        $this->actingAs($this->admin)->post(route('settings.app-release'), ['version' => '1.6.1', 'build' => 8, 'apk' => $this->apk()])->assertSessionHasNoErrors();
        $this->travel(2)->seconds();

        $this->actingAs($this->admin)->post(route('settings.app-release'), ['version' => '1.6.0', 'build' => 7, 'apk' => $this->apk()])->assertSessionHasErrorsIn('appRelease', 'build');
        $this->actingAs($this->admin)->post(route('settings.app-release'), ['version' => '1.7.0', 'build' => 9])->assertSessionHasErrorsIn('appRelease', 'apk');
        $this->actingAs($this->admin)->post(route('settings.app-release'), ['version' => '1.7.0', 'build' => 9, 'apk' => $this->apk()])->assertSessionHasNoErrors();
        // Notes and the required flag can change without a new upload.
        $this->actingAs($this->admin)->post(route('settings.app-release'), ['version' => '1.7.0', 'build' => 9, 'notes' => 'Edited', 'mandatory' => '0'])->assertSessionHasNoErrors();

        $this->assertCount(1, Storage::disk('local')->files('app-releases'));
        $this->getJson('/api/v1/app-config')->assertJsonPath('android_update.build', 9)->assertJsonPath('android_update.notes', 'Edited')->assertJsonPath('android_update.mandatory', false);
    }

    public function test_only_real_apk_files_from_settings_managers_are_accepted(): void
    {
        $technician = User::where('email', 'technician@nexora.test')->firstOrFail();

        $this->actingAs($technician)->post(route('settings.app-release'), ['version' => '1.6.1', 'build' => 8, 'apk' => $this->apk()])->assertForbidden();
        $this->actingAs($this->admin)->post(route('settings.app-release'), ['version' => '1.6.1', 'build' => 8, 'apk' => UploadedFile::fake()->createWithContent('shell.apk', '<?php echo 1;')])->assertSessionHasErrorsIn('appRelease', 'apk');
        $this->actingAs($this->admin)->post(route('settings.app-release'), ['version' => '1.6.1', 'build' => 8, 'apk' => $this->apk('archive.zip')])->assertSessionHasErrorsIn('appRelease', 'apk');
        $this->actingAs($this->admin)->post(route('settings.app-release'), ['version' => 'latest', 'build' => 8, 'apk' => $this->apk()])->assertSessionHasErrorsIn('appRelease', 'version');

        $this->getJson('/api/v1/app-config')->assertJsonPath('android_update', null);
    }
}
