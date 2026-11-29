<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Generation\ConfirmedFacts;
use Illuminate\Contracts\View\View;

/**
 * The public page of a published site.
 *
 * It reads the stored sections and, for contact details, the confirmed facts as
 * they are *now* — so a fact that was later rejected or unconfirmed can never
 * stay visible on the public page.
 */
class PublicSiteController extends Controller
{
    public function __invoke(Site $site, ConfirmedFacts $facts): View
    {
        abort_if($site->published_at === null || $site->slug === null, 404);

        $site->load(['sections' => fn ($query) => $query->orderBy('position')]);
        $sections = $site->sections->keyBy('key');

        $values = $facts->byField($facts->forSite($site));

        $details = [
            'business_name' => $facts->businessName($site, $values),
            'phone' => $facts->first($values, 'phone'),
            'email' => $facts->first($values, 'email'),
            'address' => $facts->first($values, 'address'),
            'city' => $facts->first($values, 'city') ?? $site->city,
            'hours' => $facts->first($values, 'hours'),
            // Only real web links: a fact is untrusted text, never markup.
            'social' => array_values(array_filter(
                $values['social'] ?? [],
                fn (string $url): bool => preg_match('#^https?://#i', $url) === 1,
            )),
        ];

        return view('site', [
            'businessName' => $details['business_name'],
            'city' => $details['city'],
            'details' => $details,
            'content' => [
                'hero' => $this->hero($sections->get('hero')?->content),
                'about' => $this->about($sections->get('about')?->content),
                'services' => $this->services($sections->get('services')?->content),
                'contact' => $this->contact($sections->get('contact')?->content),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $content
     * @return array{headline: string, subheadline: string, cta: string}|null
     */
    private function hero(?array $content): ?array
    {
        if ($content === null || ! isset($content['headline'])) {
            return null;
        }

        return [
            'headline' => $this->text($content['headline']),
            'subheadline' => $this->text($content['subheadline'] ?? ''),
            'cta' => $this->text($content['cta'] ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $content
     * @return array{heading: string, body: string}|null
     */
    private function about(?array $content): ?array
    {
        if ($content === null || ! isset($content['body'])) {
            return null;
        }

        return [
            'heading' => $this->text($content['heading'] ?? ''),
            'body' => $this->text($content['body']),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $content
     * @return array{heading: string, items: list<array{title: string, description: string}>}|null
     */
    private function services(?array $content): ?array
    {
        if ($content === null || ! is_array($content['items'] ?? null)) {
            return null;
        }

        $items = [];

        foreach ($content['items'] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $title = $this->text($item['title'] ?? '');

            if ($title === '') {
                continue;
            }

            $items[] = [
                'title' => $title,
                'description' => $this->text($item['description'] ?? ''),
            ];
        }

        if ($items === []) {
            return null;
        }

        return [
            'heading' => $this->text($content['heading'] ?? ''),
            'items' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $content
     * @return array{heading: string, intro: string}|null
     */
    private function contact(?array $content): ?array
    {
        if ($content === null) {
            return null;
        }

        return [
            'heading' => $this->text($content['heading'] ?? ''),
            'intro' => $this->text($content['intro'] ?? ''),
        ];
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
