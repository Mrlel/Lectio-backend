<?php

/*
| Lectorum n'a normalement pas besoin de CORS : l'interface et l'API partagent
| la même origine (proxy Vite en développement, même domaine en production).
| Par prudence, seule l'adresse de l'interface (FRONTEND_URL) est autorisée,
| au lieu du « * » par défaut de Laravel ; les autres sites n'obtiennent
| aucun en-tête Access-Control-Allow-Origin.
*/
return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => [rtrim((string) env('FRONTEND_URL', 'https://lectorum.cent4a-global.com'), '/')],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    // Cookies de session (Sanctum) : seulement pour l'origine autorisée ci-dessus.
    'supports_credentials' => true,
];
