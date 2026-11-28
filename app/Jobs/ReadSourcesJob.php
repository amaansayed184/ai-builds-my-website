<?php

namespace App\Jobs;

use App\Enums\FetchStatus;
use App\Enums\SourceType;
use App\Models\Site;
use App\Models\Source;
use App\Services\Sources\ReadProgress;
use App\Services\Sources\ReadResult;
use App\Services\Sources\SourceReader;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads every uploaded file, link and owner note for one site.
 *
 * One bad source never stops the others: each result is recorded on its own
 * row, and blocked sources get a plain reason instead of retries. If the job
 * itself dies, `failed()` and ReadProgress make sure nothing stays on
 * "Reading" forever.
 */
class ReadSourcesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public Site $site) {}

    public function handle(SourceReader $reader): void
    {
        $this->site->sources()
            ->whereIn('type', [
                SourceType::File->value,
                SourceType::Link->value,
                SourceType::User->value,
            ])
            ->get()
            ->each(function (Source $source) use ($reader): void {
                if ($source->type === SourceType::User) {
                    $source->update([
                        'fetch_status' => FetchStatus::Ok,
                        'fail_reason' => null,
                        'fetched_at' => now(),
                    ]);

                    return;
                }

                try {
                    $result = $reader->read($source);
                } catch (Throwable $e) {
                    Log::error('Source could not be read', [
                        'source_id' => $source->id,
                        'error' => $e->getMessage(),
                    ]);

                    $result = ReadResult::failed('Something went wrong while reading this source.');
                }

                $source->update([
                    'raw_text' => $result->text,
                    'fetch_status' => $result->status,
                    'fail_reason' => $result->reason,
                    'fetched_at' => now(),
                ]);
            });

        // Safety net: a source added while we were working is not left pending.
        app(ReadProgress::class)->failUnfinished($this->site);
    }

    /**
     * The queue gave up on this job (worker killed, timeout, fatal error).
     */
    public function failed(?Throwable $e): void
    {
        Log::error('Source reading job failed', [
            'site_id' => $this->site->id,
            'error' => $e?->getMessage(),
        ]);

        app(ReadProgress::class)->failUnfinished($this->site);
    }
}
