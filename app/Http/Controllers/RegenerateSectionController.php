<?php

namespace App\Http\Controllers;

use App\Models\Section;
use App\Models\Site;
use App\Services\Generation\GenerationStarter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Rewrite one section with the AI, leaving every other section alone.
 */
class RegenerateSectionController extends Controller
{
    public function __invoke(Site $site, Section $section, GenerationStarter $starter): RedirectResponse
    {
        Gate::authorize('view', $site);

        $problem = $starter->startSection($site, $section);

        Inertia::flash('toast', $problem === null
            ? ['type' => 'success', 'message' => __('Rewriting that section now. It keeps the facts you confirmed.')]
            : ['type' => 'error', 'message' => $problem]);

        return back();
    }
}
