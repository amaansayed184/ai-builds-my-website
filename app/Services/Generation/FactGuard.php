<?php

namespace App\Services\Generation;

use App\Models\Fact;
use App\Services\Facts\FactNormalizer;
use Illuminate\Support\Collection;

/**
 * Checks AI-written copy against the facts the owner confirmed.
 *
 * knowledge.md rule 7: a phone, email, address, price, date or boast in the
 * output must match a confirmed fact, or the sentence carrying it is removed.
 * The AI is told not to write these at all; this is the belt to that braces.
 */
class FactGuard
{
    private const PHONE = '/(?:\+?\d[\d\s().-]{5,}\d)/';

    private const EMAIL = '/[\w.+-]+@[\w-]+\.[\w.-]+/';

    private const URL = '#https?://[^\s<>"\']+#i';

    private const PRICE = '/(?:[$€£]\s?\d[\d.,]*|\b\d[\d.,]*\s?(?:JD|JOD|USD|EUR|GBP|dinars?|dollars?|euros?)\b|\b(?:JD|JOD)\s?\d[\d.,]*)/i';

    private const STREET = '/\b\d{1,4}\s+[A-Z][\w\'’-]+(?:\s+[A-Z][\w\'’-]+)*\s+(?:Street|St|Road|Rd|Avenue|Ave|Boulevard|Blvd|Lane|Ln)\b/i';

    /** Words that claim something better than the facts prove. */
    private const CLAIMS = [
        'best',
        'award-winning',
        'award winning',
        'world-class',
        'world class',
        'number one',
        '#1',
        'leading',
        'top-rated',
        'top rated',
        'unbeatable',
        'cheapest',
        'finest',
        'legendary',
    ];

    public function __construct(private readonly FactNormalizer $normalizer) {}

    /**
     * @param  Collection<int, Fact>  $facts  confirmed facts only
     */
    public function check(string $text, Collection $facts): GuardResult
    {
        $lookups = $this->lookups($facts);
        $paragraphs = [];
        $removed = [];

        $paragraphsFound = preg_split('/\n{2,}/u', trim($text));

        foreach (is_array($paragraphsFound) ? $paragraphsFound : [] as $paragraph) {
            $paragraph = trim($paragraph);

            if ($paragraph === '') {
                continue;
            }

            $kept = [];

            foreach ($this->sentences($paragraph) as $sentence) {
                $reason = $this->reason($sentence, $lookups);

                if ($reason === null) {
                    $kept[] = $sentence;
                } else {
                    $removed[] = ['text' => $sentence, 'reason' => $reason];
                }
            }

            if ($kept !== []) {
                $paragraphs[] = implode(' ', $kept);
            }
        }

        return new GuardResult(trim(implode("\n\n", $paragraphs)), $removed);
    }

    /**
     * @return list<string>
     */
    private function sentences(string $text): array
    {
        $parts = preg_split('/(?<=[.!?])\s+/u', $text);
        $sentences = [];

        foreach (is_array($parts) ? $parts : [] as $part) {
            $part = trim($part);

            if ($part !== '') {
                $sentences[] = $part;
            }
        }

        return $sentences;
    }

    /**
     * @param  array{phones: list<string>, emails: list<string>, links: list<string>, prices: list<string>, addresses: list<string>, years: list<string>, claims: string}  $lookups
     */
    private function reason(string $sentence, array $lookups): ?string
    {
        if (preg_match(self::PHONE, $sentence, $phone) === 1) {
            if (! $this->knownPhone($phone[0], $lookups['phones'])) {
                return 'a phone number that is not a confirmed fact';
            }
        }

        if (preg_match(self::EMAIL, $sentence, $email) === 1) {
            if (! in_array(mb_strtolower($email[0]), $lookups['emails'], true)) {
                return 'an email address that is not a confirmed fact';
            }
        }

        if (preg_match(self::URL, $sentence, $url) === 1) {
            if (! $this->knownLink($url[0], $lookups['links'])) {
                return 'a link that is not a confirmed fact';
            }
        }

        if (preg_match(self::PRICE, $sentence) === 1) {
            if (! $this->knownDigits($sentence, $lookups['prices'])) {
                return 'a price that is not a confirmed fact';
            }
        }

        if (preg_match(self::STREET, $sentence, $street) === 1) {
            if (! $this->knownAddress($sentence, $lookups['addresses'])) {
                return 'an address that is not a confirmed fact';
            }
        }

        if ($this->yearsClaimed($sentence) !== [] && ! $this->knownYears($sentence, $lookups['years'])) {
            return 'a date or experience claim that is not a confirmed fact';
        }

        $claim = $this->unsupportedClaim($sentence, $lookups['claims']);

        if ($claim !== null) {
            return 'the claim "'.$claim.'", which no confirmed fact supports';
        }

        return null;
    }

