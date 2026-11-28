<?php

namespace App\Http\Controllers;

use App\Enums\FactStatus;
use App\Models\Fact;
use App\Models\Site;
use App\Services\Facts\FactFields;
use App\Services\Facts\FactResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * The owner's decisions on individual facts: confirm, reject, or type the
 * right value themselves.
 *
 * A confirmed fact in a single-valued field wins: the other values for that
 * field are rejected and the conflict question is closed.
 */
class FactController extends Controller
{
    public function update(Request $request, Site $site, Fact $fact, FactResolver $resolver): RedirectResponse
    {
        Gate::authorize('view', $site);

        $data = $request->validate([
            'status' => ['required', 'string', Rule::in([
                FactStatus::Confirmed->value,
                FactStatus::Rejected->value,
            ])],
        ]);

        if ($data['status'] === FactStatus::Confirmed->value) {
            $fact->update(['status' => FactStatus::Confirmed]);
            $this->rejectSiblings($site, $fact);
        } else {
            $fact->update(['status' => FactStatus::Rejected]);
        }

        $resolver->resolve($site);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return back();
    }

    /**
     * The owner types a value we did not find (or a better one). Their own
     * words are confirmed by definition (knowledge.md rule 2).
     */
    public function store(Request $request, Site $site, FactResolver $resolver): RedirectResponse
    {
        Gate::authorize('view', $site);

        $data = $request->validate([
            'field' => ['required', 'string', Rule::in(array_keys(FactFields::LABELS))],
            'value' => ['required', 'string', 'max:500'],
        ]);

        $fact = $site->facts()->create([
            'field' => $data['field'],
            'value' => trim($data['value']),
            'status' => FactStatus::Confirmed,
            'note' => 'Typed by you',
        ]);

        $this->rejectSiblings($site, $fact);

        $resolver->resolve($site);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Added as confirmed. It will be used on your site.'),
        ]);

        return back();
    }

    /**
     * Confirm everything found online in one go. Conflicts stay open.
     */
    public function confirmAll(Site $site, FactResolver $resolver): RedirectResponse
    {
        Gate::authorize('view', $site);

        $site->facts()
            ->where('status', FactStatus::Unverified->value)
            ->update(['status' => FactStatus::Confirmed->value]);

        $resolver->resolve($site);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Everything still waiting was confirmed.'),
        ]);

        return back();
    }

    /**
     * Only one value can survive in a single-valued field.
     */
    private function rejectSiblings(Site $site, Fact $fact): void
    {
        if (! FactFields::isSingleValued($fact->field)) {
            return;
        }

        $site->facts()
            ->where('field', $fact->field)
            ->where('id', '!=', $fact->id)
            ->where('status', '!=', FactStatus::Rejected->value)
            ->update(['status' => FactStatus::Rejected->value]);
    }
}
