<?php

namespace App\Http\Resources;

use App\Models\BookPriceHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BookPriceHistory
 */
class BookPriceHistoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'price' => $this->price,
            'recorded_at' => $this->recorded_at->toIso8601ZuluString(),
            'scrape_run_id' => $this->scrape_run_id,
        ];
    }
}
