<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->string('upc')->unique();
            // A maior URL do catálogo tem 246 caracteres; 255 deixaria folga de só 9.
            $table->string('url', 500)->unique();
            $table->string('title');
            $table->decimal('price', 10, 2);
            $table->char('currency', 3)->default('GBP');
            $table->unsignedInteger('stock');
            $table->unsignedTinyInteger('rating');
            $table->foreignId('category_id')->constrained();
            $table->timestamp('last_scraped_at');
            $table->timestamps();

            $table->index(['category_id', 'price']);
            $table->index('rating');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('books');
    }
};
