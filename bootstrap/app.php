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
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->use([
        \Illuminate\Http\Middleware\HandleCors::class,
        ]);
        $middleware->redirectGuestsTo(fn() => response()->json(['message' => 'No autenticado'], 401));
      $middleware->alias([                                                          
        'plan.feature' => \App\Http\Middleware\CheckPlanFeature::class,          // Registrar el middleware con un alias
        ]);                                                                           
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, $request) {
        if ($request->is('api/*')) {
            return response()->json([
                'message' => 'No autenticado'
            ], 401);
        }
    });
    })->create();
