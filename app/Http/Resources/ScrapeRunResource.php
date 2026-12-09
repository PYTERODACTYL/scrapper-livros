<?php

namespace App\Http\Resources;

use App\Models\ScrapeRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ScrapeRun
 */
class ScrapeRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'progress' => [
                'total_pages' => $this->total_pages,
                'processed_pages' => $this->processed_pages,
                'percent' => $this->total_pages ? intdiv($this->processed_pages * 100, $this->total_pages) : 0,
            ],
            'stats' => [
                'created' => $this->books_created,
                'updated' => $this->books_updated,
                'unchanged' => $this->books_unchanged,
                'failed' => $this->books_failed,
            ],
            'started_at' => $this->started_at?->toIso8601ZuluString(),
            'finished_at' => $this->finished_at?->toIso8601ZuluString(),
            'error' => $this->error_message,
            'links' => [
                'self' => route('scrape.show', $this->resource, absolute: false),
            ],
        ];
    }
}
