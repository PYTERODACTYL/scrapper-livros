<?php

use App\Scraping\CatalogPageParser;
use App\Scraping\ParsingException;

it('extracts the 20 absolute book urls of a catalogue page', function () {
    $urls = (new CatalogPageParser)->bookUrls(
        file_get_contents(fixture('catalogue-page-1.html')),
        'https://books.toscrape.com/catalogue/page-1.html',
    );

    expect($urls)->toHaveCount(20)
        ->each->toStartWith('https://books.toscrape.com/catalogue/')
        ->and($urls[0])->toBe('https://books.toscrape.com/catalogue/a-light-in-the-attic_1000/index.html');
});

it('resolves the same urls from the home page, where hrefs have another prefix', function () {
    $parser = new CatalogPageParser;

    $fromHome = $parser->bookUrls(file_get_contents(fixture('home.html')), 'https://books.toscrape.com/index.html');
    $fromCatalogue = $parser->bookUrls(file_get_contents(fixture('catalogue-page-1.html')), 'https://books.toscrape.com/catalogue/page-1.html');

    expect($fromHome)->toBe($fromCatalogue);
});

it('reads the total number of pages', function () {
    expect((new CatalogPageParser)->totalPages(file_get_contents(fixture('home.html'))))->toBe(50);
});

it('lists the 50 categories of the sidebar without the root "Books"', function () {
    $categories = (new CatalogPageParser)->categories(file_get_contents(fixture('home.html')));

    expect($categories)->toHaveCount(50)
        ->and($categories[0])->toBe('Travel')
        ->and($categories)->toContain('Poetry')
        ->not->toContain('Books');
});

it('rejects a page without pagination', function () {
    $html = str_replace('class="current"', 'class="other"', file_get_contents(fixture('home.html')));

    (new CatalogPageParser)->totalPages($html);
})->throws(ParsingException::class, 'Could not find li.current in the page.');
