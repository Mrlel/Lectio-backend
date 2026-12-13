<?php

use App\Enums\RoleCommunaute;
use App\Enums\StatutMembre;
use App\Models\Communaute;
use App\Models\DemandeAdhesion;
use App\Models\InvitationCommunaute;
use App\Models\JournalActivite;
use App\Models\MembreCommunaute;
use App\Models\ParametresCommunaute;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/** Crée une invitation par l'API et renvoie son code en clair. */
function creerInvitation(Communaute $communaute, User $auteur, array $options = []): string
{
    return test()->actingAs($auteur)
        ->postJson(api("communities/{$communaute->slug}/invitations"), $options)
        ->assertCreated()
        ->json('code');
}

function changerParametres(Communaute $communaute, array $valeurs): void
{
    ParametresCommunaute::sansCloisonnement()->where('communaute_id', $communaute->id)->update($valeurs);
}

function exclure(Communaute $communaute, MembreCommunaute $membre): void
{
    MembreCommunaute::sansCloisonnement()->whereKey($membre->id)->update([
        'statut' => StatutMembre::Exclu, 'exclu_le' => now(), 'motif_exclusion' => 'Propos déplacés',
    ]);
    $communaute->decrement('nombre_membres');
}

beforeEach(function () {
    RateLimiter::clear('code-invitation');
    $this->proprietaire = User::factory()->create();
    $this->privee = creerCommunaute($this->proprietaire, ['nom' => 'Cercle du jeudi', 'visibilite' => 'privee']);
    $this->publique = creerCommunaute($this->proprietaire, ['nom' => 'Lecteurs d’Abidjan', 'visibilite' => 'publique']);
});

describe('Invitations par lien ou code', function () {
    it('crée un code lisible, montré une seule fois et stocké haché', function () {
        $reponse = $this->actingAs($this->proprietaire)->postJson(api("communities/{$this->privee->slug}/invitations"), [
            'libelle' => 'Club du jeudi', 'utilisations_max' => 10, 'duree_jours' => 7,
        ])->assertCreated()
            ->assertJsonPath('data.etat', 'active')
            ->assertJsonPath('data.utilisations_max', 10);

        $code = $reponse->json('code');
        expect($code)->toMatch('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/')
            ->and($reponse->json('lien'))->toBe('http://localhost:5173/rejoindre#'.$code)
            ->and($reponse->json('data.code_fin'))->toBe(substr($code, -4));

        $invitation = InvitationCommunaute::sansCloisonnement()->firstOrFail();
        expect($invitation->code_hache)->toBe(hash('sha256', str_replace('-', '', $code)))
            ->and($invitation->expire_le?->isFuture())->toBeTrue();

        // La liste ne redonne jamais le code complet.
        $liste = $this->getJson(api("communities/{$this->privee->slug}/invitations"))->assertOk();
        expect($liste->getContent())->not->toContain($code);
    });

    it('réserve les invitations aux membres autorisés, sauf si les membres peuvent inviter', function () {
        $membre = ajouterMembre($this->privee)->utilisateur;

        $this->actingAs($membre)->postJson(api("communities/{$this->privee->slug}/invitations"))->assertForbidden();

        changerParametres($this->privee, ['membres_peuvent_inviter' => true]);
        $this->actingAs($membre)->postJson(api("communities/{$this->privee->slug}/invitations"))->assertCreated();
    });

    it('montre la communauté privée à qui a le code, puis la fait rejoindre', function () {
        $code = creerInvitation($this->privee, $this->proprietaire);
        $invite = User::factory()->create();

        $this->actingAs($invite)->postJson(api('join/preview'), ['code' => strtolower(str_replace('-', ' ', $code))])
            ->assertOk()
            ->assertJsonPath('data.nom', 'Cercle du jeudi')
            ->assertJsonPath('data.est_membre', false);

        $this->postJson(api('join'), ['code' => $code])->assertOk()->assertJsonPath('data.slug', $this->privee->slug);
        // Deuxième passage : déjà membre, le code n'est pas consommé une seconde fois.
        $this->postJson(api('join'), ['code' => $code])->assertOk();

        $adhesion = MembreCommunaute::sansCloisonnement()->where('user_id', $invite->id)->firstOrFail();
        expect($adhesion->communaute_id)->toBe($this->privee->id)
            ->and($adhesion->roleCommunaute())->toBe(RoleCommunaute::Membre)
            ->and($adhesion->invite_par_id)->toBe($this->proprietaire->id)
            ->and($this->privee->refresh()->nombre_membres)->toBe(2)
            ->and(InvitationCommunaute::sansCloisonnement()->value('nombre_utilisations'))->toBe(1)
            ->and(JournalActivite::query()->where('action', 'membre.rejoint')->count())->toBe(1);
    });

    it('refuse un code inconnu, expiré, épuisé, révoqué ou d’une communauté fermée', function () {
        $invite = User::factory()->create();
        $inconnu = fn () => $this->actingAs($invite)->postJson(api('join'), ['code' => 'AAAA-BBBB-CCCC']);
        $inconnu()->assertNotFound()->assertJsonPath('message', 'Ressource introuvable.');

        $expire = creerInvitation($this->privee, $this->proprietaire, ['duree_jours' => 1]);
        $this->travel(2)->days();
        $this->actingAs($invite)->postJson(api('join'), ['code' => $expire])->assertNotFound();
        $this->travelBack();

        $unique = creerInvitation($this->privee, $this->proprietaire, ['utilisations_max' => 1]);
        $this->actingAs(User::factory()->create())->postJson(api('join'), ['code' => $unique])->assertOk();
        $this->actingAs($invite)->postJson(api('join'), ['code' => $unique])->assertNotFound();

        $creation = $this->actingAs($this->proprietaire)->postJson(api("communities/{$this->privee->slug}/invitations"))->assertCreated();
        [$revoque, $id] = [$creation->json('code'), $creation->json('data.id')];
        $this->actingAs($this->proprietaire)->deleteJson(api("communities/{$this->privee->slug}/invitations/{$id}"))
            ->assertOk()->assertJsonPath('data.etat', 'revoquee');
        $this->actingAs($invite)->postJson(api('join'), ['code' => $revoque])->assertNotFound();

        $ferme = creerInvitation($this->publique, $this->proprietaire);
        $this->publique->forceFill(['statut' => 'fermee'])->save();
        $this->actingAs($invite)->postJson(api('join/preview'), ['code' => $ferme])->assertNotFound();

        $this->actingAs($invite)->postJson(api('join'), ['code' => 'trop-court'])
            ->assertUnprocessable()->assertJsonValidationErrors(['code']);
        expect(MembreCommunaute::sansCloisonnement()->where('user_id', $invite->id)->exists())->toBeFalse();
    });

    it('empêche un membre exclu de revenir par un code', function () {
        $exclu = ajouterMembre($this->privee);
        exclure($this->privee, $exclu);
        $code = creerInvitation($this->privee, $this->proprietaire);

        $this->actingAs($exclu->utilisateur)->postJson(api('join'), ['code' => $code])
            ->assertForbidden()->assertJsonPath('message', 'Vous n\'êtes pas autorisé à effectuer cette action.');
    });

    it('limite les essais de code à 10 par minute', function () {
        $this->actingAs(User::factory()->create());
        foreach (range(1, 10) as $essai) {
            $this->postJson(api('join/preview'), ['code' => 'AAAA-BBBB-CCCC'])->assertNotFound();
        }
        $this->postJson(api('join/preview'), ['code' => 'AAAA-BBBB-CCCC'])->assertStatus(429);
    });

    it('cloisonne les invitations entre communautés', function () {
        creerInvitation($this->privee, $this->proprietaire);
        $id = InvitationCommunaute::sansCloisonnement()->value('id');
        $autre = creerCommunaute();
        $admin = User::query()->findOrFail($autre->proprietaire_id);

        $this->actingAs($admin)->deleteJson(api("communities/{$autre->slug}/invitations/{$id}"))->assertNotFound();
        $this->actingAs($admin)->getJson(api("communities/{$autre->slug}/invitations"))->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($admin)->getJson(api("communities/{$this->privee->slug}/invitations"))->assertNotFound();
    });
});

