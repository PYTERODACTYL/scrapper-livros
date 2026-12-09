<?php

namespace App\Models;

use Database\Factories\BookFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['upc', 'url', 'title', 'price', 'currency', 'stock', 'rating', 'category_id', 'last_scraped_at'])]
class Book extends Model
{
    /** @use HasFactory<BookFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'stock' => 'integer',
            'rating' => 'integer',
            'last_scraped_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<BookPriceHistory, $this>
     */
    public function priceHistories(): HasMany
    {
        return $this->hasMany(BookPriceHistory::class);
    }

    /**
     * Filtros da listagem. Chaves ausentes são ignoradas; limites de preço e avaliação são inclusivos.
     *
     * @param  array{category?: string, min_price?: string, max_price?: string, min_rating?: int|string}  $filters
     */
    #[Scope]
    protected function filter(Builder $query, array $filters): void
    {
        // isset, e não when($valor): max_price=0 é um filtro válido e não pode ser ignorado.
        $query
            ->when(isset($filters['category']), fn (Builder $q) => $q->whereRelation('category', 'slug', $filters['category']))
            ->when(isset($filters['min_price']), fn (Builder $q) => $q->where('price', '>=', $filters['min_price']))
            ->when(isset($filters['max_price']), fn (Builder $q) => $q->where('price', '<=', $filters['max_price']))
            ->when(isset($filters['min_rating']), fn (Builder $q) => $q->where('rating', '>=', $filters['min_rating']));
    }
}
