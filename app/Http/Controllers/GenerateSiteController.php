<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Generation\GenerationStarter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * The "build my site" button: queue the generation job, or say plainly why it
 * cannot run yet.
 */
class GenerateSiteController extends Controller
{
    public function __invoke(Site $site, GenerationStarter $starter): RedirectResponse
    {
        Gate::authorize('view', $site);

        $problem = $starter->start($site);

        Inertia::flash('toast', $problem === null
            ? ['type' => 'success', 'message' => __('Writing your site now. This page updates by itself.')]
            : ['type' => 'error', 'message' => $problem]);

        return back();
    }
}
