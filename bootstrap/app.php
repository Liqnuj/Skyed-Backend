<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Producción: la API está detrás del proxy inverso de CloudPanel (y de su
        // propio Nginx). Confiar en sus cabeceras X-Forwarded-* permite que Laravel
        // sepa que la petición original llegó por HTTPS y con qué dominio.
        // Es seguro porque en producción el contenedor solo se publica en 127.0.0.1.
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'role.context' => \App\Http\Middleware\CheckRoleContext::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();