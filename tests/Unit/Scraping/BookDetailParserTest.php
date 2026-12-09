<?php

use App\Scraping\BookDetailParser;
use App\Scraping\ParsingException;

it('parses a book detail page', function () {
    $url = 'https://books.toscrape.com/catalogue/a-light-in-the-attic_1000/index.html';

    $book = (new BookDetailParser)->parse(file_get_contents(fixture('book-detail.html')), $url);

    expect($book->upc)->toBe('a897fe39b1053632')
        ->and($book->title)->toBe('A Light in the Attic')
        ->and($book->price)->toBe('51.77')
        ->and($book->stock)->toBe(22)
        ->and($book->rating)->toBe(3)
        ->and($book->category)->toBe('Poetry')
        ->and($book->url)->toBe($url);
});

it('handles a mis-encoded pound sign, out of stock and five stars', function () {
    $html = str_replace(
        ['£51.77', 'In stock (22 available)', 'star-rating Three'],
        ['Â£9.99', 'Out of stock', 'star-rating Five'],
        file_get_contents(fixture('book-detail.html')),
    );

    $book = (new BookDetailParser)->parse($html, 'https://books.toscrape.com/catalogue/x_1/index.html');

    expect($book->price)->toBe('9.99')
        ->and($book->stock)->toBe(0)
        ->and($book->rating)->toBe(5);
});

it('assumes zero stock and keeps the book when the page has no in-stock paragraph', function () {
    $html = preg_replace(
        '/<p class="instock availability">.*?<\/p>/s',
        '',
        file_get_contents(fixture('book-detail.html')),
    );

    $book = (new BookDetailParser)->parse($html, 'https://books.toscrape.com/catalogue/x_1/index.html');

    expect($html)->not->toContain('instock availability')
        ->and($book->stock)->toBe(0)
        ->and($book->upc)->toBe('a897fe39b1053632')
        ->and($book->price)->toBe('51.77')
        ->and($book->rating)->toBe(3);
});

it('maps the rating word to a number', function (string $word, int $rating) {
    $html = str_replace('star-rating Three', "star-rating {$word}", file_get_contents(fixture('book-detail.html')));

    $book = (new BookDetailParser)->parse($html, 'https://books.toscrape.com/catalogue/x_1/index.html');

    expect($book->rating)->toBe($rating);
})->with([
    ['One', 1],
    ['Two', 2],
    ['Three', 3],
    ['Four', 4],
    ['Five', 5],
]);

it('rejects an unknown rating', function () {
    $html = str_replace('star-rating Three', 'star-rating Zero', file_get_contents(fixture('book-detail.html')));

    (new BookDetailParser)->parse($html, 'https://books.toscrape.com/catalogue/x_1/index.html');
})->throws(ParsingException::class, 'Unexpected rating: "Zero".');

it('rejects a page without UPC', function () {
    $html = str_replace('<th>UPC</th>', '<th>Code</th>', file_get_contents(fixture('book-detail.html')));

    (new BookDetailParser)->parse($html, 'https://books.toscrape.com/catalogue/x_1/index.html');
})->throws(ParsingException::class, 'Could not find UPC in the page.');
