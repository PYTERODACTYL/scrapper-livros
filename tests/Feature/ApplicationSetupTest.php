<?php

use Illuminate\Support\Facades\DB;

it('runs the suite against the dedicated testing database', function () {
    expect(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('testing');
});

it('renders errors as json without the api prefix', function () {
    $this->get('/does-not-exist')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json')
        ->assertExactJson(['message' => 'Resource not found.']);
});
