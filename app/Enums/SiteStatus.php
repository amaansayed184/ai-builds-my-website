<?php

namespace App\Enums;

enum SiteStatus: string
{
    case Draft = 'draft';
    case NeedsInput = 'needs_input';
    case Ready = 'ready';
    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::NeedsInput => 'Needs your input',
            self::Ready => 'Ready to publish',
            self::Published => 'Published',
        };
    }
}
