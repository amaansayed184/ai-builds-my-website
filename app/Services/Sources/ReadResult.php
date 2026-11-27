<?php

namespace App\Services\Sources;

use App\Enums\FetchStatus;

/**
 * What came back from reading one source: the text, or a plain reason why not.
 */
final readonly class ReadResult
{
    private function __construct(
        public FetchStatus $status,
        public ?string $text = null,
        public ?string $reason = null,
    ) {}

    public static function read(string $text): self
    {
        return new self(FetchStatus::Ok, $text);
    }

    public static function blocked(string $reason): self
    {
        return new self(FetchStatus::Blocked, reason: $reason);
    }

    public static function failed(string $reason): self
    {
        return new self(FetchStatus::Failed, reason: $reason);
    }

    public function ok(): bool
    {
        return $this->status === FetchStatus::Ok;
    }
}
