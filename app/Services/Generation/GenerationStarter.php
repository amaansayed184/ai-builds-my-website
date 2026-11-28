<?php

namespace App\Services\Generation;

use App\Enums\FactStatus;
use App\Enums\SiteStatus;
use App\Jobs\GenerateSiteJob;
use App\Models\Site;
use App\Services\Facts\FactReview;

/**
 * The one place that decides whether a site may be written, so the review
 * screen and the "build" button cannot disagree.
 */
class GenerationStarter
{
    public function __construct(private readonly FactReview $review) {}

    /**
     * Queue the generation job and mark the site as being written.
     *
     * @return string|null a plain reason it could not start, or null when queued
     */
    public function start(Site $site): ?string
    {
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

        $site->update([
            'status' => SiteStatus::Generating,
            'generation_error' => null,
        ]);

        GenerateSiteJob::dispatch($site);

        return null;
    }
}
