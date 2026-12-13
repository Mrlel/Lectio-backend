<?php

namespace App\Http\Requests\Communautes;

use Illuminate\Foundation\Http\FormRequest;

class ImageCommunauteRequest extends FormRequest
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
            'image' => [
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
            'image.max' => 'L’image dépasse 5 Mo.',
            'image.mimes' => 'Choisissez une image JPEG, PNG ou WebP.',
            'image.mimetypes' => 'Choisissez une image JPEG, PNG ou WebP.',
            'image.dimensions' => 'L’image doit mesurer au moins 100 × 100 pixels.',
            'image.uploaded' => 'L’image n’a pas pu être envoyée (5 Mo au maximum).',
        ];
    }
}
