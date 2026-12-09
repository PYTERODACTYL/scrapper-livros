<?php

use App\Http\Controllers\ScrapeRunController;
use Illuminate\Support\Facades\Route;

// Rotas da API, servidas sem prefixo /api (apiPrefix: '' em bootstrap/app.php).

Route::post('/scrape', [ScrapeRunController::class, 'store'])->name('scrape.store');
Route::get('/scrape/{scrapeRun}', [ScrapeRunController::class, 'show'])
    ->whereUlid('scrapeRun')
    ->name('scrape.show');
