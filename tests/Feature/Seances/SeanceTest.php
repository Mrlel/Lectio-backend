<?php

use App\Enums\StatutLecture;
use App\Models\CarnetLecture;
use App\Models\SeanceLecture;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function creerCarnet(User $utilisateur, array $donnees = []): CarnetLecture
{
    $carnet = new CarnetLecture(array_merge(['titre' => 'Carnet'], $donnees));
    $carnet->forceFill(['user_id' => $utilisateur->id])->save();

    return $carnet;
}

beforeEach(function () {
    $this->lecteur = User::factory()->create();
    $this->carnet = creerCarnet($this->lecteur);
    $this->entree = ajouterLivre($this->lecteur, ['titre' => 'Une si longue lettre', 'nombre_pages' => 165]);
});

describe('Consigner une séance', function () {
    it('garde la durée mesurée par le lecteur PDF quand seule l’heure de début est connue', function () {
        $this->actingAs($this->lecteur)->postJson(api("notebooks/{$this->carnet->id}/sessions"), [
            'livre_bibliotheque_id' => $this->entree->id,
            'date_lecture' => now()->toDateString(),
            'heure_debut' => '20:00',
            'heure_fin' => null,
            'page_debut' => 5,
            'page_fin' => 8,
            'pages_lues' => null,
            'duree_minutes' => 12,
            'livre_termine' => false,
        ])->assertCreated()
            ->assertJsonPath('data.duree_minutes', 12)
            ->assertJsonPath('data.pages_lues', 3)
            ->assertJsonPath('data.heure_debut', '20:00');

        expect($this->entree->refresh()->page_actuelle)->toBe(8);
    });

    it('déduit pages lues et durée, puis fait progresser le livre', function () {
        $this->actingAs($this->lecteur)->postJson(api("notebooks/{$this->carnet->id}/sessions"), [
            'livre_bibliotheque_id' => $this->entree->id,
            'date_lecture' => now()->toDateString(),
            'heure_debut' => '20:30',
            'heure_fin' => '21:15',
            'page_debut' => 42,
            'page_fin' => 78,
            'resume' => 'Ramatoulaye écrit à Aïssatou.',
            'ressenti' => 'Ému',
        ])->assertCreated()
            ->assertJsonPath('data.pages_lues', 36)
            ->assertJsonPath('data.duree_minutes', 45)
            ->assertJsonPath('data.heure_debut', '20:30')
            ->assertJsonPath('data.livre.titre', 'Une si longue lettre')
            ->assertJsonPath('data.livre.entree_id', $this->entree->id)
            ->assertJsonPath('data.carnet.titre', 'Carnet');

        $entree = $this->entree->refresh();
        expect($entree->page_actuelle)->toBe(78)
            ->and($entree->statut)->toBe(StatutLecture::EnCours)
            ->and($entree->commence_le?->toDateString())->toBe(now()->toDateString())
            ->and($entree->derniere_lecture_le?->format('H:i'))->toBe('21:15');
    });

    it('accepte une séance passée minuit et des valeurs saisies directement', function () {
        $this->actingAs($this->lecteur);
        $url = api("notebooks/{$this->carnet->id}/sessions");

        $this->postJson($url, [
            'livre_bibliotheque_id' => $this->entree->id, 'date_lecture' => now()->subDay()->toDateString(),
            'heure_debut' => '23:40', 'heure_fin' => '00:25', 'pages_lues' => 20,
        ])->assertCreated()->assertJsonPath('data.duree_minutes', 45)->assertJsonPath('data.pages_lues', 20);

        $this->postJson($url, [
            'livre_bibliotheque_id' => $this->entree->id, 'date_lecture' => now()->toDateString(),
            'duree_minutes' => 30, 'pages_lues' => 12,
        ])->assertCreated()->assertJsonPath('data.duree_minutes', 30);
    });

    it('ne fait jamais reculer la page actuelle', function () {
        $this->entree->forceFill(['statut' => StatutLecture::EnCours, 'page_actuelle' => 100])->save();

        $this->actingAs($this->lecteur)->postJson(api("notebooks/{$this->carnet->id}/sessions"), [
            'livre_bibliotheque_id' => $this->entree->id, 'date_lecture' => now()->toDateString(),
            'page_debut' => 10, 'page_fin' => 30, 'duree_minutes' => 20,
        ])->assertCreated();

        expect($this->entree->refresh()->page_actuelle)->toBe(100);
    });

    it('termine le livre si demandé', function () {
        $this->actingAs($this->lecteur)->postJson(api("notebooks/{$this->carnet->id}/sessions"), [
            'livre_bibliotheque_id' => $this->entree->id, 'date_lecture' => now()->toDateString(),
            'page_debut' => 150, 'page_fin' => 165, 'duree_minutes' => 25, 'livre_termine' => true,
        ])->assertCreated();

        $entree = $this->entree->refresh();
        expect($entree->statut)->toBe(StatutLecture::Termine)
            ->and($entree->page_actuelle)->toBe(165)
            ->and($entree->termine_le?->toDateString())->toBe(now()->toDateString());
    });

    it('valide les données', function (array $donnees, array $erreurs) {
        $this->actingAs($this->lecteur)->postJson(api("notebooks/{$this->carnet->id}/sessions"), array_merge([
            'livre_bibliotheque_id' => $this->entree->id, 'date_lecture' => now()->toDateString(),
            'pages_lues' => 10, 'duree_minutes' => 15,
        ], $donnees))->assertUnprocessable()->assertJsonValidationErrors($erreurs);
    })->with([
        'date future' => [['date_lecture' => now()->addDay()->toDateString()], ['date_lecture']],
        'page de fin avant le début' => [['page_debut' => 50, 'page_fin' => 40], ['page_fin']],
        'au-delà du livre' => [['page_debut' => 150, 'page_fin' => 200], ['page_fin']],
        'heures identiques' => [['heure_debut' => '20:00', 'heure_fin' => '20:00'], ['heure_fin']],
        'sans pages' => [['pages_lues' => null], ['pages_lues']],
        'sans durée' => [['duree_minutes' => null], ['duree_minutes']],
        'durée excessive' => [['duree_minutes' => 2000], ['duree_minutes']],
        'heure mal formée' => [['heure_debut' => '25:00'], ['heure_debut']],
    ]);

    it('refuse un carnet archivé', function () {
        $this->carnet->forceFill(['archive_le' => now()])->save();

        $this->actingAs($this->lecteur)->postJson(api("notebooks/{$this->carnet->id}/sessions"), [
            'livre_bibliotheque_id' => $this->entree->id, 'date_lecture' => now()->toDateString(),
            'pages_lues' => 10, 'duree_minutes' => 15,
        ])->assertUnprocessable()->assertJsonValidationErrors(['carnet_lecture_id']);
    });

    it('exige une adresse e-mail vérifiée', function () {
        $this->lecteur->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($this->lecteur)->postJson(api("notebooks/{$this->carnet->id}/sessions"), [])->assertForbidden();
    });
});