describe('Demandes d’adhésion', function () {
    it('envoie une demande, visible dans la découverte, et l’annule', function () {
        $lecteur = User::factory()->create();

        $reponse = $this->actingAs($lecteur)->postJson(api("communities/{$this->publique->slug}/join-requests"), [
            'message' => 'Je lis surtout de la littérature ivoirienne.',
        ])->assertCreated()->assertJsonPath('data.statut', 'en_attente');
        $this->postJson(api("communities/{$this->publique->slug}/join-requests"))
            ->assertStatus(409)->assertJsonPath('message', 'Votre demande est déjà en attente.');

        $decouverte = $this->getJson(api('communities'))->assertOk();
        $carte = collect($decouverte->json('data'))->firstWhere('slug', $this->publique->slug);
        expect($carte['mode_adhesion'])->toBe('sur_demande')
            ->and($carte['ma_demande']['id'])->toBe($reponse->json('data.id'))
            ->and($carte['est_membre'])->toBeFalse();
        $this->getJson(api('my-join-requests'))->assertJsonPath('data.0.communaute.slug', $this->publique->slug);

        $this->deleteJson(api('my-join-requests/'.$reponse->json('data.id')))->assertNoContent();
        $this->getJson(api('my-join-requests'))->assertJsonCount(0, 'data');
        // Après annulation, une nouvelle demande est possible.
        $this->postJson(api("communities/{$this->publique->slug}/join-requests"))->assertCreated();
    });

    it('n’accepte de demande que là où c’est permis', function () {
        $lecteur = User::factory()->create();
        $this->actingAs($lecteur);

        $this->postJson(api("communities/{$this->privee->slug}/join-requests"))->assertNotFound();

        changerParametres($this->publique, ['mode_adhesion' => 'sur_invitation']);
        $this->postJson(api("communities/{$this->publique->slug}/join-requests"))->assertForbidden();
        changerParametres($this->publique, ['mode_adhesion' => 'sur_demande']);

        $membre = ajouterMembre($this->publique);
        $this->actingAs($membre->utilisateur)->postJson(api("communities/{$this->publique->slug}/join-requests"))
            ->assertStatus(409);

        exclure($this->publique, $membre);
        $this->postJson(api("communities/{$this->publique->slug}/join-requests"))->assertForbidden();
    });

    it('fait accepter ou refuser les demandes par un responsable, une seule fois', function () {
        $accepte = User::factory()->create();
        $refuse = User::factory()->create();
        $demandeA = $this->actingAs($accepte)->postJson(api("communities/{$this->publique->slug}/join-requests"))->json('data.id');
        $demandeR = $this->actingAs($refuse)->postJson(api("communities/{$this->publique->slug}/join-requests"))->json('data.id');

        $this->actingAs($this->proprietaire)->getJson(api("communities/{$this->publique->slug}/join-requests"))
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.en_attente', 2);

        $this->postJson(api("communities/{$this->publique->slug}/join-requests/{$demandeA}/accept"))
            ->assertOk()->assertJsonPath('data.role.code', 'membre');
        $this->postJson(api("communities/{$this->publique->slug}/join-requests/{$demandeA}/accept"))
            ->assertStatus(409);
        $this->postJson(api("communities/{$this->publique->slug}/join-requests/{$demandeR}/reject"), ['motif' => 'Cercle complet.'])
            ->assertOk()->assertJsonPath('data.statut', 'refusee');

        expect(MembreCommunaute::sansCloisonnement()->where('user_id', $accepte->id)->where('communaute_id', $this->publique->id)->exists())->toBeTrue()
            ->and(MembreCommunaute::sansCloisonnement()->where('user_id', $refuse->id)->exists())->toBeFalse()
            ->and($this->publique->refresh()->nombre_membres)->toBe(2);
    });

    it('réserve le traitement aux membres autorisés de la communauté', function () {
        $demande = $this->actingAs(User::factory()->create())
            ->postJson(api("communities/{$this->publique->slug}/join-requests"))->json('data.id');
        $membre = ajouterMembre($this->publique)->utilisateur;

        $this->actingAs($membre)->getJson(api("communities/{$this->publique->slug}/join-requests"))->assertForbidden();
        $this->actingAs($membre)->postJson(api("communities/{$this->publique->slug}/join-requests/{$demande}/accept"))->assertForbidden();

        $autre = creerCommunaute();
        $this->actingAs(User::query()->findOrFail($autre->proprietaire_id))
            ->postJson(api("communities/{$autre->slug}/join-requests/{$demande}/accept"))->assertNotFound();
        $this->actingAs($membre)->deleteJson(api("my-join-requests/{$demande}"))->assertNotFound();
    });

    it('rend sans objet la demande de qui rejoint par invitation', function () {
        $lecteur = User::factory()->create();
        $this->actingAs($lecteur)->postJson(api("communities/{$this->publique->slug}/join-requests"))->assertCreated();
        $code = creerInvitation($this->publique, $this->proprietaire);

        $this->actingAs($lecteur)->postJson(api('join'), ['code' => $code])->assertOk();

        expect(DemandeAdhesion::sansCloisonnement()->value('statut')->value)->toBe('annulee');
    });
});

