<?php

namespace App\Http\Requests\Communautes;

use App\Enums\ModeAdhesion;
use App\Enums\VisibiliteCommunaute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreerCommunauteRequest extends FormRequest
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
        return [
            'nom' => ['required', 'string', 'min:3', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'visibilite' => ['required', Rule::enum(VisibiliteCommunaute::class)],
            'mode_adhesion' => ['nullable', Rule::enum(ModeAdhesion::class)],
        ];
    }
}
