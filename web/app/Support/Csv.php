<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * PB-40: a CSV download (RFC 4180, UTF-8 with a byte-order mark so Excel reads "Malé" right).
 *
 * Spreadsheet formula injection: a cell that starts with =, +, -, @, a tab or a carriage return
 * could run as a formula when the file is opened in Excel. Campaign titles and names are typed
 * by users, so such a text cell is prefixed with an apostrophe, which spreadsheets show as text.
 * Numbers are written as numbers (a negative amount stays a number).
 */
final class Csv
{
    /**
     * @param  list<string>  $headings
     * @param  iterable<list<string|int|float|null>>  $rows
     */
    public static function download(string $filename, array $headings, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headings, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, $headings, escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::cell(...), $row), escape: '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function cell(string|int|float|null $value): string|int|float
    {
        if ($value === null) {
            return '';
        }
        if (! is_string($value)) {
            return $value;
        }

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
