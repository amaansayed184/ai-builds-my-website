<?php

namespace App\Jobs;

use App\Enums\FetchStatus;
use App\Enums\SourceType;
use App\Exceptions\AiUnavailable;
use App\Models\Site;
use App\Models\Source;
use App\Services\Ai\FactExtractor;
use App\Services\Facts\FactResolver;
use App\Services\Sources\ReadProgress;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Turns the text we read into `facts` rows, one source at a time.
 *
 * Failures are logged and mentioned on the research source so the owner sees
 * something instead of an empty page with no explanation.
 */
class ExtractFactsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public Site $site) {}

    public function handle(FactExtractor $extractor, FactResolver $resolver): void
    {
        if (! $extractor->isConfigured()) {
            return;
        }

        $this->site->sources()
            ->where('fetch_status', FetchStatus::Ok->value)
            ->whereNotNull('raw_text')
            ->get()
            ->each(function (Source $source) use ($extractor): void {
                try {
                    $extractor->extract($this->site, $source);
                } catch (AiUnavailable $e) {
                    Log::warning('Fact extraction failed', [
                        'source_id' => $source->id,
                        'reason' => $e->getMessage(),
                    ]);

                    $this->noteProblem($e->getMessage());
                } catch (Throwable $e) {
                    Log::error('Fact extraction crashed', [
                        'source_id' => $source->id,
                        'error' => $e->getMessage(),
                    ]);

                    $this->noteProblem('We could not pull facts out of your sources. Try reading them again.');
                }
            });

        // Merge duplicates and surface conflicts before the review screen opens.
        $resolver->resolve($this->site);
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Fact extraction job failed', [
            'site_id' => $this->site->id,
            'error' => $e?->getMessage(),
        ]);

        app(ReadProgress::class)->failUnfinished($this->site);
    }

    private function noteProblem(string $reason): void
    {
        $research = $this->site->sources()
            ->where('type', SourceType::Search->value)
            ->first();

        if ($research !== null && $research->fail_reason === null) {
            $research->update(['fail_reason' => $reason]);
        }
    }
}
