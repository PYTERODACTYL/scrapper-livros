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
        Schema::create('scrape_runs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // Valores fixos, e não ScrapeStatus::cases(): a migration é um retrato do schema
            // e não pode mudar sozinha se o enum mudar depois.
            $table->enum('status', ['pending', 'running', 'completed', 'failed'])->default('pending');
            $table->string('batch_id')->nullable();
            $table->unsignedInteger('total_pages')->nullable();
            $table->unsignedInteger('processed_pages')->default(0);
            $table->unsignedInteger('books_created')->default(0);
            $table->unsignedInteger('books_updated')->default(0);
            $table->unsignedInteger('books_unchanged')->default(0);
            $table->unsignedInteger('books_failed')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scrape_runs');
    }
};
