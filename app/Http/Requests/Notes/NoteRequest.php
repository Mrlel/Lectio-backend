<?php

namespace App\Http\Requests\Notes;

use App\Enums\TypeNote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NoteRequest extends FormRequest
{
    use ReglesContenuPartageable;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $requis = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            ...$this->reglesCommunes(),
            'type' => [$requis, Rule::enum(TypeNote::class)],
            'titre' => ['sometimes', 'nullable', 'string', 'max:150'],
            'contenu' => [$requis, 'string', 'min:1', 'max:20000'],
            'categorie_note_id' => ['sometimes', 'nullable', 'uuid',
                Rule::exists('categories_notes', 'id')->where('user_id', $this->user()?->getAuthIdentifier())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...$this->libellesCommuns(), 'categorie_note_id' => 'catégorie', 'contenu' => 'contenu de la note'];
    }
}
