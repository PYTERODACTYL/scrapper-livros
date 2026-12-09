<?php

use App\Models\Book;
use App\Models\Category;

it('lists the categories alphabetically with how many books each one has', function () {
    $travel = Category::factory()->create(['name' => 'Travel', 'slug' => 'travel']);
    $poetry = Category::factory()->create(['name' => 'Poetry', 'slug' => 'poetry']);
    Book::factory()->count(2)->for($travel)->create();

    $this->getJson('/categories')
        ->assertOk()
        ->assertExactJson(['data' => [
            ['id' => $poetry->id, 'name' => 'Poetry', 'slug' => 'poetry', 'books_count' => 0],
            ['id' => $travel->id, 'name' => 'Travel', 'slug' => 'travel', 'books_count' => 2],
        ]]);
});