describe('Lire, modifier, supprimer', function () {
    beforeEach(function () {
        $this->actingAs($this->lecteur);
        $this->seance = $this->postJson(api("notebooks/{$this->carnet->id}/sessions"), [
            'livre_bibliotheque_id' => $this->entree->id, 'date_lecture' => now()->subDays(2)->toDateString(),
            'page_debut' => 0, 'page_fin' => 20, 'duree_minutes' => 30,
        ])->json('data.id');
    });

    it('liste les séances du carnet et du livre, et compte les totaux', function () {
        $this->postJson(api("notebooks/{$this->carnet->id}/sessions"), [
            'livre_bibliotheque_id' => $this->entree->id, 'date_lecture' => now()->toDateString(),
            'page_debut' => 20, 'page_fin' => 45, 'duree_minutes' => 40,
        ])->assertCreated();

        $this->getJson(api("notebooks/{$this->carnet->id}/sessions"))->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.page_fin', 45)->assertJsonPath('meta.total', 2);
        $this->getJson(api("my-library/{$this->entree->id}/sessions"))->assertOk()->assertJsonCount(2, 'data');
        $this->getJson(api("notebooks/{$this->carnet->id}"))
            ->assertJsonPath('data.statistiques', ['seances' => 2, 'pages' => 45, 'minutes' => 70]);
        $this->getJson(api("my-library/{$this->entree->id}"))->assertJsonPath('data.nombre_seances', 2);
    });

    it('modifie une séance et la déplace vers un autre carnet', function () {
        $autre = creerCarnet($this->lecteur, ['titre' => 'Autre']);

        $this->patchJson(api("reading-sessions/{$this->seance}"), ['page_fin' => 60, 'carnet_lecture_id' => $autre->id])
            ->assertOk()->assertJsonPath('data.pages_lues', 60)->assertJsonPath('data.carnet.titre', 'Autre');

        expect($this->entree->refresh()->page_actuelle)->toBe(60);
    });

    it('supprime une séance sans faire reculer le livre', function () {
        $this->deleteJson(api("reading-sessions/{$this->seance}"))->assertNoContent();

        $this->getJson(api("reading-sessions/{$this->seance}"))->assertNotFound();
        expect($this->entree->refresh()->page_actuelle)->toBe(20);
    });

    it('masque les séances d’un carnet supprimé', function () {
        $this->deleteJson(api("notebooks/{$this->carnet->id}"))->assertNoContent();

        $this->getJson(api("reading-sessions/{$this->seance}"))->assertNotFound();
        $this->getJson(api("my-library/{$this->entree->id}/sessions"))->assertJsonCount(0, 'data');
    });

    it('supprime les séances avec le livre retiré de la bibliothèque', function () {
        $this->deleteJson(api("my-library/{$this->entree->id}"))->assertNoContent();

        expect(SeanceLecture::query()->count())->toBe(0);
    });

    it('propose la liste compacte de mes livres, en cours d’abord', function () {
        ajouterLivre($this->lecteur, ['titre' => 'À lire plus tard']);

        $this->getJson(api('my-library/choices'))->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.titre', 'Une si longue lettre')
            ->assertJsonPath('data.0.statut', 'en_cours');
    });
});

