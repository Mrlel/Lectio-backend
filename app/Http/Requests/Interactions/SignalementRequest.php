<?php

namespace App\Http\Requests\Interactions;

use App\Enums\MotifSignalement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SignalementRequest extends FormRequest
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
            'motif' => ['required', Rule::enum(MotifSignalement::class)],
            'details' => ['nullable', 'string', 'max:1000', 'required_if:motif,autre'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['details.required_if' => 'Précisez la raison du signalement.'];
    }

    public function motif(): MotifSignalement
    {
        return MotifSignalement::from($this->string('motif')->toString());
    }

    public function details(): ?string
    {
        $details = trim($this->string('details')->toString());

        return $details === '' ? null : $details;
    }
}
