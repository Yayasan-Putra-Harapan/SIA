<?php

use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->respond(function (Response $response, \Throwable $e, Request $request) {
            if ($response->getStatusCode() === 419) {
                if ($request->is('logout')) {
                    return redirect()->route('login', [], 303)
                        ->with('status', 'Sesi Anda telah berakhir. Silakan masuk kembali.');
                }

                return redirect()->back(303, fallback: route('login'))->with([
                    'error' => 'Sesi halaman telah kedaluwarsa. Halaman dimuat ulang otomatis, silakan coba kembali.',
                ]);
            }

            if ($response->getStatusCode() === 403 && ! $request->expectsJson()) {
                return Inertia::render('errors/forbidden', [
                    'status' => 403,
                    'message' => $e->getMessage() ?: 'Anda tidak memiliki hak akses untuk membuka halaman ini.',
                ])
                    ->toResponse($request)
                    ->setStatusCode(403);
            }

            return $response;
        });
    })->create();
