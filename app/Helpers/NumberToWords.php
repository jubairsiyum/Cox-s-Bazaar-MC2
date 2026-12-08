<?php

declare(strict_types=1);

namespace App\Helpers;

class NumberToWords
{
    private const ONES = [
        '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen',
    ];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    /**
     * Amount in Taka words using the lakh/crore grouping, e.g. "Twelve Thousand Five Hundred Taka Only".
     */
    public static function taka(float|int|string|null $amount): string
    {
        $value = round(abs((float) ($amount ?? 0)), 2);
        $whole = (int) floor($value);
        $paisa = (int) round(($value - $whole) * 100);

        $words = self::integer($whole);
        $words = $words === '' ? 'Zero' : $words;

        $result = $words.' Taka';

        if ($paisa > 0) {
            $result .= ' and '.self::integer($paisa).' Paisa';
        }

        return $result.' Only';
    }

    private static function integer(int $number): string
    {
        if ($number === 0) {
            return '';
        }

        $parts = [];

        foreach ([10000000 => 'Crore', 100000 => 'Lakh', 1000 => 'Thousand', 100 => 'Hundred'] as $size => $label) {
            if ($number >= $size) {
                $parts[] = self::integer(intdiv($number, $size)).' '.$label;
                $number %= $size;
            }
        }

        if ($number > 0) {
            $parts[] = $number < 20
                ? self::ONES[$number]
                : trim(self::TENS[intdiv($number, 10)].' '.self::ONES[$number % 10]);
        }

        return implode(' ', $parts);
    }
}
