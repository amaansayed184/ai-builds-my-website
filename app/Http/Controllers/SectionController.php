<?php

namespace App\Http\Controllers;

use App\Enums\SectionStatus;
use App\Enums\SiteStatus;
use App\Models\Section;
use App\Models\Site;
use App\Services\Facts\FactReview;
use App\Services\Generation\SectionStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The section editor: the owner's own wording, saved as a new version.
 *
 * Manual edits are not run through the fact guard. The guard exists to check
 * AI output (knowledge.md rule 7); the owner is the source, so their text is
 * confirmed by definition. Contact details are facts and are not editable here.
 */
class SectionController extends Controller
{
    public function edit(Site $site, Section $section, FactReview $review): Response
    {
        Gate::authorize('view', $site);

        return Inertia::render('sites/section', [
            'site' => [
                'id' => $site->id,
                'name' => $site->name,
                'status' => $site->status,
            ],
            'section' => [
                'id' => $section->id,
                'key' => $section->key,
                'title' => $section->title,
                'status' => $section->status,
                'version' => (int) ($section->versions()->max('version') ?? 1),
            ],
            'fields' => $this->fields($section),
            'notes' => $section->guard_notes ?? [],
            'details' => $section->key === 'contact'
                ? (is_array($section->content['details'] ?? null) ? $section->content['details'] : [])
                : [],
            'building' => $site->status === SiteStatus::Generating,
            'ai_configured' => filled(config('services.gemini.key')),
            'facts_ready' => $review->blockers($site) === [],
        ]);
    }

    public function update(Request $request, Site $site, Section $section, SectionStore $store): RedirectResponse
    {
        Gate::authorize('view', $site);

        $data = $request->validate($this->rules($section));

        /** @var array<string, mixed> $fields */
        $fields = $data['fields'];
        $allowed = array_column($this->fields($section), 'path');
        // `validated()` drops keys without rules, so compare against the input.
        $unknown = array_diff(array_keys((array) $request->input('fields', [])), $allowed);

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'fields' => __('That field does not belong to this section.'),
            ]);
        }

        // Start from the current content so contact details (facts) survive.
        $content = $section->content ?? [];

        foreach ($allowed as $path) {
            if (array_key_exists($path, $fields)) {
                data_set($content, $path, trim((string) $fields[$path]));
            }
        }

        $store->save($site, $section->key, $content, [], SectionStatus::Draft);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Saved. Your wording is kept as a new version.'),
        ]);

        return back();
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function rules(Section $section): array
    {
        $rules = ['fields' => ['required', 'array']];

        foreach ($this->fields($section) as $field) {
            $rules['fields.'.$field['path']] = $field['required']
                ? ['required', 'string', 'max:'.$field['max']]
                : ['nullable', 'string', 'max:'.$field['max']];
        }

        return $rules;
    }

    /**
     * The editable text of one section, as flat inputs the page can render.
     *
     * @return list<array{path: string, label: string, value: string, multiline: bool, max: int, required: bool}>
     */
    private function fields(Section $section): array
    {
        $content = $section->content ?? [];

        return match ($section->key) {
            'hero' => [
                $this->field($content, 'headline', 'Headline', false, 120, true),
                $this->field($content, 'subheadline', 'Subheadline', true, 300),
                $this->field($content, 'cta', 'Button label', false, 40),
            ],
            'about' => [
                $this->field($content, 'heading', 'Heading', false, 90, true),
                $this->field($content, 'body', 'Text', true, 3000, true),
            ],
            'services' => $this->serviceFields($content),
            'contact' => [
                $this->field($content, 'heading', 'Heading', false, 90, true),
                $this->field($content, 'intro', 'Intro text', true, 400),
            ],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $content
     * @return list<array{path: string, label: string, value: string, multiline: bool, max: int, required: bool}>
     */
    private function serviceFields(array $content): array
    {
        $fields = [$this->field($content, 'heading', 'Heading', false, 90, true)];
        $items = is_array($content['items'] ?? null) ? $content['items'] : [];

        foreach (array_values($items) as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $fields[] = $this->field($content, "items.{$index}.title", 'Service '.($index + 1), false, 100, true);
            $fields[] = $this->field($content, "items.{$index}.description", 'Description '.($index + 1), true, 300);
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array{path: string, label: string, value: string, multiline: bool, max: int, required: bool}
     */
    private function field(
        array $content,
        string $path,
        string $label,
        bool $multiline,
        int $max,
        bool $required = false,
    ): array {
        $value = data_get($content, $path);

        return [
            'path' => $path,
            'label' => $label,
            'value' => is_string($value) ? $value : '',
            'multiline' => $multiline,
            'max' => $max,
            'required' => $required,
        ];
    }
}
