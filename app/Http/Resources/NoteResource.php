<?php

namespace App\Http\Resources;

use App\Models\NoteLecture;
use Illuminate\Http\Request;

/**
 * @property NoteLecture $resource
 */
class NoteResource extends ContenuPartageableResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $note = $this->resource;
        $estAuteur = $note->user_id === $request->user()?->getAuthIdentifier();

        return [
            ...$this->communs($request),
            'type' => $note->type->value,
            'titre' => $note->titre,
            'contenu' => $note->contenu,
            'categorie' => $this->when($estAuteur, fn () => $note->categorie === null ? null : [
                'id' => $note->categorie->id,
                'nom' => $note->categorie->nom,
                'couleur' => $note->categorie->couleur,
            ]),
        ];
    }
}
