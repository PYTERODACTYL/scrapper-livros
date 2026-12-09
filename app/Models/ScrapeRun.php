<?php

namespace App\Models;

use App\Enums\ScrapeStatus;
use Database\Factories\ScrapeRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

// Os contadores (processed_pages, books_*) ficam fora do fillable de propósito:
// só mudam via increment(), que é atômico entre jobs paralelos.
#[Fillable(['status', 'batch_id', 'total_pages', 'error_message', 'started_at', 'finished_at'])]
class ScrapeRun extends Model
{
    /** @use HasFactory<ScrapeRunFactory> */
    use HasFactory, HasUlids;

    /**
     * Espelha o default do banco, para o model recém-criado já sair como pending.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => ScrapeStatus::Pending->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ScrapeStatus::class,
            'total_pages' => 'integer',
            'processed_pages' => 'integer',
            'books_created' => 'integer',
            'books_updated' => 'integer',
            'books_unchanged' => 'integer',
            'books_failed' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
