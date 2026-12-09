<?php

namespace App\Http\Resources;

use App\Models\ScrapeRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resposta do POST /scrape (202 e 409): só o id, o status e onde acompanhar a coleta.
 * O progresso completo fica no ScrapeRunResource, do GET /scrape/{id}.
 *
 * @mixin ScrapeRun
 */
class ScrapeRunReferenceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'links' => [
                'self' => route('scrape.show', $this->resource, absolute: false),
            ],
        ];
    }
}
