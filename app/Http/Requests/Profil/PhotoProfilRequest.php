<?php

namespace App\Http\Requests\Profil;

use Illuminate\Foundation\Http\FormRequest;

class PhotoProfilRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'photo' => [
                'required', 'file', 'max:5120',
                'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp',
                'dimensions:min_width=100,min_height=100,max_width=8000,max_height=8000',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.max' => 'La photo dépasse 5 Mo.',
            'photo.mimes' => 'Choisissez une image JPEG, PNG ou WebP.',
            'photo.mimetypes' => 'Choisissez une image JPEG, PNG ou WebP.',
            'photo.dimensions' => 'La photo doit mesurer au moins 100 × 100 pixels.',
            'photo.uploaded' => 'La photo n’a pas pu être envoyée (5 Mo au maximum).',
        ];
    }
}
