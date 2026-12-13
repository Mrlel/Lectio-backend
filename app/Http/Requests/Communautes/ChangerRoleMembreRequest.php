<?php

namespace App\Http\Requests\Communautes;

use App\Enums\RoleCommunaute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangerRoleMembreRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::in(array_map(fn (RoleCommunaute $role) => $role->value, RoleCommunaute::attribuables()))],
        ];
    }

    public function role(): RoleCommunaute
    {
        return RoleCommunaute::from((string) $this->validated('role'));
    }
}
