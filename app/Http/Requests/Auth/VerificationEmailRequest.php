<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Le lien de vérification n'est valable que pour le compte connecté :
 * l'identifiant et l'empreinte de l'adresse doivent lui correspondre.
 * (La signature et l'expiration du lien sont contrôlées par le middleware `signed`.)
 */
class VerificationEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        $utilisateur = $this->user();

        if (! $utilisateur instanceof User) {
            return false;
        }

        return hash_equals((string) $utilisateur->getKey(), (string) $this->route('id'))
            && hash_equals(sha1($utilisateur->getEmailForVerification()), (string) $this->route('hash'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
