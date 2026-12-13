<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

/**
 * Interface sur Vercel : le navigateur appelle `/api` sur le domaine de
 * Vercel, qui relaie vers ce serveur. Toutes les requêtes arrivent alors de
 * l'adresse de Vercel ; quand `lectio.proxy_de_confiance` est actif, l'IP
 * réelle du lecteur est lue dans X-Forwarded-For (limites de débit par IP).
 *
 * Seuls l'IP et le protocole sont repris, jamais l'hôte : un en-tête
 * X-Forwarded-Host forgé ne peut pas modifier les adresses générées.
 */
class ProxyDeConfiance extends TrustProxies
{
    /**
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        return config('lectio.proxy_de_confiance') ? '*' : null;
    }

    /**
     * @return int
     */
    protected function headers()
    {
        return Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO;
    }
}
