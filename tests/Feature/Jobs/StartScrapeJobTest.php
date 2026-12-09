<?php

use App\Enums\ScrapeStatus;
use App\Jobs\ScrapeCatalogPageJob;
use App\Jobs\StartScrapeJob;
use App\Models\Category;
use App\Models\ScrapeRun;
use Carbon\CarbonImmutable;
use Illuminate\Bus\PendingBatch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Testing\Fakes\BatchFake;

beforeEach(function () {
    Bus::fake();
    Http::fake([
        'https://books.toscrape.com/index.html' => Http::response(file_get_contents(fixture('home.html'))),
    ]);

    $this->run = ScrapeRun::factory()->create();
});

/**
 * Roda o job e devolve o batch que ele montou (sem executar as páginas).
 */
function startScrape(ScrapeRun $run): PendingBatch
{
    app()->call([new StartScrapeJob($run), 'handle']);

    return Bus::dispatchedBatches()[0];
}

/**
 * Estado do batch ao terminar, com o número de páginas que falharam de vez.
 */
function finishedBatch(int $failedJobs): BatchFake
{
    return new BatchFake('batch-id', 'scrape-run', 50, $failedJobs, $failedJobs, [], [], CarbonImmutable::now());
}

it('syncs the categories and dispatches one job per catalogue page', function () {
    $batch = startScrape($this->run);

    expect($batch->allowsFailures())->toBeTrue()
        ->and($batch->jobs)->toHaveCount(50)
        ->each->toBeInstanceOf(ScrapeCatalogPageJob::class)
        ->and($batch->jobs->pluck('page')->all())->toBe(range(1, 50))
        ->and(Category::count())->toBe(50)
        ->and($this->run->fresh())
        ->status->toBe(ScrapeStatus::Running)
        ->total_pages->toBe(50)
        ->started_at->not->toBeNull()
        ->batch_id->not->toBeNull();
});

it('completes the scrape when every page succeeds', function () {
    $batch = startScrape($this->run);
    $finished = finishedBatch(failedJobs: 0);

    // Sem falhas, o Laravel chama then() e depois finally().
    $batch->thenCallbacks()[0]($finished);
    $batch->finallyCallbacks()[0]($finished);

    expect($this->run->fresh())
        ->status->toBe(ScrapeStatus::Completed)
        ->error_message->toBeNull()
        ->finished_at->not->toBeNull();
});

it('fails the scrape, instead of leaving it running, when a page fails for good', function () {
    $batch = startScrape($this->run);
    $finished = finishedBatch(failedJobs: 1);

    // Com uma página falhando de vez, o then() nunca é chamado: só catch() e finally().
    $batch->catchCallbacks()[0]($finished, new RuntimeException('cURL error 28: Operation timed out'));
    $batch->finallyCallbacks()[0]($finished);

    expect($this->run->fresh())
        ->status->toBe(ScrapeStatus::Failed)
        ->error_message->toBe('cURL error 28: Operation timed out')
        ->finished_at->not->toBeNull();
});

it('fails the scrape when it cannot even start', function () {
    (new StartScrapeJob($this->run))->failed(new RuntimeException('Connection refused'));

    expect($this->run->fresh())
        ->status->toBe(ScrapeStatus::Failed)
        ->error_message->toBe('Connection refused')
        ->finished_at->not->toBeNull();

    Bus::assertNothingBatched();
});
