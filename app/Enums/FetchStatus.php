<?php

namespace App\Enums;

enum FetchStatus: string
{
    case Pending = 'pending';
    case Ok = 'ok';
    case Blocked = 'blocked';
    case Failed = 'failed';
}
