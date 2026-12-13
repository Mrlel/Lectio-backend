<?php

use App\Enums\RoleCommunaute;
use App\Enums\StatutMembre;
use App\Models\Communaute;
use App\Models\JournalActivite;
use App\Models\MembreCommunaute;
use App\Models\ParametresCommunaute;
use App\Models\Publication;
use App\Models\Signalement;
use App\Models\User;

/** Publie dans une communauté (slug) ou dans l'espace public (null). */
function publier(User $auteur, ?Communaute $communaute, array $donnees = []): array
{
    $chemin = $communaute ? "communities/{$communaute->slug}/posts" : 'posts';

    return test()->actingAs($auteur)
        ->postJson(api($chemin), array_merge(['type' => 'discussion', 'contenu' => 'Qui a lu Kourouma ?'], $donnees))
        ->assertCreated()
        ->json('data');
}

function filDe(?Communaute $communaute): string
{
    return api($communaute ? "communities/{$communaute->slug}/posts" : 'posts');
}

beforeEach(function () {
    $this->proprietaire = User::factory()->create(['name' => 'Awa Diallo']);
    $this->cercle = creerCommunaute($this->proprietaire, ['nom' => 'Cercle du jeudi']);
    $this->membre = ajouterMembre($this->cercle, User::factory()->create(['name' => 'Yao Brou']))->utilisateur;
    $this->autre = ajouterMembre($this->cercle)->utilisateur;
    $this->moderateur = ajouterMembre($this->cercle, null, RoleCommunaute::Moderateur)->utilisateur;
});

describe('Espaces cloisonnés', function () {
    it('garde les publications d’une communauté entre ses membres', function () {
        $publication = publier($this->membre, $this->cercle);
        $publique = publier($this->membre, null, ['contenu' => 'Bonjour à tous les lecteurs']);

        $this->actingAs($this->autre)->getJson(filDe($this->cercle))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $publication['id'])
            ->assertJsonPath('data.0.auteur.nom', 'Yao Brou');

        // L'espace public ne montre pas la communauté, et inversement.
        $this->getJson(filDe(null))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $publique['id']);
        $this->getJson(api("posts/{$publication['id']}"))->assertNotFound();
        $this->getJson(api("communities/{$this->cercle->slug}/posts/{$publique['id']}"))->assertNotFound();

        // Un non-membre ne voit rien, sans apprendre que la publication existe.
        $etranger = User::factory()->create();
        $this->actingAs($etranger)->getJson(filDe($this->cercle))->assertNotFound();
        $this->actingAs($etranger)->getJson(api("communities/{$this->cercle->slug}/posts/{$publication['id']}"))->assertNotFound();
        $this->actingAs($etranger)->getJson(api("posts/{$publique['id']}"))->assertOk();
    });

    it('refuse une publication d’une communauté adressée par une autre', function () {
        $publication = publier($this->membre, $this->cercle);
        $autre = creerCommunaute($this->membre);

        $this->actingAs($this->membre)->getJson(api("communities/{$autre->slug}/posts/{$publication['id']}"))->assertNotFound();
        $this->actingAs($this->membre)->postJson(api("communities/{$autre->slug}/posts/{$publication['id']}/comments"), ['contenu' => 'x'])->assertNotFound();
        expect(Publication::sansCloisonnement()->find($publication['id'])?->communaute_id)->toBe($this->cercle->id);
    });

    it('ne laisse pas le client choisir l’espace', function () {
        $publication = publier($this->membre, null, ['communaute_id' => $this->cercle->id]);

        expect(Publication::sansCloisonnement()->find($publication['id'])?->communaute_id)->toBeNull();
    });

    it('rend une communauté fermée en lecture seule', function () {
        publier($this->membre, $this->cercle);
        $this->cercle->forceFill(['statut' => 'fermee'])->save();

        $this->actingAs($this->proprietaire)->getJson(filDe($this->cercle))->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->proprietaire)->postJson(filDe($this->cercle), ['type' => 'discussion', 'contenu' => 'x'])->assertForbidden();
    });
});

