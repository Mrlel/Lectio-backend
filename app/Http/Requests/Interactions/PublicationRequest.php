<?php

namespace App\Http\Requests\Interactions;

use App\Enums\TypePublication;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Création : type, texte et éléments rattachés. Modification : seuls le
 * texte et l'appréciation d'un avis changent. L'espace (communauté ou
 * public) vient toujours de l'URL, jamais du corps de la requête.
 */
class PublicationRequest extends FormRequest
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
        if (! $this->isMethod('POST')) {
            return [
                'contenu' => ['sometimes', 'required', 'string', 'max:10000'],
                'appreciation' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
            ];
        }

        return [
            'type' => ['required', Rule::enum(TypePublication::class)],
            'contenu' => ['required', 'string', 'max:10000'],
            'livre_id' => ['nullable', 'uuid'],
            'note_lecture_id' => ['nullable', 'uuid', 'required_if:type,note'],
            'citation_id' => ['nullable', 'uuid', 'required_if:type,citation'],
            'appreciation' => ['nullable', 'integer', 'between:1,5', 'required_if:type,avis'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'contenu' => 'texte',
            'livre_id' => 'livre',
            'note_lecture_id' => 'note',
            'citation_id' => 'citation',
            'appreciation' => 'appréciation',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'appreciation.required_if' => 'Donnez une note de 1 à 5 étoiles à votre avis.',
            'note_lecture_id.required_if' => 'Choisissez la note à partager.',
            'citation_id.required_if' => 'Choisissez la citation à partager.',
        ];
    }
}
