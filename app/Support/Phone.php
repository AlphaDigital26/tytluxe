<?php

namespace App\Support;

class Phone
{
    /**
     * A phone number as local digits for TripJack: digits only, without a
     * leading trunk "0" (09876… → 9876…) or the country code when it was
     * typed in as well (919876543210 with dial code 91 → 9876543210).
     */
    public static function localDigits(string $phone, string $dialCode = '91'): string
    {
        $digits = ltrim(preg_replace('/\D/', '', $phone), '0');
        $minLocal = $dialCode === '91' ? 10 : 6;
        if (str_starts_with($digits, $dialCode) && strlen($digits) - strlen($dialCode) >= $minLocal) {
            $digits = substr($digits, strlen($dialCode));
        }

        return $digits;
    }
}
