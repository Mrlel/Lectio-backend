<?php

namespace App\Http\Requests\Bibliotheque;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Dépôt du fichier d'un livre : un PDF (type et signature « %PDF- »
 * vérifiés), dans la limite de taille configurée.
 */
class FichierLivreRequest extends FormRequest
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
            'fichier' => ['bail', 'required', 'file', 'mimetypes:application/pdf', 'max:'.(int) config('lectio.fichiers_livres.taille_max_ko'),
                function (string $attribut, mixed $valeur, Closure $echec) {
                    if (! $valeur instanceof UploadedFile) {
                        return;
                    }
                    $flux = @fopen($valeur->getRealPath(), 'rb');
                    $entete = $flux !== false ? (string) fread($flux, 1024) : '';
                    if ($flux !== false) {
                        fclose($flux);
                    }
                    if (! str_contains($entete, '%PDF-')) {
                        $echec('Ce fichier n’est pas un PDF valide.');
                    }
                }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $mo = intdiv((int) config('lectio.fichiers_livres.taille_max_ko'), 1024);

        return [
            // Fichier refusé par PHP (upload_max_filesize) avant d'arriver à Laravel.
            'fichier.uploaded' => 'Le fichier n’a pas pu être reçu : il dépasse la taille acceptée par le serveur.',
            'fichier.required' => 'Choisissez le fichier PDF du livre.',
            'fichier.mimetypes' => 'Seuls les fichiers PDF sont acceptés.',
            'fichier.max' => "Le fichier dépasse {$mo} Mo.",
        ];
    }
}