describe('Publier', function () {
    it('exige un livre de sa bibliothèque et une note pour un avis', function () {
        $entree = ajouterLivre($this->membre, ['titre' => 'Les Soleils des indépendances', 'nombre_pages' => 200]);
        $ailleurs = ajouterLivre($this->autre, ['titre' => 'Allah n’est pas obligé']);

        $this->actingAs($this->membre)->postJson(filDe($this->cercle), ['type' => 'avis', 'contenu' => 'Superbe.', 'livre_id' => $entree->livre_id])
            ->assertUnprocessable()->assertJsonValidationErrors(['appreciation']);
        $this->postJson(filDe($this->cercle), ['type' => 'avis', 'contenu' => 'Superbe.', 'appreciation' => 5, 'livre_id' => $ailleurs->livre_id])
            ->assertUnprocessable()->assertJsonValidationErrors(['livre_id']);

        $this->postJson(filDe($this->cercle), ['type' => 'avis', 'contenu' => 'Superbe.', 'appreciation' => 5, 'livre_id' => $entree->livre_id])
            ->assertCreated()
            ->assertJsonPath('data.appreciation', 5)
            ->assertJsonPath('data.livre.titre', 'Les Soleils des indépendances');
    });

    it('fige la progression au moment du partage', function () {
        $entree = ajouterLivre($this->membre, ['nombre_pages' => 200], ['page_actuelle' => 50, 'statut' => 'en_cours']);

        $publication = publier($this->membre, $this->cercle, ['type' => 'progression', 'contenu' => 'Un quart !', 'livre_id' => $entree->livre_id]);
        $entree->forceFill(['page_actuelle' => 120])->save();

        expect($publication['progression'])->toBe(['page' => 50, 'total' => 200, 'pourcentage' => 25]);
        $this->actingAs($this->autre)->getJson(api("communities/{$this->cercle->slug}/posts/{$publication['id']}"))
            ->assertJsonPath('data.progression.page', 50);
    });

    it('ne partage qu’une note déjà visible dans l’espace, et la retire si elle redevient privée', function () {
        $entree = ajouterLivre($this->membre);
        $note = $this->actingAs($this->membre)->postJson(api('reading-notes'), [
            'livre_id' => $entree->livre_id, 'type' => 'reflexion', 'contenu' => 'La pluie comme personnage.',
        ])->assertCreated()->json('data.id');

        $this->postJson(filDe($this->cercle), ['type' => 'note', 'contenu' => 'Mon idée', 'note_lecture_id' => $note])
            ->assertUnprocessable()->assertJsonValidationErrors(['note_lecture_id']);

        $this->patchJson(api("reading-notes/{$note}"), ['visibilite' => 'communaute', 'communaute_id' => $this->cercle->id])->assertOk();
        $publication = publier($this->membre, $this->cercle, ['type' => 'note', 'contenu' => 'Mon idée', 'note_lecture_id' => $note]);
        expect($publication['note']['contenu'])->toBe('La pluie comme personnage.')
            ->and($publication['livre']['id'])->toBe($entree->livre_id);
        // Partagée avec la communauté seulement : pas dans l'espace public.
        $this->postJson(filDe(null), ['type' => 'note', 'contenu' => 'Mon idée', 'note_lecture_id' => $note])
            ->assertUnprocessable()->assertJsonValidationErrors(['note_lecture_id']);

        $this->patchJson(api("reading-notes/{$note}"), ['visibilite' => 'privee'])->assertOk();
        $this->actingAs($this->autre)->getJson(api("communities/{$this->cercle->slug}/posts/{$publication['id']}"))
            ->assertJsonPath('data.note', null);
    });

    it('réserve la modification à l’auteur, la suppression aussi aux modérateurs', function () {
        $publication = publier($this->membre, $this->cercle);
        $url = api("communities/{$this->cercle->slug}/posts/{$publication['id']}");

        $this->actingAs($this->autre)->patchJson($url, ['contenu' => 'Piraté'])->assertForbidden();
        $this->actingAs($this->autre)->deleteJson($url)->assertForbidden();
        $this->actingAs($this->membre)->patchJson($url, ['contenu' => 'Qui a lu Kourouma cette année ?'])
            ->assertOk()->assertJsonPath('data.contenu', 'Qui a lu Kourouma cette année ?');

        $this->actingAs($this->moderateur)->deleteJson($url)->assertNoContent();
        $this->getJson($url)->assertNotFound();
        expect(JournalActivite::query()->where('action', 'publication.supprimee')->count())->toBe(1);
    });

    it('attribue à « ancien membre » les publications de qui est parti', function () {
        $publication = publier($this->membre, $this->cercle);
        MembreCommunaute::sansCloisonnement()->where('user_id', $this->membre->id)->update(['statut' => StatutMembre::Exclu]);

        $this->actingAs($this->autre)->getJson(api("communities/{$this->cercle->slug}/posts/{$publication['id']}"))
            ->assertOk()->assertJsonPath('data.auteur', null);
    });
});

