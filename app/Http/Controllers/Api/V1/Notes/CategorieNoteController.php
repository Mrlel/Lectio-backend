<?php

namespace App\Http\Controllers\Api\V1\Notes;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notes\CategorieNoteRequest;
use App\Models\CategorieNote;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mes catégories de notes. Supprimer une catégorie conserve ses notes
 * (elles deviennent « non classées »).
 */
class CategorieNoteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $categories = $this->utilisateur($request)->categoriesNotes()
            ->withCount('notes')->orderBy('nom')->get();

        return response()->json(['data' => $categories->map(fn (CategorieNote $categorie) => $this->donnees($categorie))->values()]);
    }

    public function store(CategorieNoteRequest $request): JsonResponse
    {
        $categorie = new CategorieNote($request->validated());
        $categorie->forceFill(['user_id' => $this->utilisateur($request)->id])->save();
        $categorie->setAttribute('notes_count', 0);

        return response()->json(['data' => $this->donnees($categorie)], 201);
    }

    public function update(CategorieNoteRequest $request, string $categorie): JsonResponse
    {
        $modele = $this->utilisateur($request)->categoriesNotes()->findOrFail($categorie);
        $modele->update($request->validated());
        $modele->loadCount('notes');

        return response()->json(['data' => $this->donnees($modele)]);
    }

    public function destroy(Request $request, string $categorie): JsonResponse
    {
        $this->utilisateur($request)->categoriesNotes()->findOrFail($categorie)->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function donnees(CategorieNote $categorie): array
    {
        return [
            'id' => $categorie->id,
            'nom' => $categorie->nom,
            'couleur' => $categorie->couleur,
            'nombre_notes' => (int) $categorie->getAttribute('notes_count'),
        ];
    }

    private function utilisateur(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
