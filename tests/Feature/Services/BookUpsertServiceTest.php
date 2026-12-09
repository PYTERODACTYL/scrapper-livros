<?php

use App\Models\Book;
use App\Models\BookPriceHistory;
use App\Models\Category;
use App\Models\ScrapeRun;
use App\Scraping\BookData;
use App\Services\BookUpsertService;

function bookData(array $overrides = []): BookData
{
    return new BookData(...array_merge([
        'upc' => 'a897fe39b1053632',
        'title' => 'A Light in the Attic',
        'price' => '51.77',
        'stock' => 22,
        'rating' => 3,
        'category' => 'Poetry',
        'url' => 'https://books.toscrape.com/catalogue/a-light-in-the-attic_1000/index.html',
    ], $overrides));
}

beforeEach(function () {
    $this->upserter = app(BookUpsertService::class);
    $this->run = ScrapeRun::factory()->create();
});

it('creates a new book with its first price in the history', function () {
    $this->upserter->upsert(bookData(), $this->run);

    $book = Book::sole();
    $history = $book->priceHistories()->sole();

    expect($book)
        ->upc->toBe('a897fe39b1053632')
        ->price->toBe('51.77')
        ->stock->toBe(22)
        ->rating->toBe(3)
        ->and($book->category->slug)->toBe('poetry')
        ->and($history->price)->toBe('51.77')
        ->and($history->scrape_run_id)->toBe($this->run->id)
        ->and($this->run->fresh())->books_created->toBe(1);
});

it('does not duplicate a book scraped twice and only refreshes last_scraped_at', function () {
    $this->upserter->upsert(bookData(), $this->run);
    $firstScrapedAt = Book::sole()->last_scraped_at;

    $this->travel(1)->hours();
    $this->upserter->upsert(bookData(), $this->run);

    expect(Book::sole()->last_scraped_at->isAfter($firstScrapedAt))->toBeTrue()
        ->and(BookPriceHistory::count())->toBe(1)
        ->and($this->run->fresh())
        ->books_created->toBe(1)
        ->books_unchanged->toBe(1)
        ->books_updated->toBe(0);
});

it('updates the price and records the change in the history', function () {
    $this->upserter->upsert(bookData(['price' => '51.77']), $this->run);
    $this->upserter->upsert(bookData(['price' => '45.00']), $this->run);

    $book = Book::sole();

    expect($book->price)->toBe('45.00')
        ->and($book->priceHistories()->orderBy('id')->pluck('price')->all())->toBe(['51.77', '45.00'])
        ->and($this->run->fresh())
        ->books_created->toBe(1)
        ->books_updated->toBe(1);
});

it('updates other fields without adding to the price history', function () {
    $this->upserter->upsert(bookData(), $this->run);
    $this->upserter->upsert(bookData(['stock' => 21, 'rating' => 4]), $this->run);

    expect(Book::sole())
        ->stock->toBe(21)
        ->rating->toBe(4)
        ->and(BookPriceHistory::count())->toBe(1)
        ->and($this->run->fresh())
        ->books_updated->toBe(1)
        ->books_unchanged->toBe(0);
});

it('links the book to the synced category instead of creating another one', function () {
    $poetry = Category::factory()->create(['name' => 'Poetry', 'slug' => 'poetry']);

    $this->upserter->upsert(bookData(['category' => 'Poetry']), $this->run);

    expect(Book::sole()->category_id)->toBe($poetry->id)
        ->and(Category::count())->toBe(1);
});
