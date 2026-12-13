<?php

use App\Enums\RoleCommunaute;
use App\Models\Communaute;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\RateLimiter;

function publierPour(User $auteur, ?Communaute $communaute, string $contenu = 'Qui a lu Kourouma ?'): array
{
    $chemin = $communaute ? "communities/{$communaute->slug}/posts" : 'posts';

    return test()->actingAs($auteur)->postJson(api($chemin), ['type' => 'discussion', 'contenu' => $contenu])
        ->assertCreated()->json('data');
}

function notificationsDe(User $utilisateur, string $etat = 'toutes'): array
{
    return test()->actingAs($utilisateur)->getJson(api("notifications?etat={$etat}"))->assertOk()->json();
}

beforeEach(function () {
    RateLimiter::clear('sensible');
    $this->proprietaire = User::factory()->create(['name' => 'Awa Diallo']);
    $this->cercle = creerCommunaute($this->proprietaire, ['nom' => 'Cercle du jeudi']);
    $this->yao = ajouterMembre($this->cercle, User::factory()->create(['name' => 'Yao Brou']))->utilisateur;
    $this->aya = ajouterMembre($this->cercle, User::factory()->create(['name' => 'Aya Koné']))->utilisateur;
});

describe('Commentaires et réactions', function () {
    it('prévient l’auteur d’un commentaire, et regroupe les suivants tant qu’il n’a pas lu', function () {
        $publication = publierPour($this->yao, $this->cercle);
        $chemin = api("communities/{$this->cercle->slug}/posts/{$publication['id']}/comments");

        $this->actingAs($this->aya)->postJson($chemin, ['contenu' => 'Moi !'])->assertCreated();
        $this->actingAs($this->proprietaire)->postJson($chemin, ['contenu' => 'Moi aussi.'])->assertCreated();
        // Commenter sa propre publication ne notifie personne.
        $this->actingAs($this->yao)->postJson($chemin, ['contenu' => 'Super.'])->assertCreated();

        $reponse = notificationsDe($this->yao);
        expect($reponse['meta']['non_lues'])->toBe(1)
            ->and($reponse['data'])->toHaveCount(1)
            ->and($reponse['data'][0])->toMatchArray(['type' => 'commentaire', 'lue' => false])
            ->and($reponse['data'][0]['donnees'])->toMatchArray([
                'communaute_id' => $this->cercle->id,
                'communaute' => ['slug' => $this->cercle->slug, 'nom' => 'Cercle du jeudi'],
                'publication_id' => $publication['id'],
                'extrait' => 'Qui a lu Kourouma ?',
                'acteurs' => ['Awa Diallo', 'Aya Koné'],
                'nombre' => 2,
            ])
            ->and($reponse['data'][0]['donnees'])->not->toHaveKey('cle');

        // Une fois lue, le commentaire suivant crée une nouvelle notification.
        $this->actingAs($this->yao)->postJson(api("notifications/{$reponse['data'][0]['id']}/read"))
            ->assertOk()->assertJsonPath('data.lue', true);
        $this->actingAs($this->aya)->postJson($chemin, ['contenu' => 'Et la suite ?'])->assertCreated();

        expect(notificationsDe($this->yao)['data'])->toHaveCount(2)
            ->and(notificationsDe($this->yao, 'non_lues')['data'][0]['donnees']['acteurs'])->toBe(['Aya Koné']);
    });

    it('prévient l’auteur du commentaire auquel on répond', function () {
        $publication = publierPour($this->yao, $this->cercle);
        $chemin = api("communities/{$this->cercle->slug}/posts/{$publication['id']}/comments");
        $commentaire = $this->actingAs($this->aya)->postJson($chemin, ['contenu' => 'Moi !'])->json('data');

        $this->actingAs($this->proprietaire)->postJson($chemin, ['contenu' => 'Lequel ?', 'parent_id' => $commentaire['id']])->assertCreated();

        expect(collect(notificationsDe($this->aya)['data'])->pluck('type')->all())->toBe(['reponse'])
            ->and(collect(notificationsDe($this->yao)['data'])->pluck('donnees.nombre')->all())->toBe([2]);
    });

    it('prévient d’une réaction nouvelle, pas d’un changement de réaction', function () {
        $publication = publierPour($this->yao, null, 'Bonjour à tous les lecteurs');
        $chemin = api("posts/{$publication['id']}/reaction");

        $this->actingAs($this->aya)->putJson($chemin, ['type' => 'jaime'])->assertOk();
        $this->actingAs($this->aya)->putJson($chemin, ['type' => 'bravo'])->assertOk();

        $notifications = notificationsDe($this->yao)['data'];
        expect($notifications)->toHaveCount(1)
            ->and($notifications[0]['type'])->toBe('reaction')
            ->and($notifications[0]['donnees'])->toMatchArray(['communaute' => null, 'nombre' => 1, 'acteurs' => ['Aya Koné']]);
    });

    it('ne prévient plus un ancien membre, et purge ses notifications de la communauté', function () {
        $publication = publierPour($this->yao, $this->cercle);
        $chemin = api("communities/{$this->cercle->slug}/posts/{$publication['id']}/comments");
        $this->actingAs($this->aya)->postJson($chemin, ['contenu' => 'Moi !'])->assertCreated();
        $publique = publierPour($this->yao, null);
        $this->actingAs($this->aya)->putJson(api("posts/{$publique['id']}/reaction"), ['type' => 'utile'])->assertOk();

        $this->actingAs($this->yao)->postJson(api("communities/{$this->cercle->slug}/leave"))->assertSuccessful();

        expect(collect(notificationsDe($this->yao)['data'])->pluck('type')->all())->toBe(['reaction']);
        $this->actingAs($this->aya)->postJson($chemin, ['contenu' => 'Il est parti ?'])->assertCreated();
        expect(notificationsDe($this->yao)['data'])->toHaveCount(1);
    });
});

