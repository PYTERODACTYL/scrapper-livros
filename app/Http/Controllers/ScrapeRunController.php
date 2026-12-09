<?php

namespace App\Http\Controllers;

use App\Http\Resources\ScrapeRunReferenceResource;
use App\Http\Resources\ScrapeRunResource;
use App\Jobs\StartScrapeJob;
use App\Models\ScrapeRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class ScrapeRunController extends Controller
{
    public function store(): JsonResponse
    {
        // Lock para que dois POSTs simultâneos não criem duas coletas: a checagem
        // "existe coleta ativa?" e a criação acontecem como uma operação só.
        return Cache::lock('scrape-runs:start', 10)->block(5, function () {
            $active = ScrapeRun::active()->first();

            if ($active !== null) {
                return ScrapeRunReferenceResource::make($active)
                    ->additional(['message' => 'A scrape is already in progress.'])
                    ->response()
                    ->setStatusCode(409);
            }

            $run = ScrapeRun::create();
            StartScrapeJob::dispatch($run);

            return ScrapeRunReferenceResource::make($run)
                ->response()
                ->setStatusCode(202)
                ->header('Location', route('scrape.show', $run, absolute: false));
        });
    }

    public function show(ScrapeRun $scrapeRun): ScrapeRunResource
    {
        return ScrapeRunResource::make($scrapeRun);
    }
}
