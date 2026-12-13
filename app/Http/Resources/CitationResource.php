<?php

namespace App\Http\Resources;

use App\Models\Citation;
use Illuminate\Http\Request;

/**
 * @property Citation $resource
 */
class CitationResource extends ContenuPartageableResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...$this->communs($request),
            'texte' => $this->resource->texte,
            'attribution' => $this->resource->attribution,
            'commentaire' => $this->resource->commentaire,
        ];
    }
}
