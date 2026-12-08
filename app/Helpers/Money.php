<?php

declare(strict_types=1);

namespace App\Helpers;

class Money
{
    /**
     * Format an amount as Bangladeshi Taka (BDT).
     * e.g. 12345.50 → ৳12,345.50
     */
    public static function format(float|int|string|null $amount, bool $withSymbol = true): string
    {
        $raw = trim((string) ($amount ?? '0'));
        $raw = str_replace(['৳', ',', ' '], '', $raw);

        if ($raw === '' || ! is_numeric($raw)) {
            $raw = '0';
        }

        $negative = str_starts_with($raw, '-');
        $raw = ltrim($raw, '+-');
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $whole = ltrim($whole, '0') ?: '0';
        $fraction = str_pad(substr($fraction, 0, 2), 2, '0');

        $precisionInput = explode('.', $raw, 2)[1] ?? '';
        if (isset($precisionInput[2]) && ord($precisionInput[2]) >= ord('5')) {
            $cents = (int) $fraction + 1;
            if ($cents === 100) {
                $whole = self::incrementWhole($whole);
                $fraction = '00';
            } else {
                $fraction = str_pad((string) $cents, 2, '0', STR_PAD_LEFT);
            }
        }

        $formattedWhole = self::groupWhole($whole);
        $formatted = $formattedWhole.'.'.$fraction;

        if ($whole === '0' && $fraction === '00') {
            $negative = false;
        }

        if (! $negative) {
            return $withSymbol ? '৳'.$formatted : $formatted;
        }

        return $withSymbol ? '-৳'.$formatted : '-'.$formatted;
    }

    /**
     * Parse a formatted BDT string back to float.
     */
    public static function parse(string $value): float
    {
        return (float) str_replace(['৳', ','], '', $value);
    }

    /**
     * Convert a BDT amount into South Asian English words (Crore/Lakh/Thousand).
     * e.g. 125500.50 → "One Lakh Twenty Five Thousand Five Hundred Taka and Fifty Paisa Only"
     */
    public static function toWords(float|int|string|null $amount): string
    {
        $numeric = round(max(0.0, (float) ($amount ?? 0)), 2);
        $whole = (int) floor($numeric);
        $paisa = (int) round(($numeric - $whole) * 100);

        if ($paisa >= 100) {
            $whole += 1;
            $paisa = 0;
        }

        $wholeWords = $whole === 0 ? 'Zero' : self::integerToWords($whole);
        $result = $wholeWords.' Taka';

        if ($paisa > 0) {
            $result .= ' and '.self::integerToWords($paisa).' Paisa';
        }

        return $result.' Only';
    }

    private static function integerToWords(int $number): string
    {
        if ($number === 0) {
            return 'Zero';
        }

        $ones = [
            '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine',
            'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen',
            'Seventeen', 'Eighteen', 'Nineteen',
        ];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

        $parts = [];

        if ($number >= 10000000) {
            $crores = intdiv($number, 10000000);
            $parts[] = self::integerToWords($crores).' Crore';
            $number %= 10000000;
        }

        if ($number >= 100000) {
            $lakhs = intdiv($number, 100000);
            $parts[] = self::integerToWords($lakhs).' Lakh';
            $number %= 100000;
        }

        if ($number >= 1000) {
            $thousands = intdiv($number, 1000);
            $parts[] = self::integerToWords($thousands).' Thousand';
            $number %= 1000;
        }

        if ($number >= 100) {
            $hundreds = intdiv($number, 100);
            $parts[] = $ones[$hundreds].' Hundred';
            $number %= 100;
        }

        if ($number > 0) {
            if ($number < 20) {
                $parts[] = $ones[$number];
            } else {
                $tenWord = $tens[intdiv($number, 10)];
                $oneWord = $ones[$number % 10];
                $parts[] = trim($tenWord.' '.$oneWord);
            }
        }

        return implode(' ', $parts);
    }

    private static function incrementWhole(string $whole): string
    {
        $digits = str_split(strrev($whole));
        $carry = 1;

        foreach ($digits as $index => $digit) {
            $sum = (int) $digit + $carry;
            $digits[$index] = (string) ($sum % 10);
            $carry = intdiv($sum, 10);
        }

        if ($carry === 1) {
            $digits[] = '1';
        }

        return strrev(implode('', $digits));
    }

    private static function groupWhole(string $whole): string
    {
        $firstGroupLength = strlen($whole) % 3 ?: 3;
        $groups = [substr($whole, 0, $firstGroupLength)];

        for ($index = $firstGroupLength; $index < strlen($whole); $index += 3) {
            $groups[] = substr($whole, $index, 3);
        }

        return implode(',', $groups);
    }
}
