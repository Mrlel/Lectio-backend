<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;

/**
 * Ré-encode les images téléversées : l'image est décodée puis réécrite en
 * WebP, ce qui supprime les métadonnées (EXIF, position GPS) et toute charge
 * cachée dans le fichier d'origine. Nom de fichier aléatoire, disque public.
 */
class TraitementImage
{
    public function enregistrerCouverture(UploadedFile $fichier): string
    {
        return $this->enregistrer($fichier, 'couvertures', 600, 900);
    }

    /** Photo de profil : recadrée au carré, 400 px. */
    public function enregistrerPhoto(UploadedFile $fichier): string
    {
        return $this->enregistrerCarree($fichier, 'photos');
    }

    /** Image d'une communauté : recadrée au carré, 400 px. */
    public function enregistrerImageCommunaute(UploadedFile $fichier): string
    {
        return $this->enregistrerCarree($fichier, 'communautes');
    }

    private function enregistrerCarree(UploadedFile $fichier, string $dossier): string
    {
        $image = ImageManager::usingDriver(Driver::class)
            ->decode($fichier->getRealPath())
            ->orient()
            ->cover(400, 400);

        $chemin = $dossier.'/'.Str::uuid7()->toString().'.webp';
        Storage::disk('public')->put($chemin, (string) $image->encode(new WebpEncoder(quality: 82, strip: true)));

        return $chemin;
    }

    /** Couverture reçue d'un service externe (contenu binaire). */
    public function enregistrerCouvertureDepuisContenu(string $contenu): string
    {
        return $this->enregistrer($contenu, 'couvertures', 600, 900);
    }

    public function supprimer(?string $chemin): void
    {
        if ($chemin !== null) {
            Storage::disk('public')->delete($chemin);
        }
    }

    private function enregistrer(UploadedFile|string $source, string $dossier, int $largeurMax, int $hauteurMax): string
    {
        $image = ImageManager::usingDriver(Driver::class)
            ->decode($source instanceof UploadedFile ? $source->getRealPath() : $source)
            ->orient()
            ->scaleDown($largeurMax, $hauteurMax);

        $chemin = $dossier.'/'.Str::uuid7()->toString().'.webp';

        Storage::disk('public')->put($chemin, (string) $image->encode(new WebpEncoder(quality: 82, strip: true)));

        return $chemin;
    }
}