    /**
     * @param  Collection<int, Fact>  $facts
     * @return array{phones: list<string>, emails: list<string>, links: list<string>, prices: list<string>, addresses: list<string>, years: list<string>, claims: string}
     */
    private function lookups(Collection $facts): array
    {
        $phones = [];
        $emails = [];
        $links = [];
        $prices = [];
        $addresses = [];
        $years = [];
        $claimSource = '';

        foreach ($facts as $fact) {
            $value = trim($fact->value);
            $claimSource .= ' '.mb_strtolower($value);

            match ($fact->field) {
                'phone' => $phones[] = (string) preg_replace('/\D+/', '', $this->normalizer->normalize('phone', $value)),
                'email' => $emails[] = mb_strtolower($value),
                'social' => $links[] = (string) preg_replace('#^https?://#i', '', mb_strtolower($value)),
                'price' => $prices[] = (string) preg_replace('/\D+/', '', $value),
                'address' => $addresses[] = $this->normalizer->normalize('address', $value),
                'year_founded' => $years[] = (string) preg_replace('/\D+/', '', $value),
                default => null,
            };
        }

        return [
            'phones' => array_values(array_filter($phones)),
            'emails' => array_values(array_filter($emails)),
            'links' => array_values(array_filter($links)),
            'prices' => array_values(array_filter($prices)),
            'addresses' => array_values(array_filter($addresses)),
            'years' => array_values(array_filter($years)),
            'claims' => $claimSource,
        ];
    }

    /**
     * @param  list<string>  $known
     */
    private function knownPhone(string $found, array $known): bool
    {
        $digits = (string) preg_replace('/\D+/', '', $found);

        if (strlen($digits) < 6) {
            return true;
        }

        // Compare the last digits, so +962791234567 matches 0791234567.
        $tail = substr($digits, -7);

        foreach ($known as $phone) {
            if ($phone === '') {
                continue;
            }

            if (substr($phone, -7) === $tail || str_contains($phone, $digits) || str_contains($digits, $phone)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $known
     */
    private function knownLink(string $found, array $known): bool
    {
        $link = rtrim((string) preg_replace('#^https?://#i', '', mb_strtolower($found)), '/');

        foreach ($known as $knownLink) {
            if ($knownLink !== '' && str_contains($link, $knownLink)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $known
     */
    private function knownDigits(string $sentence, array $known): bool
    {
        $digits = (string) preg_replace('/\D+/', '', $sentence);

        foreach ($known as $value) {
            if ($value !== '' && str_contains($digits, $value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $known
     */
    private function knownAddress(string $sentence, array $known): bool
    {
        $normalized = $this->normalizer->normalize('address', $sentence);

        foreach ($known as $address) {
            if ($address !== '' && str_contains($normalized, $address)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function yearsClaimed(string $sentence): array
    {
        $claims = [];

        if (preg_match_all('/\b(1[89]\d{2}|20\d{2})\b/', $sentence, $matches) > 0) {
            $claims = array_merge($claims, $matches[1]);
        }

        if (preg_match('/\b\d{1,2}\s*(?:\+)?\s*years?\b/i', $sentence) === 1) {
            $claims[] = 'years';
        }

        return $claims;
    }

    /**
     * @param  list<string>  $known
     */
    private function knownYears(string $sentence, array $known): bool
    {
        if ($known === []) {
            return false;
        }

        preg_match_all('/\b(1[89]\d{2}|20\d{2})\b/', $sentence, $matches);

        foreach ($matches[1] as $year) {
            if (! in_array($year, $known, true)) {
                return false;
            }
        }

        if (preg_match('/\b(\d{1,2})\s*(?:\+)?\s*years?\b/i', $sentence, $claim) === 1) {
            $stated = (int) $claim[1];
            $founded = (int) $known[0];

            if ($founded <= 0 || abs((int) date('Y') - $founded - $stated) > 1) {
                return false;
            }
        }

        return true;
    }

    private function unsupportedClaim(string $sentence, string $supported): ?string
    {
        $lower = mb_strtolower($sentence);

        foreach (self::CLAIMS as $claim) {
            if (str_contains($lower, $claim) && ! str_contains($supported, $claim)) {
                return $claim;
            }
        }

        return null;
    }
}
