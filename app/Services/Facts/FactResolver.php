<?php

namespace App\Services\Facts;

use App\Enums\FactStatus;
use App\Enums\QuestionStatus;
use App\Enums\SiteStatus;
use App\Models\Fact;
use App\Models\Site;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Normalises facts, merges the ones that mean the same thing, and turns the
 * rest into explicit conflicts with a question for the owner.
 *
 * This is knowledge.md rules 2 and 4 in code: nothing is quietly thrown away
 * when two sources disagree, and nothing becomes `confirmed` by accident.
 */
class FactResolver
{
    public function __construct(private readonly FactNormalizer $normalizer) {}

    public function resolve(Site $site): void
    {
        DB::transaction(function () use ($site): void {
            /** @var Collection<int, Fact> $facts */
            $facts = $site->facts()
                ->where('status', '!=', FactStatus::Rejected->value)
                ->orderBy('id')
                ->get();

            foreach ($facts as $fact) {
                $fact->normalized = $this->normalizer->normalize($fact->field, $fact->value);
                $fact->save();
            }

            /** @var Collection<string, Collection<int, Fact>> $groups */
            $groups = $facts->groupBy('field');

            foreach ($groups as $field => $group) {
                $field = (string) $field;

                /** @var Collection<int, Fact> $group */

                // Merge equal values first, then compare what is left: a field
                // is only in conflict when the surviving values differ.
                $kept = [];

                foreach ($group->groupBy(fn (Fact $fact): string => $this->key($fact)) as $subgroup) {
                    /** @var Collection<int, Fact> $subgroup */
                    $merged = $this->merge($subgroup);

                    if ($merged instanceof Fact) {
                        $kept[] = $merged;
                    }
                }

                if ($kept === []) {
                    continue;
                }

                if (FactFields::isSingleValued($field) && count($kept) > 1) {
                    foreach ($kept as $fact) {
                        $fact->update(['status' => FactStatus::Conflict]);
                    }

                    $this->askAboutConflict($site, $field, new Collection($kept));

                    continue;
                }

                $this->closeQuestions($site, $field, $kept[0]->value);
            }

            $this->askAboutMissing($site);
            $this->syncSiteStatus($site);
        });
    }

    /**
     * Several rows that agree become one fact with every source attached.
     *
     * @param  Collection<int, Fact>  $group
     */
    private function merge(Collection $group): ?Fact
    {
        $primary = $group->first(fn (Fact $fact): bool => $fact->status === FactStatus::Confirmed)
            ?? $group->first();

        if (! $primary instanceof Fact) {
            return null;
        }

        $status = $group->contains(fn (Fact $fact): bool => $fact->status === FactStatus::Confirmed)
            ? FactStatus::Confirmed
            : FactStatus::Unverified;

        $primary->update(['status' => $status]);

        $sourceIds = $group->pluck('source_id')
            ->filter(fn (mixed $id): bool => is_int($id) || is_string($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($sourceIds !== []) {
            $primary->sources()->syncWithoutDetaching($sourceIds);
        }

        $group->each(function (Fact $fact) use ($primary): void {
            if ($fact->id !== $primary->id) {
                $fact->delete();
            }
        });

        return $primary;
    }

    /**
     * The key two values must share to count as the same fact.
     */
    private function key(Fact $fact): string
    {
        $normalized = (string) $fact->normalized;

        return $normalized !== '' ? $normalized : mb_strtolower(trim($fact->value));
    }

    /**
     * @param  Collection<int, Fact>  $group
     */
    private function askAboutConflict(Site $site, string $field, Collection $group): void
    {
        $values = $group->pluck('value')->unique()->implode(' / ');
        $label = mb_strtolower(FactFields::label($field));

        $site->questions()->updateOrCreate(
            ['field' => $field, 'status' => QuestionStatus::Open->value],
            [
                'question' => "We found more than one {$label}: {$values}. Which one is right?",
                'answer' => null,
            ],
        );
    }

    /**
     * Fields the owner may want to fill in, even when nothing was found.
     */
    private function askAboutMissing(Site $site): void
    {
        $found = $site->facts()
            ->where('status', '!=', FactStatus::Rejected->value)
            ->pluck('field')
            ->all();

        foreach (FactFields::REQUIRED as $field) {
            if (in_array($field, $found, true)) {
                continue;
            }

            // A site always knows its name and city from the intake form.
            if ($field === 'business_name' || $field === 'city') {
                continue;
            }

            $label = mb_strtolower(FactFields::label($field));

            $site->questions()->firstOrCreate([
                'field' => $field,
                'status' => QuestionStatus::Open->value,
            ], [
                'question' => "We could not find your {$label}. Add it if you want it on your site.",
            ]);
        }
    }

    private function closeQuestions(Site $site, string $field, mixed $answer): void
    {
        $site->questions()
            ->where('field', $field)
            ->where('status', QuestionStatus::Open->value)
            ->update([
                'status' => QuestionStatus::Answered->value,
                'answer' => is_string($answer) ? $answer : null,
            ]);
    }

    /**
     * Conflicts make the site `needs_input`; resolving them returns it to
     * `draft`. A site the owner already approved is never downgraded here.
     */
    private function syncSiteStatus(Site $site): void
    {
        $site->refresh();

        if (in_array($site->status, [
            SiteStatus::Ready,
            SiteStatus::Generating,
            SiteStatus::Generated,
            SiteStatus::Published,
        ], true)) {
            return;
        }

        $hasConflict = $site->facts()
            ->where('status', FactStatus::Conflict->value)
            ->exists();

        $site->update([
            'status' => $hasConflict ? SiteStatus::NeedsInput : SiteStatus::Draft,
        ]);
    }
}
