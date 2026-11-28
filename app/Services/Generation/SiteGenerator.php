<?php

namespace App\Services\Generation;

use App\Enums\FactStatus;
use App\Enums\SectionStatus;
use App\Enums\SiteStatus;
use App\Exceptions\AiUnavailable;
use App\Models\Fact;
use App\Models\Section;
use App\Models\Site;
use App\Services\Ai\GeminiClient;
use App\Services\Facts\FactFields;
use App\Services\Facts\FactReview;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Writes the site's sections from confirmed facts only.
 *
 * The AI supplies wording; it never supplies contact details, prices or
 * addresses. Those are copied from `facts` where the owner confirmed them, and
 * every generated sentence passes the fact guard before it is stored
 * (knowledge.md rules 1, 2 and 7).
 */
class SiteGenerator
{
    /** Fixed section order, so regeneration cannot reorder the page. */
    private const TITLES = [
        'hero' => 'Hero',
        'about' => 'About us',
        'services' => 'What we offer',
        'contact' => 'Contact',
    ];

    private const MAX_SERVICES = 8;

    private const SYSTEM = 'You write short, warm website copy for small businesses. You use only the confirmed facts you are given. You never invent a phone number, address, email, price, award, staff member, service or date. You never use superlatives the facts do not support. You write plain British English, no emoji, no markdown, no HTML.';

