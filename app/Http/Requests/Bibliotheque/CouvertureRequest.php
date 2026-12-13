<?php

namespace App\Http\Requests\Bibliotheque;

use Illuminate\Foundation\Http\FormRequest;

/** Couverture : JPEG, PNG ou WebP (jamais SVG), 2 Mo et 6 000 px au maximum. */
class CouvertureRequest extends FormRequest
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
            'couverture' => [
                'required', 'file', 'max:2048',
                'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp',
                'dimensions:min_width=100,min_height=100,max_width=6000,max_height=6000',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['couverture' => 'couverture'];
    }
}
