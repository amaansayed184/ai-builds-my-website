<?php

namespace App\Enums;

enum SectionStatus: string
{
    case Draft = 'draft';
    case NeedsAttention = 'needs_attention';
}
