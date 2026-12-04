<?php

namespace App\Lab;

/** CSV writing for Query Lab results: UTF-8 with BOM (so Excel reads accents), formula-injection safe. */
class CsvExport
{
    /** Never write more than this many data rows. */
    public const MAX_ROWS = 100000;

    /**
     * Spreadsheet programs run cells that start with = + - @ (or tab / CR) as formulas, and data from a
     * database can start with those characters, so such cells get a leading apostrophe. Real numbers are left alone.
     */
    public static function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s.v');
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        $text = (string) $value;
        if ($text !== '' && strpbrk($text[0], "=+-@\t\r") !== false && ! is_numeric($text)) {
            return "'".$text;
        }

        return $text;
    }

    /**
     * @param  iterable<array|object>  $rows
     * @param  resource  $out
     * @return int rows written
     */
    public static function write(iterable $rows, $out): int
    {
        fwrite($out, "\xEF\xBB\xBF");
        $n = 0;
        $header = false;
        foreach ($rows as $row) {
            $row = (array) $row;
            if (! $header) {
                fputcsv($out, array_map(fn ($c) => self::cell((string) $c), array_keys($row)), ',', '"', '', "\r\n");
                $header = true;
            }
            fputcsv($out, array_map(self::cell(...), array_values($row)), ',', '"', '', "\r\n");
            if (++$n >= self::MAX_ROWS) {
                break;
            }
        }

        return $n;
    }
}
