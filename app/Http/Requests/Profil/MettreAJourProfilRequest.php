<?php

namespace App\Http\Requests\Profil;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MettreAJourProfilRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $utilisateur */
        $utilisateur = $this->user();

        return [
            'nom' => ['sometimes', 'required', 'string', 'min:2', 'max:100'],
            'pseudo' => ['sometimes', 'required', 'string', 'min:3', 'max:40', 'regex:/^[\pL\pN_.-]+$/u', Rule::unique(User::class)->ignore($utilisateur->id)],
            'email' => ['sometimes', 'required', 'string', 'email:rfc', 'max:191', Rule::unique(User::class)->ignore($utilisateur->id)],
            'biographie' => ['sometimes', 'nullable', 'string', 'max:500'],
            'langue' => ['sometimes', 'required', Rule::in(['fr', 'en'])],
            'fuseau_horaire' => ['sometimes', 'required', 'timezone:all'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pseudo.regex' => 'Le pseudo ne peut contenir que des lettres, des chiffres, des points, des tirets et des tirets bas.',
        ];
    }
}