describe('Adhésion', function () {
    it('invite un lecteur par son pseudo, qui accepte depuis sa notification', function () {
        $lecteur = User::factory()->create(['name' => 'Koffi N’Guessan', 'pseudo' => 'koffi']);

        $invitation = $this->actingAs($this->proprietaire)
            ->postJson(api("communities/{$this->cercle->slug}/invitations/direct"), ['pseudo' => '@Koffi'])
            ->assertCreated()->assertJsonPath('data.destinataire.pseudo', 'koffi')->json('data');

        $notification = notificationsDe($lecteur)['data'][0];
        expect($notification)->toMatchArray(['type' => 'invitation'])
            ->and($notification['donnees'])->toMatchArray(['invitation_id' => $invitation['id'], 'acteurs' => ['Awa Diallo']]);
        $this->actingAs($lecteur)->getJson(api('my-invitations'))->assertOk()
            ->assertJsonPath('data.0.communaute.nom', 'Cercle du jeudi')
            ->assertJsonPath('data.0.invite_par', 'Awa Diallo');

        // Personne d'autre ne peut l'utiliser.
        $this->actingAs($this->aya)->postJson(api("my-invitations/{$invitation['id']}/accept"))->assertNotFound();

        $this->actingAs($lecteur)->postJson(api("my-invitations/{$invitation['id']}/accept"))
            ->assertOk()->assertJsonPath('data.slug', $this->cercle->slug);
        $this->actingAs($lecteur)->getJson(api("communities/{$this->cercle->slug}/posts"))->assertOk();
        expect(notificationsDe($lecteur)['meta']['non_lues'])->toBe(0);
        $this->actingAs($lecteur)->postJson(api("my-invitations/{$invitation['id']}/accept"))->assertNotFound();
    });

    it('refuse les invitations directes impossibles', function () {
        User::factory()->create(['pseudo' => 'koffi']);
        $chemin = api("communities/{$this->cercle->slug}/invitations/direct");

        $this->actingAs($this->proprietaire)->postJson($chemin, ['pseudo' => 'inconnu'])
            ->assertUnprocessable()->assertJsonValidationErrors(['pseudo' => 'Aucun lecteur']);
        $this->actingAs($this->proprietaire)->postJson($chemin, ['pseudo' => $this->yao->pseudo])
            ->assertUnprocessable()->assertJsonValidationErrors(['pseudo' => 'déjà membre']);
        $this->actingAs($this->proprietaire)->postJson($chemin, ['pseudo' => 'koffi'])->assertCreated();
        $this->actingAs($this->proprietaire)->postJson($chemin, ['pseudo' => 'koffi'])
            ->assertUnprocessable()->assertJsonValidationErrors(['pseudo' => 'déjà une invitation']);
        // Un simple membre n'invite pas (permission par défaut).
        $this->actingAs($this->yao)->postJson($chemin, ['pseudo' => 'koffi'])->assertForbidden();
    });

    it('laisse décliner une invitation, et la retire si elle est révoquée', function () {
        $lecteur = User::factory()->create(['pseudo' => 'koffi']);
        $chemin = api("communities/{$this->cercle->slug}/invitations/direct");
        $premiere = $this->actingAs($this->proprietaire)->postJson($chemin, ['pseudo' => 'koffi'])->json('data');

        $this->actingAs($lecteur)->postJson(api("my-invitations/{$premiere['id']}/decline"))->assertNoContent();
        $this->actingAs($lecteur)->getJson(api('my-invitations'))->assertJsonCount(0, 'data');

        $seconde = $this->actingAs($this->proprietaire)->postJson($chemin, ['pseudo' => 'koffi'])->assertCreated()->json('data');
        $this->actingAs($this->proprietaire)->deleteJson(api("communities/{$this->cercle->slug}/invitations/{$seconde['id']}"))->assertOk();
        $this->actingAs($lecteur)->postJson(api("my-invitations/{$seconde['id']}/accept"))->assertNotFound();
        expect(notificationsDe($lecteur)['meta']['non_lues'])->toBe(0);
    });

    it('prévient les responsables d’une demande, puis le demandeur de son acceptation', function () {
        $publique = creerCommunaute($this->proprietaire, ['nom' => 'Lecteurs d’Abidjan', 'visibilite' => 'publique']);
        $administrateur = ajouterMembre($publique, User::factory()->create(), RoleCommunaute::Administrateur)->utilisateur;
        $simple = ajouterMembre($publique)->utilisateur;
        $lecteur = User::factory()->create(['name' => 'Koffi N’Guessan']);

        $demande = $this->actingAs($lecteur)->postJson(api("communities/{$publique->slug}/join-requests"))->assertCreated()->json('data');

        foreach ([$this->proprietaire, $administrateur] as $responsable) {
            expect(notificationsDe($responsable)['data'][0])->toMatchArray(['type' => 'demande_adhesion'])
                ->and(notificationsDe($responsable)['data'][0]['donnees']['acteurs'])->toBe(['Koffi N’Guessan']);
        }
        expect(notificationsDe($simple)['data'])->toBe([]);

        $this->actingAs($administrateur)->postJson(api("communities/{$publique->slug}/join-requests/{$demande['id']}/accept"))->assertOk();

        expect(notificationsDe($lecteur)['data'][0])->toMatchArray(['type' => 'demande_acceptee'])
            ->and(notificationsDe($lecteur)['data'][0]['donnees']['communaute']['nom'])->toBe('Lecteurs d’Abidjan');
    });
});