describe('Modération des publications', function () {
    it('soumet les publications à validation quand la communauté le demande', function () {
        ParametresCommunaute::sansCloisonnement()->where('communaute_id', $this->cercle->id)->update(['moderation_prealable' => true]);

        $publication = publier($this->membre, $this->cercle);
        expect($publication['statut'])->toBe('en_attente');

        $this->actingAs($this->autre)->getJson(filDe($this->cercle))->assertJsonCount(0, 'data');
        $this->actingAs($this->autre)->getJson(filDe($this->cercle).'?statut=en_attente')->assertForbidden();
        $this->actingAs($this->membre)->getJson(filDe($this->cercle))->assertJsonPath('data.0.statut', 'en_attente');

        $this->actingAs($this->moderateur)->getJson(filDe($this->cercle).'?statut=en_attente')
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.en_attente', 1);
        $this->postJson(api("communities/{$this->cercle->slug}/posts/{$publication['id']}/approve"))
            ->assertOk()->assertJsonPath('data.statut', 'publiee');
        $this->postJson(api("communities/{$this->cercle->slug}/posts/{$publication['id']}/approve"))->assertStatus(409);

        $this->actingAs($this->autre)->getJson(filDe($this->cercle))->assertJsonCount(1, 'data');
        // Les publications des modérateurs ne passent pas par la validation.
        expect(publier($this->moderateur, $this->cercle)['statut'])->toBe('publiee');
    });

    it('masque une publication avec un motif que seul l’auteur voit, puis la rétablit', function () {
        $publication = publier($this->membre, $this->cercle);
        $base = "communities/{$this->cercle->slug}/posts/{$publication['id']}";

        $this->actingAs($this->autre)->postJson(api("{$base}/hide"))->assertForbidden();
        $this->actingAs($this->moderateur)->postJson(api("{$base}/hide"), ['motif' => 'Hors sujet'])
            ->assertOk()->assertJsonPath('data.statut', 'masquee');

        $this->actingAs($this->autre)->getJson(api($base))->assertForbidden();
        $this->actingAs($this->autre)->getJson(filDe($this->cercle))->assertJsonCount(0, 'data');
        $this->actingAs($this->membre)->getJson(api($base))
            ->assertOk()->assertJsonPath('data.moderation.motif', 'Hors sujet')
            ->assertJsonPath('data.actions.modifier', false);

        $this->actingAs($this->moderateur)->postJson(api("{$base}/restore"))->assertOk()->assertJsonPath('data.statut', 'publiee');
        $journal = $this->actingAs($this->proprietaire)->getJson(api("communities/{$this->cercle->slug}/activity"))->assertOk();
        expect(collect($journal->json('data'))->pluck('cible', 'libelle')->all())
            ->toMatchArray(['a masqué une publication de' => 'Yao Brou', 'a rétabli une publication de' => 'Yao Brou']);
    });

    it('épingle une publication en tête du fil', function () {
        $ancienne = publier($this->membre, $this->cercle, ['contenu' => 'Règles du cercle']);
        $this->travel(1)->minutes();
        publier($this->autre, $this->cercle, ['contenu' => 'Nouveauté']);

        $this->actingAs($this->autre)->putJson(api("communities/{$this->cercle->slug}/posts/{$ancienne['id']}/pin"))->assertForbidden();
        $this->actingAs($this->moderateur)->putJson(api("communities/{$this->cercle->slug}/posts/{$ancienne['id']}/pin"))
            ->assertOk()->assertJsonPath('data.epinglee', true);

        $this->getJson(filDe($this->cercle))->assertJsonPath('data.0.id', $ancienne['id']);
    });
});

