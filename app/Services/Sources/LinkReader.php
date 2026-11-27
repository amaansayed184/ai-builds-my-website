<?php

namespace App\Services\Sources;

use App\Exceptions\UrlNotAllowed;
use App\Models\Source;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Reads a web page the owner gave us.
 *
 * Every URL, including each redirect target, goes through the SSRF guard.
 * Login walls and robot blocks are recorded as blocked with a plain reason
 * instead of being worked around (knowledge.md rule 5).
 */
class LinkReader
{
    private const MAX_REDIRECTS = 3;

    private const MAX_BODY_BYTES = 2000000;

    private const MAX_TEXT_CHARS = 20000;

    public function __construct(private readonly UrlGuard $guard) {}

    public function read(Source $source): ReadResult
    {
        if (! is_string($source->url) || $source->url === '') {
            return ReadResult::failed('This source has no link to open.');
        }

        try {
            $url = $this->guard->check($source->url);
        } catch (UrlNotAllowed $e) {
            return ReadResult::failed($e->getMessage());
        }

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            try {
                $response = Http::withHeaders([
                    'User-Agent' => 'AI Builds My Website/1.0 (link given by the site owner)',
                    'Accept' => 'text/html,application/xhtml+xml,text/plain;q=0.9,*/*;q=0.1',
                ])
                    ->connectTimeout(5)
                    ->timeout(10)
                    ->withOptions([
                        'allow_redirects' => false,
                        'on_headers' => function (ResponseInterface $response): void {
                            if ((int) $response->getHeaderLine('Content-Length') > self::MAX_BODY_BYTES) {
                                throw new \RuntimeException('body-too-large');
                            }
                        },
                    ])
                    ->get($url);
            } catch (Throwable $e) {
                if (str_contains($e->getMessage(), 'body-too-large')) {
                    return ReadResult::failed('That page is too big to read (over 2 MB).');
                }

                return ReadResult::failed('We could not open that link. Check the address and try again.');
            }

            if ($response->redirect()) {
                $location = (string) $response->header('Location');

                if ($location === '') {
                    return ReadResult::failed('That link redirected somewhere we could not follow.');
                }

                try {
                    $url = $this->guard->check($this->absolute($url, $location));
                } catch (UrlNotAllowed $e) {
                    return ReadResult::failed($e->getMessage());
                }

                continue;
            }

            return $this->interpret($response);
        }

        return ReadResult::failed('That link redirected too many times.');
    }

    private function interpret(Response $response): ReadResult
    {
        $status = $response->status();

        if (in_array($status, [401, 403, 429, 999], true)) {
            return ReadResult::blocked($this->blockedReason($status));
        }

        if ($status >= 500) {
            return ReadResult::failed('That page had a server error (HTTP '.$status.'). Try again later.');
        }

        if ($status >= 400) {
            return ReadResult::failed('That page answered HTTP '.$status.'.');
        }

        $contentType = strtolower((string) $response->header('Content-Type'));

        if (! str_contains($contentType, 'text/html')
            && ! str_contains($contentType, 'application/xhtml')
            && ! str_contains($contentType, 'text/plain')) {
            return ReadResult::failed('That link is not a web page ('.($contentType === '' ? 'unknown type' : $contentType).'). Upload the document instead.');
        }

        $text = $this->toText($response->body(), str_contains($contentType, 'text/plain'));

        if (mb_strlen($text) < 200) {
            return ReadResult::blocked('That page showed almost no readable text — it probably needs a login. Paste the details instead.');
        }

        return ReadResult::read($text);
    }

    private function blockedReason(int $status): string
    {
        return match ($status) {
            999 => 'This site blocks automated readers (HTTP 999). Copy the details and paste them as notes.',
            429 => 'This site is rate-limiting visitors (HTTP 429). Try again later, or paste the details as notes.',
            401 => 'This page needs a login (HTTP 401). Copy the details and paste them as notes.',
            default => 'This page asks visitors to log in or blocks readers (HTTP 403). Copy the details and paste them as notes.',
        };
    }

    private function toText(string $body, bool $plain): string
    {
        if (! $plain) {
            $body = preg_replace('#<(script|style|noscript|svg|iframe)[^>]*>.*?</\1>#is', ' ', $body) ?? $body;
            $body = preg_replace('#<!--.*?-->#s', ' ', $body) ?? $body;
            $body = strip_tags($body);
        }

        $text = html_entity_decode($body, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t\r\f\v]+/', ' ', $text) ?? $text;
        $text = preg_replace('/\n\s*\n+/', "\n\n", $text) ?? $text;
        $text = trim($text);

        return mb_substr($text, 0, self::MAX_TEXT_CHARS);
    }

    private function absolute(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location) === 1) {
            return $location;
        }

        $parts = parse_url($base);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return $location;
        }

        $scheme = (string) $parts['scheme'];
        $root = $scheme.'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($location, '//')) {
            return $scheme.':'.$location;
        }

        if (str_starts_with($location, '/')) {
            return $root.$location;
        }

        $path = (string) ($parts['path'] ?? '/');
        $slash = strrpos($path, '/');
        $directory = $slash === false ? '' : substr($path, 0, $slash);

        return $root.$directory.'/'.$location;
    }
}
