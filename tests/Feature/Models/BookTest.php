<?php

use App\Models\Book;
use App\Models\BookPriceHistory;
use App\Models\Category;

it('keeps the price as a two-decimal string', function () {
    $book = Book::factory()->create(['price' => '51.7']);

    expect($book->fresh()->price)->toBe('51.70');
});

it('filters by category, price range and minimum rating with inclusive bounds', function () {
    $poetry = Category::factory()->create(['slug' => 'poetry']);

    $atMaxPrice = Book::factory()->for($poetry)->create(['price' => '60.00', 'rating' => 3]);
    $atMinPrice = Book::factory()->for($poetry)->create(['price' => '20.00', 'rating' => 5]);
    Book::factory()->for($poetry)->create(['price' => '60.01', 'rating' => 5]);
    Book::factory()->for($poetry)->create(['price' => '19.99', 'rating' => 5]);
    Book::factory()->for($poetry)->create(['price' => '40.00', 'rating' => 2]);
    Book::factory()->create(['price' => '40.00', 'rating' => 5]);

    $ids = Book::filter([
        'category' => 'poetry',
        'min_price' => '20',
        'max_price' => '60',
        'min_rating' => '3',
    ])->orderBy('id')->pluck('id');

    expect($ids->all())->toBe([$atMaxPrice->id, $atMinPrice->id]);
});

it('ignores filters that were not given', function () {
    Book::factory()->count(3)->create();

    expect(Book::filter([])->count())->toBe(3);
});

it('deletes the price history together with the book', function () {
    $book = Book::factory()->has(BookPriceHistory::factory()->count(2), 'priceHistories')->create();

    $book->delete();

    expect(BookPriceHistory::count())->toBe(0);
});
