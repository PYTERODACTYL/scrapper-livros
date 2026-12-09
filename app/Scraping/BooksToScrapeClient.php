<?php

namespace App\Scraping;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Acesso HTTP ao Books to Scrape, com as regras de coleta educada num lugar só:
 * User-Agent identificável, timeout, retry e concorrência limitada.
 */
class BooksToScrapeClient
{
    private const BASE_URL = 'https://books.toscrape.com/';

    private const USER_AGENT = 'BooksScraper/1.0 (projeto de estudo)';

    private const CONCURRENCY = 10;

    public function homeUrl(): string
    {
        return self::BASE_URL.'index.html';
    }

    public function catalogPageUrl(int $page): string
    {
        return self::BASE_URL."catalogue/page-{$page}.html";
    }

    /**
     * HTML da página; lança exceção se, mesmo após as novas tentativas, ela não vier.
     */
    public function get(string $url): string
    {
        return $this->configure(Http::createPendingRequest())->get($url)->throw()->body();
    }

    /**
     * Baixa várias páginas em paralelo, no máximo CONCURRENCY por vez. Uma URL que
     * falha não interrompe as outras: no lugar do HTML dela vem a exceção.
     *
     * @param  list<string>  $urls
     * @return array<string, string|Throwable>
     */
    public function getMany(array $urls): array
    {
        $results = Http::pool(
            fn (Pool $pool) => array_map(fn (string $url) => $this->configure($pool->as($url))->get($url), $urls),
            concurrency: self::CONCURRENCY,
        );

        $pages = [];

        foreach ($results as $url => $result) {
            $pages[$url] = match (true) {
                $result instanceof Response && $result->successful() => $result->body(),
                $result instanceof Response => $result->toException(),
                default => $result,
            };
        }

        return $pages;
    }

    private function configure(PendingRequest $request): PendingRequest
    {
        return $request
            ->withUserAgent(self::USER_AGENT)
            ->connectTimeout(5)
            ->timeout(10)
            ->retry(3, 500);
    }
}
