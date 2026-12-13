<?php

namespace App\Http\Controllers\Api\V1\Notes;

use App\Enums\TypeNote;
use App\Http\Requests\Notes\NoteRequest;
use App\Http\Resources\NoteResource;
use App\Models\Citation;
use App\Models\NoteLecture;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Notes de lecture (idées principales, passages, réflexions, questions, critiques).
 *
 * @extends ContenuPartageableController<NoteLecture>
 */
class NoteController extends ContenuPartageableController
{
    protected function requeteModele(): Builder
    {
        return NoteLecture::query();
    }

    protected function nouveau(): NoteLecture
    {
        return new NoteLecture;
    }

    protected function ressource(NoteLecture|Citation $contenu): JsonResource
    {
        return new NoteResource($contenu);
    }

    protected function collection(LengthAwarePaginator|Collection $contenus): AnonymousResourceCollection
    {
        return NoteResource::collection($contenus);
    }

    protected function classeRequete(): string
    {
        return NoteRequest::class;
    }

    protected function colonnesRecherche(): array
    {
        return ['notes_lecture.titre', 'notes_lecture.contenu'];
    }

    protected function relations(): array
    {
        return [...self::RELATIONS, 'categorie'];
    }

    protected function reglesFiltres(): array
    {
        return [
            'type' => ['nullable', Rule::enum(TypeNote::class)],
            // Une catégorie, ou « aucune » pour les notes non classées.
            'categorie' => ['nullable', 'string', 'max:36'],
        ];
    }

    protected function filtrer(Request $request, Builder $requete): void
    {
        $requete
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')->value()))
            ->when($request->filled('categorie'), fn ($q) => $request->string('categorie')->value() === 'aucune'
                ? $q->whereNull('categorie_note_id')
                : $q->where('categorie_note_id', $request->string('categorie')->value()));
    }

    protected function remplir(NoteLecture|Citation $contenu, array $donnees, bool $creation): void
    {
        $contenu->fill(Arr::only($donnees, ['type', 'titre', 'contenu', 'page']));

        if (array_key_exists('categorie_note_id', $donnees)) {
            $contenu->forceFill(['categorie_note_id' => $donnees['categorie_note_id']]);
        }
    }
}
