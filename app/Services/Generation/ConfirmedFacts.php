<?php

namespace App\Services\Generation;

use App\Enums\FactStatus;
use App\Models\Fact;
use App\Models\Site;
use App\Services\Facts\FactFields;
use Illuminate\Support\Collection;

/**
 * The one way to read the facts a site may be written from.
 *
 * Only `confirmed` facts are ever returned, in the label order the owner sees
 * on the review screen, so prompts and contact details stay consistent.
 */
class ConfirmedFacts
{
    /**
     * @return Collection<int, Fact>
     */
    public function forSite(Site $site): Collection
    {
        return $site->facts()
            ->where('status', FactStatus::Confirmed->value)
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, Fact>  $facts
     * @return array<string, list<string>>
     */
    public function byField(Collection $facts): array
    {
        $values = [];

        foreach ($facts as $fact) {
            if (! array_key_exists($fact->field, FactFields::LABELS)) {
                continue;
            }

            $values[$fact->field][] = $fact->value;
        }

        return $values;
    }

    /**
     * The "CONFIRMED FACTS" block used in both prompts.
     *
     * @param  array<string, list<string>>  $values
     */
    public function promptBlock(array $values): string
    {
        $lines = [];

        foreach ($values as $field => $fieldValues) {
            $lines[] = '- '.FactFields::label($field).': '.implode('; ', $fieldValues);
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, list<string>>  $values
     */
    public function businessName(Site $site, array $values): string
    {
        return $values['business_name'][0] ?? $site->name;
    }

    /**
     * @param  array<string, list<string>>  $values
     */
    public function first(array $values, string $field): ?string
    {
        return $values[$field][0] ?? null;
    }
}
