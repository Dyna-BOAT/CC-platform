<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__));

// Ukloni zastareli config keš koji drži session.driver=database
$cachedConfig = dirname(__DIR__) . '/bootstrap/cache/config.php';
if (is_file($cachedConfig)) {
    $cached = @file_get_contents($cachedConfig) ?: '';
    if (str_contains($cached, "'driver' => 'database'") && str_contains($cached, 'session')) {
        @unlink($cachedConfig);
    }
}

return $app
    ->booting(function ($application) {
        $application['config']->set('session.driver', 'file');
    })
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Nginx / Hetzner — ispravan HTTPS za session cookie i CSRF
        $middleware->trustProxies(at: '*');

        // Session auth for /api/ai/* (Breeze web users; Sanctum not configured)
        $middleware->api(prepend: [
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        ]);

        // Inertia middleware only when package is installed (avoids 500 if composer install
        // has not yet run on the server after adding inertiajs/inertia-laravel).
        $webAppend = [
            \App\Http\Middleware\SetPlatformLocale::class,
            \App\Http\Middleware\ShareUiMenuContext::class,
            \App\Http\Middleware\EnsureUserIsActive::class,
        ];
        if (class_exists(\Inertia\Middleware::class)) {
            array_unshift($webAppend, \App\Http\Middleware\HandleInertiaRequests::class);
        }
        $middleware->web(append: $webAppend);

        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
            'ugovor_investitor' => \App\Http\Middleware\CheckUgovorInvestitorAccess::class,
            'folder_permissions' => \App\Http\Middleware\EnsureFolderPermissionsAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
