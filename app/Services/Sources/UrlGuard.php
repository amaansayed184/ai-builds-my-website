<?php

namespace App\Services\Sources;

use App\Exceptions\UrlNotAllowed;

/**
 * Decides whether the server may fetch a URL.
 *
 * knowledge.md rule 6: only http/https, and never loopback, RFC1918,
 * link-local or cloud metadata addresses. Called for the first URL and again
 * after every redirect, because a public page can redirect to a private one.
 */
class UrlGuard
{
    private const BLOCKED_HOSTS = [
        'localhost',
        'metadata.google.internal',
        'metadata',
        'instance-data',
    ];

    /**
     * @throws UrlNotAllowed
     */
    public function check(string $url): string
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new UrlNotAllowed('That link is not a full web address. It should start with http:// or https://.');
        }

        $scheme = strtolower((string) $parts['scheme']);

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new UrlNotAllowed('Only http and https links can be read.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UrlNotAllowed('Links with a username or password inside are not read.');
        }

        // parse_url leaves the brackets on an IPv6 literal.
        $host = strtolower(trim((string) $parts['host'], '[]'));

        if ($host === '') {
            throw new UrlNotAllowed('That link is not a full web address.');
        }

        if (in_array($host, self::BLOCKED_HOSTS, true)
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.internal')) {
            throw new UrlNotAllowed('That link points inside a private network, so we will not open it.');
        }

        $addresses = $this->resolve($host);

        if ($addresses === []) {
            throw new UrlNotAllowed('We could not find that web address. Check the spelling and try again.');
        }

        foreach ($addresses as $address) {
            if ($this->isPrivate($address)) {
                throw new UrlNotAllowed('That link points to a private or internal address, so we will not open it.');
            }
        }

        return $url;
    }

    /**
     * Every address the hostname resolves to, so a DNS trick cannot hide a
     * private address behind a public name.
     *
     * @return list<string>
     */
    private function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        $addresses = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        foreach ($records as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;

            if (is_string($address) && $address !== '') {
                $addresses[] = $address;
            }
        }

        if ($addresses === []) {
            $fallback = @gethostbynamel($host);

            if (is_array($fallback)) {
                $addresses = $fallback;
            }
        }

        return array_values(array_unique($addresses));
    }

    private function isPrivate(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            // Not an IP we understand: refuse rather than guess.
            return true;
        }

        return filter_var(
            $address,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) === false;
    }
}
