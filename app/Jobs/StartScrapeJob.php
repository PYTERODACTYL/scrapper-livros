<?php

namespace App\Jobs;

use App\Enums\ScrapeStatus;
use App\Models\Category;
use App\Models\ScrapeRun;
use App\Scraping\BooksToScrapeClient;
use App\Scraping\CatalogPageParser;
use Illuminate\Bus\Batch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Throwable;

/**
 * Prepara a coleta e dispara um job por página do catálogo, todos num batch.
 */
class StartScrapeJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 10;

    public function __construct(public ScrapeRun $run) {}

    public function handle(BooksToScrapeClient $client, CatalogPageParser $catalog): void
    {
        $this->run->update([
            'status' => ScrapeStatus::Running,
            'started_at' => $this->run->started_at ?? now(),
        ]);

        $home = $client->get($client->homeUrl());

        // Criadas aqui, uma vez, antes dos jobs paralelos: assim eles não disputam a
        // criação da mesma categoria.
        $this->syncCategories($catalog->categories($home));

        $totalPages = $catalog->totalPages($home);
        $this->run->update(['total_pages' => $totalPages]);

        $this->run->update(['batch_id' => $this->dispatchPages($totalPages)->id]);
    }

    /**
     * Chamado pela fila quando as tentativas se esgotam (ex.: site fora do ar).
     */
    public function failed(?Throwable $exception): void
    {
        $this->run->update([
            'status' => ScrapeStatus::Failed,
            'error_message' => $exception?->getMessage(),
            'finished_at' => now(),
        ]);
    }

    /**
     * @param  list<string>  $names
     */
    private function syncCategories(array $names): void
    {
        Category::upsert(
            array_map(fn (string $name) => ['name' => $name, 'slug' => Str::slug($name)], $names),
            uniqueBy: ['slug'],
            update: ['name'],
        );
    }

    private function dispatchPages(int $totalPages): Batch
    {
        $runId = $this->run->id;

        // Os callbacks são serializados junto com o batch: são static e só capturam o id,
        // nunca o job ($this) nem um model que estaria desatualizado quando rodassem.
        return Bus::batch(array_map(
            fn (int $page) => new ScrapeCatalogPageJob($this->run, $page),
            range(1, $totalPages),
        ))
            ->name("scrape-run:{$runId}")
            ->allowFailures()
            ->then(static function () use ($runId) {
                ScrapeRun::findOrFail($runId)->update(['status' => ScrapeStatus::Completed]);
            })
            ->catch(static function (Batch $batch, Throwable $e) use ($runId) {
                ScrapeRun::findOrFail($runId)->update(['error_message' => $e->getMessage()]);
            })
            ->finally(static function (Batch $batch) use ($runId) {
                $run = ScrapeRun::findOrFail($runId);
                $run->finished_at = now();

                // Se alguma página falhou de vez, o then() nunca roda (mesmo com
                // allowFailures). Sem isto a coleta ficaria "running" para sempre e o
                // POST /scrape responderia 409 indefinidamente.
                if ($batch->hasFailures()) {
                    $run->status = ScrapeStatus::Failed;
                }

                $run->save();
            })
            ->dispatch();
    }
}
