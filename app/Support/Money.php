<?php

namespace App\Support;

class Money
{
    /**
     * Format an amount stored in cents as South African Rand.
     */
    public static function format(int|float|null $cents, bool $showCents = true): string
    {
        $cents = (int) round($cents ?? 0);
        $negative = $cents < 0;
        $amount = abs($cents) / 100;

        $formatted = number_format($amount, $showCents ? 2 : 0, '.', ' ');

        return ($negative ? '-' : '').'R '.$formatted;
    }

    /**
     * Turn a Rand input value into cents.
     */
    public static function toCents(int|float|string|null $rand): int
    {
        $normalised = str_replace([' ', ',', 'R', 'r'], '', (string) $rand);

        return (int) round(((float) $normalised) * 100);
    }

    /**
     * Turn cents into a decimal Rand value for form inputs.
     */
    public static function toRand(int|float|null $cents): float
    {
        return round(((int) ($cents ?? 0)) / 100, 2);
    }
}
