<?php

namespace App\Services;

final class Phone
{
    /** Normalise Bangladeshi numbers to the local 01XXXXXXXXX form so +880 and 0 prefixes match. */
    public static function normalize(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '880')) {
            $digits = '0'.substr($digits, 3);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '1')) {
            $digits = '0'.$digits;
        }

        return $digits;
    }
}
