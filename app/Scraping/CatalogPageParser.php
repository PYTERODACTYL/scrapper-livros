<?php

namespace App\Scraping;

use Symfony\Component\DomCrawler\Crawler;

/**
 * Lê páginas de listagem (home e catalogue/page-N.html), que têm os livros,
 * a paginação e a barra lateral de categorias.
 */
class CatalogPageParser
{
    /**
     * URLs absolutas das páginas de detalhe.
     *
     * O href é relativo e muda conforme a página ("catalogue/x/index.html" na home,
     * "x/index.html" no catálogo); getUri() resolve a partir da URL da própria página.
     *
     * @return list<string>
     */
    public function bookUrls(string $html, string $pageUrl): array
    {
        return $this->crawler($html, $pageUrl)
            ->filter('article.product_pod h3 a')
            ->each(fn (Crawler $link) => $link->link()->getUri());
    }

    /**
     * "Page 1 of 50" -> 50.
     */
    public function totalPages(string $html): int
    {
        $current = $this->crawler($html)->filter('li.current');

        if ($current->count() === 0) {
            throw ParsingException::missing('li.current');
        }

        if (! preg_match('/Page \d+ of (\d+)/', $current->text(), $match)) {
            throw ParsingException::unexpected('pagination', $current->text());
        }

        return (int) $match[1];
    }

    /**
     * Nomes das categorias da barra lateral (sem o item raiz "Books").
     *
     * @return list<string>
     */
    public function categories(string $html): array
    {
        return $this->crawler($html)
            ->filter('div.side_categories ul li ul li a')
            ->each(fn (Crawler $link) => $link->text());
    }

    private function crawler(string $html, ?string $url = null): Crawler
    {
        $crawler = new Crawler(null, $url);
        $crawler->addHtmlContent($html, 'UTF-8');

        return $crawler;
    }
}
