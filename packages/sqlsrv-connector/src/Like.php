<?php

namespace Lab\SqlsrvConnector;

/**
 * T-SQL LIKE treats %, _ and [ as wildcards. Escape them so user input is matched literally,
 * and always add  ESCAPE '\'  to the predicate (see Like::SQL_ESCAPE).
 */
final class Like
{
    public const SQL_ESCAPE = " escape '\\'";

    public static function escape(string $text): string
    {
        return str_replace(['\\', '%', '_', '['], ['\\\\', '\\%', '\\_', '\\['], $text);
    }

    /** '%text%' with the text escaped. */
    public static function contains(string $text): string
    {
        return '%'.self::escape($text).'%';
    }

    /** 'text%' with the text escaped (can use an index seek). */
    public static function startsWith(string $text): string
    {
        return self::escape($text).'%';
    }
}
