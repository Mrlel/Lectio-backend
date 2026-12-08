<?php

/*
| Phase 2 — vérifie la configuration socle de l'API : réponses JSON,
| messages d'erreur génériques, en-têtes de sécurité et authentification SPA.
*/

use App\Models\User;

it('identifie le service sur la racine', function () {
    $this->getJson('/')
        ->assertOk()
        ->assertJson(['application' => 'Lectio']);
});

it('ajoute les en-têtes de sécurité à chaque réponse', function () {
    $this->getJson('/api/v1/auth/user')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Content-Security-Policy');
});

it('refuse l\'accès à l\'utilisateur connecté sans authentification', function () {
    $this->getJson('/api/v1/auth/user')
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Authentification requise.']);
});

it('renvoie un 404 générique sans détail interne', function () {
    $this->getJson('/api/v1/route-inexistante')
        ->assertNotFound()
        ->assertExactJson(['message' => 'Ressource introuvable.']);
});

it('renvoie l\'utilisateur authentifié sans données sensibles', function () {
    $utilisateur = User::factory()->create();

    $reponse = $this->actingAs($utilisateur)->getJson('/api/v1/auth/user');

    $reponse->assertOk()
        ->assertJsonPath('data.id', $utilisateur->id)
        ->assertJsonPath('data.email', $utilisateur->email)
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.remember_token');
});

it('utilise des identifiants UUID pour les utilisateurs', function () {
    $utilisateur = User::factory()->create();

    expect($utilisateur->id)->toBeString()->toMatch('/^[0-9a-f-]{36}$/');
});

it('délivre le cookie CSRF nécessaire à la SPA', function () {
    $this->get('/sanctum/csrf-cookie')
        ->assertNoContent()
        ->assertCookie('XSRF-TOKEN');
});

it('limite les tentatives de connexion', function () {
    $utilisateur = User::factory()->create();

    foreach (range(1, 5) as $tentative) {
        $this->postJson('/api/v1/auth/login', [
            'email' => $utilisateur->email,
            'password' => 'mauvais-mot-de-passe',
        ])->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', [
        'email' => $utilisateur->email,
        'password' => 'mauvais-mot-de-passe',
    ])->assertTooManyRequests();
});
