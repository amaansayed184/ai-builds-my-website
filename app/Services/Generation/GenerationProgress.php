<?php

namespace App\Services\Generation;

use App\Enums\SiteStatus;
use App\Models\Site;

/**
 * Keeps the "Writing your site" state honest.
 *
 * A site is marked `generating` before the job is queued. If the queue refuses
 * the job, or the worker dies before it can report back, nothing would clear
 * that state, so the page would wait forever. These guards return the site to
 * `ready` with a plain reason instead.
 */
class GenerationProgress
{
    /**
     * How long a build may sit on `generating` before we call it dead. The
     * job's own timeout is 5 minutes, so 10 is safely beyond it.
     */
    public const STALL_MINUTES = 10;

    public const STOPPED_REASON = 'Writing your site stopped before it finished. Try again.';

    /**
     * @return bool whether the site was actually reset
     */
    public function fail(Site $site, ?string $reason = null): bool
    {
        $site->refresh();

        // A build that already finished must never be downgraded by a late
        // failure report.
        if ($site->status !== SiteStatus::Generating) {
            return false;
        }

        // A site that already has pages stays "built" (or "published" when it
        // is live); the old sections are still there. A site without pages goes
        // back to "ready".
        $fallback = match (true) {
            ! $site->sections()->exists() => SiteStatus::Ready,
            $site->published_at !== null => SiteStatus::Published,
            default => SiteStatus::Generated,
        };

        $site->update([
            'status' => $fallback,
            'generation_error' => $reason ?? self::STOPPED_REASON,
        ]);

        return true;
    }

    /**
     * A writing job finished normally.
     */
    public function finish(Site $site): void
    {
        $site->refresh();

        if ($site->status !== SiteStatus::Generating) {
            return;
        }

        $site->update([
            'status' => $site->published_at !== null ? SiteStatus::Published : SiteStatus::Generated,
            'generation_error' => null,
            'generated_at' => now(),
        ]);
    }

    /**
     * Called when the page is opened or a build is requested: a site that has
     * been `generating` for STALL_MINUTES means the job is not coming back.
     *
     * @return bool whether the site was actually reset
     */
    public function failIfStalled(Site $site): bool
    {
        $site->refresh();

        if ($site->status !== SiteStatus::Generating) {
            return false;
        }

        $updated = $site->updated_at;

        // The app configures CarbonImmutable, so compare rather than type-check.
        if ($updated !== null && $updated->greaterThan(now()->subMinutes(self::STALL_MINUTES))) {
            return false;
        }

        return $this->fail($site);
    }
}
