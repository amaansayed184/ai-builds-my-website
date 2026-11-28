<?php

namespace App\Services\Generation;

/**
 * What is left of a piece of AI copy after the fact guard, plus what it took
 * out and why (knowledge.md rule 7).
 */
final class GuardResult
{
    /**
     * @param  list<array{text: string, reason: string}>  $removed
     */
    public function __construct(
        public readonly string $text,
        public readonly array $removed = [],
    ) {}
}
