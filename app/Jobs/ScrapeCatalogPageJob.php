<?php

namespace App\Jobs;

use App\Models\ScrapeRun;
use App\Scraping\BookDetailParser;
use App\Scraping\BooksToScrapeClient;
use App\Scraping\CatalogPageParser;
use App\Services\BookUpsertService;
use Exception;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Coleta os 20 livros de uma página do catálogo.
 */
class ScrapeCatalogPageJob implements ShouldQueue
{
    use Batchable, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public function __construct(
        public ScrapeRun $run,
        public int $page,
    ) {}

    public function handle(
        BooksToScrapeClient $client,
        CatalogPageParser $catalog,
        BookDetailParser $parser,
        BookUpsertService $upserter,
    ): void {
        // Se a listagem falhar, o job inteiro falha e é re-tentado. Como nenhum livro foi
        // processado ainda, repetir não conta nada em dobro.
        $pageUrl = $client->catalogPageUrl($this->page);
        $bookUrls = $catalog->bookUrls($client->get($pageUrl), $pageUrl);

        foreach ($client->getMany($bookUrls) as $url => $html) {
            // Já a falha de um livro (rede, HTTP, parsing ou banco) fica só nele:
            // conta em books_failed e a página segue para os outros.
            try {
                if ($html instanceof Throwable) {
                    throw $html;
                }

                $upserter->upsert($parser->parse($html, $url), $this->run);
            } catch (Exception $e) {
                $this->run->increment('books_failed');

                Log::warning('Book scrape failed', [
                    'scrape_run' => $this->run->id,
                    'url' => $url,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->run->increment('processed_pages');
    }
}
