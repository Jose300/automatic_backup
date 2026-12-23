<?php

namespace App\Http\Controllers\Config;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SystemIdentityController extends Controller
{
    /**
     * Display the system identity and branding management view.
     */
    public function index()
    {
        $appName = setting('app_name', config('app.name', 'Sistema Base'));
        $logoNavbar = setting('logo_navbar');
        $logoLogin = setting('logo_login');
        $favicon = setting('favicon');
        $showAppNameLogin = filter_var(setting('show_app_name_login', true), FILTER_VALIDATE_BOOLEAN);

        return view('config.identidad.index', compact(
            'appName',
            'logoNavbar',
            'logoLogin',
            'favicon',
            'showAppNameLogin'
        ));
    }

    /**
     * Update system identity settings (name, logos, favicon).
     */
    public function update(Request $request)
    {
        $request->validate([
            'app_name' => ['required', 'string', 'max:60'],
            'logo_navbar' => ['nullable', 'file', 'mimes:png,jpg,jpeg,svg,webp', 'max:2048'],
            'logo_login' => ['nullable', 'file', 'mimes:png,jpg,jpeg,svg,webp', 'max:2048'],
            'favicon' => ['nullable', 'file', 'mimes:ico,png,svg', 'max:1024'],
            'show_app_name_login' => ['nullable', 'boolean'],
        ], [
            'app_name.required' => 'El nombre del sistema es obligatorio.',
            'app_name.max' => 'El nombre del sistema no debe exceder 60 caracteres.',
            'logo_navbar.mimes' => 'El logotipo de la barra lateral debe ser formato PNG, JPG, JPEG, SVG o WEBP.',
            'logo_navbar.max' => 'El logotipo de la barra lateral no debe superar 2 MB.',
            'logo_login.mimes' => 'El logotipo de inicio de sesión debe ser formato PNG, JPG, JPEG, SVG o WEBP.',
            'logo_login.max' => 'El logotipo de inicio de sesión no debe superar 2 MB.',
            'favicon.mimes' => 'El favicon debe ser formato ICO, PNG o SVG.',
            'favicon.max' => 'El favicon no debe superar 1 MB.',
        ]);

        // Validación estricta de dimensiones mínimas (prohibir imágenes muy pequeñas)
        if ($request->hasFile('logo_navbar')) {
            $file = $request->file('logo_navbar');
            if (strtolower($file->getClientOriginalExtension()) !== 'svg') {
                $info = @getimagesize($file->getRealPath());
                if ($info && ($info[0] < 80 || $info[1] < 25)) {
                    return back()->withErrors([
                        'logo_navbar' => "La imagen cargada es muy pequeña ({$info[0]}×{$info[1]} px). El tamaño mínimo requerido para la barra lateral es de 80 × 25 px."
                    ])->withInput();
                }
            }
        }

        if ($request->hasFile('logo_login')) {
            $file = $request->file('logo_login');
            if (strtolower($file->getClientOriginalExtension()) !== 'svg') {
                $info = @getimagesize($file->getRealPath());
                if ($info && ($info[0] < 120 || $info[1] < 35)) {
                    return back()->withErrors([
                        'logo_login' => "La imagen cargada es muy pequeña ({$info[0]}×{$info[1]} px). El tamaño mínimo requerido para el inicio de sesión es de 120 × 35 px."
                    ])->withInput();
                }
            }
        }

        if ($request->hasFile('favicon')) {
            $file = $request->file('favicon');
            if (strtolower($file->getClientOriginalExtension()) !== 'svg') {
                $info = @getimagesize($file->getRealPath());
                if ($info && ($info[0] < 16 || $info[1] < 16)) {
                    return back()->withErrors([
                        'favicon' => "El favicon cargado es muy pequeño ({$info[0]}×{$info[1]} px). El tamaño mínimo requerido es de 16 × 16 px."
                    ])->withInput();
                }
            }
        }

        // 1. Guardar Nombre del Sistema y preferencia de visualización en Login
        Setting::set('app_name', trim($request->app_name), 'identity');
        Setting::set('show_app_name_login', $request->boolean('show_app_name_login') ? '1' : '0', 'identity');

        // 2. Procesar, recortar márgenes vacíos y redimensionar Logotipo de Barra Lateral (Navbar: Máx. óptimo 410 × 200 px @2x)
        if ($request->boolean('remove_logo_navbar')) {
            $this->deleteStoredFile('logo_navbar');
        } elseif ($request->hasFile('logo_navbar')) {
            $this->deleteStoredFile('logo_navbar');
            $path = $this->storeAndOptimizeImage($request->file('logo_navbar'), 410, 200, true);
            Setting::set('logo_navbar', $path, 'identity');
        }

        // 3. Procesar, recortar márgenes vacíos y redimensionar Logotipo de Inicio de Sesión (Login: Máx. óptimo 720 × 360 px @2x)
        if ($request->boolean('remove_logo_login')) {
            $this->deleteStoredFile('logo_login');
        } elseif ($request->hasFile('logo_login')) {
            $this->deleteStoredFile('logo_login');
            $path = $this->storeAndOptimizeImage($request->file('logo_login'), 720, 360, true);
            Setting::set('logo_login', $path, 'identity');
        }

        // 4. Procesar y Optimizar Favicon (Máx. óptimo 64 × 64 px)
        if ($request->boolean('remove_favicon')) {
            $this->deleteStoredFile('favicon');
        } elseif ($request->hasFile('favicon')) {
            $this->deleteStoredFile('favicon');
            $path = $this->storeAndOptimizeImage($request->file('favicon'), 64, 64);
            Setting::set('favicon', $path, 'identity');
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Identidad del sistema actualizada exitosamente.',
                'app_name' => setting('app_name'),
                'show_app_name_login' => filter_var(setting('show_app_name_login', true), FILTER_VALIDATE_BOOLEAN),
                'logo_navbar_url' => identity_asset_url('navbar'),
                'logo_login_url' => identity_asset_url('login'),
                'favicon_url' => identity_asset_url('favicon'),
            ]);
        }

        return redirect()->route('identidad.index')->with('success', 'Identidad del sistema actualizada exitosamente con logotipos optimizados.');
    }

    /**
     * Serve uploaded identity assets directly from the public storage disk without relying on symlinks.
     */
    public function serveAsset(string $type)
    {
        $validKeys = [
            'navbar' => 'logo_navbar',
            'login' => 'logo_login',
            'favicon' => 'favicon',
        ];

        if (!isset($validKeys[$type])) {
            abort(404);
        }

        $path = Setting::get($validKeys[$type]);
        $disk = Storage::disk('public');

        if (!$path || !$disk->exists($path)) {
            abort(404);
        }

        $content = $disk->get($path);
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'ico' => 'image/x-icon',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };

        return response($content, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($content),
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    /**
     * Delete a specific identity asset (logo or favicon).
     */
    public function destroyAsset(Request $request, string $type)
    {
        $validKeys = [
            'navbar' => 'logo_navbar',
            'login'  => 'logo_login',
            'favicon'=> 'favicon',
        ];

        if (!array_key_exists($type, $validKeys)) {
            return response()->json([
                'success' => false,
                'message' => 'Tipo de recurso no válido.'
            ], 400);
        }

        $key = $validKeys[$type];
        $this->deleteStoredFile($key);

        return response()->json([
            'success' => true,
            'message' => 'El elemento ha sido restablecido a su valor por defecto.',
        ]);
    }

    /**
     * Delete a stored file from public disk and clear setting.
     */
    protected function deleteStoredFile(string $key): void
    {
        $oldPath = Setting::get($key);
        if ($oldPath && Storage::disk('public')->exists($oldPath)) {
            Storage::disk('public')->delete($oldPath);
        }
        Setting::remove($key);
    }

    /**
     * Store and optionally trim/resize/optimize image keeping aspect ratio and alpha transparency.
     */
    protected function storeAndOptimizeImage($file, int $maxTargetWidth, int $maxTargetHeight, bool $autoTrim = false): string
    {
        $ext = strtolower($file->getClientOriginalExtension());

        // Archivos SVG o ICO se almacenan directamente sin alterar vector o cabeceras
        if ($ext === 'svg' || $ext === 'ico') {
            return $file->store('identity', 'public');
        }

        $imageInfo = @getimagesize($file->getRealPath());
        if (!$imageInfo) {
            return $file->store('identity', 'public');
        }

        [$origWidth, $origHeight, $imageType] = $imageInfo;

        // Cargar imagen según formato
        $srcImage = match ($imageType) {
            IMAGETYPE_PNG => @imagecreatefrompng($file->getRealPath()),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file->getRealPath()),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($file->getRealPath()) : null,
            default => null,
        };

        if (!$srcImage) {
            return $file->store('identity', 'public');
        }

        // Asegurar formato truecolor para lectura uniforme de color y canal alfa
        if (!imageistruecolor($srcImage) && function_exists('imagepalettetotruecolor')) {
            imagepalettetotruecolor($srcImage);
        }

        $wasTrimmed = false;

        // Recorte automático de márgenes vacíos (transparentes o fondo blanco uniforme)
        if ($autoTrim) {
            $trimmed = $this->trimEmptyMargins($srcImage, $imageType);
            if ($trimmed !== null) {
                imagedestroy($srcImage);
                $srcImage = $trimmed;
                $origWidth = imagesx($srcImage);
                $origHeight = imagesy($srcImage);
                $wasTrimmed = true;
            }
        }

        $needsResize = ($origWidth > $maxTargetWidth || $origHeight > $maxTargetHeight);

        // Si no se recortó y ya está dentro de los límites óptimos recomendados, guardar directamente
        if (!$wasTrimmed && !$needsResize) {
            imagedestroy($srcImage);
            return $file->store('identity', 'public');
        }

        if ($needsResize) {
            // Calcular factor de escala proporcional
            $ratio = min($maxTargetWidth / $origWidth, $maxTargetHeight / $origHeight);
            $newWidth = (int) max(1, round($origWidth * $ratio));
            $newHeight = (int) max(1, round($origHeight * $ratio));

            // Crear nuevo lienzo optimizado con canal alfa preservado
            $dstImage = imagecreatetruecolor($newWidth, $newHeight);
            if ($imageType === IMAGETYPE_PNG || $imageType === IMAGETYPE_WEBP) {
                imagealphablending($dstImage, false);
                imagesavealpha($dstImage, true);
                $transparent = imagecolorallocatealpha($dstImage, 255, 255, 255, 127);
                imagefilledrectangle($dstImage, 0, 0, $newWidth, $newHeight, $transparent);
            } else {
                $white = imagecolorallocate($dstImage, 255, 255, 255);
                imagefilledrectangle($dstImage, 0, 0, $newWidth, $newHeight, $white);
            }

            imagecopyresampled($dstImage, $srcImage, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);
            imagedestroy($srcImage);
        } else {
            $dstImage = $srcImage;
            if ($imageType === IMAGETYPE_PNG || $imageType === IMAGETYPE_WEBP) {
                imagealphablending($dstImage, false);
                imagesavealpha($dstImage, true);
            }
        }

        // Guardar archivo optimizado
        $fileName = 'identity/' . \Illuminate\Support\Str::random(40) . '.' . $ext;
        $tempPath = tempnam(sys_get_temp_dir(), 'opt_img_');

        match ($imageType) {
            IMAGETYPE_PNG => imagepng($dstImage, $tempPath, 8),
            IMAGETYPE_JPEG => imagejpeg($dstImage, $tempPath, 92),
            IMAGETYPE_WEBP => function_exists('imagewebp') ? imagewebp($dstImage, $tempPath, 92) : imagepng($dstImage, $tempPath),
            default => imagepng($dstImage, $tempPath),
        };

        imagedestroy($dstImage);

        Storage::disk('public')->put($fileName, file_get_contents($tempPath));
        @unlink($tempPath);

        return $fileName;
    }

    /**
     * Automatically trim uniform empty outer margins (transparent or solid white)
     * so uploaded logos appear larger, sharper, and naturally centered.
     */
    protected function trimEmptyMargins($image, int $imageType)
    {
        $w = imagesx($image);
        $h = imagesy($image);

        if ($w < 20 || $h < 20) {
            return null;
        }

        $corners = [
            imagecolorat($image, 0, 0),
            imagecolorat($image, $w - 1, 0),
            imagecolorat($image, 0, $h - 1),
            imagecolorat($image, $w - 1, $h - 1),
        ];

        $allTransparent = true;
        $allWhite = true;

        foreach ($corners as $rgb) {
            $alpha = ($rgb >> 24) & 0x7F;
            $r = ($rgb >> 16) & 0xFF;
            $g = ($rgb >> 8) & 0xFF;
            $b = $rgb & 0xFF;

            if ($alpha < 120) {
                $allTransparent = false;
            }
            if ($alpha > 10 || $r < 245 || $g < 245 || $b < 245) {
                $allWhite = false;
            }
        }

        if (!$allTransparent && !$allWhite) {
            return null;
        }

        $isContent = $allTransparent
            ? static fn (int $rgb): bool => (($rgb >> 24) & 0x7F) < 120
            : static fn (int $rgb): bool => (($rgb >> 24) & 0x7F) <= 120
                && ((($rgb >> 16) & 0xFF) < 245 || (($rgb >> 8) & 0xFF) < 245 || ($rgb & 0xFF) < 245);

        $minY = null;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                if ($isContent(imagecolorat($image, $x, $y))) {
                    $minY = $y;
                    break 2;
                }
            }
        }

        if ($minY === null) {
            return null;
        }

        $maxY = $minY;
        for ($y = $h - 1; $y >= $minY; $y--) {
            for ($x = 0; $x < $w; $x++) {
                if ($isContent(imagecolorat($image, $x, $y))) {
                    $maxY = $y;
                    break 2;
                }
            }
        }

        $minX = 0;
        for ($x = 0; $x < $w; $x++) {
            for ($y = $minY; $y <= $maxY; $y++) {
                if ($isContent(imagecolorat($image, $x, $y))) {
                    $minX = $x;
                    break 2;
                }
            }
        }

        $maxX = $minX;
        for ($x = $w - 1; $x >= $minX; $x--) {
            for ($y = $minY; $y <= $maxY; $y++) {
                if ($isContent(imagecolorat($image, $x, $y))) {
                    $maxX = $x;
                    break 2;
                }
            }
        }

        $contentW = $maxX - $minX + 1;
        $contentH = $maxY - $minY + 1;

        if ($contentW < 10 || $contentH < 10) {
            return null;
        }

        // Pequeño margen de respiro (~2%) para evitar cortes pegados al borde
        $pad = max(2, (int) round(max($contentW, $contentH) * 0.02));
        $cropX = max(0, $minX - $pad);
        $cropY = max(0, $minY - $pad);
        $cropMaxX = min($w - 1, $maxX + $pad);
        $cropMaxY = min($h - 1, $maxY + $pad);
        $cropW = $cropMaxX - $cropX + 1;
        $cropH = $cropMaxY - $cropY + 1;

        // Solo recortar si efectivamente se elimina margen vacío relevante
        if ($cropW >= $w && $cropH >= $h) {
            return null;
        }

        $cropped = imagecreatetruecolor($cropW, $cropH);
        if ($imageType === IMAGETYPE_PNG || $imageType === IMAGETYPE_WEBP) {
            imagealphablending($cropped, false);
            imagesavealpha($cropped, true);
            $transparent = imagecolorallocatealpha($cropped, 255, 255, 255, 127);
            imagefilledrectangle($cropped, 0, 0, $cropW, $cropH, $transparent);
        } else {
            $white = imagecolorallocate($cropped, 255, 255, 255);
            imagefilledrectangle($cropped, 0, 0, $cropW, $cropH, $white);
        }

        imagecopy($cropped, $image, 0, 0, $cropX, $cropY, $cropW, $cropH);

        return $cropped;
    }
}
