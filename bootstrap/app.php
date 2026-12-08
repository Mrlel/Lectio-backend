<?php

use App\Http\Middleware\EnTetesSecurite;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Authentification SPA par cookies de session (Sanctum) + protection CSRF.
        $middleware->statefulApi();
        $middleware->throttleApi('api');
        $middleware->append(EnTetesSecurite::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Toutes les routes de l'API répondent en JSON, y compris en cas d'erreur.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        // Messages génériques : aucun nom de modèle, de classe ou de requête SQL
        // n'est exposé au client. Les détails restent dans les journaux serveur.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! ($request->is('api/*') || $request->expectsJson())) {
                return null;
            }

            [$statut, $message] = match (true) {
                $e instanceof AuthenticationException => [401, 'Authentification requise.'],
                $e instanceof AuthorizationException,
                $e instanceof AccessDeniedHttpException => [403, 'Vous n\'êtes pas autorisé à effectuer cette action.'],
                $e instanceof ModelNotFoundException,
                $e instanceof NotFoundHttpException => [404, 'Ressource introuvable.'],
                $e instanceof MethodNotAllowedHttpException => [405, 'Méthode non autorisée.'],
                $e instanceof TokenMismatchException => [419, 'Votre session a expiré. Veuillez recharger la page.'],
                $e instanceof ThrottleRequestsException => [429, 'Trop de requêtes. Veuillez réessayer dans quelques instants.'],
                default => [null, null],
            };

            if ($statut === null && $e instanceof HttpException && $e->getStatusCode() === 419) {
                [$statut, $message] = [419, 'Votre session a expiré. Veuillez recharger la page.'];
            }

            if ($statut === null) {
                return null; // Validation (422) et erreurs 500 : rendu Laravel standard.
            }

            $entetes = $e instanceof HttpException ? $e->getHeaders() : [];

            return response()->json(['message' => $message], $statut, $entetes);
        });
    })->create();
