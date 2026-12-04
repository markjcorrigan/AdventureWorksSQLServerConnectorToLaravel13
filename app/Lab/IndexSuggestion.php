<?php

namespace App\Lab;

/** Turns SQL Server's missing-index columns into a readable CREATE INDEX statement. Advice text only, never executed. */
class IndexSuggestion
{
    /** "[a], [b]" => ['a', 'b'] */
    public static function columns(?string $list): array
    {
        if ($list === null || trim($list) === '') {
            return [];
        }

        return array_values(array_filter(array_map(fn ($c) => trim(str_replace(['[', ']'], '', $c)), explode(',', $list))));
    }

    /** @param string $table e.g. "[AdventureWorks].[Sales].[SalesOrderHeader]" or "Sales.SalesOrderHeader" */
    public static function createStatement(string $table, array $equality, array $inequality, array $include): string
    {
        $parts = array_values(array_filter(array_map(fn ($p) => trim($p, '[]'), explode('.', $table))));
        $short = array_slice($parts, -2);              // schema.table, database name dropped
        $key = array_merge($equality, $inequality);    // equality columns first, then range columns
        $name = 'IX_'.end($short).'_'.implode('_', array_slice($key, 0, 3));

        $sql = 'CREATE NONCLUSTERED INDEX '.$name."\n  ON ".implode('.', array_map(fn ($p) => "[$p]", $short)).' ('.implode(', ', array_map(fn ($c) => "[$c]", $key)).')';
        if ($include) {
            $sql .= "\n  INCLUDE (".implode(', ', array_map(fn ($c) => "[$c]", $include)).')';
        }

        return $sql.';';
    }
}
