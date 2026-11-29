<?php

namespace App\Http\Controllers;

use App\Enums\FetchStatus;
use App\Enums\SiteStatus;
use App\Enums\SourceType;
use App\Http\Requests\StoreSiteRequest;
use App\Models\Section;
use App\Models\Site;
use App\Models\Source;
use App\Services\Generation\GenerationProgress;
use App\Services\Sources\ReadProgress;
use App\Support\IniSize;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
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
        return Inertia::render('sites/create', [
            // What PHP itself will accept, so the wizard can refuse a file before
            // sending a request that PHP would throw away before Laravel runs.
            // 0 means the ini setting is unlimited.
            'uploadLimits' => [
                'file' => IniSize::bytes((string) ini_get('upload_max_filesize')),
                'request' => IniSize::bytes((string) ini_get('post_max_size')),
            ],
        ]);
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
    public function show(Site $site, ReadProgress $progress, GenerationProgress $generation): Response
    {
        Gate::authorize('view', $site);

        // A job whose worker died would leave the page waiting forever; clear
        // both halves of the pipeline here.
        $progress->failIfStalled($site);
        $generation->failIfStalled($site);

        $site->load([
            'sources' => fn ($query) => $query->orderBy('id'),
            'sections' => fn ($query) => $query->orderBy('position'),
        ]);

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
            'building' => $site->status === SiteStatus::Generating,
            'generation_error' => $site->generation_error,
            'published_url' => $site->published_at !== null && $site->slug !== null
                ? route('sites.public', $site->slug)
                : null,
            'sections' => $site->sections->map(fn (Section $section): array => [
                'id' => $section->id,
                'key' => $section->key,
                'title' => $section->title,
                'status' => $section->status,
                'notes_count' => count($section->guard_notes ?? []),
                'preview' => $this->sectionPreview($section),
            ])->values(),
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

    /**
     * One line that tells the owner what a section actually says.
     */
    private function sectionPreview(Section $section): string
    {
        $content = $section->content ?? [];
        $details = is_array($content['details'] ?? null) ? $content['details'] : [];
        $items = is_array($content['items'] ?? null) ? $content['items'] : [];

        return match ($section->key) {
            'hero' => (string) ($content['headline'] ?? ''),
            'about' => Str::limit((string) ($content['body'] ?? ''), 110),
            'services' => count($items).(count($items) === 1 ? ' service' : ' services'),
            'contact' => (string) ($details['address'] ?? $details['phone'] ?? 'Contact details'),
            default => '',
        };
    }
}
