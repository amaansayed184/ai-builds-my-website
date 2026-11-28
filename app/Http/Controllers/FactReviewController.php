<?php

namespace App\Http\Controllers;

use App\Enums\FactStatus;
use App\Enums\QuestionStatus;
use App\Enums\SiteStatus;
use App\Enums\SourceType;
use App\Models\Fact;
use App\Models\Site;
use App\Models\Source;
use App\Services\Facts\FactFields;
use App\Services\Facts\FactResolver;
use App\Services\Facts\FactReview;
use App\Services\Generation\GenerationStarter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The review screen: every fact we found, where it came from, and the owner's
 * decision on it. Nothing is generated until this page says it is ready.
 */
class FactReviewController extends Controller
{
    public function index(Site $site, FactResolver $resolver, FactReview $review): Response
    {
        Gate::authorize('view', $site);

        // Recompute merges, conflicts and questions from the facts on disk, so
        // the page always shows the current truth.
        $resolver->resolve($site);

        $facts = $site->facts()->orderBy('id')->get();
        $kept = $facts->filter(fn (Fact $fact): bool => $fact->status !== FactStatus::Rejected);
        $rejected = $facts->filter(fn (Fact $fact): bool => $fact->status === FactStatus::Rejected)->values();

        $fields = [];

        foreach (FactFields::LABELS as $field => $label) {
            $group = $kept->where('field', $field)->values();

            // Show fields we have something for, plus the important ones we
            // could not find, so the owner can fill the gap.
            if ($group->isEmpty() && ! in_array($field, FactFields::REQUIRED, true)) {
                continue;
            }

            $fields[] = [
                'field' => $field,
                'label' => $label,
                'single' => FactFields::isSingleValued($field),
                'has_conflict' => $group->contains(
                    fn (Fact $fact): bool => $fact->status === FactStatus::Conflict,
                ),
                'question' => $site->questions()
                    ->where('field', $field)
                    ->where('status', QuestionStatus::Open->value)
                    ->value('question'),
                'facts' => $group->map(fn (Fact $fact): array => $this->factPayload($site, $fact))->all(),
            ];
        }

        $blockers = $review->blockers($site);

        return Inertia::render('sites/review', [
            'site' => [
                'id' => $site->id,
                'name' => $site->name,
                'city' => $site->city,
                'status' => $site->status,
            ],
            'fields' => $fields,
            'rejected' => $rejected->map(fn (Fact $fact): array => $this->factPayload($site, $fact))->all(),
            'summary' => $review->counts($site),
            'gate' => [
                'ready' => $blockers === [],
                'blockers' => $blockers,
            ],
        ]);
    }

    /**
     * The owner says the review is done. Only then may a site be generated.
     */
    public function complete(Site $site, FactReview $review, GenerationStarter $starter): RedirectResponse
    {
        Gate::authorize('view', $site);

        $blockers = $review->blockers($site);

        if ($blockers !== []) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $blockers[0],
            ]);

            return back();
        }

        $site->update(['status' => SiteStatus::Ready]);

        $problem = $starter->start($site);

        Inertia::flash('toast', $problem === null
            ? ['type' => 'success', 'message' => __('Confirmed. We are writing your site from these facts now.')]
            : ['type' => 'error', 'message' => $problem]);

        return to_route('sites.show', $site);
    }

    /**
     * @return array<string, mixed>
     */
    private function factPayload(Site $site, Fact $fact): array
    {
        return [
            'id' => $fact->id,
            'field' => $fact->field,
            'value' => $fact->value,
            'status' => $fact->status,
            'note' => $fact->note,
            'sources' => $fact->sources()
                ->get()
                ->map(fn (Source $source): array => [
                    'id' => $source->id,
                    'label' => $source->label ?? $source->original_name ?? $source->url ?? $source->type->value,
                    'type' => $source->type,
                    'url' => $source->url,
                    'file_url' => $source->type === SourceType::File
                        ? route('sources.file', [$site, $source])
                        : null,
                ])
                ->all(),
        ];
    }
}
