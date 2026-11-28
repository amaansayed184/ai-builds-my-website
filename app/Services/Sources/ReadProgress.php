<?php

namespace App\Services\Sources;

use App\Enums\FetchStatus;
use App\Models\Site;
use Illuminate\Support\Carbon;

/**
 * Keeps the "Reading" state honest.
 *
 * Sources are marked `pending` before the queued job starts. If that job dies
 * (worker killed, PHP timeout, queue failure) nothing would ever clear the
 * flag, so the page would poll forever. This class turns those leftovers into
 * plain failures the owner can act on.
 */
class ReadProgress
{
    /**
     * How long a source may sit on `pending` before we call the read dead.
     * Longest real read is a PDF plus a 90 s AI call, so this is generous.
     */
    public const STALL_MINUTES = 10;

    public const STOPPED_REASON = 'Reading stopped before it finished, so nothing was read from this source. Try again.';

    /**
     * Mark every source still waiting for a finished job as failed.
     */
    public function failUnfinished(Site $site, ?string $reason = null): int
    {
        return $site->sources()
            ->where('fetch_status', FetchStatus::Pending->value)
            ->update([
                'fetch_status' => FetchStatus::Failed->value,
                'fail_reason' => $reason ?? self::STOPPED_REASON,
                'fetched_at' => now(),
            ]);
    }

    /**
     * Called when the page is opened: a pending source whose row has not moved
     * for STALL_MINUTES means the job is not coming back.
     */
    public function failIfStalled(Site $site): int
    {
        $latest = $site->sources()
            ->where('fetch_status', FetchStatus::Pending->value)
            ->max('updated_at');

        if ($latest === null) {
            return 0;
        }

        if (Carbon::parse($latest)->greaterThan(now()->subMinutes(self::STALL_MINUTES))) {
            return 0;
        }

        return $this->failUnfinished($site);
    }
}
