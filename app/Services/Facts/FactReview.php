<?php

namespace App\Services\Facts;

use App\Enums\FactStatus;
use App\Models\Site;

/**
 * The gate between "we found things" and "write my site".
 *
 * A site may only move on when nothing conflicts and every important fact has
 * been confirmed by the owner (knowledge.md rules 2 and 4).
 */
class FactReview
{
    /**
     * @return list<string> plain reasons the site is not ready yet
     */
    public function blockers(Site $site): array
    {
        $conflicts = $site->facts()
            ->where('status', FactStatus::Conflict->value)
            ->count();

        $unverified = $site->facts()
            ->where('status', FactStatus::Unverified->value)
            ->whereIn('field', FactFields::REQUIRED)
            ->count();

        $blockers = [];

        if ($conflicts === 1) {
            $blockers[] = 'Two sources disagree on one fact. Pick the right one.';
        } elseif ($conflicts > 1) {
            $blockers[] = "Two sources disagree on {$conflicts} facts. Pick the right ones.";
        }

        if ($unverified === 1) {
            $blockers[] = 'One important fact was found online and is not confirmed by you yet.';
        } elseif ($unverified > 1) {
            $blockers[] = "{$unverified} important facts were found online and are not confirmed by you yet.";
        }

        return $blockers;
    }

    /**
     * @return array{confirmed: int, unverified: int, conflict: int, rejected: int}
     */
    public function counts(Site $site): array
    {
        return [
            'confirmed' => $site->facts()->where('status', FactStatus::Confirmed->value)->count(),
            'unverified' => $site->facts()->where('status', FactStatus::Unverified->value)->count(),
            'conflict' => $site->facts()->where('status', FactStatus::Conflict->value)->count(),
            'rejected' => $site->facts()->where('status', FactStatus::Rejected->value)->count(),
        ];
    }
}
