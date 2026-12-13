<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('public'));

it('enregistre une photo de profil carrée, ré-encodée, et remplace l’ancienne', function () {
    $lecteur = User::factory()->create();
    $this->actingAs($lecteur);

    $premiere = $this->post(api('profile/photo'), ['photo' => UploadedFile::fake()->image('moi.jpg', 1200, 800)], ['Accept' => 'application/json'])
        ->assertOk()->json('data.photo_url');
    $chemin = $lecteur->refresh()->photo_chemin;

    expect($premiere)->toEndWith('.webp')
        ->and($chemin)->toStartWith('photos/');
    Storage::disk('public')->assertExists($chemin);
    expect(getimagesizefromstring(Storage::disk('public')->get($chemin))[0])->toBe(400)
        ->and(getimagesizefromstring(Storage::disk('public')->get($chemin))[1])->toBe(400);

    $this->post(api('profile/photo'), ['photo' => UploadedFile::fake()->image('autre.png', 300, 300)], ['Accept' => 'application/json'])->assertOk();
    Storage::disk('public')->assertMissing($chemin);
});

it('montre la photo aux autres lecteurs, et la retire', function () {
    $lecteur = User::factory()->create(['name' => 'Awa Diallo']);
    $this->actingAs($lecteur)
        ->post(api('profile/photo'), ['photo' => UploadedFile::fake()->image('moi.jpg', 500, 500)], ['Accept' => 'application/json'])
        ->assertOk();
    $chemin = $lecteur->refresh()->photo_chemin;

    $communaute = creerCommunaute($lecteur);
    $autre = User::factory()->create();
    ajouterMembre($communaute, $autre);
    $membres = $this->actingAs($autre)->getJson(api("communities/{$communaute->slug}/members"))->assertOk()->json('data');
    expect(collect($membres)->firstWhere('utilisateur.nom', 'Awa Diallo')['utilisateur']['photo_url'])->toEndWith($chemin);

    $this->actingAs($lecteur)->deleteJson(api('profile/photo'))->assertOk()->assertJsonPath('data.photo_url', null);
    Storage::disk('public')->assertMissing($chemin);
    expect($lecteur->refresh()->photo_chemin)->toBeNull();
});

it('refuse ce qui n’est pas une image valable', function () {
    $this->actingAs(User::factory()->create());

    $this->post(api('profile/photo'), ['photo' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['photo' => 'JPEG, PNG ou WebP']);
    $this->post(api('profile/photo'), ['photo' => UploadedFile::fake()->image('minuscule.jpg', 50, 50)], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['photo' => 'au moins 100']);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});
