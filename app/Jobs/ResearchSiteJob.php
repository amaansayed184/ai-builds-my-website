<?php

namespace App\Jobs;

use App\Models\Site;
use App\Services\Research\WebSearchService;
use App\Services\Sources\ReadProgress;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Searches the web for the business after its own sources have been read.
 */
class ResearchSiteJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public Site $site) {}

    public function handle(WebSearchService $search): void
    {
        $search->research($this->site);
    }

    /**
     * The web search row is marked pending while it runs, so a dead job must
     * clear it too.
     */
    public function failed(?Throwable $e): void
    {
        Log::error('Web research job failed', [
            'site_id' => $this->site->id,
            'error' => $e?->getMessage(),
        ]);

        app(ReadProgress::class)->failUnfinished($this->site);
    }
}
