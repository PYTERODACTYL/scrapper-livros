<?php

use App\Http\Controllers\BookController;
use App\Http\Controllers\BookPriceHistoryController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ScrapeRunController;
use Illuminate\Support\Facades\Route;

// Rotas da API, servidas sem prefixo /api (apiPrefix: '' em bootstrap/app.php).

Route::post('/scrape', [ScrapeRunController::class, 'store'])->name('scrape.store');
Route::get('/scrape/{scrapeRun}', [ScrapeRunController::class, 'show'])
    ->whereUlid('scrapeRun')
    ->name('scrape.show');

Route::get('/books', [BookController::class, 'index'])->name('books.index');
Route::get('/books/{book}', [BookController::class, 'show'])
    ->whereNumber('book')
    ->name('books.show');
Route::get('/books/{book}/price-history', [BookPriceHistoryController::class, 'index'])
    ->whereNumber('book')
    ->name('books.price-history');

Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