describe('Mes notifications', function () {
    it('compte, marque tout comme lu, supprime, et cache celles des autres', function () {
        $publication = publierPour($this->yao, null);
        $this->actingAs($this->aya)->putJson(api("posts/{$publication['id']}/reaction"), ['type' => 'jaime'])->assertOk();
        $this->actingAs($this->aya)->postJson(api("posts/{$publication['id']}/comments"), ['contenu' => 'Moi !'])->assertCreated();
        $identifiant = notificationsDe($this->yao)['data'][0]['id'];

        $this->actingAs($this->yao)->getJson(api('notifications/unread-count'))->assertJsonPath('data.non_lues', 2);
        $this->actingAs($this->aya)->postJson(api("notifications/{$identifiant}/read"))->assertNotFound();
        $this->actingAs($this->aya)->deleteJson(api("notifications/{$identifiant}"))->assertNotFound();

        $this->actingAs($this->yao)->postJson(api('notifications/read-all'))->assertOk();
        $this->actingAs($this->yao)->getJson(api('notifications/unread-count'))->assertJsonPath('data.non_lues', 0);
        $this->actingAs($this->yao)->deleteJson(api("notifications/{$identifiant}"))->assertNoContent();
        expect(notificationsDe($this->yao)['data'])->toHaveCount(1);
    });
});

