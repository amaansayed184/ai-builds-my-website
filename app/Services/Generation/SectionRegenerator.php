<?php

namespace App\Services\Generation;

use App\Exceptions\AiUnavailable;
use App\Models\Fact;
use App\Models\Section;
use App\Models\Site;
use App\Services\Ai\GeminiClient;
use App\Services\Facts\FactReview;
use Illuminate\Support\Collection;

/**
 * Rewrites one section and leaves the rest of the site exactly as it is.
 *
 * Same rules as a full build: confirmed facts only, the fact guard on every
 * sentence, contact details copied from facts, and a new version saved so the
 * previous wording is never lost.
 */
class SectionRegenerator
{
    private const SYSTEM = 'You rewrite one section of a small business website. You use only the confirmed facts you are given. You never invent a phone number, address, email, price, award, staff member, service or date. You never use superlatives the facts do not support. You write plain British English, no emoji, no markdown, no HTML.';

    public function __construct(
        private readonly GeminiClient $ai,
        private readonly SectionWriter $writer,
        private readonly SectionStore $store,
        private readonly FactReview $review,
        private readonly ConfirmedFacts $facts,
    ) {}

    /**
     * @throws AiUnavailable
     */
    public function regenerate(Site $site, Section $section): void
    {
        if (! SectionBlueprint::exists($section->key)) {
            throw new AiUnavailable('That part of the page cannot be rewritten.');
        }

        if (! $this->ai->isConfigured()) {
            throw new AiUnavailable('Rewriting a section needs a Gemini API key. Add GEMINI_API_KEY to .env and try again.');
        }

        $blockers = $this->review->blockers($site);

        if ($blockers !== []) {
            throw new AiUnavailable($blockers[0]);
        }

        $confirmed = $this->facts->forSite($site);

        if ($confirmed->isEmpty()) {
            throw new AiUnavailable('Confirm at least one fact before we rewrite a section.');
        }

        $reply = $this->ai->generate(
            self::SYSTEM,
            [['text' => $this->prompt($site, $section, $confirmed)]],
            SectionBlueprint::schema($section->key),
        );

        $json = $reply['json'];

        if (! is_array($json)) {
            throw new AiUnavailable('The AI did not send usable copy. Try again.');
        }

        $built = $this->writer->build($site, $section->key, $json, $confirmed);

        if ($built === null) {
            throw new AiUnavailable('The AI did not send usable copy for this section. Try again.');
        }

        $this->store->save($site, $section->key, $built['content'], $built['notes']);
    }

    /**
     * @param  Collection<int, Fact>  $facts
     */
    private function prompt(Site $site, Section $section, Collection $facts): string
    {
        $values = $this->facts->byField($facts);
        $factsText = $this->facts->promptBlock($values);
        $name = $this->facts->businessName($site, $values);
        $current = $this->currentCopy($section);
        $guide = $this->guide($section->key);

        return <<<PROMPT
        Business: {$name}
        City: {$site->city}

        CONFIRMED FACTS — the only information you may use:
        {$factsText}

        Current copy for this section (write a fresh alternative, not a reworded copy):
        {$current}

        What to write:
        {$guide}

        Rules:
        - Use only the facts above. Do not invent names, numbers, addresses, prices, awards, years, people, services or opening hours.
        - Never guess or fill a gap. If something is missing, write around it.
        - Do not use superlatives ("best", "award-winning", "world-class", "number one") unless a fact says so.
        - Do not write phone numbers, emails, addresses, prices or years: the app adds those from the facts.
        - Plain British English. No emoji, no markdown, no HTML, no exclamation marks.
        PROMPT;
    }

    private function guide(string $key): string
    {
        return match ($key) {
            'hero' => 'Only the hero: headline under 70 characters with no full stop, subheadline of one or two short sentences, and a cta of two to four words.',
            'about' => 'Only the about section: a short heading and two short paragraphs separated by a blank line, under 700 characters.',
            'services' => 'Only the services section: a short heading and one item per confirmed service fact, at most 8, each description under 200 characters.',
            'contact' => 'Only the contact section: a short heading and one friendly sentence about getting in touch.',
            default => 'Only this section.',
        };
    }

    private function currentCopy(Section $section): string
    {
        $content = $section->content ?? [];
        $lines = [];

        foreach (['headline', 'subheadline', 'cta', 'heading', 'body', 'intro'] as $field) {
            $value = $content[$field] ?? null;

            if (is_string($value) && trim($value) !== '') {
                $lines[] = $field.': '.$value;
            }
        }

        foreach (is_array($content['items'] ?? null) ? $content['items'] : [] as $item) {
            if (is_array($item)) {
                $lines[] = 'item: '.($item['title'] ?? '').' — '.($item['description'] ?? '');
            }
        }

        return implode("\n", $lines) ?: '(nothing written yet)';
    }
}
