<?php

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

if (!function_exists('setting')) {
    /**
     * Get or set a system setting.
     */
    function setting(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return Setting::allKeyed();
        }

        return Setting::get($key, $default);
    }
}

if (!function_exists('identity_asset_url')) {
    /**
     * Build a reliable, cache-busted URL for uploaded system identity assets (navbar, login, favicon)
     * served directly via Laravel so it never breaks due to missing symlinks or Nginx static regex rules.
     */
    function identity_asset_url(string $type): ?string
    {
        $map = [
            'navbar' => 'logo_navbar',
            'login' => 'logo_login',
            'favicon' => 'favicon',
        ];

        if (!isset($map[$type])) {
            return null;
        }

        $path = setting($map[$type]);
        if (!$path || !Storage::disk('public')->exists($path)) {
            return null;
        }

        return route('identidad.asset', [
            'type' => $type,
            'v' => substr(md5($path), 0, 12),
        ]);
    }
}