describe('Commentaires et réactions', function () {
    it('commente sur un niveau de réponses et tient le compte', function () {
        $publication = publier($this->membre, $this->cercle);
        $base = "communities/{$this->cercle->slug}";

        $racine = $this->actingAs($this->autre)->postJson(api("{$base}/posts/{$publication['id']}/comments"), ['contenu' => 'Moi !'])
            ->assertCreated()->json('data.id');
        $reponse = $this->actingAs($this->membre)->postJson(api("{$base}/posts/{$publication['id']}/comments"), ['contenu' => 'Lequel ?', 'parent_id' => $racine])
            ->assertCreated()->json('data');
        // Répondre à une réponse rejoint le fil d'origine.
        $this->actingAs($this->autre)->postJson(api("{$base}/posts/{$publication['id']}/comments"), ['contenu' => 'Allah n’est pas obligé', 'parent_id' => $reponse['id']])
            ->assertCreated()->assertJsonPath('data.parent_id', $racine);

        $this->getJson(api("{$base}/posts/{$publication['id']}/comments"))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonCount(2, 'data.0.reponses');
        $this->getJson(api("{$base}/posts/{$publication['id']}"))->assertJsonPath('data.nombre_commentaires', 3);

        $this->actingAs($this->membre)->patchJson(api("{$base}/comments/{$racine}"), ['contenu' => 'x'])->assertForbidden();
        $this->actingAs($this->autre)->deleteJson(api("{$base}/comments/{$racine}"))->assertNoContent();
        $this->getJson(api("{$base}/posts/{$publication['id']}/comments"))->assertJsonCount(0, 'data');
        $this->getJson(api("{$base}/posts/{$publication['id']}"))->assertJsonPath('data.nombre_commentaires', 0);
    });

    it('masque un commentaire : le texte reste lisible pour son auteur seulement', function () {
        $publication = publier($this->membre, $this->cercle);
        $base = "communities/{$this->cercle->slug}";
        $commentaire = $this->actingAs($this->autre)->postJson(api("{$base}/posts/{$publication['id']}/comments"), ['contenu' => 'Propos déplacé'])->json('data.id');

        $this->actingAs($this->membre)->postJson(api("{$base}/comments/{$commentaire}/hide"))->assertForbidden();
        $this->actingAs($this->moderateur)->postJson(api("{$base}/comments/{$commentaire}/hide"))->assertOk()->assertJsonPath('data.statut', 'masque');

        $this->actingAs($this->membre)->getJson(api("{$base}/posts/{$publication['id']}/comments"))->assertJsonPath('data.0.contenu', null);
        $this->actingAs($this->autre)->getJson(api("{$base}/posts/{$publication['id']}/comments"))->assertJsonPath('data.0.contenu', 'Propos déplacé');
    });

    it('n’ouvre pas aux commentaires une publication en attente', function () {
        ParametresCommunaute::sansCloisonnement()->where('communaute_id', $this->cercle->id)->update(['moderation_prealable' => true]);
        $publication = publier($this->membre, $this->cercle);

        $this->actingAs($this->membre)->postJson(api("communities/{$this->cercle->slug}/posts/{$publication['id']}/comments"), ['contenu' => 'x'])
            ->assertForbidden();
    });

    it('garde une réaction par lecteur, modifiable', function () {
        $publication = publier($this->membre, null);
        $url = api("posts/{$publication['id']}/reaction");

        $this->actingAs($this->autre)->putJson($url, ['type' => 'jaime'])->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.mienne', 'jaime');
        $this->putJson($url, ['type' => 'inspirant'])->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.par_type.inspirant', 1);
        $this->actingAs($this->moderateur)->putJson($url, ['type' => 'inspirant'])->assertJsonPath('data.total', 2);
        $this->actingAs($this->autre)->deleteJson($url)->assertOk()->assertJsonPath('data.mienne', null);

        $this->getJson(api("posts/{$publication['id']}"))->assertJsonPath('data.reactions.total', 1)
            ->assertJsonPath('data.nombre_commentaires', 0);
        expect(Publication::sansCloisonnement()->find($publication['id'])?->nombre_reactions)->toBe(1);
        $this->putJson($url, ['type' => 'colere'])->assertUnprocessable();
    });
});

