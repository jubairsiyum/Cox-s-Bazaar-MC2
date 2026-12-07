<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Neutralize CSV / Excel formula injection on untrusted string cells.
 *
 * Leading `=`, `+`, `-`, `@`, tab, or carriage-return characters are prefixed
 * with a single quote so spreadsheet applications treat the cell as literal
 * text. Numeric strings (including negative numbers like "-250.00") are
 * preserved so accounting columns remain numeric.
 */
class SpreadsheetSanitizer
{
    public static function sanitize(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        // Preserve plain unsigned or negative decimal numbers (e.g. "-250.00")
        // while still neutralizing leading "+", tabs, carriage returns, or formulas.
        if (preg_match('/^-?\d+(?:\.\d+)?$/', $value) === 1) {
            return $value;
        }

        if (preg_match('/^[\t\r]/', $value) === 1 || preg_match('/^\s*[=+\-@]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * @param  array<int|string, mixed>  $row
     * @return array<int|string, mixed>
     */
    public static function sanitizeRow(array $row): array
    {
        return array_map(static fn (mixed $cell): mixed => self::sanitize($cell), $row);
    }
}
