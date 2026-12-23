<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SystemIdentityAssetTest extends TestCase
{
    use RefreshDatabase;

    public function test_identity_assets_are_served_directly_without_relying_on_storage_symlink(): void
    {
        Storage::fake('public');

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        Storage::disk('public')->put('identity/test-navbar.png', $pngBytes);
        Storage::disk('public')->put('identity/test-favicon.ico', 'FAKEICO');

        Setting::set('logo_navbar', 'identity/test-navbar.png', 'identity');
        Setting::set('favicon', 'identity/test-favicon.ico', 'identity');

        $navbarUrl = identity_asset_url('navbar');
        $faviconUrl = identity_asset_url('favicon');

        $this->assertNotNull($navbarUrl);
        $this->assertStringContainsString('/identidad-recurso/navbar', $navbarUrl);
        $this->assertStringNotContainsString('.png', $navbarUrl);

        $this->assertNotNull($faviconUrl);
        $this->assertStringContainsString('/identidad-recurso/favicon', $faviconUrl);
        $this->assertStringNotContainsString('.ico', $faviconUrl);

        $navbarRes = $this->get('/identidad-recurso/navbar');
        $navbarRes->assertOk();
        $navbarRes->assertHeader('Content-Type', 'image/png');
        $this->assertSame($pngBytes, $navbarRes->getContent());

        $faviconRes = $this->get('/identidad-recurso/favicon');
        $faviconRes->assertOk();
        $faviconRes->assertHeader('Content-Type', 'image/x-icon');
        $this->assertSame('FAKEICO', $faviconRes->getContent());

        // Login screen should reference the extensionless identity asset URLs
        $loginRes = $this->get('/login');
        $loginRes->assertOk();
        $loginRes->assertSee('/identidad-recurso/favicon', false);
        $loginRes->assertSee('/identidad-recurso/navbar', false);
    }
}
