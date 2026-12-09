<?php

use App\Enums\ScrapeStatus;
use App\Models\Book;
use App\Models\Category;
use App\Models\ScrapeRun;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Serve as fixtures no lugar do site: a home (reduzida a 1 página de catálogo), a página 1
 * e, para cada um dos 20 livros dela, a página de detalhe real com UPC próprio e o preço dado.
 *
 * @param  list<string>  $serverErrors  URLs de livro que respondem 500
 * @param  list<string>  $brokenPages  URLs de livro que respondem HTML sem a estrutura esperada
 */
function fakeBooksToScrape(string $price = '51.77', array $serverErrors = [], array $brokenPages = []): void
{
    $home = str_replace('Page 1 of 50', 'Page 1 of 1', file_get_contents(fixture('home.html')));
    $catalogue = file_get_contents(fixture('catalogue-page-1.html'));
    $detail = file_get_contents(fixture('book-detail.html'));

    // Http::fake() acumula stubs e o primeiro que responde vence: uma factory nova garante
    // que a segunda coleta do mesmo teste enxergue o preço novo.
    Http::swap(new Factory);
    Http::preventStrayRequests();

    Http::fake(function (Request $request) use ($home, $catalogue, $detail, $price, $serverErrors, $brokenPages) {
        $url = $request->url();

        return match (true) {
            $url === 'https://books.toscrape.com/index.html' => Http::response($home),
            $url === 'https://books.toscrape.com/catalogue/page-1.html' => Http::response($catalogue),
            in_array($url, $serverErrors, true) => Http::response('', 500),
            in_array($url, $brokenPages, true) => Http::response('<html><body>Maintenance</body></html>'),
            str_starts_with($url, 'https://books.toscrape.com/catalogue/') => Http::response(str_replace(
                ['a897fe39b1053632', '£51.77'],
                [substr(md5($url), 0, 16), "£{$price}"],
                $detail,
            )),
            default => null,
        };
    });
}

/**
 * Dispara a coleta pela API. Nos testes a fila é "sync": o POST já executa a coleta
 * inteira (job inicial, batch e páginas) antes de responder.
 */
function runScrape(): ScrapeRun
{
    $id = test()->postJson('/scrape')->assertAccepted()->json('data.id');

    return ScrapeRun::findOrFail($id);
}

it('scrapes the catalogue in the background and reports the progress', function () {
    fakeBooksToScrape();

    $run = runScrape();

    $this->getJson("/scrape/{$run->id}")
        ->assertOk()
        ->assertJson(['data' => [
            'status' => 'completed',
            'progress' => ['total_pages' => 1, 'processed_pages' => 1, 'percent' => 100],
            'stats' => ['created' => 20, 'updated' => 0, 'unchanged' => 0, 'failed' => 0],
            'error' => null,
        ]]);

    expect($run->finished_at)->not->toBeNull()
        ->and(Book::count())->toBe(20)
        ->and(Category::count())->toBe(50);
});

it('counts every book as unchanged when nothing changed since the last scrape', function () {
    fakeBooksToScrape();
    runScrape();

    $second = runScrape();

    expect(Book::count())->toBe(20)
        ->and($second)
        ->books_unchanged->toBe(20)
        ->books_created->toBe(0)
        ->books_updated->toBe(0);
});

it('does not duplicate books and records price changes', function () {
    fakeBooksToScrape(price: '51.77');
    runScrape();

    fakeBooksToScrape(price: '45.00');
    $second = runScrape();

    expect(Book::count())->toBe(20)
        ->and(Book::pluck('price')->unique()->values()->all())->toBe(['45.00'])
        ->and(Book::first()->priceHistories()->orderBy('id')->pluck('price')->all())->toBe(['51.77', '45.00'])
        ->and($second)->books_updated->toBe(20);
});

it('keeps scraping the other books when some of them fail', function () {
    $serverError = 'https://books.toscrape.com/catalogue/tipping-the-velvet_999/index.html';
    $brokenPage = 'https://books.toscrape.com/catalogue/soumission_998/index.html';
    fakeBooksToScrape(serverErrors: [$serverError], brokenPages: [$brokenPage]);
    Log::spy();

    $run = runScrape();

    expect($run)
        ->status->toBe(ScrapeStatus::Completed)
        ->processed_pages->toBe(1)
        ->books_created->toBe(18)
        ->books_failed->toBe(2)
        ->and(Book::whereIn('url', [$serverError, $brokenPage])->exists())->toBeFalse();

    foreach ([$serverError, $brokenPage] as $url) {
        Log::shouldHaveReceived('warning')->with('Book scrape failed', Mockery::on(fn (array $context) => $context['url'] === $url))->once();
    }
});
