<?php

namespace App\Services\Facts;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/**
 * Turns a written value into a comparison key, so "+962 79 123 4567" and
 * "0791234567" count as the same phone number instead of a conflict.
 *
 * The key is only used for comparing and de-duplicating. The owner always sees
 * the original value, exactly as their source wrote it.
 */
class FactNormalizer
{
    public function normalize(string $field, string $value): string
    {
        $value = trim((string) (preg_replace('/\s+/u', ' ', $value) ?? $value));

        return match ($field) {
            'phone' => $this->phone($value),
            'email' => mb_strtolower((string) preg_replace('/^mailto:/i', '', $value)),
            'social' => $this->link($value),
            'year_founded' => $this->year($value),
            'business_name', 'address', 'city', 'hours' => $this->text($value),
            default => mb_strtolower($value),
        };
    }

    /**
     * E.164 when the number parses, otherwise just its digits. Falls back
     * silently: an odd phone number must still be shown to the owner.
     */
    private function phone(string $value): string
    {
        $region = (string) config('services.facts.default_region', 'JO');

        try {
            $number = PhoneNumberUtil::getInstance()->parse($value, strtoupper($region));

            return PhoneNumberUtil::getInstance()->format($number, PhoneNumberFormat::E164);
        } catch (NumberParseException) {
            // Not a number we recognise: compare the digits instead.
        }

        $digits = (string) preg_replace('/\D+/', '', $value);

        return $digits !== '' ? $digits : mb_strtolower($value);
    }

    private function link(string $value): string
    {
        $withoutScheme = (string) preg_replace('#^https?://#i', '', $value);

        return rtrim(mb_strtolower($withoutScheme), '/');
    }

    private function year(string $value): string
    {
        if (preg_match('/\b(1[89]\d{2}|20\d{2}|2100)\b/', $value, $matches) === 1) {
            return $matches[1];
        }

        return mb_strtolower($value);
    }

    /**
     * Lowercase words and numbers only, so punctuation and spacing do not
     * create a conflict on their own.
     */
    private function text(string $value): string
    {
        $letters = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($value));

        return trim((string) preg_replace('/\s+/u', ' ', $letters));
    }
}
