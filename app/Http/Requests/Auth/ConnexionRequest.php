<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;

class ConnexionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Vérifie les identifiants et renvoie l'utilisateur correspondant.
     *
     * La vérification dure toujours au moins le même temps (Timebox), que
     * l'adresse existe ou non : la durée de réponse ne révèle pas les comptes
     * inscrits. Le message d'échec ne précise pas lequel des champs est faux.
     *
     * @throws ValidationException
     */
    public function authentifier(): User
    {
        /** @var User */
        return (new Timebox)->call(function (Timebox $timebox): User {
            $email = (string) $this->input('email');
            $motDePasse = (string) $this->input('password');

            $utilisateur = User::query()->where('email', $email)->first();

            if ($utilisateur === null || ! Hash::check($motDePasse, $utilisateur->password)) {
                event(new Failed('web', $utilisateur, ['email' => $email, 'password' => $motDePasse]));

                throw ValidationException::withMessages(['email' => __('auth.failed')]);
            }

            if ($utilisateur->estSuspendu()) {
                throw ValidationException::withMessages([
                    'email' => 'Ce compte est suspendu. Contactez l’équipe Lectorum pour plus d’informations.',
                ]);
            }

            $timebox->returnEarly();

            return $utilisateur;
        }, (int) config('auth.timebox_duration', 200000));
    }
}
