<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The Next.js app signs in with the session cookie (Laravel Sanctum, with CSRF protection).
        $middleware->statefulApi();
        // Next.js forwards requests from the same machine.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        // Passwords are taken exactly as typed.
        $middleware->trimStrings(except: ['new_password']);
        $middleware->alias([
            'perm' => \App\Http\Middleware\RequirePermission::class,
            'admin' => \App\Http\Middleware\AdminOnly::class,
            'account' => \App\Http\Middleware\EnsureAccountUsable::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API errors are { "error": "message" }, the shape the client shows and translates.
        $api = fn (Request $request) => $request->is('api/*') || $request->is('sanctum/*');
        $json = fn (string $message, int $status) => response()->json(['error' => $message], $status);

        $exceptions->render(function (ValidationException $e, Request $request) use ($api, $json) {
            return $api($request) ? $json(collect($e->errors())->flatten()->first() ?? 'Invalid input', 400) : null;
        });
        $exceptions->render(function (AuthenticationException $e, Request $request) use ($api, $json) {
            return $api($request) ? $json('Authentication required', 401) : null;
        });
        $exceptions->render(function (ModelNotFoundException $e, Request $request) use ($api, $json) {
            return $api($request) ? $json('Not found', 404) : null;
        });
        $exceptions->render(function (TokenMismatchException $e, Request $request) use ($api, $json) {
            return $api($request) ? $json('Session expired. Reload the page.', 419) : null;
        });
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($api, $json) {
            if (! $api($request)) {
                return null;
            }
            $status = $e->getStatusCode();
            $message = $e->getMessage() ?: match ($status) {
                403 => 'Access denied',
                404 => 'Not found',
                429 => 'Too many requests. Try again later.',
                default => 'Request failed',
            };

            return $json($message, $status)->withHeaders($e->getHeaders());
        });
    })->create();
