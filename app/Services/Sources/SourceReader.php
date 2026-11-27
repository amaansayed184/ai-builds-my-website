<?php

namespace App\Services\Sources;

use App\Enums\SourceType;
use App\Models\Source;

/**
 * Picks the reader that fits the source: files, links, or text we already have.
 */
class SourceReader
{
    public function __construct(
        private readonly FileReader $files,
        private readonly LinkReader $links,
    ) {}

    public function read(Source $source): ReadResult
    {
        return match ($source->type) {
            SourceType::File => $this->files->read($source),
            SourceType::Link => $this->links->read($source),
            SourceType::User, SourceType::Search => $this->existingText($source),
        };
    }

    private function existingText(Source $source): ReadResult
    {
        $text = trim((string) $source->raw_text);

        if ($text === '') {
            return ReadResult::failed('There was nothing to read in this source yet.');
        }

        return ReadResult::read($text);
    }
}
