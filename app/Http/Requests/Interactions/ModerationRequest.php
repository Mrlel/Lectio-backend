<?php

namespace App\Http\Requests\Interactions;

use Illuminate\Foundation\Http\FormRequest;

/** Motif d'un masquage, ou décision sur un signalement. */
class ModerationRequest extends FormRequest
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
            'motif' => ['nullable', 'string', 'max:255'],
            'decision' => [$this->routeIs('*.signalements.traiter') ? 'required' : 'prohibited', 'in:masquer,rejeter'],
        ];
    }

    public function motif(): ?string
    {
        $motif = trim($this->string('motif')->toString());

        return $motif === '' ? null : $motif;
    }
}
