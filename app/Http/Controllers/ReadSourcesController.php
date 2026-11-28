<?php

namespace App\Http\Controllers;

use App\Enums\FetchStatus;
use App\Enums\SourceType;
use App\Jobs\ExtractFactsJob;
use App\Jobs\ReadSourcesJob;
use App\Jobs\ResearchSiteJob;
use App\Models\Site;
use App\Services\Sources\ReadProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Throwable;

/**
 * Starts the reading pipeline for one site: sources, then web search, then
 * facts. All three run on the queue while the page polls for progress.
 */
class ReadSourcesController extends Controller
{
    public function __invoke(Site $site, ReadProgress $progress): RedirectResponse
    {
        Gate::authorize('view', $site);

        $types = [SourceType::File->value, SourceType::Link->value, SourceType::User->value];

        if (! $site->sources()->whereIn('type', $types)->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Add a file, link or note first, then we have something to read.'),
            ]);

            return back();
        }

        if ($site->sources()->where('fetch_status', FetchStatus::Pending->value)->exists()) {
            Inertia::flash('toast', [
                'type' => 'info',
                'message' => __('We are already reading these sources.'),
            ]);

            return back();
        }

        $site->sources()
            ->whereIn('type', $types)
            ->update([
                'fetch_status' => FetchStatus::Pending->value,
                'fail_reason' => null,
            ]);

        try {
            Bus::chain([
                new ReadSourcesJob($site),
                new ResearchSiteJob($site),
                new ExtractFactsJob($site),
            ])->dispatch();
        } catch (Throwable $e) {
            // The queue itself is down: do not leave the page polling forever.
            Log::error('Could not queue the reading pipeline', [
                'site_id' => $site->id,
                'error' => $e->getMessage(),
            ]);

            $progress->failUnfinished(
                $site,
                'We could not start reading. Check that the queue worker is running and try again.',
            );

            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('We could not start reading. Check that the queue worker is running and try again.'),
            ]);

            return back();
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Reading your sources now. This page updates by itself.'),
        ]);

        return back();
    }
}
