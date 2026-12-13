<?php

namespace App\Actions\Communautes;

use App\Enums\RoleCommunaute;
use App\Enums\StatutCommunaute;
use App\Enums\StatutMembre;
use App\Models\Communaute;
use App\Models\MembreCommunaute;
use App\Models\ParametresCommunaute;
use App\Models\Role;
use App\Models\User;
use App\Services\Journaliseur;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Crée une communauté, ses paramètres et l'adhésion de son propriétaire,
 * dans une seule transaction.
 */
class CreerCommunaute
{
    public function __construct(private readonly Journaliseur $journal) {}

    /**
     * @param  array{nom: string, description?: string|null, visibilite: string, mode_adhesion?: string|null}  $donnees
     */
    public function executer(User $proprietaire, array $donnees): Communaute
    {
        return DB::transaction(function () use ($proprietaire, $donnees) {
            $communaute = new Communaute([
                'nom' => $donnees['nom'],
                'description' => $donnees['description'] ?? null,
                'visibilite' => $donnees['visibilite'],
            ]);
            $communaute->forceFill([
                'slug' => $this->slugUnique($donnees['nom']),
                'statut' => StatutCommunaute::Active,
                'proprietaire_id' => $proprietaire->id,
                'nombre_membres' => 1,
            ])->save();

            $parametres = new ParametresCommunaute([
                'mode_adhesion' => $donnees['mode_adhesion'] ?? 'sur_demande',
            ]);
            $parametres->forceFill(['communaute_id' => $communaute->id])->save();

            $adhesion = new MembreCommunaute;
            $adhesion->forceFill([
                'communaute_id' => $communaute->id,
                'user_id' => $proprietaire->id,
                'role_id' => Role::idPour(RoleCommunaute::Proprietaire),
                'statut' => StatutMembre::Actif,
                'rejoint_le' => now(),
            ])->save();

            $this->journal->enregistrer('communaute.creee', $communaute, [
                'visibilite' => $communaute->visibilite->value,
            ], $communaute->id, $proprietaire);

            return $communaute;
        });
    }

    private function slugUnique(string $nom): string
    {
        $base = Str::limit(Str::slug($nom), 120, '') ?: 'communaute';
        $slug = $base;

        while (Communaute::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(5));
        }

        return $slug;
    }
}
