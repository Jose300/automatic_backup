<?php

use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;

Route::get('/', [LoginController::class, 'showLoginForm'])->name('login')->middleware('guest');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm']);
    Route::post('/', [LoginController::class, 'login']);
    Route::post('/login', [LoginController::class, 'login']);
});

// Callback OAuth 2.0 de Google Drive (validado mediante state criptográfico de un solo uso)
Route::get('/respaldos/drive/callback', [App\Http\Controllers\Backups\DriveAccountController::class, 'handleGoogleCallback'])
    ->name('respaldos.drive.callback');

// Entrega directa de recursos de identidad (logos/favicon) sin extensión en la URL para evitar bloqueos de symlinks o reglas estáticas de Nginx
Route::get('/identidad-recurso/{type}', [App\Http\Controllers\Config\SystemIdentityController::class, 'serveAsset'])
    ->whereIn('type', ['navbar', 'login', 'favicon'])
    ->name('identidad.asset');

// Respaldo para servir imágenes públicas de identidad (logos/favicon) si no existe el enlace simbólico public/storage
Route::get('/storage/{path}', function (string $path) {
    $cleanPath = ltrim(str_replace('\\', '/', $path), '/');
    if ($cleanPath === '' || str_contains($cleanPath, '..') || !str_starts_with($cleanPath, 'identity/')) {
        abort(404);
    }

    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    if (!$disk->exists($cleanPath)) {
        abort(404);
    }

    $fullPath = $disk->path($cleanPath);
    $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
    $mime = match ($ext) {
        'ico' => 'image/x-icon',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        default => $disk->mimeType($cleanPath) ?: 'application/octet-stream',
    };

    return response()->file($fullPath, [
        'Content-Type' => $mime,
        'Cache-Control' => 'public, max-age=604800',
    ]);
})->where('path', '.*')->name('storage.public.fallback');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');

    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // Perfil de usuario
    Route::get('/perfil', [App\Http\Controllers\ProfileController::class, 'index'])->name('perfil.index');
    Route::put('/perfil', [App\Http\Controllers\ProfileController::class, 'update'])->name('perfil.update');

    // Centro de Notificaciones In-App
    Route::prefix('notificaciones')->name('notificaciones.')->group(function () {
        Route::get('/', [App\Http\Controllers\NotificacionController::class, 'index'])->name('index');
        Route::get('/recent', [App\Http\Controllers\NotificacionController::class, 'recent'])->name('recent');
        Route::post('/mark-all-read', [App\Http\Controllers\NotificacionController::class, 'markAllAsRead'])->name('mark-all-read');
        Route::post('/clear-all', [App\Http\Controllers\NotificacionController::class, 'clearAll'])->name('clear-all');
        Route::post('/simular', [App\Http\Controllers\NotificacionController::class, 'simulate'])->name('simulate');
        Route::get('/{id}/detalle', [App\Http\Controllers\NotificacionController::class, 'showDetalle'])->name('detalle');
        Route::post('/{id}/read', [App\Http\Controllers\NotificacionController::class, 'markAsRead'])->name('read');
        Route::delete('/{id}', [App\Http\Controllers\NotificacionController::class, 'destroy'])->name('destroy');
    });

    // Cuentas de Google Drive (Sección independiente para múltiples cuentas)
    Route::get('/google-drive', [App\Http\Controllers\Backups\DriveAccountController::class, 'index'])
        ->middleware('permission:ver-respaldos')
        ->name('drive.index');
    Route::get('/google-drive/data', [App\Http\Controllers\Backups\DriveAccountController::class, 'data'])
        ->middleware('permission:ver-respaldos')
        ->name('drive.data');

    // Respaldos de Bases de Datos (SSH + Google Drive + Programación Automática)
    Route::prefix('respaldos')->name('respaldos.')->group(function () {
        Route::get('/', [App\Http\Controllers\Backups\BackupProjectController::class, 'index'])
            ->middleware('permission:ver-respaldos')
            ->name('index');

        // Proyectos de respaldo
        Route::get('/proyectos/estados', [App\Http\Controllers\Backups\BackupProjectController::class, 'statuses'])
            ->middleware('permission:ver-respaldos')
            ->name('proyectos.statuses');

        Route::post('/proyectos', [App\Http\Controllers\Backups\BackupProjectController::class, 'store'])
            ->middleware('permission:crear-respaldos')
            ->name('proyectos.store');

        Route::post('/proyectos/probar-conexion', [App\Http\Controllers\Backups\BackupProjectController::class, 'testDraftConnection'])
            ->middleware('permission:ejecutar-respaldos')
            ->name('proyectos.test-draft');

        Route::post('/proyectos/listar-bases-datos', [App\Http\Controllers\Backups\BackupProjectController::class, 'listDatabases'])
            ->middleware('permission:ejecutar-respaldos')
            ->name('proyectos.list-databases');

        Route::get('/proyectos/{project}/edit', [App\Http\Controllers\Backups\BackupProjectController::class, 'edit'])
            ->whereNumber('project')
            ->middleware('permission:editar-respaldos')
            ->name('proyectos.edit');

        Route::put('/proyectos/{project}', [App\Http\Controllers\Backups\BackupProjectController::class, 'update'])
            ->whereNumber('project')
            ->middleware('permission:editar-respaldos')
            ->name('proyectos.update');

        Route::delete('/proyectos/{project}', [App\Http\Controllers\Backups\BackupProjectController::class, 'destroy'])
            ->whereNumber('project')
            ->middleware('permission:eliminar-respaldos')
            ->name('proyectos.destroy');

        Route::post('/proyectos/{project}/probar-conexion', [App\Http\Controllers\Backups\BackupProjectController::class, 'testProjectConnection'])
            ->whereNumber('project')
            ->middleware('permission:ejecutar-respaldos')
            ->name('proyectos.test');

        Route::post('/proyectos/{project}/ejecutar', [App\Http\Controllers\Backups\BackupProjectController::class, 'runManual'])
            ->whereNumber('project')
            ->middleware('permission:ejecutar-respaldos')
            ->name('proyectos.run');

        Route::post('/proyectos/{project}/toggle-schedule', [App\Http\Controllers\Backups\BackupProjectController::class, 'toggleSchedule'])
            ->whereNumber('project')
            ->middleware('permission:editar-respaldos')
            ->name('proyectos.toggle-schedule');

        // Planificador automático
        Route::post('/scheduler/ejecutar-ahora', [App\Http\Controllers\Backups\BackupProjectController::class, 'runSchedulerTick'])
            ->middleware('permission:ejecutar-respaldos')
            ->name('scheduler.tick');

        Route::get('/scheduler/descargar-bat', [App\Http\Controllers\Backups\BackupProjectController::class, 'downloadWindowsTaskScript'])
            ->middleware('permission:ver-respaldos')
            ->name('scheduler.download-bat');

        // Cuentas de Google Drive (OAuth 2.0)
        Route::post('/drive', [App\Http\Controllers\Backups\DriveAccountController::class, 'store'])
            ->middleware('permission:crear-respaldos')
            ->name('drive.store');

        Route::get('/drive/{account}/edit', [App\Http\Controllers\Backups\DriveAccountController::class, 'edit'])
            ->whereNumber('account')
            ->middleware('permission:editar-respaldos')
            ->name('drive.edit');

        Route::put('/drive/{account}', [App\Http\Controllers\Backups\DriveAccountController::class, 'update'])
            ->whereNumber('account')
            ->middleware('permission:editar-respaldos')
            ->name('drive.update');

        Route::delete('/drive/{account}', [App\Http\Controllers\Backups\DriveAccountController::class, 'destroy'])
            ->whereNumber('account')
            ->middleware('permission:eliminar-respaldos')
            ->name('drive.destroy');

        Route::get('/drive/{account}/conectar', [App\Http\Controllers\Backups\DriveAccountController::class, 'redirectToGoogle'])
            ->whereNumber('account')
            ->middleware('permission:editar-respaldos')
            ->name('drive.connect');

        Route::post('/drive/{account}/probar', [App\Http\Controllers\Backups\DriveAccountController::class, 'testConnection'])
            ->whereNumber('account')
            ->middleware('permission:ejecutar-respaldos')
            ->name('drive.test');

        Route::get('/drive/{account}/carpetas', [App\Http\Controllers\Backups\DriveAccountController::class, 'listFolders'])
            ->whereNumber('account')
            ->middleware('permission:ver-respaldos')
            ->name('drive.folders');

        Route::post('/drive/{account}/carpetas', [App\Http\Controllers\Backups\DriveAccountController::class, 'createFolder'])
            ->whereNumber('account')
            ->middleware('permission:crear-respaldos')
            ->name('drive.folders.create');

        // Historial de ejecuciones
        Route::get('/ejecuciones/{execution}', [App\Http\Controllers\Backups\BackupExecutionController::class, 'show'])
            ->whereNumber('execution')
            ->middleware('permission:ver-respaldos')
            ->name('ejecuciones.show');

        Route::get('/ejecuciones/{execution}/descargar', [App\Http\Controllers\Backups\BackupExecutionController::class, 'downloadLocal'])
            ->whereNumber('execution')
            ->middleware('permission:ver-respaldos')
            ->name('ejecuciones.download');

        Route::delete('/ejecuciones/{execution}', [App\Http\Controllers\Backups\BackupExecutionController::class, 'destroy'])
            ->whereNumber('execution')
            ->middleware('permission:eliminar-respaldos')
            ->name('ejecuciones.destroy');
    });

    // Configuración
    Route::prefix('configuracion')->group(function () {
        Route::resource('usuarios', App\Http\Controllers\Config\UsersController::class)->names('usuarios');
        Route::resource('roles', App\Http\Controllers\Config\RolesController::class)->names('roles');
        Route::get('/permisos', [App\Http\Controllers\Config\PermissionsController::class, 'index'])->name('permisos.index');
        Route::post('/permisos/toggle', [App\Http\Controllers\Config\PermissionsController::class, 'toggle'])->name('permisos.toggle');
        // Auditoría
        Route::get('/auditoria', [App\Http\Controllers\Config\AuditController::class, 'index'])->name('auditorias.index');
        Route::get('/auditoria/exportar', [App\Http\Controllers\Config\AuditController::class, 'export'])->name('auditorias.export');
        // Redirección amigable por si se ingresa la URL anterior de auditoria/errores
        Route::redirect('/auditoria/errores', '/configuracion/log-errores');
        Route::get('/auditoria/{auditoria}', [App\Http\Controllers\Config\AuditController::class, 'show'])->name('auditorias.show');

        // Log de Errores (Módulo independiente fuera de Auditoría)
        Route::prefix('log-errores')->name('log-errores.')->group(function () {
            Route::get('/', [App\Http\Controllers\Config\ErrorLogController::class, 'index'])->name('index');
            Route::get('/exportar', [App\Http\Controllers\Config\ErrorLogController::class, 'export'])->name('export');
            Route::post('/simular', [App\Http\Controllers\Config\ErrorLogController::class, 'simulate'])->name('simulate');
            Route::post('/limpiar', [App\Http\Controllers\Config\ErrorLogController::class, 'clear'])->name('clear');
            Route::get('/{error}', [App\Http\Controllers\Config\ErrorLogController::class, 'show'])->name('show');
            Route::put('/{error}/estado', [App\Http\Controllers\Config\ErrorLogController::class, 'updateEstado'])->name('update-estado');
            Route::delete('/{error}', [App\Http\Controllers\Config\ErrorLogController::class, 'destroy'])->name('destroy');
        });

        // Información del Sistema
        Route::get('/sistema', [App\Http\Controllers\Config\SystemInfoController::class, 'index'])
            ->name('sistema.index')
            ->middleware('can:ver-sistema');

        // Identidad del Sistema (Logos, Favicon y Nombre)
        Route::prefix('identidad')->name('identidad.')->group(function () {
            Route::get('/', [App\Http\Controllers\Config\SystemIdentityController::class, 'index'])
                ->name('index')
                ->middleware('can:ver-identidad');
            Route::post('/', [App\Http\Controllers\Config\SystemIdentityController::class, 'update'])
                ->name('update')
                ->middleware('can:editar-identidad');
            Route::delete('/asset/{type}', [App\Http\Controllers\Config\SystemIdentityController::class, 'destroyAsset'])
                ->name('destroy-asset')
                ->middleware('can:editar-identidad');
        });

        // Módulo de Conexiones y Sesiones al Sistema
        Route::prefix('conexiones')->name('conexiones.')->group(function () {
            Route::middleware('permission:ver-conexiones')->group(function () {
                Route::get('/', [App\Http\Controllers\Config\ConexionController::class, 'index'])->name('index');
                Route::get('/{conexion}', [App\Http\Controllers\Config\ConexionController::class, 'show'])->whereNumber('conexion')->name('show');
            });

            Route::get('/export-excel', [App\Http\Controllers\Config\ConexionController::class, 'exportExcel'])
                ->middleware('permission:descargar-excel-conexiones')->name('export-excel');

            Route::post('/{conexion}/cerrar', [App\Http\Controllers\Config\ConexionController::class, 'cerrarSesionRemota'])
                ->middleware('permission:gestionar-conexiones')->whereNumber('conexion')->name('cerrar');

            Route::middleware('permission:eliminar-conexiones')->group(function () {
                Route::delete('/{conexion}', [App\Http\Controllers\Config\ConexionController::class, 'destroy'])->whereNumber('conexion')->name('destroy');
                Route::post('/limpiar', [App\Http\Controllers\Config\ConexionController::class, 'limpiar'])->name('limpiar');
            });
        });
    });
});
