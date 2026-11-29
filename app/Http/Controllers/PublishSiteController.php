<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Publishing\SitePublisher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class PublishSiteController extends Controller
{
    public function __invoke(Request $request, Site $site, SitePublisher $publisher): RedirectResponse
    {
        Gate::authorize('view', $site);

        $problem = $publisher->publish($site);

        Inertia::flash('toast', $problem === null
            ? ['type' => 'success', 'message' => __('Your site is live. Anyone with the link can read it.')]
            : ['type' => 'error', 'message' => $problem]);

        return back();
    }
}
