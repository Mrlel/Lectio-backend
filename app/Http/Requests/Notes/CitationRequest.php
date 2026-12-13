<?php

namespace App\Http\Requests\Notes;

use App\Models\Citation;
use Illuminate\Foundation\Http\FormRequest;

class CitationRequest extends FormRequest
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
            'texte' => [$requis, 'string', 'min:1', 'max:'.Citation::LONGUEUR_MAX],
            // Facultative à la création : déduite des auteurs du livre à défaut.
            'attribution' => [$this->isMethod('POST') ? 'nullable' : 'sometimes', 'string', 'max:200'],
            'commentaire' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...$this->libellesCommuns(), 'texte' => 'citation'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->messagesCommuns(),
            'texte.max' => 'Une citation se limite à '.Citation::LONGUEUR_MAX.' caractères : gardez un extrait court, pas un passage entier.',
        ];
    }
}
