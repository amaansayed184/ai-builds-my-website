<?php

namespace App\Support;

/**
 * php.ini writes sizes as "64M" or "512K". Returns bytes, with 0 meaning "no
 * limit" (the way PHP writes -1 and 0).
 */
final class IniSize
{
    public static function bytes(string $value): int
    {
        $value = trim($value);

        if ($value === '' || $value === '0' || $value === '-1') {
            return 0;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
