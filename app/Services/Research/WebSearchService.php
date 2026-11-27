<?php

namespace App\Services\Research;

use App\Enums\FetchStatus;
use App\Enums\SourceType;
use App\Exceptions\AiUnavailable;
use App\Models\Site;
use App\Models\Source;
use App\Services\Ai\GeminiClient;

/**
 * Looks the business up on the web with Gemini's Google Search tool and keeps
 * the summary plus the pages it used as one `search` source.
 *
 * The summary is unverified evidence, not truth: facts taken from it stay
 * `unverified` until the owner confirms them (knowledge.md rule 2).
 */
class WebSearchService
{
    private const MAX_TEXT_CHARS = 20000;

    private const SYSTEM = 'You research small businesses so their owners can build a website. You report only what search results actually say, you keep businesses with the same name separate, and you say plainly when something cannot be found. You never invent or estimate details.';

    public function __construct(private readonly GeminiClient $ai) {}

    public function research(Site $site): void
    {
        $source = $this->sourceFor($site);

        if (! $this->ai->isConfigured()) {
            $source->update([
                'fetch_status' => FetchStatus::Failed,
                'fetched_at' => now(),
                'fail_reason' => 'Web search needs a Gemini API key. Add GEMINI_API_KEY to .env and try again.',
            ]);

            return;
        }

        $source->update([
            'fetch_status' => FetchStatus::Pending,
            'fail_reason' => null,
        ]);

        try {
            $reply = $this->ai->generate(
                self::SYSTEM,
                [['text' => $this->prompt($site)]],
                tools: [['google_search' => (object) []]],
            );
        } catch (AiUnavailable $e) {
            $source->update([
                'fetch_status' => FetchStatus::Failed,
                'fetched_at' => now(),
                'fail_reason' => $e->getMessage(),
            ]);

            return;
        }

        $summary = mb_substr(trim($reply['text']), 0, self::MAX_TEXT_CHARS);
        $pages = $reply['sources'];

        if ($summary === '') {
            $source->update([
                'fetch_status' => FetchStatus::Failed,
                'fetched_at' => now(),
                'fail_reason' => 'The web search did not return anything we can use. Add notes about the business instead.',
            ]);

            return;
        }

        $lines = ['Web search summary:', $summary];

        if ($pages !== []) {
            $lines[] = '';
            $lines[] = 'Pages the search used:';

            foreach ($pages as $page) {
                $lines[] = '- '.$page['url'].($page['title'] !== null ? ' ('.$page['title'].')' : '');
            }
        }

        $source->update([
            'url' => $pages[0]['url'] ?? null,
            'raw_text' => implode("\n", $lines),
            'fetch_status' => FetchStatus::Ok,
            'fetched_at' => now(),
            'fail_reason' => null,
        ]);
    }

    private function prompt(Site $site): string
    {
        return <<<PROMPT
        Business name: {$site->name}
        City: {$site->city}

        Search the web for this exact business in this city.

        Rules:
        - If several different businesses share this name, describe each one separately with its address and website so a human can choose. Never merge two businesses into one answer.
        - Report only details that appear in the search results: full address, phone, email, opening hours, services or products, price range, year founded, awards, and what the business does.
        - Leave out anything you cannot find. Write "not found" rather than guessing.
        - Never write marketing claims such as "the best" or "award-winning" unless a result says so.
        - Answer in plain text, under 400 words.
        PROMPT;
    }

    private function sourceFor(Site $site): Source
    {
        return $site->sources()->firstOrCreate(
            ['type' => SourceType::Search->value],
            [
                'label' => 'Web research',
                'fetch_status' => FetchStatus::Pending->value,
            ],
        );
    }
}
