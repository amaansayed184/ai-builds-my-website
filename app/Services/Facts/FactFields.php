<?php

namespace App\Services\Facts;

/**
 * The one place that knows which facts exist, what to call them and which can
 * only have a single value.
 *
 * A `service` list can legitimately have several entries; an `address` cannot.
 * That difference decides what becomes a conflict and what is simply more
 * information (knowledge.md rule 4).
 */
final class FactFields
{
    /** @var array<string, string> */
    public const LABELS = [
        'business_name' => 'Business name',
        'phone' => 'Phone',
        'email' => 'Email',
        'address' => 'Address',
        'city' => 'City',
        'hours' => 'Opening hours',
        'service' => 'Services and products',
        'price' => 'Prices',
        'about' => 'About the business',
        'year_founded' => 'Year founded',
        'award' => 'Awards',
        'person' => 'People',
        'social' => 'Social pages',
        'other' => 'Other details',
    ];

    /** Fields where two different values cannot both be used on one site. */
    public const SINGLE_VALUED = [
        'business_name',
        'phone',
        'email',
        'address',
        'city',
        'hours',
        'year_founded',
    ];

    /** Facts the owner must confirm before a site may be generated. */
    public const REQUIRED = [
        'business_name',
        'phone',
        'email',
        'address',
        'city',
        'hours',
    ];

    public static function label(string $field): string
    {
        return self::LABELS[$field] ?? ucfirst(str_replace('_', ' ', $field));
    }

    public static function isSingleValued(string $field): bool
    {
        return in_array($field, self::SINGLE_VALUED, true);
    }
}
