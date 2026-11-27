<?php

namespace App\Jobs;

use App\Models\Site;
use App\Services\Research\WebSearchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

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
}
