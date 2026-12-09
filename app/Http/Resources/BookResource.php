<?php

namespace App\Http\Resources;

use App\Models\Book;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Book
 */
class BookResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'upc' => $this->upc,
            'title' => $this->title,
            'price' => $this->price,
            'currency' => $this->currency,
            'stock' => $this->stock,
            'rating' => $this->rating,
            'category' => CategoryResource::make($this->whenLoaded('category')),
            'url' => $this->url,
            'last_scraped_at' => $this->last_scraped_at?->toIso8601ZuluString(),
        ];
    }
}
