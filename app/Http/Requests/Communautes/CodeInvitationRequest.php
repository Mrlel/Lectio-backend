<?php

namespace App\Http\Requests\Communautes;

use App\Services\CodesInvitation;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class CodeInvitationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['bail', 'required', 'string', 'max:40', function (string $attribut, mixed $valeur, Closure $echec) {
                if (! app(CodesInvitation::class)->estBienForme((string) $valeur)) {
                    $echec('Un code d’invitation compte 12 caractères, par exemple K7QM-2XRD-H9WB.');
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['code.required' => 'Saisissez le code d’invitation.'];
    }

    public function code(): string
    {
        return (string) $this->validated('code');
    }
}
