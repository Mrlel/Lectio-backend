<?php

use App\Http\Middleware\EnTetesSecurite;
use App\Http\Middleware\ExigerEmailVerifie;
use App\Http\Middleware\ExigerSuperAdmin;
use App\Http\Middleware\OublierParametreCommunaute;
use App\Http\Middleware\ProxyDeConfiance;
use App\Http\Middleware\ReinitialiserContexteCommunaute;
use App\Http\Middleware\ResoudreCommunaute;
use App\Http\Middleware\VerifierCompteActif;
use App\Http\Middleware\VisiteurSeulement;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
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
        then: function (): void {
            // Authentification de la SPA : groupe « web » (session + CSRF).
            Route::middleware(['web', 'throttle:authentification'])
                ->prefix('api/v1/auth')
                ->group(base_path('routes/auth.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Authentification SPA par cookies de session (Sanctum) + protection CSRF.
        $middleware->statefulApi();
        // Pas de page de connexion côté Laravel (elle est dans la SPA) : sans cela, une
        // adresse d'API ouverte dans le navigateur échoue en 500 au lieu de répondre 401.
        $middleware->redirectGuestsTo(fn () => null);
        // Derrière un relais déclaré : IP réelle du lecteur (voir ProxyDeConfiance).
        $middleware->replace(TrustProxies::class, ProxyDeConfiance::class);
        $middleware->throttleApi('api');
        $middleware->append(EnTetesSecurite::class);
        $middleware->prepend(ReinitialiserContexteCommunaute::class);

        $middleware->alias([
            'communaute.membre' => ResoudreCommunaute::class,
            'communaute.oublier' => OublierParametreCommunaute::class,
            'compte.actif' => VerifierCompteActif::class,
            // Inscription, connexion… : réponse JSON si le lecteur est déjà connecté.
            'guest' => VisiteurSeulement::class,
            'email.verifie' => ExigerEmailVerifie::class,
            'super.admin' => ExigerSuperAdmin::class,
        ]);

        // La communauté active doit être résolue AVANT la liaison des modèles de
        // route, pour que les ressources imbriquées soient cherchées dans son périmètre.
        $middleware->prependToPriorityList(SubstituteBindings::class, ResoudreCommunaute::class);
        $middleware->appendToPriorityList(SubstituteBindings::class, OublierParametreCommunaute::class);
        $middleware->prependToPriorityList(ResoudreCommunaute::class, VerifierCompteActif::class);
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
                $e instanceof InvalidSignatureException => [403, 'Ce lien est invalide ou a expiré.'],
                $e instanceof AuthorizationException,
                $e instanceof AccessDeniedHttpException => [403, 'Vous n\'êtes pas autorisé à effectuer cette action.'],
                $e instanceof ModelNotFoundException,
                $e instanceof NotFoundHttpException => [404, 'Ressource introuvable.'],
                $e instanceof MethodNotAllowedHttpException => [405, 'Méthode non autorisée.'],
                $e instanceof TokenMismatchException => [419, 'Votre session a expiré. Veuillez recharger la page.'],
                // Requête plus grosse que post_max_size : PHP a déjà jeté le contenu.
                $e instanceof PostTooLargeException => [413, 'Le fichier envoyé dépasse la taille acceptée par le serveur.'],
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
