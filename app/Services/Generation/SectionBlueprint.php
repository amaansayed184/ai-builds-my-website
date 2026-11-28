<?php

namespace App\Services\Generation;

/**
 * The fixed shape of each section: its title, where it sits on the page, and
 * the JSON the AI must return for it.
 *
 * One place, so full generation and single-section regeneration cannot drift
 * apart (knowledge.md rule 8).
 */
final class SectionBlueprint
{
    /** @var array<string, string> */
    public const TITLES = [
        'hero' => 'Hero',
        'about' => 'About us',
        'services' => 'What we offer',
        'contact' => 'Contact',
    ];

    /** @var array<string, int> */
    public const POSITIONS = [
        'hero' => 10,
        'about' => 20,
        'services' => 30,
        'contact' => 40,
    ];

    public static function title(string $key): string
    {
        return self::TITLES[$key] ?? ucfirst($key);
    }

    public static function position(string $key): int
    {
        return self::POSITIONS[$key] ?? 99;
    }

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::TITLES);
    }

    /**
     * The response schema for one section, also used as a property inside the
     * full-site schema.
     *
     * @return array<string, mixed>
     */
    public static function schema(string $key): array
    {
        return match ($key) {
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
            default => ['type' => 'object', 'properties' => (object) []],
        };
    }

    /**
     * The full-site schema: hero, about and contact are required, services is
     * optional because a business may have no services to list.
     *
     * @return array<string, mixed>
     */
    public static function siteSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'hero' => self::schema('hero'),
                'about' => self::schema('about'),
                'services' => self::schema('services'),
                'contact' => self::schema('contact'),
            ],
            'required' => ['hero', 'about', 'contact'],
        ];
    }
}
