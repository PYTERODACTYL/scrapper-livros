<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Book>
 */
class BookFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = rtrim(fake()->unique()->sentence(3), '.');

        return [
            'upc' => fake()->unique()->regexify('[a-f0-9]{16}'),
            'url' => 'https://books.toscrape.com/catalogue/'.Str::slug($title).'_'.fake()->unique()->numberBetween(1, 99999).'/index.html',
            'title' => $title,
            // Montado como string ("10.00" a "59.99"): dinheiro nunca passa por float.
            'price' => sprintf('%d.%02d', fake()->numberBetween(10, 59), fake()->numberBetween(0, 99)),
            'currency' => 'GBP',
            'stock' => fake()->numberBetween(0, 22),
            'rating' => fake()->numberBetween(1, 5),
            'category_id' => Category::factory(),
            'last_scraped_at' => now(),
        ];
    }
}
