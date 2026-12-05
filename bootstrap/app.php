<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Core\Http\Middleware\EnsureFeatureEnabled;
use App\Modules\Core\Http\Middleware\SetTenantContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Derrière Caddy / un proxy : faire confiance aux en-têtes X-Forwarded-*.
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            SetTenantContext::class,
            HandleInertiaRequests::class,
        ]);

        // Le contexte d'organisation doit être fixé AVANT la résolution des modèles de route,
        // sinon le filtre fail-closed renverrait 404 pour tout modèle lié.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: SetTenantContext::class,
        );

        $middleware->alias([
            'feature' => EnsureFeatureEnabled::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Pages d'erreur Inertia (403, 404, 419, 500...) hors mode debug.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();
            // 403/404 : toujours la page en français ; 500/503 : page détaillée de Laravel en mode debug.
            $friendly = in_array($status, [403, 404], true)
                || (! app()->hasDebugModeEnabled() && in_array($status, [500, 503], true));
            if ($friendly && ! $request->expectsJson()) {
                return Inertia::render('Error', ['status' => $status])->toResponse($request)->setStatusCode($status);
            }
            if ($status === 419) {
                return back()->with('error', 'La page a expiré, veuillez réessayer.');
            }

            return $response;
        });
    })->create();
