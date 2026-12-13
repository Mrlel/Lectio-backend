<?php

namespace App\Actions\Communautes;

use App\Enums\RoleCommunaute;
use App\Models\Communaute;
use App\Models\MembreCommunaute;
use App\Models\Role;
use App\Services\Journaliseur;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Transfère la propriété à un autre membre actif ; l'ancien propriétaire
 * devient administrateur. Opération verrouillée et transactionnelle.
 */
class TransfererPropriete
{
    public function __construct(private readonly Journaliseur $journal) {}

    public function executer(Communaute $communaute, MembreCommunaute $proprietaire, MembreCommunaute $nouveau): void
    {
        if ($nouveau->id === $proprietaire->id || ! $nouveau->estActif()) {
            throw ValidationException::withMessages([
                'membre_id' => 'Choisissez un autre membre actif de la communauté.',
            ]);
        }

        DB::transaction(function () use ($communaute, $proprietaire, $nouveau) {
            $communaute = Communaute::query()->lockForUpdate()->findOrFail($communaute->id);

            $proprietaire->forceFill(['role_id' => Role::idPour(RoleCommunaute::Administrateur)])->save();
            $nouveau->forceFill(['role_id' => Role::idPour(RoleCommunaute::Proprietaire)])->save();
            $communaute->forceFill(['proprietaire_id' => $nouveau->user_id])->save();

            $this->journal->enregistrer('communaute.propriete_transferee', $communaute, [
                'nouveau_proprietaire' => $nouveau->user_id,
            ], $communaute->id);
        });
    }
}
