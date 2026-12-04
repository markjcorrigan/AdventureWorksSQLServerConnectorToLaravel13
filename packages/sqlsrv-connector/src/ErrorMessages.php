<?php

namespace Lab\SqlsrvConnector;

use Throwable;

/** Turns SQL Server error text into a sentence a user can act on. */
final class ErrorMessages
{
    public static function friendly(Throwable|string $error, string $action = 'complete the action'): string
    {
        $text = $error instanceof Throwable ? $error->getMessage() : $error;

        return match (true) {
            str_contains($text, 'REFERENCE constraint') => "Cannot {$action}: other records (for example orders) still reference this one.",
            str_contains($text, 'UNIQUE KEY') || str_contains($text, 'duplicate key') => 'That value already exists (unique constraint).',
            str_contains($text, 'permission was denied') || str_contains($text, 'permission denied') => "Not allowed: this database login does not have permission to {$action}.",
            str_contains($text, 'would be truncated') => 'A value is too long for its column.',
            str_contains($text, 'FOREIGN KEY') => 'Cannot save: a related record does not exist.',
            str_contains($text, 'Login failed') => 'The database rejected the login.',
            default => "Database error while trying to {$action}: ".mb_strimwidth(preg_replace('/\s+/', ' ', $text), 0, 300, '...'),
        };
    }
}
