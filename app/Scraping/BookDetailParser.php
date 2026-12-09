<?php

namespace App\Scraping;

use Symfony\Component\DomCrawler\Crawler;

class BookDetailParser
{
    private const RATINGS = ['One' => 1, 'Two' => 2, 'Three' => 3, 'Four' => 4, 'Five' => 5];

    public function parse(string $html, string $url): BookData
    {
        $page = new Crawler(null, $url);
        $page->addHtmlContent($html, 'UTF-8');

        $main = $page->filter('div.product_main');

        return new BookData(
            upc: $this->upc($page),
            title: $this->text($main, 'h1'),
            price: $this->price($this->text($main, 'p.price_color')),
            stock: $this->stock($main),
            rating: $this->rating($main),
            category: $this->text($page, 'ul.breadcrumb li:nth-child(3) a'),
            url: $url,
        );
    }

    private function text(Crawler $scope, string $selector): string
    {
        $node = $scope->filter($selector);

        if ($node->count() === 0 || $node->text() === '') {
            throw ParsingException::missing($selector);
        }

        return $node->text();
    }

    private function upc(Crawler $page): string
    {
        $row = $page->filter('table.table-striped tr')
            ->reduce(fn (Crawler $tr) => $tr->filter('th')->text('') === 'UPC');

        if ($row->count() === 0) {
            throw ParsingException::missing('UPC');
        }

        return $this->text($row, 'td');
    }

    /**
     * Regex em vez de cortar o "£": com encoding errado o símbolo vira "Â£".
     */
    private function price(string $raw): string
    {
        if (! preg_match('/\d+(?:\.\d{2})?/', $raw, $match)) {
            throw ParsingException::unexpected('price', $raw);
        }

        // Normaliza para 2 casas ("10" -> "10.00") sem passar por float.
        return bcadd($match[0], '0', 2);
    }

    /**
     * "In stock (22 available)" -> 22; "Out of stock" ou texto sem número -> 0.
     *
     * Único campo opcional: sem o parágrafo "instock" o estoque também é 0, e o livro
     * continua sendo salvo. Todos os livros do site estão em estoque, então não há
     * exemplo real de como um esgotado é marcado (README, "Problemas encontrados").
     */
    private function stock(Crawler $main): int
    {
        $node = $main->filter('p.instock.availability');

        if ($node->count() === 0) {
            return 0;
        }

        return preg_match('/\d+/', $node->text(), $match) ? (int) $match[0] : 0;
    }

    /**
     * A avaliação está na classe: "star-rating Three" -> 3.
     */
    private function rating(Crawler $main): int
    {
        $node = $main->filter('p.star-rating');

        if ($node->count() === 0) {
            throw ParsingException::missing('p.star-rating');
        }

        $word = trim(str_replace('star-rating', '', $node->attr('class')));

        return self::RATINGS[$word] ?? throw ParsingException::unexpected('rating', $word);
    }
}
