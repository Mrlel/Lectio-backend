<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configurerModeles();
        $this->configurerMotsDePasse();
        $this->configurerLimitesDeDebit();

        // Le lien de réinitialisation pointe vers la SPA, qui appelle ensuite l'API.
        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            return config('app.frontend_url').'/reinitialiser-mot-de-passe?'.http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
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
        Password::defaults(function () {
            $regle = Password::min(12)->letters()->numbers();

            return $this->app->isProduction() ? $regle->mixedCase() : $regle;
        });
    }

    private function configurerLimitesDeDebit(): void
    {
        // Limite générale de l'API : 120 requêtes par minute par utilisateur (ou IP).
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->getAuthIdentifier() ?: $request->ip());
        });

        // Routes sensibles (inscription, mot de passe oublié, codes d'invitation).
        RateLimiter::for('sensible', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });
    }
}
