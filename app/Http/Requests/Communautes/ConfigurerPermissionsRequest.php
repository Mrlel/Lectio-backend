<?php

namespace App\Http\Requests\Communautes;

use App\Enums\PermissionCommunaute;
use App\Enums\RoleCommunaute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Matrice { rôle: { code_permission: booléen } }.
 *
 * Les codes de permission contiennent des points (« membres.exclure ») que le
 * validateur de Laravel interprète comme des chemins : les clés sont donc
 * contrôlées explicitement dans after().
 */
class ConfigurerPermissionsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $roles = array_map(fn (RoleCommunaute $role) => $role->value, RoleCommunaute::attribuables());

        $regles = ['permissions' => ['required', 'array:'.implode(',', $roles)]];

        foreach ($roles as $role) {
            $regles["permissions.{$role}"] = ['sometimes', 'array'];
        }

        return $regles;
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validateur) {
            $codes = array_map(fn (PermissionCommunaute $p) => $p->value, PermissionCommunaute::cases());

            foreach ((array) $this->input('permissions', []) as $role => $permissions) {
                foreach ((array) $permissions as $code => $valeur) {
                    if (! in_array($code, $codes, true)) {
                        $validateur->errors()->add("permissions.{$role}", "La permission « {$code} » est inconnue.");
                    } elseif (! is_bool($valeur)) {
                        $validateur->errors()->add("permissions.{$role}", "La valeur de « {$code} » doit être vraie ou fausse.");
                    }
                }
            }
        }];
    }

    /**
     * @return array<string, array<string, bool>>
     */
    public function matrice(): array
    {
        /** @var array<string, array<string, bool>> $matrice */
        $matrice = (array) $this->input('permissions', []);

        return $matrice;
    }
}
