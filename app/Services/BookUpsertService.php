<?php

namespace App\Services;

use App\Models\Book;
use App\Models\Category;
use App\Models\ScrapeRun;
use App\Scraping\BookData;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BookUpsertService
{
    /**
     * Cria ou atualiza o livro pelo UPC, registra o preço no histórico quando ele muda
     * e soma o resultado no contador da coleta.
     */
    public function upsert(BookData $data, ScrapeRun $run): void
    {
        $counter = DB::transaction(fn () => $this->save($data, $run));

        // Fora da transação de propósito: o insert no histórico trava a linha da coleta em
        // modo compartilhado (checagem da FK). Incrementar ainda dentro da transação pediria
        // o lock exclusivo da mesma linha, e dois jobs em paralelo entrariam em deadlock.
        $run->increment($counter);
    }

    /**
     * @return 'books_created'|'books_updated'|'books_unchanged'
     */
    private function save(BookData $data, ScrapeRun $run): string
    {
        $now = now();

        $attributes = [
            'url' => $data->url,
            'title' => $data->title,
            'price' => $data->price,
            'stock' => $data->stock,
            'rating' => $data->rating,
            'category_id' => $this->categoryId($data->category),
        ];

        $book = Book::firstWhere('upc', $data->upc);

        if ($book === null) {
            $book = Book::create(['upc' => $data->upc, ...$attributes, 'last_scraped_at' => $now]);
            $this->recordPrice($book, $run, $now);

            return 'books_created';
        }

        // Dinheiro comparado como string, nunca como float.
        $priceChanged = bccomp($book->price, $data->price, 2) !== 0;

        $book->fill($attributes);
        $changed = $book->isDirty();

        $book->last_scraped_at = $now;
        $book->save();

        if ($priceChanged) {
            $this->recordPrice($book, $run, $now);
        }

        return $changed ? 'books_updated' : 'books_unchanged';
    }

    private function recordPrice(Book $book, ScrapeRun $run, CarbonInterface $now): void
    {
        $book->priceHistories()->create([
            'price' => $book->price,
            'scrape_run_id' => $run->id,
            'recorded_at' => $now,
        ]);
    }

    /**
     * As 50 categorias são sincronizadas no início da coleta (Etapa 4). O firstOrCreate só
     * cobre uma categoria que surja depois disso, e é seguro contra corrida: tenta o insert
     * num savepoint e, se o índice único recusar, busca a que o outro job criou.
     */
    private function categoryId(string $name): int
    {
        return Category::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name])->id;
    }
}
