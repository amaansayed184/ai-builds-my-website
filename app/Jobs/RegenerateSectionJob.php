<?php

namespace App\Jobs;

use App\Exceptions\AiUnavailable;
use App\Models\Section;
use App\Models\Site;
use App\Services\Generation\GenerationProgress;
use App\Services\Generation\SectionRegenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Rewrites one section in the background. The rest of the site is untouched;
 * a failure keeps the existing section and reports a plain reason.
 */
class RegenerateSectionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public Site $site, public Section $section) {}

    public function handle(SectionRegenerator $regenerator, GenerationProgress $progress): void
    {
        try {
            $regenerator->regenerate($this->site, $this->section);
            $progress->finish($this->site);
        } catch (AiUnavailable $e) {
            $this->giveUp($e->getMessage());
        } catch (Throwable $e) {
            Log::error('Section regeneration crashed', [
                'site_id' => $this->site->id,
                'section_id' => $this->section->id,
                'error' => $e->getMessage(),
            ]);

            $this->giveUp('Something went wrong while rewriting that section. Try again.');
        }
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Section regeneration job failed', [
            'site_id' => $this->site->id,
            'section_id' => $this->section->id,
            'error' => $e?->getMessage(),
        ]);

        $this->giveUp('We could not finish rewriting that section. Try again.');
    }

    private function giveUp(string $reason): void
    {
        app(GenerationProgress::class)->fail($this->site, $reason);
    }
}
