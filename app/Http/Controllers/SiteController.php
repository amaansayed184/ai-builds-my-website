<?php

namespace App\Http\Controllers;

use App\Enums\FetchStatus;
use App\Enums\SiteStatus;
use App\Enums\SourceType;
use App\Http\Requests\StoreSiteRequest;
use App\Models\Site;
use App\Models\Source;
use App\Services\Sources\ReadProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SiteController extends Controller
{
    /**
     * The dashboard: everything this user has started.
     */
    public function index(Request $request): Response
    {
        $sites = $request->user()->sites()
            ->withCount('sources')
            ->latest()
            ->get()
            ->map(fn (Site $site): array => [
                'id' => $site->id,
                'name' => $site->name,
                'city' => $site->city,
                'status' => $site->status,
                'sources_count' => $site->sources_count,
                'created_at' => $site->created_at?->toIso8601String(),
            ]);

        return Inertia::render('sites/index', [
            'sites' => $sites,
        ]);
    }

    /**
     * The intake form: name, city, links, notes and files.
     */
    public function create(): Response
    {
        return Inertia::render('sites/create');
    }

    /**
     * Save the intake and record one source per link, note and file.
     */
    public function store(StoreSiteRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $site = DB::transaction(function () use ($request, $data): Site {
            /** @var Site $site */
            $site = $request->user()->sites()->create([
                'name' => $data['name'],
                'city' => $data['city'],
                'status' => SiteStatus::Draft,
            ]);

            if (filled($data['website'] ?? null)) {
                $site->sources()->create([
                    'type' => SourceType::Link,
                    'label' => 'Website',
                    'url' => $data['website'],
                ]);
            }

            foreach ($data['links'] ?? [] as $url) {
                $site->sources()->create([
                    'type' => SourceType::Link,
                    'url' => $url,
                ]);
            }

            if (filled($data['notes'] ?? null)) {
                $site->sources()->create([
                    'type' => SourceType::User,
                    'label' => 'Notes from the owner',
                    'raw_text' => $data['notes'],
                ]);
            }

            foreach ($request->file('files') ?? [] as $file) {
                $path = $file->store("sites/{$site->id}/sources", 'local');

                $site->sources()->create([
                    'type' => SourceType::File,
                    'label' => $file->getClientOriginalName(),
                    'path' => $path,
                    'original_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getMimeType(),
                    'size' => $file->getSize(),
                ]);
            }

            return $site;
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Saved. Next we read what you gave us.'),
        ]);

        return to_route('sites.show', $site);
    }

    /**
     * What we captured for one site, with the sources listed.
     */
    public function show(Site $site, ReadProgress $progress): Response
    {
        Gate::authorize('view', $site);

        // A read whose job died would stay "Reading" forever; clear it here.
        $progress->failIfStalled($site);

        $site->load(['sources' => fn ($query) => $query->orderBy('id')]);

        return Inertia::render('sites/show', [
            'site' => [
                'id' => $site->id,
                'name' => $site->name,
                'city' => $site->city,
                'status' => $site->status,
                'created_at' => $site->created_at?->toIso8601String(),
            ],
            'reading' => $site->sources->contains(
                fn (Source $source): bool => $source->fetch_status === FetchStatus::Pending,
            ),
            'facts_count' => $site->facts()->count(),
            'ai_configured' => filled(config('services.gemini.key')),
            'sources' => $site->sources->map(fn (Source $source): array => [
                'id' => $source->id,
                'type' => $source->type,
                'label' => $source->label,
                'url' => $source->url,
                'original_name' => $source->original_name,
                'mime_type' => $source->mime_type,
                'size' => $source->size,
                'fetch_status' => $source->fetch_status,
                'fail_reason' => $source->fail_reason,
                'file_url' => $source->type === SourceType::File
                    ? route('sources.file', [$site, $source])
                    : null,
            ]),
        ]);
    }
}
