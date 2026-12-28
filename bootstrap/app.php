<?php

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: env('TRUSTED_PROXIES'));
        $middleware->statefulApi();
        $middleware->throttleApi();
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'Validation failed.',
                    'errors' => $exception->errors(),
                ], 422);
            }
        });
        /*
         * A unique index is the last line of defence when two requests race for
         * the same identifier, for example two vehicles with the same VIN or
         * two images marked as primary. The conflict is reported without
         * exposing the name of the constraint or the SQL statement.
         */
        $exceptions->render(function (UniqueConstraintViolationException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'The request conflicts with an existing record.',
                ], 409);
            }
        });
        /*
         * An exclusion constraint is what prevents two appointments from
         * overlapping the same seller or the same vehicle, and two availability
         * intervals from overlapping. When a request loses that race the
         * database raises SQLSTATE 23P01.
         */
        $exceptions->render(function (QueryException $exception, Request $request) {
            if ($request->is('api/*') && $exception->getCode() === '23P01') {
                return response()->json([
                    'message' => 'The requested time slot is no longer available.',
                ], 409);
            }
        });
    })->create();