describe('Favoris', function () {
    it('refiltre les favoris selon les droits actuels', function () {
        $duCercle = publier($this->membre, $this->cercle, ['contenu' => 'Dans le cercle']);
        $publique = publier($this->membre, null, ['contenu' => 'Pour tous']);
        $masquee = publier($this->membre, $this->cercle, ['contenu' => 'Bientôt masquée']);

        foreach ([["communities/{$this->cercle->slug}/posts/{$duCercle['id']}"], ["posts/{$publique['id']}"], ["communities/{$this->cercle->slug}/posts/{$masquee['id']}"]] as [$chemin]) {
            $this->actingAs($this->autre)->putJson(api("{$chemin}/bookmark"))->assertOk();
        }
        $this->getJson(api('my-bookmarks'))->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.2.communaute.slug', $this->cercle->slug)
            ->assertJsonPath('data.0.en_favori', true);

        $this->actingAs($this->moderateur)->postJson(api("communities/{$this->cercle->slug}/posts/{$masquee['id']}/hide"));
        $this->actingAs($this->autre)->getJson(api('my-bookmarks'))->assertJsonCount(2, 'data');

        // Après avoir quitté le cercle, ses publications disparaissent des favoris.
        $this->postJson(api("communities/{$this->cercle->slug}/leave"))->assertSuccessful();
        $this->getJson(api('my-bookmarks'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $publique['id']);
    });
});

describe('Signalements', function () {
    it('signale un contenu une fois, jamais le sien', function () {
        $publication = publier($this->membre, $this->cercle);
        $url = api("communities/{$this->cercle->slug}/posts/{$publication['id']}/report");

        $this->actingAs($this->membre)->postJson($url, ['motif' => 'spam'])->assertForbidden();
        $this->actingAs($this->autre)->postJson($url, ['motif' => 'autre'])->assertUnprocessable()->assertJsonValidationErrors(['details']);
        $this->postJson($url, ['motif' => 'spam'])->assertCreated();
        $this->postJson($url, ['motif' => 'spam'])->assertStatus(409);
    });

    it('regroupe les signalements par contenu et masque le contenu en une décision', function () {
        $publication = publier($this->membre, $this->cercle, ['contenu' => 'Achetez mes livres !']);
        $url = api("communities/{$this->cercle->slug}/posts/{$publication['id']}/report");
        $this->actingAs($this->autre)->postJson($url, ['motif' => 'spam'])->assertCreated();
        $this->actingAs($this->proprietaire)->postJson($url, ['motif' => 'inapproprie'])->assertCreated();

        $this->actingAs($this->autre)->getJson(api("communities/{$this->cercle->slug}/reports"))->assertForbidden();
        $liste = $this->actingAs($this->moderateur)->getJson(api("communities/{$this->cercle->slug}/reports"))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 2)
            ->assertJsonPath('data.0.cible.extrait', 'Achetez mes livres !')
            ->assertJsonPath('data.0.cible.auteur.nom', 'Yao Brou');
        // Les signaleurs restent anonymes, même pour les modérateurs.
        expect($liste->getContent())->not->toContain($this->autre->id)->not->toContain($this->proprietaire->id);

        $signalement = $liste->json('data.0.id');
        $this->postJson(api("communities/{$this->cercle->slug}/reports/{$signalement}/resolve"), ['decision' => 'masquer'])
            ->assertOk()->assertJsonPath('data.statut', 'traite');
        $this->postJson(api("communities/{$this->cercle->slug}/reports/{$signalement}/resolve"), ['decision' => 'masquer'])->assertStatus(409);

        expect(Publication::sansCloisonnement()->find($publication['id'])?->statut->value)->toBe('masquee')
            ->and(Signalement::sansCloisonnement()->where('statut', 'traite')->count())->toBe(2);
        $this->getJson(api("communities/{$this->cercle->slug}/reports"))->assertJsonCount(0, 'data');
    });

    it('classe sans suite en laissant le contenu visible', function () {
        $publication = publier($this->membre, $this->cercle);
        $base = "communities/{$this->cercle->slug}";
        $commentaire = $this->actingAs($this->membre)->postJson(api("{$base}/posts/{$publication['id']}/comments"), ['contenu' => 'Avis tranché'])->json('data.id');
        $this->actingAs($this->autre)->postJson(api("{$base}/comments/{$commentaire}/report"), ['motif' => 'harcelement'])->assertCreated();

        $signalement = $this->actingAs($this->moderateur)->getJson(api("{$base}/reports"))->assertJsonPath('data.0.cible.type', 'commentaire')->json('data.0.id');
        $this->postJson(api("{$base}/reports/{$signalement}/resolve"), ['decision' => 'rejeter'])->assertOk()->assertJsonPath('data.statut', 'rejete');

        $this->actingAs($this->autre)->getJson(api("{$base}/posts/{$publication['id']}/comments"))->assertJsonPath('data.0.contenu', 'Avis tranché');
    });

    it('cloisonne les signalements entre communautés', function () {
        $publication = publier($this->membre, $this->cercle);
        $this->actingAs($this->autre)->postJson(api("communities/{$this->cercle->slug}/posts/{$publication['id']}/report"), ['motif' => 'spam']);
        $id = Signalement::sansCloisonnement()->value('id');
        $autre = creerCommunaute();
        $admin = User::query()->findOrFail($autre->proprietaire_id);

        $this->actingAs($admin)->getJson(api("communities/{$autre->slug}/reports"))->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($admin)->postJson(api("communities/{$autre->slug}/reports/{$id}/resolve"), ['decision' => 'masquer'])->assertNotFound();
    });
});
