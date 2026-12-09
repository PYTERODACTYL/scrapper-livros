<?php

namespace App\Http\Controllers;

use App\Http\Resources\BookPriceHistoryResource;
use App\Models\Book;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BookPriceHistoryController extends Controller
{
    /**
     * Preços do livro em ordem cronológica. Sem paginação: só entra uma linha quando o
     * preço muda, então a lista de cada livro é curta.
     */
    public function index(Book $book): AnonymousResourceCollection
    {
        return BookPriceHistoryResource::collection(
            $book->priceHistories()->orderBy('recorded_at')->orderBy('id')->get(),
        );
    }
}
