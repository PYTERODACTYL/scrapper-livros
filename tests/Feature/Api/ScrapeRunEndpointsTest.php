<?php

use App\Enums\ScrapeStatus;
use App\Jobs\StartScrapeJob;
use App\Models\ScrapeRun;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => Queue::fake());

it('starts a scrape in the background', function () {
    $response = $this->postJson('/scrape');

    $run = ScrapeRun::sole();

    $response->assertAccepted()
        ->assertHeader('Location', "/scrape/{$run->id}")
        ->assertExactJson(['data' => [
            'id' => $run->id,
            'status' => 'pending',
            'links' => ['self' => "/scrape/{$run->id}"],
        ]]);

    Queue::assertPushed(StartScrapeJob::class, fn (StartScrapeJob $job) => $job->run->is($run));
});

it('refuses a new scrape while another one is active', function (ScrapeStatus $status) {
    $active = ScrapeRun::factory()->create(['status' => $status]);

    $this->postJson('/scrape')
        ->assertConflict()
        ->assertExactJson([
            'data' => [
                'id' => $active->id,
                'status' => $status->value,
                'links' => ['self' => "/scrape/{$active->id}"],
            ],
            'message' => 'A scrape is already in progress.',
        ]);

    expect(ScrapeRun::count())->toBe(1);
    Queue::assertNothingPushed();
})->with([ScrapeStatus::Pending, ScrapeStatus::Running]);

it('allows a new scrape once the previous one has finished', function (ScrapeStatus $status) {
    ScrapeRun::factory()->create(['status' => $status]);

    $this->postJson('/scrape')->assertAccepted();

    expect(ScrapeRun::count())->toBe(2);
})->with([ScrapeStatus::Completed, ScrapeStatus::Failed]);

it('shows the progress and stats of a scrape', function () {
    $run = ScrapeRun::factory()->create([
        'status' => ScrapeStatus::Running,
        'total_pages' => 50,
        'processed_pages' => 18,
        'books_created' => 360,
        'started_at' => '2026-12-10 14:00:02',
    ]);

    $this->getJson("/scrape/{$run->id}")
        ->assertOk()
        ->assertExactJson(['data' => [
            'id' => $run->id,
            'status' => 'running',
            'progress' => ['total_pages' => 50, 'processed_pages' => 18, 'percent' => 36],
            'stats' => ['created' => 360, 'updated' => 0, 'unchanged' => 0, 'failed' => 0],
            'started_at' => '2026-12-10T14:00:02Z',
            'finished_at' => null,
            'error' => null,
        ]]);
});

it('returns 404 in json for an unknown scrape', function (string $id) {
    $this->getJson("/scrape/{$id}")
        ->assertNotFound()
        ->assertExactJson(['message' => 'Resource not found.']);
})->with([
    'ulid that does not exist' => '01JFZ8K3M2Q7X9V4T6B1N5R8CD',
    'not a ulid' => 'abc',
]);
