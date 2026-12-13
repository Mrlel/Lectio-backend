<?php

/*
| Phase 2 — vérifie la configuration socle de l'API : réponses JSON,
| messages d'erreur génériques, en-têtes de sécurité et authentification SPA.
*/

use App\Models\User;
use Illuminate\Http\Request;

it('identifie le service sur la racine', function () {
    $this->getJson('/')
        ->assertOk()
        ->assertJson(['application' => 'Lectorum']);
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

it('répond 401 en JSON quand une adresse de l’API est ouverte dans le navigateur', function () {
    $this->get('/api/v1/goals', ['Accept' => 'text/html'])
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

it('sert l’interface React sur toute adresse hors API, avec sa propre politique de sécurité', function () {
    $page = public_path('spa.html');
    $existait = is_file($page);
    if (! $existait) {
        file_put_contents($page, '<!doctype html><title>Lectorum</title><div id="root"></div>');
    }

    try {
        foreach (['/', '/bibliotheque/123', '/communautes/club-du-jeudi/membres'] as $adresse) {
            $reponse = $this->get($adresse, ['Accept' => 'text/html'])->assertOk();
            expect($reponse->headers->get('Content-Type'))->toContain('text/html')
                ->and($reponse->headers->get('Content-Security-Policy'))->toContain("script-src 'self'")
                ->and($reponse->headers->get('Cache-Control'))->toContain('no-cache');
        }

        // L'API garde ses réponses JSON et sa politique stricte.
        $this->getJson('/api/v1/route-inexistante')->assertNotFound()
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
        $this->get('/up')->assertOk();
    } finally {
        if (! $existait) {
            unlink($page);
        }
    }
});

it('n’autorise en CORS que l’adresse de l’interface', function () {
    $interface = rtrim((string) config('app.frontend_url'), '/');

    $this->getJson('/api/v1/auth/user', ['Origin' => $interface])
        ->assertHeader('Access-Control-Allow-Origin', $interface)
        ->assertHeader('Access-Control-Allow-Credentials', 'true');

    // Un autre site ne reçoit jamais sa propre origine : son navigateur bloque la réponse.
    $autre = $this->getJson('/api/v1/auth/user', ['Origin' => 'https://site-malveillant.example']);
    expect($autre->headers->get('Access-Control-Allow-Origin'))->not->toBe('https://site-malveillant.example')
        ->and($autre->headers->get('Access-Control-Allow-Origin'))->not->toBe('*');
});

it('lit l’IP réelle derrière le relais de Vercel, seulement si on le demande', function () {
    $ipVue = fn () => $this->withServerVariables(['REMOTE_ADDR' => '76.76.21.21'])
        ->withHeader('X-Forwarded-For', '41.202.10.5')
        ->withHeader('X-Forwarded-Host', 'site-pirate.example');

    Route::get('/api/v1/test-ip', fn (Request $r) => ['ip' => $r->ip(), 'hote' => $r->getHost()]);

    config(['lectio.proxy_de_confiance' => false]);
    $ipVue()->getJson('/api/v1/test-ip')->assertJsonPath('ip', '76.76.21.21');

    config(['lectio.proxy_de_confiance' => true]);
    $ipVue()->getJson('/api/v1/test-ip')
        ->assertJsonPath('ip', '41.202.10.5')
        // L'hôte transmis par un intermédiaire n'est jamais repris.
        ->assertJsonMissing(['hote' => 'site-pirate.example']);
});

it('limite les connexions par compte, même si l’IP change', function () {
    $utilisateur = User::factory()->create(['email' => 'cible@lectio.test']);
    config(['lectio.proxy_de_confiance' => true]);

    foreach (range(1, 10) as $essai) {
        $this->withServerVariables(['REMOTE_ADDR' => '76.76.21.21'])
            ->withHeader('X-Forwarded-For', "41.202.10.{$essai}")
            ->postJson('/api/v1/auth/login', ['email' => $utilisateur->email, 'password' => 'mauvais'])
            ->assertStatus(422);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '76.76.21.21'])
        ->withHeader('X-Forwarded-For', '41.202.10.99')
        ->postJson('/api/v1/auth/login', ['email' => $utilisateur->email, 'password' => 'mauvais'])
        ->assertStatus(429);
});

it('répond en JSON à un lecteur déjà connecté qui s’inscrit ou se connecte de nouveau', function () {
    $this->actingAs(User::factory()->create());

    foreach (['/api/v1/auth/register', '/api/v1/auth/login'] as $route) {
        $this->postJson($route, [])
            ->assertStatus(409)
            ->assertExactJson(['message' => 'Vous êtes déjà connecté.', 'code' => 'deja_connecte']);
    }
});
