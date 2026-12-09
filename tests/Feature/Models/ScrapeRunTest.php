<?php

use App\Enums\ScrapeStatus;
use App\Models\ScrapeRun;
use Illuminate\Support\Str;

it('uses a ulid key and starts as pending', function () {
    $run = ScrapeRun::create();

    expect(Str::isUlid($run->id))->toBeTrue()
        ->and($run->status)->toBe(ScrapeStatus::Pending)
        ->and($run->fresh()->status)->toBe(ScrapeStatus::Pending)
        ->and($run->fresh()->books_created)->toBe(0);
});
