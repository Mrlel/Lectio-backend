<?php

use App\Http\Resources\SessionResource;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

function creerSession(User $utilisateur, string $id, string $navigateur = 'Firefox'): void
{
    DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $utilisateur->id, 'ip_address' => '10.0.0.1',
        'user_agent' => $navigateur, 'payload' => '', 'last_activity' => time(),
    ]);
}

it('met à jour le profil', function () {
    $utilisateur = User::factory()->create();

    $this->actingAs($utilisateur)->patchJson(api('profile'), [
        'nom' => 'Mariama Bâ',
        'pseudo' => 'mariama',
        'biographie' => 'Lectrice du soir.',
        'fuseau_horaire' => 'Africa/Dakar',
    ])->assertOk()
        ->assertJsonPath('data.nom', 'Mariama Bâ')
        ->assertJsonPath('data.pseudo', 'mariama')
        ->assertJsonPath('data.fuseau_horaire', 'Africa/Dakar');
});

it('exige une nouvelle vérification après un changement d’adresse e-mail', function () {
    $utilisateur = User::factory()->create();

    $this->actingAs($utilisateur)->patchJson(api('profile'), ['email' => 'Nouvelle@Exemple.com'])
        ->assertOk()
        ->assertJsonPath('data.email', 'nouvelle@exemple.com')
        ->assertJsonPath('data.email_verifie', false);

    Notification::assertSentTo($utilisateur, VerifyEmail::class);
});

it('refuse un pseudo ou un e-mail déjà utilisés par un autre compte', function () {
    $autre = User::factory()->create(['pseudo' => 'deja.pris']);

    $this->actingAs(User::factory()->create())
        ->patchJson(api('profile'), ['pseudo' => 'deja.pris', 'email' => $autre->email])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['pseudo', 'email']);
});

it('ne permet pas de modifier le rôle de plateforme ni la suspension par le profil', function () {
    $utilisateur = User::factory()->create();

    $this->actingAs($utilisateur)->patchJson(api('profile'), [
        'role_plateforme' => 'super_admin',
        'suspendu_le' => null,
        'email_verified_at' => null,
    ])->assertOk();

    expect($utilisateur->refresh()->estSuperAdmin())->toBeFalse()
        ->and($utilisateur->hasVerifiedEmail())->toBeTrue();
});

it('change le mot de passe et ferme les autres sessions', function () {
    $utilisateur = User::factory()->create();
    creerSession($utilisateur, 'autre-appareil');

    $this->actingAs($utilisateur)->putJson(api('auth/user/password'), [
        'current_password' => 'MotDePasse2026',
        'password' => 'NouveauSecret2026',
        'password_confirmation' => 'NouveauSecret2026',
    ])->assertOk();

    expect(Hash::check('NouveauSecret2026', $utilisateur->refresh()->password))->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'autre-appareil')->exists())->toBeFalse();
});

it('refuse le changement de mot de passe si le mot de passe actuel est faux', function () {
    $this->actingAs(User::factory()->create())->putJson(api('auth/user/password'), [
        'current_password' => 'faux',
        'password' => 'NouveauSecret2026',
        'password_confirmation' => 'NouveauSecret2026',
    ])->assertUnprocessable()->assertJsonValidationErrors(['current_password']);
});

describe('Sessions', function () {
    it('liste ses sessions sans exposer leurs identifiants réels', function () {
        $utilisateur = User::factory()->create();
        creerSession($utilisateur, 'identifiant-secret-1');
        creerSession(User::factory()->create(), 'session-d-un-autre');

        $reponse = $this->actingAs($utilisateur)->getJson(api('profile/sessions'))->assertOk();

        expect($reponse->json('data'))->toHaveCount(1)
            ->and($reponse->getContent())->not->toContain('identifiant-secret-1')
            ->and($reponse->json('data.0.id'))->toBe(SessionResource::empreinte('identifiant-secret-1'));
    });

    it('ferme une de ses sessions', function () {
        $utilisateur = User::factory()->create();
        creerSession($utilisateur, 'tablette');

        $this->actingAs($utilisateur)
            ->deleteJson(api('profile/sessions/'.SessionResource::empreinte('tablette')))
            ->assertNoContent();

        expect(DB::table('sessions')->where('id', 'tablette')->exists())->toBeFalse();
    });

    it('ne peut pas fermer la session d’un autre utilisateur', function () {
        $autre = User::factory()->create();
        creerSession($autre, 'session-autre');

        $this->actingAs(User::factory()->create())
            ->deleteJson(api('profile/sessions/'.SessionResource::empreinte('session-autre')))
            ->assertNotFound();

        expect(DB::table('sessions')->where('id', 'session-autre')->exists())->toBeTrue();
    });

    it('ferme toutes les autres sessions après confirmation du mot de passe', function () {
        $utilisateur = User::factory()->create();
        creerSession($utilisateur, 'ordinateur');
        creerSession($utilisateur, 'telephone');

        $this->actingAs($utilisateur)->deleteJson(api('profile/sessions'), ['password' => 'faux'])
            ->assertUnprocessable();

        $this->actingAs($utilisateur)->deleteJson(api('profile/sessions'), ['password' => 'MotDePasse2026'])
            ->assertNoContent();

        expect(DB::table('sessions')->where('user_id', $utilisateur->id)->count())->toBe(0);
    });
});
