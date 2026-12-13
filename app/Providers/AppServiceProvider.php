<?php

namespace App\Providers;

use App\Models\Citation;
use App\Models\NoteLecture;
use App\Models\User;
use App\Policies\ContenuPartageablePolicy;
use App\Services\AutorisationsCommunaute;
use App\Services\Journaliseur;
use App\Services\Objectifs\SuiviObjectifs;
use App\Support\Interactions\ContexteInteractions;
use App\Support\Tenancy\CommunauteCourante;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(ContexteInteractions::class);
        // Contexte de tenancy et cache d'autorisations : une instance par requête.
        $this->app->scoped(CommunauteCourante::class);
        $this->app->scoped(AutorisationsCommunaute::class);
    }

    public function boot(): void
    {
        $this->configurerModeles();
        SuiviObjectifs::brancher();
        $this->configurerMotsDePasse();
        $this->configurerLimitesDeDebit();
        $this->configurerAutorisations();
        $this->configurerEvenements();

        // Réponses JSON : les ressources sont enveloppées dans { "data": … }.
        JsonResource::wrap('data');

        // Le lien de réinitialisation pointe vers la SPA, qui appelle ensuite l'API.
        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            return config('app.frontend_url').'/reinitialiser-mot-de-passe?'.http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ]);
        });

        // Le lien de vérification ouvre la SPA, qui appelle ensuite l'URL signée de
        // l'API en JSON : l'utilisateur reste dans l'interface, connecté ou non.
        VerifyEmail::createUrlUsing(function (User $user): string {
            $urlSignee = URL::temporarySignedRoute(
                'verification.verify',
                now()->addMinutes((int) config('auth.verification.expire', 60)),
                ['id' => $user->getKey(), 'hash' => sha1($user->getEmailForVerification())],
            );

            parse_str((string) parse_url($urlSignee, PHP_URL_QUERY), $parametres);

            return config('app.frontend_url').'/verifier-email?'.http_build_query([
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
                'expires' => $parametres['expires'] ?? '',
                'signature' => $parametres['signature'] ?? '',
            ]);
        });

        // Interdit les commandes destructrices (migrate:fresh, db:wipe…) en production.
        DB::prohibitDestructiveCommands($this->app->isProduction());
    }

    /**
     * Garde-fous Eloquent hors production : chargements paresseux (N+1),
     * attributs inexistants et affectations de masse silencieusement ignorées
     * lèvent une exception au lieu de passer inaperçus.
     */
    private function configurerModeles(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
    }

    private function configurerMotsDePasse(): void
    {
        // Inscription simple : 8 caractères au minimum, sans composition imposée
        // (la longueur protège mieux que les règles de majuscules ou de chiffres).
        // La connexion reste limitée en nombre d'essais (limiteur « login » ci-dessous).
        Password::defaults(fn () => Password::min(8)->max(255));
    }

    private function configurerLimitesDeDebit(): void
    {
        // Limite générale de l'API : 120 requêtes par minute par utilisateur (ou IP).
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        // Pré-remplissage par ISBN : appelle un service externe, débit limité.
        RateLimiter::for('recherche-isbn', function (Request $request) {
            return Limit::perMinute(20)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        // Routes sensibles (création de communauté, codes d'invitation…).
        // Codes d'invitation : 10 essais par minute, pour qu'aucun code ne se devine.
        RateLimiter::for('code-invitation', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        RateLimiter::for('sensible', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        // Publier et commenter : un rythme humain, pas une rafale de spam.
        RateLimiter::for('contribution', function (Request $request) {
            return Limit::perMinute(20)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        // Connexion : 5 tentatives par minute pour un couple e-mail + IP, et 10
        // par compte quelle que soit l'IP (une IP forgée ne contourne pas la limite).
        RateLimiter::for('login', function (Request $request) {
            $email = Str::transliterate(mb_strtolower(trim((string) $request->input('email'))));

            return [
                Limit::perMinute(5)->by('connexion-ip|'.$email.'|'.$request->ip()),
                Limit::perMinute(10)->by('connexion|'.$email),
            ];
        });

        // Limites propres à chaque route d'authentification (routes/auth.php).
        RateLimiter::for('authentification', function (Request $request) {
            $ip = (string) $request->ip();
            $email = mb_strtolower(trim((string) $request->input('email')));

            return match ($request->route()?->getName()) {
                'register.store' => Limit::perMinute(5)->by('inscription|'.$ip),
                'password.email' => [
                    Limit::perMinute(5)->by('oubli|'.$ip),
                    Limit::perHour(5)->by('oubli|'.$email),
                ],
                'password.update' => Limit::perMinute(10)->by('reinitialisation|'.$ip),
                'verification.send' => Limit::perMinute(3)->by('verification|'.($request->user()?->getAuthIdentifier() ?? $ip)),
                default => Limit::perMinute(60)->by('auth|'.($request->user()?->getAuthIdentifier() ?? $ip)),
            };
        });
    }

    private function configurerAutorisations(): void
    {
        // Administration globale : réservée au super administrateur de la plateforme.
        Gate::policy(NoteLecture::class, ContenuPartageablePolicy::class);
        Gate::policy(Citation::class, ContenuPartageablePolicy::class);
        Gate::define('administrer-plateforme', fn (User $utilisateur) => $utilisateur->estSuperAdmin() && ! $utilisateur->estSuspendu());
    }

    private function configurerEvenements(): void
    {
        Event::listen(function (Login $evenement): void {
            $utilisateur = $evenement->user;

            if ($utilisateur instanceof User) {
                $utilisateur->forceFill(['derniere_connexion_le' => now()])->saveQuietly();
                app(Journaliseur::class)->enregistrer('compte.connexion', $utilisateur, [], null, $utilisateur);
            }
        });
    }
}
