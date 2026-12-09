<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListBooksRequest;
use App\Http\Resources\BookResource;
use App\Models\Book;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BookController extends Controller
{
    public function index(ListBooksRequest $request): AnonymousResourceCollection
    {
        $books = Book::query()
            ->with('category')
            ->filter($request->validated())
            ->orderBy('id')
            ->paginate($request->integer('per_page', 20))
            ->withQueryString();

        return BookResource::collection($books);
    }

    public function show(Book $book): BookResource
    {
        return BookResource::make($book->load('category'));
    }
}
