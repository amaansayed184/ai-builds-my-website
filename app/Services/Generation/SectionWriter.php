<?php

namespace App\Services\Generation;

use App\Exceptions\AiUnavailable;
use App\Models\Fact;
use App\Models\Site;
use Illuminate\Support\Collection;

/**
 * Turns one section of AI copy into store-ready content.
 *
 * Shared by full generation and single-section regeneration, so the fact guard
 * and the "contact details come from facts" rule apply identically to both.
 */
class SectionWriter
{
    private const MAX_SERVICES = 8;

    public function __construct(
        private readonly FactGuard $guard,
        private readonly ConfirmedFacts $facts,
    ) {}

    /**
     * @param  array<string, mixed>  $draft
     * @param  Collection<int, Fact>  $facts
     * @return array{content: array<string, mixed>, notes: list<array{field: string, text: string, reason: string}>}|null
     *
     * @throws AiUnavailable
     */
    public function build(Site $site, string $key, array $draft, Collection $facts): ?array
    {
        $notes = [];

        $content = match ($key) {
            'hero' => $this->hero($site, $draft, $facts, $notes),
            'about' => $this->about($draft, $facts, $notes),
            'services' => $this->services($draft, $facts, $notes),
            'contact' => $this->contact($site, $draft, $facts, $notes),
            default => null,
        };

        if ($content === null) {
            return null;
        }

        return ['content' => $content, 'notes' => $notes];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  Collection<int, Fact>  $facts
     * @param  list<array{field: string, text: string, reason: string}>  $notes
     * @return array<string, mixed>
     */
    private function hero(Site $site, array $draft, Collection $facts, array &$notes): array
    {
        $headline = $this->copy('hero.headline', $this->required($draft, 'headline'), 90, $facts, $notes);

        return [
            'headline' => $headline !== ''
                ? $headline
                : $this->facts->businessName($site, $this->facts->byField($facts)),
            'subheadline' => $this->copy('hero.subheadline', $this->string($draft, 'subheadline'), 240, $facts, $notes),
            'cta' => $this->copy('hero.cta', $this->string($draft, 'cta'), 40, $facts, $notes),
        ];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  Collection<int, Fact>  $facts
     * @param  list<array{field: string, text: string, reason: string}>  $notes
     * @return array<string, mixed>
     */
    private function about(array $draft, Collection $facts, array &$notes): array
    {
        return [
            'heading' => $this->copy('about.heading', $this->required($draft, 'heading'), 90, $facts, $notes),
            'body' => $this->copy('about.body', $this->required($draft, 'body'), 900, $facts, $notes),
        ];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  Collection<int, Fact>  $facts
     * @param  list<array{field: string, text: string, reason: string}>  $notes
     * @return array<string, mixed>|null
     */
    private function services(array $draft, Collection $facts, array &$notes): ?array
    {
        $heading = $this->copy('services.heading', $this->string($draft, 'heading'), 90, $facts, $notes);
        $items = [];

        foreach (is_array($draft['items'] ?? null) ? $draft['items'] : [] as $item) {
            if (count($items) >= self::MAX_SERVICES || ! is_array($item)) {
                break;
            }

            $title = $this->copy(
                'services.items.title',
                is_string($item['title'] ?? null) ? $item['title'] : '',
                80,
                $facts,
                $notes,
            );

            if ($title === '') {
                continue;
            }

            $items[] = [
                'title' => $title,
                'description' => $this->copy(
                    'services.items.description',
                    is_string($item['description'] ?? null) ? $item['description'] : '',
                    300,
                    $facts,
                    $notes,
                ),
            ];
        }

        if ($heading === '' || $items === []) {
            return null;
        }

        return ['heading' => $heading, 'items' => $items];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  Collection<int, Fact>  $facts
     * @param  list<array{field: string, text: string, reason: string}>  $notes
     * @return array<string, mixed>
     */
    private function contact(Site $site, array $draft, Collection $facts, array &$notes): array
    {
        $values = $this->facts->byField($facts);

        return [
            'heading' => $this->copy('contact.heading', $this->required($draft, 'heading'), 90, $facts, $notes),
            'intro' => $this->copy('contact.intro', $this->string($draft, 'intro'), 400, $facts, $notes),
            // Contact details are copied from confirmed facts, never written by the AI.
            'details' => [
                'business_name' => $this->facts->businessName($site, $values),
                'phone' => $this->facts->first($values, 'phone'),
                'email' => $this->facts->first($values, 'email'),
                'address' => $this->facts->first($values, 'address'),
                'city' => $this->facts->first($values, 'city') ?? $site->city,
                'hours' => $this->facts->first($values, 'hours'),
                'social' => $values['social'] ?? [],
            ],
        ];
    }

    /**
     * Guard one piece of copy and keep a note of anything the guard removed.
     *
     * @param  Collection<int, Fact>  $facts
     * @param  list<array{field: string, text: string, reason: string}>  $notes
     */
    private function copy(string $field, string $text, int $limit, Collection $facts, array &$notes): string
    {
        $text = trim($text);

        if ($text === '') {
            return '';
        }

        $result = $this->guard->check(mb_substr($text, 0, $limit), $facts);

        foreach ($result->removed as $removal) {
            $notes[] = [
                'field' => $field,
                'text' => $removal['text'],
                'reason' => $removal['reason'],
            ];
        }

        return $result->text;
    }

    /**
     * @param  array<string, mixed>  $draft
     *
     * @throws AiUnavailable
     */
    private function required(array $draft, string $field): string
    {
        $value = $this->string($draft, $field);

        if ($value === '') {
            throw new AiUnavailable('The AI answer was incomplete. Try again.');
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $draft
     */
    private function string(array $draft, string $field): string
    {
        $value = $draft[$field] ?? null;

        return is_string($value) ? trim($value) : '';
    }
}