describe('Modération des membres', function () {
    it('liste les exclus et lève une exclusion', function () {
        $exclu = ajouterMembre($this->publique);
        exclure($this->publique, $exclu);

        $this->actingAs($this->proprietaire)->getJson(api("communities/{$this->publique->slug}/excluded-members"))
            ->assertOk()->assertJsonPath('data.0.motif', 'Propos déplacés');
        $this->deleteJson(api("communities/{$this->publique->slug}/excluded-members/{$exclu->id}"))->assertNoContent();
        $this->deleteJson(api("communities/{$this->publique->slug}/excluded-members/{$exclu->id}"))->assertNotFound();

        // Il peut de nouveau demander à rejoindre, sans être réintégré d'office.
        $this->actingAs($exclu->utilisateur)->postJson(api("communities/{$this->publique->slug}/join-requests"))->assertCreated();
    });

    it('montre le journal aux responsables, sans adresse IP', function () {
        $code = creerInvitation($this->publique, $this->proprietaire);
        $nouveau = User::factory()->create(['name' => 'Aya Koné']);
        $this->actingAs($nouveau)->postJson(api('join'), ['code' => $code])->assertOk();

        $journal = $this->actingAs($this->proprietaire)->getJson(api("communities/{$this->publique->slug}/activity"))->assertOk();
        $actions = collect($journal->json('data'))->pluck('libelle', 'action');

        expect($actions['membre.rejoint'])->toBe('a rejoint la communauté avec une invitation')
            ->and($journal->json('data.0.acteur.nom'))->toBe('Aya Koné')
            ->and($journal->getContent())->not->toContain('"ip"')->not->toContain('agent');

        $this->actingAs($nouveau)->getJson(api("communities/{$this->publique->slug}/activity"))->assertForbidden();
        $this->actingAs($nouveau)->getJson(api("communities/{$this->publique->slug}/excluded-members"))->assertForbidden();
    });
});
