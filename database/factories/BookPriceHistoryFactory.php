<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\BookPriceHistory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookPriceHistory>
 */
class BookPriceHistoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'book_id' => Book::factory(),
            'price' => sprintf('%d.%02d', fake()->numberBetween(10, 59), fake()->numberBetween(0, 99)),
            'scrape_run_id' => null,
            'recorded_at' => now(),
        ];
    }
}
