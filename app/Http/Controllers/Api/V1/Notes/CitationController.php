<?php

namespace App\Http\Controllers\Api\V1\Notes;

use App\Enums\RoleAuteur;
use App\Http\Requests\Notes\CitationRequest;
use App\Http\Resources\CitationResource;
use App\Models\Auteur;
use App\Models\Citation;
use App\Models\Livre;
use App\Models\NoteLecture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Citations courtes, toujours attribuées (auteurs du livre par défaut).
 *
 * @extends ContenuPartageableController<Citation>
 */
class CitationController extends ContenuPartageableController
{
    protected function requeteModele(): Builder
    {
        return Citation::query();
    }

    protected function nouveau(): Citation
    {
        return new Citation;
    }

    protected function ressource(NoteLecture|Citation $contenu): JsonResource
    {
        return new CitationResource($contenu);
    }

    protected function collection(LengthAwarePaginator|Collection $contenus): AnonymousResourceCollection
    {
        return CitationResource::collection($contenus);
    }

    protected function classeRequete(): string
    {
        return CitationRequest::class;
    }

    protected function colonnesRecherche(): array
    {
        return ['citations.texte', 'citations.attribution', 'citations.commentaire'];
    }

    protected function remplir(NoteLecture|Citation $contenu, array $donnees, bool $creation): void
    {
        $contenu->fill(Arr::only($donnees, ['texte', 'attribution', 'page', 'commentaire']));

        if (trim((string) $contenu->getAttribute('attribution')) === '') {
            $attribution = $this->auteursDuLivre($contenu->livre_id);

            if ($attribution === '') {
                throw ValidationException::withMessages(['attribution' => 'Indiquez l’auteur de la citation.']);
            }
            $contenu->attribution = $attribution;
        }
    }

    private function auteursDuLivre(string $livreId): string
    {
        $livre = Livre::withTrashed()->with('auteurs')->find($livreId);
        $auteurs = $livre?->auteurs->filter(fn (Auteur $auteur) => ($auteur->pivot->role ?? null) === RoleAuteur::Auteur->value) ?? collect();

        return $auteurs->pluck('nom_complet')->implode(', ');
    }
}
