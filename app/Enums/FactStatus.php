<?php

namespace App\Enums;

enum FactStatus: string
{
    case Confirmed = 'confirmed';
    case Unverified = 'unverified';
    case Conflict = 'conflict';
    case Rejected = 'rejected';
}