describe('Isolation des séances', function () {
    it('refuse le carnet ou le livre d’un autre utilisateur', function () {
        $intrus = User::factory()->create();
        $sonLivre = ajouterLivre($intrus, ['titre' => 'Autre livre']);
        $this->actingAs($intrus);

        $this->postJson(api("notebooks/{$this->carnet->id}/sessions"), [
            'livre_bibliotheque_id' => $sonLivre->id, 'date_lecture' => now()->toDateString(),
            'pages_lues' => 1, 'duree_minutes' => 5,
        ])->assertNotFound();

        $sonCarnet = creerCarnet($intrus);
        $this->postJson(api("notebooks/{$sonCarnet->id}/sessions"), [
            'livre_bibliotheque_id' => $this->entree->id, 'date_lecture' => now()->toDateString(),
            'pages_lues' => 1, 'duree_minutes' => 5,
        ])->assertUnprocessable()->assertJsonValidationErrors(['livre_bibliotheque_id']);

        expect(SeanceLecture::query()->count())->toBe(0);
    });

    it('ne laisse ni lire ni modifier la séance d’un carnet privé', function () {
        $seance = $this->actingAs($this->lecteur)->postJson(api("notebooks/{$this->carnet->id}/sessions"), [
            'livre_bibliotheque_id' => $this->entree->id, 'date_lecture' => now()->toDateString(),
            'pages_lues' => 5, 'duree_minutes' => 10, 'ressenti' => 'Secret',
        ])->json('data.id');

        foreach ([User::factory()->create(), User::factory()->superAdmin()->create()] as $autre) {
            $this->actingAs($autre);
            $this->getJson(api("reading-sessions/{$seance}"))->assertNotFound();
            $this->getJson(api("notebooks/{$this->carnet->id}/sessions"))->assertNotFound();
            $this->patchJson(api("reading-sessions/{$seance}"), ['pages_lues' => 99])->assertNotFound();
            $this->deleteJson(api("reading-sessions/{$seance}"))->assertNotFound();
            $this->getJson(api("my-library/{$this->entree->id}/sessions"))->assertNotFound();
        }

        expect(SeanceLecture::query()->find($seance)?->pages_lues)->toBe(5);
    });

    it('rend lisibles, mais pas modifiables, les séances d’un carnet partagé', function () {
        $communaute = creerCommunaute($this->lecteur);
        $membre = ajouterMembre($communaute)->utilisateur;
        $this->carnet->partagerAvec($communaute->id);
        $this->carnet->save();
        $seance = $this->actingAs($this->lecteur)->postJson(api("notebooks/{$this->carnet->id}/sessions"), [
            'livre_bibliotheque_id' => $this->entree->id, 'date_lecture' => now()->toDateString(),
            'pages_lues' => 5, 'duree_minutes' => 10,
        ])->json('data.id');

        $this->actingAs($membre);
        $this->getJson(api("notebooks/{$this->carnet->id}/sessions"))->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.est_auteur', false)
            ->assertJsonMissingPath('data.0.livre.entree_id');
        $this->patchJson(api("reading-sessions/{$seance}"), ['pages_lues' => 99])->assertNotFound();
        $this->postJson(api("notebooks/{$this->carnet->id}/sessions"), [])->assertNotFound();
    });

    it('interdit en base une séance mêlant les données de deux utilisateurs', function () {
        $intrus = User::factory()->create();
        $sonCarnet = creerCarnet($intrus);

        expect(fn () => DB::table('seances_lecture')->insert([
            'id' => (string) Str::uuid7(), 'user_id' => $intrus->id,
            'carnet_lecture_id' => $sonCarnet->id, 'livre_bibliotheque_id' => $this->entree->id,
            'date_lecture' => now()->toDateString(), 'pages_lues' => 1, 'duree_minutes' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]))->toThrow(QueryException::class);
    });
});
