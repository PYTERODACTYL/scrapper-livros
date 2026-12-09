<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: '',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Sem o prefixo /api, o is('api/*') do skeleton nunca casaria.
        // A aplicação é uma API: todo erro sai em JSON.
        $exceptions->shouldRenderJsonWhen(fn () => true);

        // O 404 de um model traria o nome da classe na mensagem ("No query results for
        // model [App\Models\Book]"). Rota e registro inexistentes respondem igual, sem
        // expor nada interno.
        $exceptions->render(fn (NotFoundHttpException $e) => response()->json(
            ['message' => 'Resource not found.'],
            404,
        ));
    })->create();
