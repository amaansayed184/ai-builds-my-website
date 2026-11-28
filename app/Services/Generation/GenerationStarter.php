<?php

namespace App\Services\Generation;

use App\Enums\FactStatus;
use App\Enums\SiteStatus;
use App\Jobs\GenerateSiteJob;
use App\Jobs\RegenerateSectionJob;
use App\Models\Section;
use App\Models\Site;
use App\Services\Facts\FactReview;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The one place that decides whether a site may be written, so the review
 * screen and the "build" button cannot disagree.
 */
class GenerationStarter
{
    public const COULD_NOT_START = 'We could not start writing your site. Check that the queue worker is running and try again.';

    public function __construct(
        private readonly FactReview $review,
        private readonly GenerationProgress $progress,
    ) {}

    /**
     * Queue the generation job and mark the site as being written.
     *
     * @return string|null a plain reason it could not start, or null when queued
     */
    public function start(Site $site): ?string
    {
        $problem = $this->canWrite($site);

        if ($problem !== null) {
            return $problem;
        }

        return $this->queue($site, new GenerateSiteJob($site));
    }

    /**
     * Rewrite one section without touching the rest of the site.
     *
     * @return string|null a plain reason it could not start, or null when queued
     */
    public function startSection(Site $site, Section $section): ?string
    {
        $problem = $this->canWrite($site);

        if ($problem !== null) {
            return $problem;
        }

        return $this->queue($site, new RegenerateSectionJob($site, $section));
    }

    private function canWrite(Site $site): ?string
    {
        // A build whose worker died is not "in progress"; clear it and retry.
        $this->progress->failIfStalled($site);

        if ($site->status === SiteStatus::Generating) {
            return 'We are already writing this site.';
        }

        $blockers = $this->review->blockers($site);

        if ($blockers !== []) {
            return $blockers[0];
        }

        if (blank(config('services.gemini.key'))) {
            return 'Writing a site needs a Gemini API key. Add GEMINI_API_KEY to .env and try again.';
        }

        $confirmed = $site->facts()
            ->where('status', FactStatus::Confirmed->value)
            ->count();

        if ($confirmed === 0) {
            return 'Confirm at least one fact before we write your site.';
        }

        return null;
    }

    private function queue(Site $site, GenerateSiteJob|RegenerateSectionJob $job): ?string
    {
        $site->update([
            'status' => SiteStatus::Generating,
            'generation_error' => null,
        ]);

        try {
            dispatch($job);
        } catch (Throwable $e) {
            // The queue itself is down: do not leave the page waiting forever.
            Log::error('Could not queue site generation', [
                'site_id' => $site->id,
                'error' => $e->getMessage(),
            ]);

            $this->progress->fail($site, self::COULD_NOT_START);

            return self::COULD_NOT_START;
        }

        return null;
    }
}
