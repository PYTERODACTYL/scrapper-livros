<?php

namespace App\Scraping;

/**
 * Livro como lido do site, antes de ir para o banco.
 */
final readonly class BookData
{
    public function __construct(
        public string $upc,
        public string $title,
        public string $price, // string com 2 casas ("51.77"): dinheiro nunca em float
        public int $stock,
        public int $rating,
        public string $category,
        public string $url,
    ) {}
}
