<?php

return [
    /*
     * Fichiers de livres (PDF) déposés par les lecteurs : privés, servis
     * uniquement à leur propriétaire. La limite par fichier doit rester
     * inférieure à `upload_max_filesize` et `post_max_size` de PHP.
     */
    // Heure locale (fuseau du lecteur) des rappels d'objectifs.
    /*
     * Interface servie par Vercel, qui relaie /api vers ce serveur : lire
     * l'IP réelle du lecteur dans X-Forwarded-For (voir ProxyDeConfiance).
     * À n'activer que derrière ce relais.
     */
    'proxy_de_confiance' => (bool) env('LECTIO_PROXY_DE_CONFIANCE', false),

    'rappels' => [
        'heure' => (int) env('LECTIO_RAPPELS_HEURE', 18),
    ],

    'fichiers_livres' => [
        'disque' => env('LECTIO_FICHIERS_DISQUE', 'local'),
        'taille_max_ko' => (int) env('LECTIO_FICHIER_TAILLE_MAX_KO', 153600),
        'quota_mo' => (int) env('LECTIO_FICHIERS_QUOTA_MO', 2048),
    ],
];
