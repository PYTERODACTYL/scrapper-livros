<?php

use App\Models\Category;

it('lists the categories alphabetically', function () {
    $travel = Category::factory()->create(['name' => 'Travel', 'slug' => 'travel']);
    $poetry = Category::factory()->create(['name' => 'Poetry', 'slug' => 'poetry']);

    $this->getJson('/categories')
        ->assertOk()
        ->assertExactJson(['data' => [
            ['id' => $poetry->id, 'name' => 'Poetry', 'slug' => 'poetry'],
            ['id' => $travel->id, 'name' => 'Travel', 'slug' => 'travel'],
        ]]);
});