    /** @var array<string, mixed> */
    private const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'hero' => [
                'type' => 'object',
                'properties' => [
                    'headline' => ['type' => 'string'],
                    'subheadline' => ['type' => 'string'],
                    'cta' => ['type' => 'string'],
                ],
                'required' => ['headline', 'subheadline'],
            ],
            'about' => [
                'type' => 'object',
                'properties' => [
                    'heading' => ['type' => 'string'],
                    'body' => ['type' => 'string'],
                ],
                'required' => ['heading', 'body'],
            ],
            'services' => [
                'type' => 'object',
                'properties' => [
                    'heading' => ['type' => 'string'],
                    'items' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'title' => ['type' => 'string'],
                                'description' => ['type' => 'string'],
                            ],
                            'required' => ['title', 'description'],
                        ],
                    ],
                ],
                'required' => ['heading'],
            ],
            'contact' => [
                'type' => 'object',
                'properties' => [
                    'heading' => ['type' => 'string'],
                    'intro' => ['type' => 'string'],
                ],
                'required' => ['heading', 'intro'],
            ],
        ],
        'required' => ['hero', 'about', 'contact'],
    ];

    public function __construct(
        private readonly GeminiClient $ai,
        private readonly FactGuard $guard,
        private readonly FactReview $review,
    ) {}

    /**
     * @return int how many sections were written
     *
     * @throws AiUnavailable
     */
    public function generate(Site $site): int
    {
        if (! $this->ai->isConfigured()) {
            throw new AiUnavailable('Writing a site needs a Gemini API key. Add GEMINI_API_KEY to .env and try again.');
        }

        $blockers = $this->review->blockers($site);

        if ($blockers !== []) {
            throw new AiUnavailable($blockers[0]);
        }

        /** @var Collection<int, Fact> $facts */
        $facts = $site->facts()
            ->where('status', FactStatus::Confirmed->value)
            ->orderBy('id')
            ->get();

        if ($facts->isEmpty()) {
            throw new AiUnavailable('Confirm at least one fact before we write your site.');
        }

        $reply = $this->ai->generate(
            self::SYSTEM,
            [['text' => $this->prompt($site, $facts)]],
            self::SCHEMA,
        );

        $sections = $this->build($site, $this->validated($reply['json']), $facts);
        $this->store($site, $sections);

        $site->update([
            'status' => SiteStatus::Generated,
            'generation_error' => null,
            'generated_at' => now(),
        ]);

        return count($sections);
    }

    /**
     * Turns the AI's JSON into section rows, with the guard applied.
     *
     * @param  array<string, mixed>  $draft
     * @param  Collection<int, Fact>  $facts
     * @return array<int, array{key: string, title: string, position: int, content: array<string, mixed>, guard_notes: list<array{field: string, text: string, reason: string}>, status: SectionStatus}>
     */
    private function build(Site $site, array $draft, Collection $facts): array
    {
        $notes = ['hero' => [], 'about' => [], 'services' => [], 'contact' => []];
        $byField = $this->valuesByField($facts);

        /** @var array<string, mixed> $hero */
        $hero = $draft['hero'];
        /** @var array<string, mixed> $about */
        $about = $draft['about'];
        /** @var array<string, mixed> $contact */
        $contact = $draft['contact'];

        $sections = [
            [
                'key' => 'hero',
                'title' => self::TITLES['hero'],
                'position' => 10,
                'content' => [
                    'headline' => $this->copy('hero.headline', (string) $hero['headline'], 90, $facts, $notes['hero'])
                        ?: $this->businessName($site, $byField),
                    'subheadline' => $this->copy('hero.subheadline', (string) $hero['subheadline'], 240, $facts, $notes['hero']),
                    'cta' => $this->copy('hero.cta', (string) ($hero['cta'] ?? ''), 40, $facts, $notes['hero']),
                ],
            ],
            [
                'key' => 'about',
                'title' => self::TITLES['about'],
                'position' => 20,
                'content' => [
                    'heading' => $this->copy('about.heading', (string) $about['heading'], 90, $facts, $notes['about']),
                    'body' => $this->copy('about.body', (string) $about['body'], 900, $facts, $notes['about']),
                ],
            ],
            [
                'key' => 'contact',
                'title' => self::TITLES['contact'],
                'position' => 40,
                'content' => [
                    'heading' => $this->copy('contact.heading', (string) $contact['heading'], 90, $facts, $notes['contact']),
                    'intro' => $this->copy('contact.intro', (string) $contact['intro'], 400, $facts, $notes['contact']),
                    // Contact details are copied from confirmed facts, never written by the AI.
                    'details' => [
                        'business_name' => $this->businessName($site, $byField),
                        'phone' => $this->first($byField, 'phone'),
                        'email' => $this->first($byField, 'email'),
                        'address' => $this->first($byField, 'address'),
                        // The intake form's city is owner-provided, so it is as
                        // trustworthy as a confirmed fact.
                        'city' => $this->first($byField, 'city') ?? $site->city,
                        'hours' => $this->first($byField, 'hours'),
                        'social' => $byField['social'] ?? [],
                    ],
                ],
            ],
        ];

        $services = $this->services($draft, $facts, $notes['services']);

        if ($services !== null) {
            $sections[] = [
                'key' => 'services',
                'title' => self::TITLES['services'],
                'position' => 30,
                'content' => $services,
            ];
        }

        return array_map(fn (array $section): array => $section + [
            'guard_notes' => $notes[$section['key']],
            'status' => $notes[$section['key']] === [] ? SectionStatus::Draft : SectionStatus::NeedsAttention,
        ], $sections);
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  Collection<int, Fact>  $facts
     * @param  list<array{field: string, text: string, reason: string}>  $notes
     * @return array{heading: string, items: list<array{title: string, description: string}>}|null
     */
    private function services(array $draft, Collection $facts, array &$notes): ?array
    {
        $draftServices = $draft['services'] ?? null;

        if (! is_array($draftServices)) {
            return null;
        }

        $heading = $this->copy('services.heading', (string) ($draftServices['heading'] ?? ''), 90, $facts, $notes);
        $items = [];

        foreach (is_array($draftServices['items'] ?? null) ? $draftServices['items'] : [] as $item) {
            if (count($items) >= self::MAX_SERVICES || ! is_array($item)) {
                break;
            }

            $title = $this->copy(
                'services.items.title',
                (string) ($item['title'] ?? ''),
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
                    (string) ($item['description'] ?? ''),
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
     * Strict shape check on the AI's JSON. Anything unusable is a plain error,
     * never a half-written page.
     *
     * @param  array<string, mixed>|null  $json
     * @return array<string, mixed>
     *
     * @throws AiUnavailable
     */
    private function validated(?array $json): array
    {
        if ($json === null) {
            throw new AiUnavailable('The AI did not send usable copy. Try building your site again.');
        }

        foreach (['hero', 'about', 'contact'] as $key) {
            if (! is_array($json[$key] ?? null)) {
                throw new AiUnavailable('The AI answer was incomplete. Try building your site again.');
            }
        }

        $hero = $json['hero'];
        $about = $json['about'];
        $contact = $json['contact'];

        if (! is_string($hero['headline'] ?? null) || trim($hero['headline']) === '') {
            throw new AiUnavailable('The AI answer had no headline. Try building your site again.');
        }

        if (! is_string($about['body'] ?? null) || trim($about['body']) === '') {
            throw new AiUnavailable('The AI answer had no about text. Try building your site again.');
        }

        if (! is_string($contact['intro'] ?? null)) {
            throw new AiUnavailable('The AI answer had no contact text. Try building your site again.');
        }

        return $json;
    }

    /**
     * Write sections and a version snapshot, replacing the previous build.
     *
     * @param  array<int, array{key: string, title: string, position: int, content: array<string, mixed>, guard_notes: list<array{field: string, text: string, reason: string}>, status: SectionStatus}>  $sections
     */
    private function store(Site $site, array $sections): void
    {
        DB::transaction(function () use ($site, $sections): void {
            $keys = array_column($sections, 'key');

            $site->sections()->whereNotIn('key', $keys)->delete();

            foreach ($sections as $data) {
                /** @var Section $section */
                $section = $site->sections()->updateOrCreate(
                    ['key' => $data['key']],
                    [
                        'title' => $data['title'],
                        'position' => $data['position'],
                        'content' => $data['content'],
                        'guard_notes' => $data['guard_notes'],
                        'status' => $data['status'],
                    ],
                );

                $section->versions()->create([
                    'version' => ($section->versions()->max('version') ?? 0) + 1,
                    'content' => $data['content'],
                ]);
            }
        });
    }

    /**
     * @param  Collection<int, Fact>  $facts
     */
    private function prompt(Site $site, Collection $facts): string
    {
        $values = $this->valuesByField($facts);
        $lines = [];

        foreach ($values as $field => $fieldValues) {
            $lines[] = '- '.FactFields::label($field).': '.implode('; ', $fieldValues);
        }

        $factsText = implode("\n", $lines);
        $name = $this->businessName($site, $values);

        return <<<PROMPT
        Business: {$name}
        City: {$site->city}

        CONFIRMED FACTS — the only information you may use:
        {$factsText}

        Write the website copy for this business.

        Rules:
        - Use only the facts above. Do not invent names, numbers, addresses, prices, awards, years, people, services or opening hours.
        - Never guess or fill a gap. If something is missing, write around it.
        - Do not use superlatives ("best", "award-winning", "world-class", "number one") unless a fact says so.
        - Do not write phone numbers, emails, addresses, prices or years in the copy: the app adds those from the facts.
        - Hero headline: under 70 characters, no full stop. Subheadline: one or two short sentences. CTA: two to four words.
        - About body: two short paragraphs separated by a blank line, under 700 characters.
        - Services: one item per confirmed service fact, at most 8, each description under 200 characters.
        - Contact intro: one friendly sentence about getting in touch.
        - Plain British English. No emoji, no markdown, no HTML, no exclamation marks.
        PROMPT;
    }

    /**
     * @param  Collection<int, Fact>  $facts
     * @return array<string, list<string>>
     */
    private function valuesByField(Collection $facts): array
    {
        $values = [];

        foreach ($facts as $fact) {
            if (! array_key_exists($fact->field, FactFields::LABELS)) {
                continue;
            }

            $values[$fact->field][] = $fact->value;
        }

        return $values;
    }

    /**
     * @param  array<string, list<string>>  $values
     */
    private function first(array $values, string $field): ?string
    {
        return $values[$field][0] ?? null;
    }

    /**
     * @param  array<string, list<string>>  $values
     */
    private function businessName(Site $site, array $values): string
    {
        return $values['business_name'][0] ?? $site->name;
    }
}
