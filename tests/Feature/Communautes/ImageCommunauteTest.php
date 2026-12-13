<?php

use App\Enums\RoleCommunaute;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('public'));

function envoyerImage(string $slug, UploadedFile $image)
{
    return test()->post(api("communities/{$slug}/image"), ['image' => $image], ['Accept' => 'application/json']);
}

it('donne une image carrée à la communauté, visible dans les listes, puis la retire', function () {
    $proprietaire = User::factory()->create();
    $communaute = creerCommunaute($proprietaire, ['nom' => 'Club du jeudi']);
    $this->actingAs($proprietaire);

    $url = envoyerImage($communaute->slug, UploadedFile::fake()->image('club.jpg', 1000, 600))
        ->assertOk()->json('data.image_url');
    $chemin = $communaute->refresh()->image_chemin;

    expect($chemin)->toStartWith('communautes/')->and($url)->toEndWith($chemin);
    $taille = getimagesizefromstring(Storage::disk('public')->get($chemin));
    expect([$taille[0], $taille[1]])->toBe([400, 400]);
    $this->getJson(api('my-communities'))->assertJsonPath('data.0.image_url', $url);
    $this->actingAs(User::factory()->create())->getJson(api('communities'))
        ->assertJsonPath('data.0.image_url', $url);

    $this->actingAs($proprietaire)->deleteJson(api("communities/{$communaute->slug}/image"))
        ->assertOk()->assertJsonPath('data.image_url', null);
    Storage::disk('public')->assertMissing($chemin);
});

it('réserve l’image à ceux qui peuvent modifier la communauté', function () {
    $communaute = creerCommunaute();
    $membre = ajouterMembre($communaute, role: RoleCommunaute::Membre)->utilisateur;

    $this->actingAs($membre);
    envoyerImage($communaute->slug, UploadedFile::fake()->image('club.jpg', 300, 300))->assertForbidden();
    $this->deleteJson(api("communities/{$communaute->slug}/image"))->assertForbidden();

    $this->actingAs(User::factory()->create());
    envoyerImage($communaute->slug, UploadedFile::fake()->image('club.jpg', 300, 300))->assertNotFound();
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('refuse ce qui n’est pas une image valable', function () {
    $proprietaire = User::factory()->create();
    $communaute = creerCommunaute($proprietaire);
    $this->actingAs($proprietaire);

    envoyerImage($communaute->slug, UploadedFile::fake()->create('statuts.pdf', 100, 'application/pdf'))
        ->assertUnprocessable()->assertJsonValidationErrors(['image' => 'JPEG, PNG ou WebP']);
});
