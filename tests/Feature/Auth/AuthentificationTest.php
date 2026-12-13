<?php

use App\Models\JournalActivite;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(fn () => Notification::fake());

describe('Inscription', function () {
    it('crée un compte gratuit non vérifié et envoie l’e-mail de vérification', function () {
        $this->postJson(api('auth/register'), [
            'name' => 'Aïcha Koné',
            'pseudo' => 'aicha.k',
            'email' => 'Aicha@Exemple.com',
            'password' => 'LectureDuSoir2026',
            'password_confirmation' => 'LectureDuSoir2026',
        ])->assertCreated();

        $utilisateur = User::query()->where('email', 'aicha@exemple.com')->firstOrFail();

        expect($utilisateur->pseudo)->toBe('aicha.k')
            ->and($utilisateur->hasVerifiedEmail())->toBeFalse()
            ->and($utilisateur->estSuperAdmin())->toBeFalse();

        Notification::assertSentTo($utilisateur, VerifyEmail::class);
        $this->assertAuthenticatedAs($utilisateur);
    });

    it('refuse un pseudo déjà pris, un e-mail invalide et un mot de passe faible', function () {
        User::factory()->create(['pseudo' => 'lecteur']);

        $this->postJson(api('auth/register'), [
            'name' => 'X',
            'pseudo' => 'lecteur',
            'email' => 'pas-un-email',
            'password' => 'court',
            'password_confirmation' => 'court',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'pseudo', 'email', 'password']);
    });

    it('ignore toute tentative de s’attribuer le rôle de super administrateur', function () {
        $this->postJson(api('auth/register'), [
            'name' => 'Pirate',
            'pseudo' => 'pirate',
            'email' => 'pirate@exemple.com',
            'password' => 'LectureDuSoir2026',
            'password_confirmation' => 'LectureDuSoir2026',
            'role_plateforme' => 'super_admin',
        ])->assertCreated();

        expect(User::query()->where('pseudo', 'pirate')->firstOrFail()->estSuperAdmin())->toBeFalse();
    });
});

