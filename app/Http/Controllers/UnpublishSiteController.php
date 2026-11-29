<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Publishing\SitePublisher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class UnpublishSiteController extends Controller
{
    public function __invoke(Request $request, Site $site, SitePublisher $publisher): RedirectResponse
    {
        Gate::authorize('view', $site);

        $publisher->unpublish($site);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Your site is offline. Its link is kept for next time.'),
        ]);

        return back();
    }
}
