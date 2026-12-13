<?php

use App\Jobs\RecupererCouverture;
use App\Models\Livre;
use App\Models\User;
use App\Services\TraitementImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function pdfMinimal(string $texte = 'Bonjour'): string
{
    return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
        ."3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 300]>>endobj\n% {$texte}\ntrailer<</Root 1 0 R>>\n%%EOF\n";
}

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->lecteur = User::factory()->create();
    $this->entree = ajouterLivre($this->lecteur, ['titre' => 'Une si longue lettre']);
});

describe('Fichier d’un livre', function () {
    it('dépose un PDF privé et le relit, y compris par plages', function () {
        $this->actingAs($this->lecteur)->post(api("my-library/{$this->entree->id}/file"), [
            'fichier' => UploadedFile::fake()->createWithContent('Une si longue lettre.pdf', pdfMinimal()),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.nom', 'Une si longue lettre.pdf')
            ->assertJsonPath('data.page', null);

        $chemin = $this->entree->refresh()->fichier_chemin;
        expect($chemin)->toStartWith("livres/{$this->lecteur->id}/");
        Storage::disk('local')->assertExists($chemin);
        Storage::disk('public')->assertMissing($chemin);

        $this->getJson(api("my-library/{$this->entree->id}"))->assertJsonPath('data.fichier.taille', strlen(pdfMinimal()));

        $lecture = $this->get(api("my-library/{$this->entree->id}/file"));
        $lecture->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($lecture->headers->get('Content-Disposition'))->toStartWith('inline')
            ->and($lecture->headers->get('Cache-Control'))->toContain('no-store')
            ->and($lecture->headers->get('Cache-Control'))->toContain('private')
            ->and($lecture->headers->get('Cache-Control'))->not->toContain('public');

        $this->get(api("my-library/{$this->entree->id}/file"), ['Range' => 'bytes=0-7'])
            ->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-7/'.strlen(pdfMinimal()));

        expect($this->get(api("my-library/{$this->entree->id}/file?telecharger=1"))->headers->get('Content-Disposition'))
            ->toStartWith('attachment');
    });

    it('refuse ce qui n’est pas un PDF', function () {
        $this->actingAs($this->lecteur)->post(api("my-library/{$this->entree->id}/file"), [
            'fichier' => UploadedFile::fake()->createWithContent('livre.pdf', 'pas un pdf du tout'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonCount(1, 'errors.fichier');
    });

    it('limite la taille et le quota', function () {
        config(['lectio.fichiers_livres.taille_max_ko' => 1]);
        $this->actingAs($this->lecteur)->post(api("my-library/{$this->entree->id}/file"), [
            'fichier' => UploadedFile::fake()->createWithContent('gros.pdf', pdfMinimal(str_repeat('x', 2000))),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonPath('errors.fichier.0', 'Le fichier dépasse 0 Mo.');

        config(['lectio.fichiers_livres.taille_max_ko' => 153600, 'lectio.fichiers_livres.quota_mo' => 0]);
        $this->post(api("my-library/{$this->entree->id}/file"), [
            'fichier' => UploadedFile::fake()->createWithContent('livre.pdf', pdfMinimal()),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['fichier']);
    });

    it('explique en français un envoi plus gros que ce que PHP accepte', function () {
        $this->actingAs($this->lecteur)
            ->call('POST', api("my-library/{$this->entree->id}/file"), server: [
                'CONTENT_LENGTH' => (string) (1024 ** 4),
                'HTTP_ACCEPT' => 'application/json',
            ])
            ->assertStatus(413)
            ->assertExactJson(['message' => 'Le fichier envoyé dépasse la taille acceptée par le serveur.']);
    });

    it('remplace, mémorise la position, puis retire le fichier', function () {
        $this->actingAs($this->lecteur);
        $envoyer = fn () => $this->post(api("my-library/{$this->entree->id}/file"), [
            'fichier' => UploadedFile::fake()->createWithContent('livre.pdf', pdfMinimal()),
        ], ['Accept' => 'application/json'])->assertCreated();

        $envoyer();
        $premier = $this->entree->refresh()->fichier_chemin;
        $this->putJson(api("my-library/{$this->entree->id}/file/position"), ['page' => 42])->assertOk();
        $this->getJson(api("my-library/{$this->entree->id}"))->assertJsonPath('data.fichier.page', 42);

        $envoyer();
        Storage::disk('local')->assertMissing($premier);
        $second = $this->entree->refresh()->fichier_chemin;

        $this->deleteJson(api("my-library/{$this->entree->id}/file"))->assertNoContent();
        Storage::disk('local')->assertMissing($second);
        $this->getJson(api("my-library/{$this->entree->id}"))->assertJsonPath('data.fichier', null);
        $this->get(api("my-library/{$this->entree->id}/file"))->assertNotFound();
    });

    it('supprime le fichier quand le livre quitte la bibliothèque', function () {
        $this->actingAs($this->lecteur)->post(api("my-library/{$this->entree->id}/file"), [
            'fichier' => UploadedFile::fake()->createWithContent('livre.pdf', pdfMinimal()),
        ], ['Accept' => 'application/json'])->assertCreated();
        $chemin = $this->entree->refresh()->fichier_chemin;

        $this->deleteJson(api("my-library/{$this->entree->id}"))->assertNoContent();

        Storage::disk('local')->assertMissing($chemin);
    });

    it('n’ouvre jamais le fichier d’un autre lecteur', function () {
        $this->actingAs($this->lecteur)->post(api("my-library/{$this->entree->id}/file"), [
            'fichier' => UploadedFile::fake()->createWithContent('livre.pdf', pdfMinimal()),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->actingAs(User::factory()->create());
        $this->get(api("my-library/{$this->entree->id}/file"))->assertNotFound();
        $this->putJson(api("my-library/{$this->entree->id}/file/position"), ['page' => 1])->assertNotFound();
        $this->deleteJson(api("my-library/{$this->entree->id}/file"))->assertNotFound();
        $this->post(api("my-library/{$this->entree->id}/file"), ['fichier' => 'x'], ['Accept' => 'application/json'])->assertNotFound();
    });
});

describe('Couverture d’un livre ajouté', function () {
    it('récupère la couverture Open Library à partir de l’ISBN', function () {
        config(['services.open_library.couvertures' => true]);
        $image = imagecreatetruecolor(300, 450);
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        Http::fake(['covers.openlibrary.org/*' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg'])]);

        $entree = ajouterLivre($this->lecteur, ['titre' => 'Climbié', 'isbn' => '9782070360246']);

        expect($entree->livre->refresh()->couverture_chemin)->toStartWith('couvertures/');
        Storage::disk('public')->assertExists($entree->livre->couverture_chemin);
        Http::assertSent(fn ($requete) => str_contains($requete->url(), '/b/isbn/9782070360246-L.jpg'));
    });

    it('laisse la fiche sans couverture si Open Library n’en a pas', function () {
        config(['services.open_library.couvertures' => true]);
        Http::fake(['covers.openlibrary.org/*' => Http::response('', 404)]);

        $entree = ajouterLivre($this->lecteur, ['titre' => 'Climbié', 'isbn' => '9782070360246']);

        expect($entree->livre->refresh()->couverture_chemin)->toBeNull();
    });

    it('ne remplace pas une couverture déjà présente', function () {
        config(['services.open_library.couvertures' => true]);
        Http::fake();
        $livre = Livre::query()->findOrFail($this->entree->livre_id);
        $livre->forceFill(['couverture_chemin' => 'couvertures/existante.webp', 'isbn_13' => '9782070360246'])->save();

        (new RecupererCouverture($livre->id))->handle(app(TraitementImage::class));

        expect($livre->refresh()->couverture_chemin)->toBe('couvertures/existante.webp');
        Http::assertNothingSent();
    });
});
