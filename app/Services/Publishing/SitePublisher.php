<?php

namespace App\Services\Publishing;

use App\Enums\SiteStatus;
use App\Models\Site;
use App\Services\Facts\FactReview;
use Illuminate\Support\Str;

/**
 * Puts a finished site on a public link, or takes it down again.
 *
 * Publishing is refused while the site has no pages or while a required fact is
 * still unconfirmed: the public page must only ever show things the owner has
 * agreed to (knowledge.md rules 1, 2 and 4).
 */
class SitePublisher
{
    public function __construct(private readonly FactReview $review) {}

    /**
     * @return string|null a plain reason when publishing is refused
     */
    public function publish(Site $site): ?string
    {
        $site->refresh();

        if ($site->status === SiteStatus::Generating) {
            return 'Your site is still being written. Publish it once that finishes.';
        }

        if (! $site->sections()->exists()) {
            return 'Build your site before publishing it.';
        }

        $blockers = $this->review->blockers($site);

        if ($blockers !== []) {
            return $blockers[0];
        }

        $site->update([
            'slug' => $site->slug ?? $this->slug($site),
            'status' => SiteStatus::Published,
            'published_at' => now(),
        ]);

        return null;
    }

    /**
     * Take the page offline. The slug is kept so the same link works again.
     */
    public function unpublish(Site $site): void
    {
        $site->update([
            'status' => SiteStatus::Generated,
            'published_at' => null,
        ]);
    }

    public function isPublished(Site $site): bool
    {
        return $site->published_at !== null;
    }

    /**
     * A readable, unique slug derived from the business name.
     */
    private function slug(Site $site): string
    {
        $base = Str::slug($site->name);
        $base = $base !== '' ? $base : 'site';
        $slug = $base;
        $suffix = 2;

        while (Site::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
