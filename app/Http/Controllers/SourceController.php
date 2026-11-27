<?php

namespace App\Http\Controllers;

use App\Enums\SourceType;
use App\Models\Site;
use App\Models\Source;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SourceController extends Controller
{
    /**
     * Uploaded files live on the private disk; only the owner can fetch them.
     */
    public function __invoke(Site $site, Source $source): StreamedResponse
    {
        Gate::authorize('view', $site);

        abort_unless($source->type === SourceType::File && filled($source->path), 404);

        $disk = Storage::disk('local');

        abort_unless($disk->exists($source->path), 404);

        return $disk->response($source->path, $source->original_name ?? basename((string) $source->path), [
            'Content-Type' => $source->mime_type ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
