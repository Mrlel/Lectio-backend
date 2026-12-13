<?php

namespace App\Http\Controllers\Api\V1\Profil;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profil\PhotoProfilRequest;
use App\Http\Resources\UtilisateurResource;
use App\Models\User;
use App\Services\TraitementImage;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Photo de profil facultative. L'image est ré-encodée (métadonnées et GPS
 * supprimés) sous un nom aléatoire ; l'ancienne est effacée.
 */
class PhotoProfilController extends Controller
{
    public function store(PhotoProfilRequest $request, TraitementImage $images): UtilisateurResource
    {
        $utilisateur = $this->utilisateur($request);
        $ancienne = $utilisateur->photo_chemin;
        /** @var UploadedFile $fichier */
        $fichier = $request->file('photo');

        $utilisateur->forceFill(['photo_chemin' => $images->enregistrerPhoto($fichier)])->save();
        $images->supprimer($ancienne);

        return new UtilisateurResource($utilisateur);
    }

    public function destroy(Request $request, TraitementImage $images): UtilisateurResource
    {
        $utilisateur = $this->utilisateur($request);
        $images->supprimer($utilisateur->photo_chemin);
        $utilisateur->forceFill(['photo_chemin' => null])->save();

        return new UtilisateurResource($utilisateur);
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $utilisateur */
        $utilisateur = $request->user();

        return $utilisateur;
    }
}
