<?php

use App\Models\Book;
use App\Models\BookPriceHistory;
use App\Models\Category;
use App\Models\ScrapeRun;

/**
 * Catálogo pequeno e conhecido para os filtros:
 *   Poetry: A (51.77, 3 estrelas), B (19.99, 5 estrelas)
 *   Travel: C (30.00, 1 estrela),  D (60.00, 4 estrelas)
 */
function seedCatalogue(): void
{
    $poetry = Category::factory()->create(['name' => 'Poetry', 'slug' => 'poetry']);
    $travel = Category::factory()->create(['name' => 'Travel', 'slug' => 'travel']);

    Book::factory()->for($poetry)->create(['title' => 'A', 'price' => '51.77', 'rating' => 3]);
    Book::factory()->for($poetry)->create(['title' => 'B', 'price' => '19.99', 'rating' => 5]);
    Book::factory()->for($travel)->create(['title' => 'C', 'price' => '30.00', 'rating' => 1]);
    Book::factory()->for($travel)->create(['title' => 'D', 'price' => '60.00', 'rating' => 4]);
}

it('lists books with their category, paginated', function () {
    $poetry = Category::factory()->create(['name' => 'Poetry', 'slug' => 'poetry']);
    $book = Book::factory()->for($poetry)->create([
        'upc' => 'a897fe39b1053632',
        'title' => 'A Light in the Attic',
        'price' => '51.77',
        'stock' => 22,
        'rating' => 3,
        'url' => 'https://books.toscrape.com/catalogue/a-light-in-the-attic_1000/index.html',
        'last_scraped_at' => '2026-12-10 14:03:11',
    ]);
    Book::factory()->count(2)->for($poetry)->create();

    $this->getJson('/books?per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0', [
            'id' => $book->id,
            'upc' => 'a897fe39b1053632',
            'title' => 'A Light in the Attic',
            'price' => '51.77',
            'currency' => 'GBP',
            'stock' => 22,
            'rating' => 3,
            'category' => ['id' => $poetry->id, 'name' => 'Poetry', 'slug' => 'poetry'],
            'url' => 'https://books.toscrape.com/catalogue/a-light-in-the-attic_1000/index.html',
            'last_scraped_at' => '2026-12-10T14:03:11Z',
        ])
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('links.prev', null);
});

it('paginates 20 books per page by default and keeps the filters in the links', function () {
    $poetry = Category::factory()->create(['slug' => 'poetry']);
    Book::factory()->count(25)->for($poetry)->create(['rating' => 5]);

    $this->getJson('/books')
        ->assertOk()
        ->assertJsonCount(20, 'data')
        ->assertJsonPath('meta.per_page', 20);

    $this->getJson('/books?min_rating=5&per_page=10&page=3')
        ->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('links.next', null)
        ->assertJsonPath('links.prev', fn (string $prev) => str_contains($prev, 'min_rating=5') && str_contains($prev, 'per_page=10'));
});

it('filters the list', function (array $query, array $titles) {
    seedCatalogue();

    $response = $this->getJson('/books?'.http_build_query($query))->assertOk();

    expect(collect($response->json('data'))->pluck('title')->all())->toBe($titles);
})->with([
    'by category' => [['category' => 'poetry'], ['A', 'B']],
    'by minimum price (inclusive)' => [['min_price' => '30'], ['A', 'C', 'D']],
    'by maximum price alone (inclusive)' => [['max_price' => '30'], ['B', 'C']],
    'by price range with cents' => [['min_price' => '20', 'max_price' => '55.50'], ['A', 'C']],
    'by minimum rating' => [['min_rating' => '4'], ['B', 'D']],
    'by everything at once' => [['category' => 'poetry', 'min_price' => '20', 'max_price' => '60', 'min_rating' => '3'], ['A']],
]);

it('rejects invalid filters with 422', function (array $query, string $field) {
    Category::factory()->create(['slug' => 'poetry']);

    $this->getJson('/books?'.http_build_query($query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown category' => [['category' => 'cooking'], 'category'],
    'non-numeric price' => [['min_price' => 'abc'], 'min_price'],
    'negative price' => [['min_price' => '-1'], 'min_price'],
    'price with three decimals' => [['max_price' => '10.999'], 'max_price'],
    'max price below min price' => [['min_price' => '30', 'max_price' => '20'], 'max_price'],
    'rating below 1' => [['min_rating' => '0'], 'min_rating'],
    'rating above 5' => [['min_rating' => '6'], 'min_rating'],
    'per_page above 100' => [['per_page' => '101'], 'per_page'],
    'per_page zero' => [['per_page' => '0'], 'per_page'],
]);

it('answers validation errors in json even without asking for json', function () {
    $this->get('/books?min_rating=9')
        ->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonValidationErrors('min_rating');
});

it('shows a book', function () {
    $book = Book::factory()->create();

    $this->getJson("/books/{$book->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $book->id)
        ->assertJsonPath('data.upc', $book->upc)
        ->assertJsonPath('data.price', $book->price)
        ->assertJsonPath('data.category.slug', $book->category->slug);
});

it('lists the price history of a book in chronological order', function () {
    $book = Book::factory()->create(['price' => '45.00']);
    $run = ScrapeRun::factory()->create();

    // Inseridos fora de ordem para provar a ordenação por recorded_at.
    BookPriceHistory::factory()->for($book)->create(['price' => '45.00', 'recorded_at' => '2026-12-11 10:00:00', 'scrape_run_id' => $run->id]);
    BookPriceHistory::factory()->for($book)->create(['price' => '51.77', 'recorded_at' => '2026-12-10 14:03:11']);
    BookPriceHistory::factory()->create();

    $this->getJson("/books/{$book->id}/price-history")
        ->assertOk()
        ->assertExactJson(['data' => [
            ['price' => '51.77', 'recorded_at' => '2026-12-10T14:03:11Z', 'scrape_run_id' => null],
            ['price' => '45.00', 'recorded_at' => '2026-12-11T10:00:00Z', 'scrape_run_id' => $run->id],
        ]]);
});

it('returns 404 in json, without internal details, for an unknown book', function (string $path) {
    $this->get($path)
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson(['message' => 'Resource not found.']);
})->with([
    'id that does not exist' => '/books/999',
    'id that is not a number' => '/books/abc',
    'history of a book that does not exist' => '/books/999/price-history',
]);
