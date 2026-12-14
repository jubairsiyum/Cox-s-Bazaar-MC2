<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shared executive CSV streaming helper for consistent UTF-8 BOM output,
 * formula-injection neutralization, and structured report header blocks.
 */
class CsvExportService
{
    /**
     * Neutralize spreadsheet formula-injection prefixes on non-numeric cells.
     */
    public static function safe(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1 && ! is_numeric($str)) {
            return "'".$str;
        }

        return $str;
    }

    /**
     * Stream a UTF-8 BOM CSV download with an executive company/report header block.
     *
     * @param  list<list<string>>  $metaRows
     * @param  Closure(resource): void  $writer
     */
    public static function stream(
        string $filename,
        string $reportTitle,
        array $metaRows,
        Closure $writer,
    ): StreamedResponse {
        $companyName = (string) config('app.name', "Cox's Bazaar Mobile Center");

        return response()->streamDownload(function () use ($companyName, $reportTitle, $metaRows, $writer): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            // UTF-8 BOM for clean Excel rendering
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [self::safe(strtoupper($companyName))]);
            fputcsv($out, [self::safe(strtoupper($reportTitle))]);

            foreach ($metaRows as $row) {
                fputcsv($out, array_map(static fn (string $cell): string => self::safe($cell), $row));
            }

            fputcsv($out, []);

            $writer($out);

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
