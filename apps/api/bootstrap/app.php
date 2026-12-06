<?php

declare(strict_types=1);

use App\Exceptions\GravelException;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsureIsAdmin;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prependToPriorityList(Illuminate\Routing\Middleware\SubstituteBindings::class, App\Http\Middleware\EnsureSupervisorReadOnly::class);
        $middleware->prependToPriorityList(Illuminate\Routing\Middleware\SubstituteBindings::class, App\Http\Middleware\EnsureCashOperator::class);
        $middleware->prependToPriorityList(Illuminate\Routing\Middleware\SubstituteBindings::class, App\Http\Middleware\EnsurePreparationPrinter::class);
        $middleware->api(prepend: [App\Http\Middleware\EnsureReplicaReadOnly::class]);
        $middleware->alias([
            'abilities'      => CheckAbilities::class,
            'ability'        => CheckForAnyAbility::class,
            'email.verified' => EnsureEmailIsVerified::class,
            'admin'          => EnsureIsAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->renderable(function (NotFoundHttpException $e, $request) {
            if ($request->is('api/*')) {
                throw new GravelException(
                    message : __('http-statuses.404'),
                    code    : Response::HTTP_NOT_FOUND,
                );
            }
        });

        $exceptions->renderable(function (AuthenticationException $e, $request) {
            if ($request->is('api/*')) {
                throw new GravelException(
                    message : __('auth.required'),
                    code    : Response::HTTP_UNAUTHORIZED,
                );
            }
        });

        $exceptions->renderable(function (AuthorizationException $e, $request) {
            if ($request->is('api/*')) {
                throw new GravelException(
                    message : __('http-statuses.403'),
                    code    : Response::HTTP_FORBIDDEN,
                );
            }
        });

        $exceptions->renderable(function (ValidationException $e, $request) {
            if ($request->is('api/*')) {
                throw new GravelException(
                    message : __('http-statuses.422'),
                    code    : Response::HTTP_UNPROCESSABLE_ENTITY,
                    errors  : json_encode($e->errors()),
                );
            }
        });

        $exceptions->renderable(function (Throwable $e, $request) {
            if ($request->is('api/*')) {
                $status = $e instanceof HttpExceptionInterface
                    ? $e->getStatusCode()
                    : Response::HTTP_INTERNAL_SERVER_ERROR;

                throw new GravelException(
                    message: __(Lang::has("http-statuses.{$status}") ? "http-statuses.{$status}" : 'http-statuses.500'),
                    code   : $status,
                );
            }
        });
    })->create();
