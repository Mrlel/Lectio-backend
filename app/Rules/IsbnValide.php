<?php

namespace App\Rules;

use App\Services\Isbn;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** ISBN-10 ou ISBN-13 dont la clé de contrôle est correcte (tirets acceptés). */
class IsbnValide implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Isbn::estValide($value)) {
            $fail('L’ISBN saisi n’est pas valide : vérifiez ses 10 ou 13 chiffres.');
        }
    }
}
