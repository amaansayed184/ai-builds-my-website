<?php

namespace App\Services\Generation;

use App\Enums\SectionStatus;
use App\Models\Section;
use App\Models\Site;
use Illuminate\Support\Facades\DB;

/**
 * Saves section content and snapshots it in `section_versions`.
 *
 * Every write — the first build, a manual edit, a single-section rewrite —
 * goes through here, so the version history is never bypassed.
 */
class SectionStore
{
    /**
     * @param  array<string, mixed>  $content
     * @param  list<array{field: string, text: string, reason: string}>  $notes
     */
    public function save(
        Site $site,
        string $key,
        array $content,
        array $notes = [],
        ?SectionStatus $status = null,
    ): Section {
        return DB::transaction(function () use ($site, $key, $content, $notes, $status): Section {
            /** @var Section $section */
            $section = $site->sections()->updateOrCreate(
                ['key' => $key],
                [
                    'title' => SectionBlueprint::title($key),
                    'position' => SectionBlueprint::position($key),
                    'content' => $content,
                    'guard_notes' => $notes,
                    'status' => $status ?? ($notes === [] ? SectionStatus::Draft : SectionStatus::NeedsAttention),
                ],
            );

            $section->versions()->create([
                'version' => ($section->versions()->max('version') ?? 0) + 1,
                'content' => $content,
            ]);

            return $section;
        });
    }

    /**
     * Replace the whole site's sections with a fresh build, keeping a version
     * of each and dropping sections that are no longer produced.
     *
     * @param  array<string, array{content: array<string, mixed>, notes: list<array{field: string, text: string, reason: string}>}>  $sections
     */
    public function replace(Site $site, array $sections): void
    {
        DB::transaction(function () use ($site, $sections): void {
            $site->sections()->whereNotIn('key', array_keys($sections))->delete();

            foreach ($sections as $key => $data) {
                $this->save($site, $key, $data['content'], $data['notes']);
            }
        });
    }
}
