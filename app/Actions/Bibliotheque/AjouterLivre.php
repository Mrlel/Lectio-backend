<?php

namespace App\Actions\Bibliotheque;

use App\Jobs\RecupererCouverture;
use App\Models\Livre;
use App\Models\LivreBibliotheque;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ajoute un livre à la bibliothèque personnelle : soit une fiche existante du
 * catalogue, soit une nouvelle fiche. Une fiche portant le même ISBN est
 * réutilisée plutôt que dupliquée.
 */
class AjouterLivre
{
    public function __construct(
        private readonly EnregistrerFicheLivre $fiches,
        private readonly AppliquerSuiviLecture $suivi,
    ) {}

    /**
     * @param  array<string, mixed>  $donnees  livre_id, ou livre (fiche) ; plus les champs de suivi
     */
    public function executer(User $utilisateur, array $donnees): LivreBibliotheque
    {
        return DB::transaction(function () use ($utilisateur, $donnees) {
            $livre = $this->livre($utilisateur, $donnees);

            if ($utilisateur->bibliotheque()->where('livre_id', $livre->id)->exists()) {
                throw $this->dejaPresent();
            }

            $entree = new LivreBibliotheque;
            $entree->forceFill(['user_id' => $utilisateur->id, 'livre_id' => $livre->id]);
            $entree->setRelation('livre', $livre);
            $this->suivi->appliquer($entree, $donnees);

            try {
                $entree->save();
            } catch (UniqueConstraintViolationException) {
                throw $this->dejaPresent();
            }

            if ($livre->couverture_chemin === null && $livre->isbn_13 !== null) {
                RecupererCouverture::dispatch($livre->id)->afterCommit();
            }

            return $entree;
        });
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function livre(User $utilisateur, array $donnees): Livre
    {
        if (isset($donnees['livre_id'])) {
            return Livre::query()->findOrFail($donnees['livre_id']);
        }

        /** @var array{isbn?: string|null} $fiche */
        $fiche = $donnees['livre'];

        return $this->fiches->trouverParIsbn($fiche['isbn'] ?? null)
            ?? $this->fiches->creer($utilisateur, $fiche);
    }

    private function dejaPresent(): ValidationException
    {
        return ValidationException::withMessages([
            'livre_id' => 'Ce livre figure déjà dans votre bibliothèque.',
        ]);
    }
}
