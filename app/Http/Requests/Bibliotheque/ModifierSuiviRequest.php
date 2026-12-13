<?php

namespace App\Http\Requests\Bibliotheque;

use Illuminate\Foundation\Http\FormRequest;

class ModifierSuiviRequest extends FormRequest
{
    use ReglesLivre;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->reglesSuivi(partiel: true);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->libellesLivre();
    }
}
