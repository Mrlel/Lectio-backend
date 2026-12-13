<?php

namespace App\Jobs;

use App\Models\Livre;
use App\Services\TraitementImage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cherche la couverture d'un livre sur Open Library Covers à partir de son
 * ISBN, pour qu'un livre ajouté s'affiche avec sa vraie couverture. Sans
 * effet si le livre a déjà une couverture (téléversée entre-temps) ou si la
 * couverture est introuvable ; seul l'ISBN est transmis au service.
 */
class RecupererCouverture implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    private const TAILLE_MAX = 5 * 1024 * 1024;

    public function __construct(public readonly string $livreId) {}

    public function handle(TraitementImage $images): void
    {
        $livre = Livre::query()->find($this->livreId);

        if ($livre === null || $livre->couverture_chemin !== null || $livre->isbn_13 === null
            || ! config('services.open_library.couvertures')) {
            return;
        }

        try {
            $reponse = Http::baseUrl((string) config('services.open_library.couvertures_url'))
                ->timeout(8)
                ->get("/b/isbn/{$livre->isbn_13}-L.jpg", ['default' => 'false']);
        } catch (Throwable) {
            return;
        }

        $contenu = $reponse->body();
        if (! $reponse->successful() || ! str_starts_with((string) $reponse->header('Content-Type'), 'image/')
            || strlen($contenu) < 1024 || strlen($contenu) > self::TAILLE_MAX) {
            return;
        }

        try {
            $chemin = $images->enregistrerCouvertureDepuisContenu($contenu);
        } catch (Throwable) {
            return; // Image illisible : on garde la fiche sans couverture.
        }

        // Une couverture téléversée pendant la recherche reste prioritaire.
        $modifie = Livre::query()->whereKey($livre->id)->whereNull('couverture_chemin')
            ->update(['couverture_chemin' => $chemin]);
        if ($modifie === 0) {
            $images->supprimer($chemin);
        }
    }
}