describe('Rappels d’objectifs', function () {
    beforeEach(function () {
        $this->lecteur = User::factory()->create(['fuseau_horaire' => 'Africa/Abidjan']);
        $this->entree = ajouterLivre($this->lecteur, ['titre' => 'Climbié']);
    });

    it('rappelle à 18 h un objectif quotidien non atteint, une seule fois', function () {
        $this->travelTo('2026-12-09 09:00:00');
        $this->actingAs($this->lecteur)->postJson(api('goals'), [
            'type' => 'minutes', 'periode' => 'jour', 'valeur_cible' => 20, 'rappel_actif' => true,
        ])->assertCreated();
        $this->actingAs($this->lecteur)->postJson(api('goals'), [
            'type' => 'pages', 'periode' => 'jour', 'valeur_cible' => 10, // sans rappel
        ])->assertCreated();

        $this->artisan('lectio:rappels-objectifs')->assertSuccessful();
        expect(DatabaseNotification::query()->count())->toBe(0); // 9 h : pas encore l'heure

        $this->travelTo('2026-12-09 18:10:00');
        $this->artisan('lectio:rappels-objectifs')->expectsOutput('1 rappel(s) envoyé(s).');
        $this->artisan('lectio:rappels-objectifs')->expectsOutput('0 rappel(s) envoyé(s).');

        $notification = notificationsDe($this->lecteur)['data'][0];
        expect($notification['type'])->toBe('rappel_objectif')
            ->and($notification['donnees'])->toMatchArray(['type' => 'minutes', 'periode' => 'jour', 'valeur' => 0, 'cible' => 20, 'reste' => 20]);
    });

    it('respecte le fuseau du lecteur et ne rappelle pas un objectif hebdomadaire dans les temps', function () {
        $this->lecteur->forceFill(['fuseau_horaire' => 'Europe/Paris'])->save();
        $this->travelTo('2026-12-07 09:00:00'); // lundi
        $this->actingAs($this->lecteur)->postJson(api('goals'), [
            'type' => 'seances', 'periode' => 'semaine', 'valeur_cible' => 2, 'rappel_actif' => true,
        ])->assertCreated();

        // Lundi 18 h à Paris = 17 h UTC : trop tôt dans la semaine pour parler de retard.
        $this->travelTo('2026-12-07 17:05:00');
        $this->artisan('lectio:rappels-objectifs')->expectsOutput('0 rappel(s) envoyé(s).');

        // Jeudi 18 h à Paris, toujours aucune séance : en retard.
        $this->travelTo('2026-12-10 17:05:00');
        $this->artisan('lectio:rappels-objectifs')->expectsOutput('1 rappel(s) envoyé(s).');
        // Même jeudi, 18 h UTC = 19 h à Paris : pas l'heure.
        $this->travelTo('2026-12-11 18:05:00');
        $this->artisan('lectio:rappels-objectifs')->expectsOutput('0 rappel(s) envoyé(s).');
    });
});
