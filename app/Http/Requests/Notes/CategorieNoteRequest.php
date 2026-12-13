<?php

namespace App\Http\Requests\Notes;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CategorieNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $categorie = $this->route('categorie');

        return [
            'nom' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'min:1', 'max:60',
                Rule::unique('categories_notes', 'nom')
                    ->where('user_id', $this->user()?->getAuthIdentifier())
                    ->ignore(is_string($categorie) ? $categorie : null)],
            'couleur' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['nom.unique' => 'Vous avez déjà une catégorie de ce nom.'];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('nom'))) {
            $this->merge(['nom' => trim((string) preg_replace('/\s+/u', ' ', $this->input('nom')))]);
        }
    }
}
