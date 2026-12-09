<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Fora de produção, um N+1 (relação carregada sob demanda dentro de uma lista)
        // lança exceção em vez de passar despercebido.
        Model::preventLazyLoading(! $this->app->isProduction());
    }
}
