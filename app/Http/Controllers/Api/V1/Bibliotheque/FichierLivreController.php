<?php

namespace App\Http\Controllers\Api\V1\Bibliotheque;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bibliotheque\FichierLivreRequest;
use App\Models\LivreBibliotheque;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class FichierLivreController extends Controller
{
    public function show(Request $request, string $entree): BinaryFileResponse
    {
        $modele = $this->entree($request, $entree);
        $disque = $this->disque();

        if ($modele->fichier_chemin === null || ! $disque->exists($modele->fichier_chemin)) {
            throw new NotFoundHttpException('Ce livre n’a pas de fichier.');
        }

        $reponse = response()->file($disque->path($modele->fichier_chemin), [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        // BinaryFileResponse se déclare « public » par défaut : le fichier est privé.
        $reponse->setPrivate();
        // « ?telecharger=1 » : enregistrer le fichier plutôt que l'ouvrir.
        $reponse->setContentDisposition(
            $request->boolean('telecharger') ? 'attachment' : 'inline',
            $this->nomTelechargement($modele),
            'livre.pdf',
        );

        return $reponse;
    }

    public function store(Request $request, string $entree): JsonResponse
    {
        // Entrée résolue avant la validation : celle d'un autre lecteur est introuvable.
        $modele = $this->entree($request, $entree);
        $fichier = app(FichierLivreRequest::class)->file('fichier');
        abort_if($fichier === null, 422);
        $taille = (int) $fichier->getSize();
        $this->verifierQuota($this->utilisateur($request), $modele, $taille);

        $ancien = $modele->fichier_chemin;
        $chemin = $fichier->storeAs("livres/{$modele->user_id}", Str::uuid7()->toString().'.pdf', [
            'disk' => config('lectio.fichiers_livres.disque'),
        ]);
        abort_if($chemin === false, 500, 'Le fichier n’a pas pu être enregistré.');

        $modele->forceFill([
            'fichier_chemin' => $chemin,
            'fichier_nom' => Str::limit($this->nomOriginal($fichier->getClientOriginalName()), 250, ''),
            'fichier_taille' => $taille,
            'fichier_ajoute_le' => now(),
            'fichier_page' => null,
        ])->save();

        if ($ancien !== null && $ancien !== $chemin) {
            $this->disque()->delete($ancien);
        }

        return response()->json(['data' => $modele->donneesFichier()], 201);
    }

    public function destroy(Request $request, string $entree): JsonResponse
    {
        $modele = $this->entree($request, $entree);

        if ($modele->fichier_chemin !== null) {
            $this->disque()->delete($modele->fichier_chemin);
        }
        $modele->forceFill([
            'fichier_chemin' => null, 'fichier_nom' => null, 'fichier_taille' => null,
            'fichier_ajoute_le' => null, 'fichier_page' => null,
        ])->save();

        return response()->json(null, 204);
    }

    /** Dernière page lue dans le fichier, pour reprendre la lecture. */
    public function position(Request $request, string $entree): JsonResponse
    {
        $modele = $this->entree($request, $entree);
        if ($modele->fichier_chemin === null) {
            throw new NotFoundHttpException('Ce livre n’a pas de fichier.');
        }
        $donnees = $request->validate(['page' => ['required', 'integer', 'between:1,100000']]);

        // Sans toucher à updated_at : la position change à chaque page tournée.
        DB::table('livres_bibliotheque')->where('id', $modele->id)->update(['fichier_page' => $donnees['page']]);

        return response()->json(['data' => ['page' => $donnees['page']]]);
    }

    private function verifierQuota(User $utilisateur, LivreBibliotheque $entree, int $taille): void
    {
        $utilise = (int) $utilisateur->bibliotheque()->whereKeyNot($entree->id)->sum('fichier_taille');
        $quota = (int) config('lectio.fichiers_livres.quota_mo') * 1024 * 1024;

        if ($utilise + $taille > $quota) {
            throw ValidationException::withMessages([
                'fichier' => 'Votre espace de fichiers est plein ('.config('lectio.fichiers_livres.quota_mo').' Mo) : retirez le fichier d’un autre livre.',
            ]);
        }
    }

    private function nomOriginal(string $nom): string
    {
        $nom = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', ' ', $nom));

        return $nom === '' ? 'livre.pdf' : $nom;
    }

    private function nomTelechargement(LivreBibliotheque $entree): string
    {
        return Str::ascii($entree->fichier_nom ?? 'livre.pdf') ?: 'livre.pdf';
    }

    private function entree(Request $request, string $entree): LivreBibliotheque
    {
        return $this->utilisateur($request)->bibliotheque()->findOrFail($entree);
    }

    private function disque(): Filesystem
    {
        return Storage::disk((string) config('lectio.fichiers_livres.disque'));
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        return $utilisateur;
    }
}
