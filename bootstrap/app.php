<?php

use App\Http\Middleware\Authentification\RedirectorMiddleware;
use App\Http\Middleware\HttpMiddleware\ForceHttps;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        then: function (): void {
            Route::middleware('web')->prefix('app')->name('admin:auth:')->group(base_path('routes/app-routes/login.php'));
            Route::middleware(['web', 'auth'])->prefix('app')->name('admin:')->group(base_path('routes/app-routes/routes.php'));
            Route::middleware(['web', 'auth'])->prefix('app/commercial')->name('commercial:')->group(base_path('routes/app-routes/commercial_routes.php'));
            Route::middleware(['web', 'auth'])->prefix('app/stock')->name('admin:stock:')->group(base_path('routes/app-routes/stock-routes.php'));
            Route::middleware(['web', 'auth', 'can:backup.browse'])->prefix('app/backup')->name('admin:backup:')->group(base_path('routes/app-routes/backup-routes.php'));
            Route::middleware(['web', 'auth', 'role:SuperAdmin'])->prefix('dev')->group(base_path('routes/developper/routes.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(RedirectorMiddleware::class);
        $middleware->web(append: [ForceHttps::class]);
        $middleware->api(prepend: ['throttle:api']);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        $middleware->redirectGuestsTo(fn (): string => route('admin:auth:login'));
        $middleware->redirectUsersTo(fn (): string => route('admin:home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (MethodNotAllowedHttpException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json(['msg' => ['error' => 'sorry this URL is not Allowed from Browser Directly']], 405);
        });
    })->create();