describe('Connexion', function () {
    it('connecte un utilisateur et journalise la connexion', function () {
        $utilisateur = User::factory()->create();

        $this->postJson(api('auth/login'), [
            'email' => $utilisateur->email,
            'password' => 'MotDePasse2026',
        ])->assertOk();

        $this->assertAuthenticatedAs($utilisateur);
        expect($utilisateur->refresh()->derniere_connexion_le)->not->toBeNull()
            ->and(JournalActivite::query()->where('action', 'compte.connexion')->where('user_id', $utilisateur->id)->exists())->toBeTrue();
    });

    it('refuse un mauvais mot de passe sans préciser lequel des champs est faux', function () {
        $utilisateur = User::factory()->create();

        $this->postJson(api('auth/login'), ['email' => $utilisateur->email, 'password' => 'incorrect'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertGuest();
    });

    it('refuse la connexion d’un compte suspendu', function () {
        $utilisateur = User::factory()->suspendu()->create();

        $this->postJson(api('auth/login'), ['email' => $utilisateur->email, 'password' => 'MotDePasse2026'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', fn (string $message) => str_contains($message, 'suspendu'));

        $this->assertGuest();
    });

    it('coupe l’accès d’un compte suspendu même avec une session ouverte', function () {
        $utilisateur = User::factory()->create();
        $this->actingAs($utilisateur)->getJson(api('auth/user'))->assertOk();

        $utilisateur->forceFill(['suspendu_le' => now()])->save();

        $this->actingAs($utilisateur)->getJson(api('auth/user'))
            ->assertForbidden()
            ->assertJsonPath('code', 'compte_suspendu');
    });

    it('déconnecte l’utilisateur', function () {
        $this->actingAs(User::factory()->create())
            ->postJson(api('auth/logout'))
            ->assertNoContent();

        $this->assertGuest('web');
    });
});

describe('Mot de passe oublié', function () {
    it('envoie un lien de réinitialisation pointant vers la SPA', function () {
        $utilisateur = User::factory()->create();

        $this->postJson(api('auth/forgot-password'), ['email' => $utilisateur->email])->assertOk();

        Notification::assertSentTo($utilisateur, ResetPassword::class, function (ResetPassword $notification) use ($utilisateur) {
            $url = $notification->toMail($utilisateur)->actionUrl;

            return str_starts_with($url, config('app.frontend_url').'/reinitialiser-mot-de-passe?token=');
        });
    });

    it('ne révèle pas si une adresse est inscrite', function () {
        $inscrit = User::factory()->create();

        $reponseInscrit = $this->postJson(api('auth/forgot-password'), ['email' => $inscrit->email]);
        $reponseInconnu = $this->postJson(api('auth/forgot-password'), ['email' => 'inconnu@exemple.com']);

        $reponseInscrit->assertOk();
        $reponseInconnu->assertOk();
        expect($reponseInconnu->json())->toBe($reponseInscrit->json());
    });

    it('réinitialise le mot de passe et ferme toutes les sessions existantes', function () {
        $utilisateur = User::factory()->create();
        DB::table('sessions')->insert([
            'id' => 'session-ancienne', 'user_id' => $utilisateur->id, 'ip_address' => '127.0.0.1',
            'user_agent' => 'Test', 'payload' => '', 'last_activity' => time(),
        ]);
        $jeton = Password::broker()->createToken($utilisateur);

        $this->postJson(api('auth/reset-password'), [
            'token' => $jeton,
            'email' => $utilisateur->email,
            'password' => 'NouveauSecret2026',
            'password_confirmation' => 'NouveauSecret2026',
        ])->assertOk();

        expect(DB::table('sessions')->where('user_id', $utilisateur->id)->count())->toBe(0);

        $this->postJson(api('auth/login'), ['email' => $utilisateur->email, 'password' => 'NouveauSecret2026'])->assertOk();
    });
});

describe('Vérification de l’adresse e-mail', function () {
    it('exige une adresse vérifiée pour créer une communauté', function () {
        $this->actingAs(User::factory()->unverified()->create())
            ->postJson(api('communities'), ['nom' => 'Club du jeudi', 'visibilite' => 'publique'])
            ->assertForbidden()
            ->assertJsonPath('code', 'email_non_verifie');
    });

    it('envoie un lien qui ouvre la SPA et vérifie l’adresse par l’API', function () {
        $utilisateur = User::factory()->unverified()->create();
        $utilisateur->sendEmailVerificationNotification();

        $lien = '';
        Notification::assertSentTo($utilisateur, VerifyEmail::class, function (VerifyEmail $notification) use ($utilisateur, &$lien) {
            $lien = $notification->toMail($utilisateur)->actionUrl;

            return true;
        });

        expect($lien)->toStartWith(config('app.frontend_url').'/verifier-email?');
        parse_str((string) parse_url($lien, PHP_URL_QUERY), $p);

        $chemin = "auth/email/verify/{$p['id']}/{$p['hash']}?expires={$p['expires']}&signature={$p['signature']}";

        $this->actingAs(User::factory()->create())->getJson(api($chemin))->assertForbidden();
        // Lien altéré : message générique en français, sans détail technique.
        $this->actingAs($utilisateur)->getJson(api($chemin.'0'))
            ->assertForbidden()
            ->assertExactJson(['message' => 'Ce lien est invalide ou a expiré.']);
        expect($utilisateur->refresh()->hasVerifiedEmail())->toBeFalse();

        $this->actingAs($utilisateur)->getJson(api($chemin))->assertNoContent();

        expect($utilisateur->refresh()->hasVerifiedEmail())->toBeTrue();
    });

    it('renvoie l’e-mail de vérification à la demande', function () {
        $utilisateur = User::factory()->unverified()->create();

        $this->actingAs($utilisateur)->postJson(api('auth/email/verification-notification'))->assertStatus(202);

        Notification::assertSentTo($utilisateur, VerifyEmail::class);
    });
});

it('accepte un mot de passe simple de 8 caractères à l’inscription', function () {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Koffi N’Guessan',
        'pseudo' => 'koffi',
        'email' => 'koffi@exemple.com',
        'password' => 'lectures',
        'password_confirmation' => 'lectures',
    ])->assertCreated();

    $this->assertDatabaseHas('users', ['email' => 'koffi@exemple.com']);
});
