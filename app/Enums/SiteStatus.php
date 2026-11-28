<?php

namespace App\Enums;

enum SiteStatus: string
{
    case Draft = 'draft';
    case NeedsInput = 'needs_input';
    case Ready = 'ready';
    case Generating = 'generating';
    case Generated = 'generated';
    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::NeedsInput => 'Needs your input',
            self::Ready => 'Ready to build',
            self::Generating => 'Writing your site',
            self::Generated => 'Built',
            self::Published => 'Published',
        };
    }
}
