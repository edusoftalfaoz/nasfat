<?php

namespace App\Support;

/** All fee maths happens in kobo (integers) so floating point never loses a kobo. */
class Money
{
    public static function toKobo(float|int|string|null $naira): int
    {
        return (int) round(((float) $naira) * 100);
    }

    public static function fromKobo(int $kobo): string
    {
        return number_format($kobo / 100, 2, '.', '');
    }

    public static function format(float|int|string|null $naira): string
    {
        return '₦' . number_format((float) $naira, 2);
    }
}
