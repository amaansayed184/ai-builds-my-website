<?php

namespace App\Services\Generation;

use App\Enums\SiteStatus;
use App\Exceptions\AiUnavailable;
use App\Models\Fact;
use App\Models\Site;
use App\Services\Ai\GeminiClient;
use App\Services\Facts\FactReview;
use Illuminate\Support\Collection;

/**
 * Writes the whole site from confirmed facts only.
 *
 * The AI supplies wording; it never supplies contact details, prices or
 * addresses. Those are copied from `facts` where the owner confirmed them, and
 * every generated sentence passes the fact guard before it is stored
 * (knowledge.md rules 1, 2 and 7).
 */
class SiteGenerator
{
    private const SYSTEM = 'You write short, warm website copy for small businesses. You use only the confirmed facts you are given. You never invent a phone number, address, email, price, award, staff member, service or date. You never use superlatives the facts do not support. You write plain British English, no emoji, no markdown, no HTML.';

    public function __construct(
        private readonly GeminiClient $ai,
        private readonly SectionWriter $writer,
        private readonly SectionStore $store,
        private readonly FactReview $review,
        private readonly ConfirmedFacts $facts,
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

        $confirmed = $this->facts->forSite($site);

        if ($confirmed->isEmpty()) {
            throw new AiUnavailable('Confirm at least one fact before we write your site.');
        }

        $reply = $this->ai->generate(
            self::SYSTEM,
            [['text' => $this->prompt($site, $confirmed)]],
            SectionBlueprint::siteSchema(),
        );

        $json = $reply['json'];

        if (! is_array($json)) {
            throw new AiUnavailable('The AI did not send usable copy. Try building your site again.');
        }

        $sections = [];

        foreach (['hero', 'about', 'contact'] as $key) {
            $draft = $json[$key] ?? null;

            if (! is_array($draft)) {
                throw new AiUnavailable('The AI answer was incomplete. Try building your site again.');
            }

            $built = $this->writer->build($site, $key, $draft, $confirmed);

            if ($built === null) {
                throw new AiUnavailable('The AI answer was incomplete. Try building your site again.');
            }

            $sections[$key] = $built;
        }

        // Services is optional: a business may have nothing to list.
        if (is_array($json['services'] ?? null)) {
            $services = $this->writer->build($site, 'services', $json['services'], $confirmed);

            if ($services !== null) {
                $sections['services'] = $services;
            }
        }

        $this->store->replace($site, $sections);

        $site->update([
            'status' => SiteStatus::Generated,
            'generation_error' => null,
            'generated_at' => now(),
        ]);

        return count($sections);
    }

    /**
     * @param  Collection<int, Fact>  $facts
     */
    private function prompt(Site $site, Collection $facts): string
    {
        $values = $this->facts->byField($facts);
        $factsText = $this->facts->promptBlock($values);
        $name = $this->facts->businessName($site, $values);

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
}
