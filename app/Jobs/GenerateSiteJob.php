<?php

namespace App\Jobs;

use App\Enums\SiteStatus;
use App\Exceptions\AiUnavailable;
use App\Models\Site;
use App\Services\Generation\SiteGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes the site's sections in the background, so a slow AI call never blocks
 * the page. Any failure returns the site to "ready" with a plain reason, and
 * never leaves it stuck on "generating".
 */
class GenerateSiteJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public Site $site) {}

    public function handle(SiteGenerator $generator): void
    {
        try {
            $generator->generate($this->site);
        } catch (AiUnavailable $e) {
            $this->giveUp($e->getMessage());
        } catch (Throwable $e) {
            Log::error('Site generation crashed', [
                'site_id' => $this->site->id,
                'error' => $e->getMessage(),
            ]);

            $this->giveUp('Something went wrong while writing your site. Try again.');
        }
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Site generation job failed', [
            'site_id' => $this->site->id,
            'error' => $e?->getMessage(),
        ]);

        $this->giveUp('We could not finish writing your site. Try again.');
    }

    private function giveUp(string $reason): void
    {
        $this->site->update([
            'status' => SiteStatus::Ready,
            'generation_error' => $reason,
        ]);
    }
}
